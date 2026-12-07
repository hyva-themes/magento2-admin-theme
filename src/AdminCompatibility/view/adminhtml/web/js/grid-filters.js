/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Grid filters, in the style chosen under Appearance → Layout → Filters (setting gridFilterMode).
 *
 * All at once: the Filters dialog (grid/filters.phtml). Its fields belong to the grid's own GET form, so Apply (or
 * Enter in a field) sends the same request as before. Edits are a draft until then: Cancel, the close button and Esc
 * put every field back to the applied filters, and a click on the backdrop only closes the dialog when nothing has
 * changed.
 *
 * One at a time, the default (grid/filter/menu.phtml): Add filter lists the fields; choosing one adds its chip and
 * opens the editor under it. The editor borrows that field from the Filters dialog while it is open (a select shows
 * its options as a list), so Apply sends the same form. Cancel, Esc and a click outside (when nothing changed) put the
 * field back as it was, and a chip added for a filter that never got a value goes away again.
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

    const filterMode = () => window.hyvaAdminAppearance?.get?.('gridFilterMode')
        ?? (document.documentElement.dataset.gridFilterMode === 'all' ? 'all' : 'one');
    const visible = element => !element.hidden && element.checkVisibility();
    const focusable = scope => [...scope.querySelectorAll('input, select, textarea, button')]
        .find(control => control.type !== 'hidden' && control.tabIndex !== -1 && !control.disabled && control.checkVisibility());

    // Below the anchor, or above it when there's no room; kept inside the viewport.
    function place(panel, anchor) {
        const rect = anchor.getBoundingClientRect();
        const width = panel.offsetWidth;
        const height = panel.offsetHeight;
        const rtl = getComputedStyle(anchor).direction === 'rtl';
        const left = Math.max(8, Math.min(rtl ? rect.right - width : rect.left, innerWidth - width - 8));
        const below = rect.bottom + 6;
        const top = below + height <= innerHeight - 8 || rect.top - height - 6 < 8 ? below : rect.top - height - 6;
        panel.style.left = left + 'px';
        panel.style.top = Math.max(8, Math.min(top, innerHeight - height - 8)) + 'px';
    }

    function initAddFilter(grid) {
        const editor = grid.querySelector('[data-grid-filter-editor]');
        const dialog = grid.querySelector('[data-grid-filters]');
        const add = grid.querySelector('[data-grid-add-filter]');
        const menu = grid.querySelector('[data-grid-add-filter-menu]');
        const chips = grid.querySelector('[data-grid-chips]');
        if (!editor || !dialog || !add || !menu || !chips || editor.hasAttribute('data-grid-editor-bound')) return;
        editor.setAttribute('data-grid-editor-bound', '');

        const form = editor.closest('form');
        const template = selector => grid.querySelector('template' + selector).content.firstElementChild;
        const body = editor.querySelector('[data-grid-filter-editor-body]');
        const title = editor.querySelector('[data-grid-filter-editor-title]');
        const meta = editor.querySelector('[data-grid-filter-editor-meta]');
        const clear = editor.querySelector('[data-grid-filter-editor-clear]');
        const apply = editor.querySelector('[data-grid-filter-editor-apply]');
        const search = menu.querySelector('[data-grid-add-filter-search]');
        const items = [...menu.querySelectorAll('[data-grid-add-filter-item]')];
        const noFilters = menu.querySelector('[data-grid-add-filter-empty]');
        const fieldFor = key => dialog.querySelector(`[data-grid-filter-key="${CSS.escape(key)}"]`);
        const chipFor = key => chips.querySelector(`[data-grid-filter-chip="${CSS.escape(key)}"]`);
        let current = null;
        let applying = false;
        let pressedBackdrop = false;

        // The Add filter menu: a search for long lists, arrow keys between fields, Enter in the search picks the first.
        function narrowMenu() {
            const term = search?.value.trim().toLocaleLowerCase() ?? '';
            for (const item of items) item.hidden = term !== '' && !item.textContent.toLocaleLowerCase().includes(term);
            const none = items.every(item => item.hidden);
            noFilters.hidden = !none;
            noFilters.textContent = none ? noFilters.dataset.message.replace('%1', search?.value.trim() ?? '') : '';
        }

        menu.addEventListener('toggle', event => {
            if (event.newState !== 'open') {
                menu.removeAttribute('data-positioned');
                return;
            }
            if (search) search.value = '';
            narrowMenu();
            for (const item of items) item.setAttribute('aria-checked', String(Boolean(chipFor(item.dataset.gridAddFilterItem))));
            place(menu, add);
            menu.setAttribute('data-positioned', '');
            (search ?? items[0])?.focus({ preventScroll: true });
        });
        search?.addEventListener('input', narrowMenu);
        menu.addEventListener('keydown', event => {
            const shown = items.filter(item => !item.hidden);
            const index = shown.indexOf(event.target);
            if (event.target === search && event.key === 'Enter') {
                event.preventDefault();
                shown[0]?.click();
            } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && shown.length) {
                event.preventDefault();
                const step = event.key === 'ArrowDown' ? 1 : -1;
                const next = index < 0 ? (step > 0 ? 0 : shown.length - 1) : index + step;
                if (next < 0 && search) search.focus();
                else shown[(next + shown.length) % shown.length].focus();
            } else if (['Home', 'End'].includes(event.key) && index >= 0) {
                event.preventDefault();
                shown[event.key === 'Home' ? 0 : shown.length - 1].focus();
            }
        });
        menu.addEventListener('click', event => {
            const item = event.target.closest('[data-grid-add-filter-item]');
            if (!item) return;
            menu.hidePopover();
            edit(item.dataset.gridAddFilterItem);
        });

        // A select's options as a list of checkboxes (any of) or radios (one), kept in step with the select.
        function optionList(select) {
            const list = document.createElement('div');
            list.className = 'grid content-start gap-0.5';
            list.setAttribute('role', select.multiple ? 'group' : 'radiogroup');
            list.setAttribute('aria-labelledby', title.id);
            const rows = [];
            for (const node of select.children) {
                let heading = null;
                if (node instanceof HTMLOptGroupElement) {
                    heading = template('[data-grid-filter-option-group]').cloneNode(true);
                    heading.textContent = node.label;
                    list.append(heading);
                }
                const options = node instanceof HTMLOptGroupElement ? [...node.children] : [node];
                for (const option of options) {
                    if (!(option instanceof HTMLOptionElement) || option.value === '') continue;
                    const row = template('[data-grid-filter-option]').cloneNode(true);
                    const input = row.querySelector('input');
                    input.type = select.multiple ? 'checkbox' : 'radio';
                    if (!select.multiple) {
                        // Grouped by name, but owned by no form, so only the select is sent.
                        input.name = editor.id + '-option';
                        input.setAttribute('form', editor.id + '-none');
                    }
                    input.value = option.value;
                    input.checked = option.selected;
                    input.disabled = option.disabled;
                    input.dataset.gridFilterChoice = '';
                    row.querySelector('span').textContent = option.label;
                    input.addEventListener('change', () => {
                        if (select.multiple) option.selected = input.checked;
                        else select.value = option.value;
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                        clear.hidden = !hasValue(current.control);
                    });
                    rows.push({ row, input, option, heading });
                    list.append(row);
                }
            }
            if (rows.length <= 8) return { element: list, rows };

            const wrapper = document.createElement('div');
            wrapper.className = 'grid min-h-0 gap-2';
            const find = template('[data-grid-filter-option-search]').cloneNode(true);
            const findInput = find.querySelector('input');
            const empty = template('[data-grid-filter-option-empty]').cloneNode(true);
            empty.hidden = true;
            findInput.addEventListener('keydown', event => {
                if (event.key === 'Enter') event.preventDefault();
            });
            findInput.addEventListener('input', () => {
                const term = findInput.value.trim().toLocaleLowerCase();
                for (const { row, option } of rows) row.hidden = term !== '' && !option.label.toLocaleLowerCase().includes(term);
                for (const group of new Set(rows.map(({ heading: label }) => label).filter(Boolean))) {
                    group.hidden = rows.every(({ row, heading: label }) => label !== group || row.hidden);
                }
                empty.hidden = rows.some(({ row }) => !row.hidden);
                empty.textContent = empty.hidden ? '' : editor.dataset.noMatch.replace('%1', findInput.value.trim());
            });
            wrapper.append(find, list, empty);
            return { element: wrapper, rows, search: findInput };
        }

        function edit(key) {
            const field = fieldFor(key);
            if (!field || grid.getAttribute('aria-busy') === 'true') return;
            if (filterMode() === 'all') {
                grid.querySelector('[data-grid-open-filters]')?.click();
                if (dialog.open) {
                    field.scrollIntoView({ block: 'nearest' });
                    focusable(field)?.focus();
                }
                return;
            }
            const label = field.dataset.gridFilterField;
            let chip = chipFor(key);
            const added = !chip;
            if (added) {
                chip = template('[data-grid-chip-template]').cloneNode(true);
                chip.dataset.gridFilterChip = key;
                const button = chip.querySelector('[data-grid-edit-filter]');
                button.dataset.gridEditFilter = key;
                button.id = grid.dataset.gridId + '-chip-' + key;
                const any = chip.querySelector('[data-any]').textContent.trim();
                button.setAttribute('aria-label', button.dataset.label.replace('%1', label).replace('%2', any));
                chip.querySelector('.ha-grid-chip-key').textContent = label;
                const discard = chip.querySelector('[data-grid-discard-filter]');
                discard.setAttribute('aria-label', discard.dataset.label.replace('%1', label));
                chips.append(chip);
            }
            const button = chip.querySelector('[data-grid-edit-filter]');
            const control = field.querySelector('[data-grid-filter-control]');
            const home = document.createComment('');
            control.before(home);
            const type = field.dataset.gridFilterType;
            const select = type.startsWith('select') ? control.querySelector('select') : null;
            const picker = select ? (select.closest('.ha-picker') ?? select) : null;
            const options = select ? optionList(select) : null;
            if (picker) picker.hidden = true;
            body.replaceChildren(control, ...(options ? [options.element] : []));
            title.textContent = label;
            meta.textContent = type === 'select-multiple' ? editor.dataset.metaMultiple
                : type === 'select' ? editor.dataset.metaSelect
                : type.endsWith('Range') ? editor.dataset.metaRange
                : type === 'text' ? editor.dataset.metaText : '';
            clear.hidden = !hasValue(control);
            current = { key, control, home, chip, button, added, picker, options };
            button.setAttribute('aria-expanded', 'true');
            editor.showModal();
            place(editor, button);
            const first = options?.search ?? options?.rows.find(({ input }) => input.checked && !input.disabled)?.input
                ?? options?.rows.find(({ input }) => !input.disabled)?.input ?? focusable(control);
            (first ?? apply).focus();
        }

        function reposition() {
            if (current && editor.open) place(editor, current.button);
        }

        grid.addEventListener('click', event => {
            const chipButton = event.target.closest('[data-grid-edit-filter]');
            if (chipButton && chips.contains(chipButton)) {
                edit(chipButton.dataset.gridEditFilter);
                return;
            }
            const discard = event.target.closest('[data-grid-discard-filter]');
            if (discard) {
                discard.closest('[data-grid-filter-chip]').remove();
                add.focus();
            }
        });

        editor.addEventListener('click', event => {
            if (event.target.closest('[data-grid-filter-editor-cancel]')) {
                editor.close();
            } else if (event.target.closest('[data-grid-filter-editor-clear]')) {
                controlsOf(current.control).forEach(control => setControl(control, false));
                current.options?.rows.forEach(({ input }) => { input.checked = false; });
                clear.hidden = true;
                (current.options?.search ?? current.options?.rows[0]?.input ?? focusable(current.control) ?? apply).focus();
            } else if (event.target === editor && pressedBackdrop) {
                // A click outside closes the editor, unless it would lose what was entered.
                const rect = editor.getBoundingClientRect();
                const outside = event.clientX < rect.left || event.clientX > rect.right
                    || event.clientY < rect.top || event.clientY > rect.bottom;
                if (outside && !controlsOf(current.control).some(changed)) editor.close();
            }
        });
        editor.addEventListener('pointerdown', event => {
            pressedBackdrop = event.target === editor;
        });
        editor.addEventListener('input', () => {
            if (current) clear.hidden = !hasValue(current.control);
        });
        editor.addEventListener('keydown', event => {
            if (current?.options && event.target === current.options.search && event.key === 'ArrowDown') {
                event.preventDefault();
                current.options.rows.find(({ row, input }) => visible(row) && !input.disabled)?.input.focus();
                return;
            }
            const option = event.target.closest('[data-grid-filter-choice]');
            if (!option || !current?.options) return;
            if (event.key === 'Enter') {
                event.preventDefault();
                form.requestSubmit(apply);
            } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && option.type === 'checkbox') {
                event.preventDefault();
                const shown = current.options.rows.filter(({ row, input }) => visible(row) && !input.disabled)
                    .map(({ input }) => input);
                const index = shown.indexOf(option) + (event.key === 'ArrowDown' ? 1 : -1);
                (shown[index] ?? (index < 0 ? current.options.search : null))?.focus();
            }
        });

        form.addEventListener('submit', event => {
            if (!editor.open || !current) return;
            // A filter added but left empty changes nothing: close it as if cancelled.
            if (current.added && !hasValue(current.control)) {
                event.preventDefault();
                editor.close();
                return;
            }
            applying = true;
            editor.close();
        });

        editor.addEventListener('close', () => {
            if (!current) return;
            const { control, home, chip, button, added, picker } = current;
            if (!applying) controlsOf(control).forEach(item => setControl(item, true));
            if (picker) picker.hidden = false;
            home.replaceWith(control);
            body.replaceChildren();
            button.setAttribute('aria-expanded', 'false');
            if (added && !applying) {
                chip.remove();
                add.focus({ preventScroll: true });
            } else if (button.isConnected) {
                // After Apply the grid is replaced and focus moves to the new chip, which has the same id.
                button.focus({ preventScroll: true });
            }
            applying = false;
            current = null;
        });

        window.addEventListener('resize', reposition);
        document.addEventListener('scroll', reposition, { capture: true, passive: true });
        document.addEventListener('hyva:admin-grid:updated', function unbind(update) {
            if (update.detail?.previous !== grid) return;
            window.removeEventListener('resize', reposition);
            document.removeEventListener('scroll', reposition, { capture: true });
            document.removeEventListener('hyva:admin-grid:updated', unbind);
        });
    }

    function initGrid(grid) {
        init(grid);
        initAddFilter(grid);
    }

    document.querySelectorAll('[data-admin-grid]').forEach(initGrid);
    document.addEventListener('hyva:admin-grid:updated', event => initGrid(event.target));
})();
