/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('#hyva-admin-user-role, #hyva-admin-integration');
    const tree = form?.querySelector('[data-role-tree]');
    if (!tree) return;

    const access = form.querySelector('[data-role-access-mode]');
    const branches = [...tree.querySelectorAll('[data-role-branch]')];
    const resources = [...tree.querySelectorAll('[data-role-resource-value]')];
    const parents = new Map(resources.map(input => {
        const parents = [];
        let container = input.closest('[data-role-resource]').parentElement.closest('[data-role-resource]');
        while (container) {
            parents.push(container.querySelector('[data-role-resource-value]'));
            container = container.parentElement.closest('[data-role-resource]');
        }
        return [input, parents];
    }));

    function syncResourceSelection() {
        const partial = new Set(resources.filter(input => input.checked).flatMap(input => parents.get(input)));
        for (const input of resources) input.indeterminate = !input.checked && partial.has(input);
    }

    function expand(button, open) {
        const panel = document.getElementById(button.getAttribute('aria-controls'));
        button.setAttribute('aria-expanded', String(open));
        panel.hidden = !open;
    }

    const allResources = form.elements.namedItem('all_resources');
    const rolePicker = form.querySelector('[data-integration-roles]');
    function syncResourceMode() {
        if (!access) return;
        tree.hidden = !['0', 'custom'].includes(access.value);
        if (allResources) {
            allResources.value = access.value === 'all' ? '1' : '0';
            resources.forEach(input => { input.disabled = tree.hidden; });
        }
        if (rolePicker) {
            rolePicker.hidden = access.value !== 'roles';
            rolePicker.querySelector('select').disabled = rolePicker.hidden;
        }
    }
    access?.addEventListener('change', syncResourceMode);
    syncResourceMode();
    tree.addEventListener('click', ({ target }) => {
        const branch = target.closest('[data-role-branch]');
        if (branch) expand(branch, branch.getAttribute('aria-expanded') !== 'true');
        const action = target.closest('[data-role-tree-action]')?.dataset.roleTreeAction;
        if (!action) return;
        for (const button of branches) {
            const input = button.closest('[data-role-resource]').querySelector('[data-role-resource-value]');
            expand(button, action === 'expand' || (action === 'selected' && (input.checked || input.indeterminate)));
        }
    });
    tree.addEventListener('change', ({ target }) => {
        if (!target.matches('[data-role-resource-value]')) return;
        for (const input of target.closest('[data-role-resource]').querySelectorAll('[data-role-resource-value]')) {
            input.checked = target.checked;
        }
        const button = target.closest('[data-role-resource]').querySelector('[data-role-branch]');
        if (button && target.checked) expand(button, true);
        syncResourceSelection();
    });
    form.addEventListener('formdata', ({ formData }) => {
        for (const input of resources) {
            if (input.indeterminate && !input.disabled) formData.append(input.name, input.value);
        }
    });
    syncResourceSelection();

    const members = form.querySelector('[data-role-members]');
    if (!members) return;
    const header = 'X-Hyva-Admin-Role-Members';
    const currentUsers = form.elements.namedItem('in_role_user');
    const count = members.querySelector('[data-role-member-count]');
    const filters = [...members.querySelectorAll('[data-role-filter]')];
    const sort = members.querySelector('[data-role-member-sort]');
    const error = members.querySelector('[data-role-member-error]');
    const dialog = members.querySelector('[data-role-member-dialog]');
    const selected = new Set([...new URLSearchParams(currentUsers.value).keys()]);
    const pageInputs = () => [...grid.querySelectorAll('[data-role-member] input')];
    let grid = members.querySelector('[data-role-member-grid]');
    let pending = [];
    let request;
    let applied = new URLSearchParams();

    function updateMembers() {
        currentUsers.value = new URLSearchParams([...selected].map(id => [id, 'true'])).toString();
        count.textContent = count.dataset.label.replace('%1', selected.size);
        const visible = pageInputs();
        const selectVisible = grid.querySelector('[data-role-select-visible]');
        visible.forEach(input => { input.checked = selected.has(input.value); });
        if (selectVisible) {
            const checked = visible.filter(input => input.checked).length;
            selectVisible.checked = checked === visible.length;
            selectVisible.indeterminate = checked > 0 && checked < visible.length;
        }
    }

    function remove(inputs) {
        if (inputs.some(input => input.hasAttribute('data-role-assigned'))) {
            pending = inputs;
            dialog.showModal();
            return;
        }
        inputs.forEach(input => selected.delete(input.value));
        updateMembers();
    }

    function filterQuery() {
        const [column, direction] = sort.value.split(':');
        const query = new URLSearchParams({ sort: column, dir: direction });
        for (const control of filters) {
            if (control.value.trim()) query.set('filter[' + control.dataset.roleFilter + ']', control.value.trim());
        }
        return query;
    }

    async function load(page, moveFocus = false) {
        request?.abort();
        const current = new AbortController();
        request = current;
        const url = new URL(members.dataset.url, location.href);
        const query = moveFocus ? applied : filterQuery();
        query.forEach((value, name) => url.searchParams.set(name, value));
        url.searchParams.set('page', page);

        grid.inert = true;
        grid.setAttribute('aria-busy', 'true');
        error.hidden = true;
        try {
            const response = await fetch(url, {
                headers: { [header]: 'fragment' },
                mode: 'same-origin',
                redirect: 'error',
                signal: AbortSignal.any([current.signal, AbortSignal.timeout(15000)]),
            });
            if (!response.ok || response.headers.get(header) !== 'fragment') throw new Error('Missing role users');
            const template = document.createElement('template');
            template.innerHTML = await response.text();
            const next = template.content.querySelector('[data-role-member-grid]');
            if (!next) throw new Error('Missing role user rows');
            if (request !== current) return;
            grid.replaceWith(next);
            grid = next;
            applied = query;
            updateMembers();
            if (moveFocus) grid.querySelector('[data-role-member-page]').focus({ preventScroll: true });
        } catch {
            if (request === current) {
                error.textContent = members.dataset.loadError;
                error.hidden = false;
            }
        } finally {
            if (request === current) {
                grid.inert = false;
                grid.removeAttribute('aria-busy');
            }
        }
    }

    members.querySelector('[data-role-member-apply]').addEventListener('click', () => load(1));
    sort.addEventListener('change', () => load(1));
    members.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        if (event.target.matches('[data-role-page-input]')) {
            event.preventDefault();
            event.target.blur();
        } else if (event.target.matches('input[data-role-filter]')) {
            event.preventDefault();
            load(1);
        }
    });
    members.addEventListener('click', ({ target }) => {
        const button = target.closest('[data-role-page]');
        if (button && grid.contains(button)) load(button.dataset.rolePage, true);
    });
    members.addEventListener('change', ({ target }) => {
        if (!grid.contains(target)) return;
        if (target.matches('[data-role-page-input]')) {
            if (!target.value || !target.checkValidity()) target.value = grid.dataset.page;
            if (target.value !== grid.dataset.page) load(target.value, true);
        } else if (target.matches('[data-role-select-visible]')) {
            const inputs = pageInputs();
            if (target.checked) {
                inputs.forEach(input => selected.add(input.value));
                updateMembers();
            } else {
                remove(inputs.filter(input => input.checked));
                updateMembers();
            }
        } else if (target.matches('[data-role-member] input')) {
            if (target.checked) {
                selected.add(target.value);
                updateMembers();
            } else {
                target.checked = true;
                remove([target]);
            }
        }
    });
    dialog.querySelector('[data-role-member-cancel]').addEventListener('click', () => dialog.close());
    dialog.querySelector('[data-role-member-remove]').addEventListener('click', () => {
        pending.forEach(input => selected.delete(input.value));
        updateMembers();
        dialog.close();
    });
    dialog.addEventListener('close', () => { pending = []; });
    updateMembers();
})();
