/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The grid's Filters dialog (grid/filters.phtml). Its fields belong to the grid's own GET form, so Apply (or Enter in a
 * field) sends the same request as before. Edits are a draft until then: Cancel, the close button and Esc put every
 * field back to the applied filters, and a click on the backdrop only closes the dialog when nothing has changed.
 */
(() => {
    'use strict';

    const controlsOf = scope => [...scope.querySelectorAll('input, select')]
        .filter(control => !['button', 'submit', 'reset'].includes(control.type) && !control.closest('[data-lookup-search]'));

    // The option values a select starts with: a single select without a selected option starts on its first one.
    function defaultValues(select) {
        const options = [...select.options];
        if (select.multiple) return options.filter(option => option.defaultSelected).map(option => option.value);
        const option = options.find(candidate => candidate.defaultSelected) ?? options.find(candidate => !candidate.disabled);
        return option ? [option.value] : [];
    }

    const currentValues = select => [...select.selectedOptions].map(option => option.value);

    function changed(control) {
        if (control instanceof HTMLSelectElement) {
            return defaultValues(control).join('\u0000') !== currentValues(control).join('\u0000');
        }
        return control.value !== control.defaultValue;
    }

    // A field counts as active when anything it sends with the request has a value.
    function hasValue(field) {
        return [...field.querySelectorAll('[name]')].some(control => control instanceof HTMLSelectElement
            ? currentValues(control).some(value => value !== '')
            : control.type !== 'button' && control.value.trim() !== '');
    }

    function setControl(control, reset) {
        if (control instanceof HTMLSelectElement) {
            const values = reset ? defaultValues(control) : [];
            if (!control.multiple && !reset) {
                control.value = '';
            } else {
                for (const option of control.options) option.selected = values.includes(option.value);
            }
            // The picker and the media lookup follow their select's change event.
            control.dispatchEvent(new Event('change', { bubbles: true }));
        } else {
            control.value = reset ? control.defaultValue : '';
        }
    }

    function init(grid) {
        const dialog = grid.querySelector('[data-grid-filters]');
        const trigger = grid.querySelector('[data-grid-open-filters]');
        if (!dialog || !trigger || dialog.hasAttribute('data-grid-filters-bound')) return;
        dialog.setAttribute('data-grid-filters-bound', '');

        const form = dialog.closest('form');
        const fields = [...dialog.querySelectorAll('[data-grid-filter-field]')];
        const groups = [...dialog.querySelectorAll('[data-grid-filter-group]')];
        const body = dialog.querySelector('[data-grid-filters-body]');
        const search = dialog.querySelector('[data-grid-filter-search-input]');
        const empty = dialog.querySelector('[data-grid-filter-empty]');
        const apply = dialog.querySelector('[data-grid-apply]');
        let applying = false;
        let pressedBackdrop = false;

        function update() {
            let active = 0;
            for (const field of fields) {
                const filled = hasValue(field);
                active += Number(filled);
                field.querySelector('[data-grid-filter-clear]').classList.toggle('invisible', !filled);
            }
            const label = active === 0 ? apply.dataset.none : (active === 1 ? apply.dataset.one : apply.dataset.many);
            apply.textContent = label.replace('%1', String(active));
        }

        function narrow() {
            const term = search?.value.trim().toLocaleLowerCase() ?? '';
            for (const field of fields) {
                field.hidden = term !== '' && !field.dataset.gridFilterField.toLocaleLowerCase().includes(term);
            }
            for (const group of groups) {
                group.hidden = !group.querySelector('[data-grid-filter-field]:not([hidden])');
            }
            empty.hidden = fields.some(field => !field.hidden);
        }

        const dirty = () => fields.some(field => controlsOf(field).some(changed));

        trigger.addEventListener('click', () => {
            if (grid.getAttribute('aria-busy') === 'true' || dialog.open) return;
            update();
            dialog.showModal();
            // The search, or else the first field; a select hidden behind its picker is skipped for the picker's button.
            const first = search ?? [...body.querySelectorAll('input, select, button:not([data-grid-filter-clear])')]
                .find(control => control.type !== 'hidden' && control.tabIndex !== -1 && !control.disabled
                    && control.checkVisibility());
            (first ?? dialog.querySelector('[data-grid-filters-close]')).focus();
        });

        dialog.addEventListener('input', event => {
            if (event.target === search) narrow();
            else update();
        });
        dialog.addEventListener('change', update);
        search?.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });

        dialog.addEventListener('click', event => {
            const clear = event.target.closest('[data-grid-filter-clear]');
            if (clear) {
                const field = clear.closest('[data-grid-filter-field]');
                controlsOf(field).forEach(control => setControl(control, false));
                update();
                (controlsOf(field).find(control => control.checkVisibility() && control.tabIndex !== -1)
                    ?? field.querySelector('button:not([data-grid-filter-clear])') ?? search ?? dialog).focus();
                return;
            }
            if (event.target.closest('[data-grid-filters-clear]')) {
                fields.forEach(field => controlsOf(field).forEach(control => setControl(control, false)));
                update();
                return;
            }
            if (event.target.closest('[data-grid-filters-close], [data-grid-filters-cancel]')) {
                dialog.close();
                return;
            }
            // The backdrop is the dialog itself: close on a press and release there, unless edits would be lost.
            if (event.target === dialog && pressedBackdrop && !dirty()) dialog.close();
        });
        dialog.addEventListener('pointerdown', event => {
            pressedBackdrop = event.target === dialog;
        });

        form?.addEventListener('submit', () => {
            if (!dialog.open) return;
            applying = true;
            dialog.close();
        });

        dialog.addEventListener('close', () => {
            if (applying) {
                applying = false;
            } else {
                fields.forEach(field => controlsOf(field).forEach(control => setControl(control, true)));
                update();
            }
            if (search) search.value = '';
            narrow();
            // Focus can linger in the dialog while it fades out; return it to the Filters button. After Apply the grid
            // is replaced and puts focus on the new Filters button, which has the same id.
            if (trigger.isConnected) trigger.focus({ preventScroll: true });
        });
    }

    document.querySelectorAll('[data-admin-grid]').forEach(init);
    document.addEventListener('hyva:admin-grid:updated', event => init(event.target));
})();
