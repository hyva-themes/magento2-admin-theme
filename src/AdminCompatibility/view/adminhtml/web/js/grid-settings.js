/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    function refresh(grid, dialog, trigger, url, resetColumns = false) {
        dialog.close();
        trigger.focus({ preventScroll: true });
        if (resetColumns) grid.dispatchEvent(new CustomEvent('hyva:admin-grid:reset-columns', { bubbles: true }));
        grid.dispatchEvent(new CustomEvent('hyva:admin-grid:refresh', {
            bubbles: true,
            detail: { href: url.href },
        }));
    }

    function initColumns(grid, dialog, trigger) {
        const choices = [...dialog.querySelectorAll('[data-grid-column-choice]')];
        const search = dialog.querySelector('[data-grid-column-search]');
        search?.addEventListener('input', () => {
            const term = search.value.trim().toLocaleLowerCase();
            for (const choice of choices) {
                choice.hidden = !choice.textContent.trim().toLocaleLowerCase().includes(term);
            }
            dialog.querySelector('[data-grid-column-empty]').hidden = choices.some(choice => !choice.hidden);
        });
        dialog.addEventListener('close', () => {
            dialog.querySelector('form').reset();
            search?.dispatchEvent(new Event('input'));
        });

        function apply(reset) {
            if (grid.getAttribute('aria-busy') === 'true') return;
            const url = new URL(grid.dataset.gridStateUrl);
            if (reset) {
                url.searchParams.delete(dialog.dataset.columnParam);
            } else {
                const visible = [...dialog.querySelectorAll('[data-grid-column-option]:checked')].map(input => input.value);
                url.searchParams.set(dialog.dataset.columnParam, visible.join(',') || '-');
            }
            refresh(grid, dialog, trigger, url, reset);
        }

        dialog.querySelector('[data-grid-reset-column-choice]').addEventListener('click', () => apply(true));
        dialog.addEventListener('submit', event => {
            event.preventDefault();
            apply(false);
        });
    }

    function snapshot(grid, dialog) {
        const data = JSON.parse(dialog.dataset.snapshot);
        const visible = [...grid.querySelectorAll('[data-grid-header]')].map(header => header.dataset.gridHeader);
        const positions = Object.keys(data.positions ?? {});
        const selection = positions.filter(key => data.columns[key]?.sorting === undefined && !visible.includes(key));
        const ordered = [...new Set([...selection, ...visible, ...positions, ...Object.keys(data.columns)])];
        data.positions = Object.fromEntries(ordered.map((key, index) => [key, index]));
        return data;
    }

    function initViews(grid, dialog, trigger) {
        const selected = grid.dataset.gridViewIndex;
        const error = dialog.querySelector('[data-grid-settings-error]');
        const deletePanel = dialog.querySelector('[data-delete-view-panel]');
        const deleteTrigger = dialog.querySelector('[data-confirm-view-delete]');
        let pending = false;

        async function post(action, data) {
            const endpoint = new URL(dialog.dataset[action], location.href);
            if (endpoint.origin !== location.origin) throw new Error('Invalid bookmark URL');
            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                redirect: 'error',
                body: new URLSearchParams({
                    namespace: dialog.dataset.namespace,
                    form_key: dialog.dataset.formKey,
                    data: typeof data === 'string' ? data : JSON.stringify(data),
                }),
            });
            if (!response.ok || (await response.text()).trim() !== '') throw new Error('Bookmark request failed');
        }

        async function change(action, data, index) {
            if (pending || grid.getAttribute('aria-busy') === 'true') return;
            const controls = [...dialog.querySelectorAll('button, input')].filter(control => !control.disabled);
            pending = true;
            error.hidden = true;
            const focused = document.activeElement;
            controls.forEach(control => { control.disabled = true; });
            dialog.setAttribute('aria-busy', 'true');
            try {
                if (action === 'delete') await post('save', { activeIndex: 'default' });
                await post(action, data);
                const url = new URL(grid.dataset.gridEndpoint);
                url.searchParams.set(dialog.dataset.viewParam, index);
                pending = false;
                refresh(grid, dialog, trigger, url, true);
            } catch {
                error.hidden = false;
            } finally {
                dialog.removeAttribute('aria-busy');
                controls.forEach(control => { control.disabled = false; });
                if (dialog.open) focused?.focus();
                pending = false;
            }
        }

        grid.addEventListener('hyva:admin-grid:before-refresh', event => {
            if (pending) event.preventDefault();
        });
        dialog.addEventListener('cancel', event => {
            if (pending) event.preventDefault();
        });
        dialog.addEventListener('close', () => {
            if (deletePanel) deletePanel.hidden = true;
            error.hidden = true;
        });
        const viewLabels = new Map();
        for (const button of dialog.querySelectorAll('[data-activate-view]')) {
            viewLabels.set(button.dataset.activateView, button.textContent.trim());
            button.addEventListener('click', () => {
                const index = button.dataset.activateView;
                change('save', { activeIndex: index }, index);
            });
        }
        dialog.querySelector('[data-grid-view-form]').addEventListener('submit', event => {
            event.preventDefault();
            const input = event.target.elements.label;
            const name = input.value.trim();
            if (!name) {
                input.value = '';
                input.reportValidity();
                return;
            }
            const index = event.submitter?.value === 'update' ? selected : '_' + crypto.randomUUID();
            const labels = new Set([...viewLabels].filter(([key]) => key !== index).map(([, label]) => label));
            let label = name;
            for (let copy = 2; labels.has(label); copy++) {
                const suffix = ' (' + copy + ')';
                label = name.slice(0, input.maxLength - suffix.length) + suffix;
            }
            const view = { label, index, value: label, editable: true, data: snapshot(grid, dialog) };
            change('save', { views: { [index]: view } }, index);
        });
        deleteTrigger?.addEventListener('click', () => {
            deletePanel.hidden = false;
            deletePanel.querySelector('[data-cancel-view-delete]').focus();
        });
        deletePanel?.querySelector('[data-cancel-view-delete]').addEventListener('click', () => {
            deletePanel.hidden = true;
            deleteTrigger.focus();
        });
        deletePanel?.querySelector('[data-delete-view]').addEventListener('click', () => {
            change('delete', 'views.' + selected, 'default');
        });
    }

    function init(grid) {
        for (const dialog of grid.querySelectorAll('[data-grid-settings]')) {
            const trigger = grid.querySelector('[data-grid-open-settings="' + dialog.dataset.gridSettings + '"]');
            if (!trigger) continue;
            trigger.hidden = false;
            trigger.addEventListener('click', () => {
                if (grid.getAttribute('aria-busy') !== 'true') dialog.showModal();
            });
            dialog.querySelector('[data-grid-settings-close]').addEventListener('click', () => dialog.close());
            if (dialog.dataset.gridSettings === 'columns') initColumns(grid, dialog, trigger);
            else initViews(grid, dialog, trigger);
        }
    }

    document.querySelectorAll('[data-admin-grid]').forEach(init);
    document.addEventListener('hyva:admin-grid:updated', event => init(event.target));
})();
