/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.getElementById('hyva-admin-tax-rule-form');
    if (!form) return;

    function refresh(field, select) {
        field.dispatchEvent(new CustomEvent('hyva-admin-config-rows-changed', { bubbles: true, detail: { row: field } }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    const rates = form.querySelector('[data-tax-rule-rates]');
    if (rates) {
        const field = rates.closest('[data-tax-rule-field]');
        const select = field.querySelector('select');
        const query = rates.querySelector('[data-tax-rate-query]');
        const search = rates.querySelector('[data-tax-rate-search]');
        const more = rates.querySelector('[data-tax-rate-more]');
        const status = rates.querySelector('[data-tax-rate-status]');
        let currentPage = 0;
        let currentQuery = '';
        let loaded = 0;

        async function load(append) {
            if (search.disabled) return;
            search.disabled = more.disabled = true;
            const text = append ? currentQuery : query.value.trim();
            const next = append ? currentPage + 1 : 1;
            const url = new URL(rates.dataset.taxRuleRates, location.origin);
            url.searchParams.set('q', text);
            url.searchParams.set('p', next);
            try {
                const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const data = response.ok && await response.json();
                if (!data?.success || !Array.isArray(data.options)) throw new Error();

                if (!append) {
                    [...select.options].filter(option => !option.selected).forEach(option => option.remove());
                    loaded = 0;
                }
                const available = new Map([...select.options].map(option => [option.value, option]));
                for (const { value, label } of data.options) {
                    const option = available.get(String(value));
                    if (option) option.text = label;
                    else select.add(new Option(label, value));
                }
                currentPage = next;
                currentQuery = text;
                loaded += data.options.length;
                more.hidden = !data.hasMore;
                status.textContent = rates.dataset.count.replace('{count}', loaded);
                refresh(field, select);
            } catch {
                status.textContent = rates.dataset.error;
            } finally {
                search.disabled = more.disabled = false;
            }
        }

        search.addEventListener('click', () => load(false));
        more.addEventListener('click', () => load(true));
        query.addEventListener('keydown', event => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            load(false);
        });
    }

    const manager = document.querySelector('[data-tax-class-manager]');
    if (!manager) return;

    const title = manager.querySelector('[data-tax-class-title]');
    const editor = manager.querySelector('[data-tax-class-form]');
    const classId = manager.querySelector('[data-tax-class-id]');
    const className = manager.querySelector('[data-tax-class-name]');
    const status = manager.querySelector('[data-tax-class-status]');
    const remove = manager.querySelector('[data-tax-class-delete]');
    const closers = [...manager.querySelectorAll('[data-tax-class-close]')];
    const confirm = manager.querySelector('[data-tax-class-confirm]');
    const confirmDelete = manager.querySelector('[data-tax-class-confirm-delete]');
    const cancelDelete = manager.querySelector('[data-tax-class-cancel-delete]');
    const actionsFoot = manager.querySelector('[data-tax-class-actions-foot]');
    const save = editor.querySelector('button[type=submit]');
    const formKey = form.elements.namedItem('form_key');
    let field;
    let select;
    let actions;

    // The delete question takes the foot's place, so the dialog keeps its size.
    const confirming = shown => {
        confirm.hidden = !shown;
        actionsFoot.hidden = shown;
    };

    function updateClass() {
        const choice = classId.options[classId.selectedIndex];
        className.value = choice.value ? choice.label : '';
        remove.hidden = !choice.value;
        status.hidden = true;
        confirming(false);
    }

    async function changeClass(deleting) {
        if (save.disabled || (deleting && !classId.value)) return;
        const currentId = classId.value;
        const params = new URLSearchParams({ form_key: formKey.value, class_id: currentId });
        if (!deleting) {
            params.set('class_name', className.value);
            params.set('class_type', actions.type);
        }
        status.hidden = true;
        classId.disabled = className.disabled = remove.disabled = confirmDelete.disabled = cancelDelete.disabled
            = save.disabled = true;
        closers.forEach(button => { button.disabled = true; });
        let failed = false;
        try {
            const response = await fetch(deleting ? actions.delete : actions.save, {
                method: 'POST', body: params, headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = response.ok && await response.json();
            if (!data?.success) throw new Error(data?.error_message || manager.dataset.error);

            const option = [...select.options].find(entry => entry.value === currentId);
            if (deleting) option?.remove();
            else if (option) option.text = data.class_name;
            else select.add(new Option(data.class_name, data.class_id, false, true));
            refresh(field, select);
            manager.close();
        } catch (error) {
            status.textContent = error.message || manager.dataset.error;
            status.hidden = false;
            failed = true;
            if (deleting) confirming(false);
        } finally {
            classId.disabled = className.disabled = remove.disabled = confirmDelete.disabled = cancelDelete.disabled
                = save.disabled = false;
            closers.forEach(button => { button.disabled = false; });
        }
        if (failed && deleting) remove.focus();
    }

    for (const button of form.querySelectorAll('[data-tax-class-actions]')) {
        button.addEventListener('click', () => {
            field = button.closest('[data-tax-rule-field]');
            select = field.querySelector('select');
            actions = JSON.parse(button.dataset.taxClassActions);
            title.textContent = button.textContent.trim();
            classId.replaceChildren(new Option(manager.dataset.newLabel, ''),
                ...[...select.options].map(option => new Option(option.label, option.value)));
            updateClass();
            manager.showModal();
            className.focus();
        });
    }
    classId.addEventListener('change', updateClass);
    closers.forEach(button => button.addEventListener('click', () => manager.close()));
    manager.addEventListener('cancel', event => {
        if (save.disabled) event.preventDefault();
    });
    remove.addEventListener('click', () => {
        confirming(true);
        confirmDelete.focus();
    });
    cancelDelete.addEventListener('click', () => {
        confirming(false);
        remove.focus();
    });
    confirmDelete.addEventListener('click', () => changeClass(true));
    editor.addEventListener('submit', event => {
        event.preventDefault();
        changeClass(false);
    });
})();
