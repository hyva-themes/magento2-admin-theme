/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const { json } = window.hyvaAdminUtils;
    const menuSelector = '[data-grid-actions-menu]';
    let openMenu;
    let positionFrame;
    let confirmationTrigger;
    const massSelections = new WeakMap();
    const imagePreviewTriggers = new WeakMap();

    function bindMassActions(grid, previous) {
        const toolbar = grid.querySelector('[data-grid-massaction]');
        if (!toolbar) return;
        const rows = [...grid.querySelectorAll('[data-grid-select-row]')];
        // The page checkbox sits in the table header on wide screens and in the bulk bar on narrow ones.
        const pages = [...grid.querySelectorAll('[data-grid-select-page]')];
        const count = toolbar.querySelector('[data-grid-selection-count]');
        const selectAll = toolbar.querySelector('[data-grid-select-all]');
        const clear = toolbar.querySelector('[data-grid-clear-selection]');
        const actions = [...toolbar.querySelectorAll('[data-grid-action-mass]')];
        const actionGroup = toolbar.querySelector('[data-grid-bulk-actions]');
        const inlineEdit = toolbar.querySelector('[data-grid-inline-batch]');
        const scope = toolbar.dataset.selectionScope;
        const previousScope = previous?.querySelector('[data-grid-massaction]')?.dataset.selectionScope;
        const state = (scope && scope === previousScope && massSelections.get(previous))
            || { ids: new Set(), excluded: false };
        const total = Number(toolbar.dataset.selectionTotal);
        let numberFormat;
        try {
            numberFormat = new Intl.NumberFormat(toolbar.dataset.selectionLocale || undefined);
        } catch {
            numberFormat = new Intl.NumberFormat();
        }
        massSelections.set(grid, state);

        function setRow(id, checked) {
            if (checked !== state.excluded) state.ids.add(id);
            else state.ids.delete(id);
        }

        function update() {
            for (const row of rows) row.checked = state.ids.has(row.value) !== state.excluded;
            const checked = rows.filter(row => row.checked).length;
            for (const page of pages) {
                page.checked = rows.length > 0 && checked === rows.length;
                page.indeterminate = checked > 0 && !page.checked;
            }
            state.count = state.excluded ? Math.max(0, total - state.ids.size) : state.ids.size;
            count.textContent = toolbar.dataset.selectionLabel.replace('%1', numberFormat.format(state.count));
            for (const button of actions) button.disabled = state.count === 0;
            if (inlineEdit) inlineEdit.disabled = checked === 0;
            // The bar becomes the selection toolbar: actions appear only while something is selected.
            toolbar.toggleAttribute('data-selection-active', state.count > 0);
            if (actionGroup) actionGroup.hidden = state.count === 0;
            if (clear) clear.hidden = !state.excluded && state.count === 0;
            if (selectAll) {
                const allIds = toolbar.dataset.allIds.split(',').filter(Boolean);
                const everything = state.excluded ? state.ids.size === 0
                    : allIds.length > 0 && allIds.every(id => state.ids.has(id));
                selectAll.hidden = state.count === 0 || everything;
            }
        }

        // Shift-click gives every row between the last clicked checkbox and this one this one's new state.
        // The click comes before the change, which then counts the selection; Space has no Shift so stays single.
        let anchor = null;
        for (const row of rows) {
            const label = row.closest('[data-grid-row-selection]');
            label.hidden = false;
            label.removeAttribute('data-grid-pending');
            label.addEventListener('mousedown', event => {
                if (event.shiftKey) event.preventDefault();
            });
            row.addEventListener('click', event => {
                const from = event.shiftKey && anchor ? rows.indexOf(anchor) : -1;
                const to = rows.indexOf(row);
                anchor = row;
                for (const other of from < 0 ? [] : rows.slice(Math.min(from, to), Math.max(from, to) + 1)) {
                    setRow(other.value, row.checked);
                }
            });
            row.addEventListener('change', () => {
                setRow(row.value, row.checked);
                update();
            });
        }
        for (const page of pages) {
            page.hidden = false;
            page.addEventListener('change', () => {
                for (const row of rows) setRow(row.value, page.checked);
                update();
            });
        }
        selectAll?.addEventListener('click', () => {
            if (toolbar.hasAttribute('data-grid-selection-excluded')) {
                state.ids.clear();
                state.excluded = true;
            } else {
                for (const id of toolbar.dataset.allIds.split(',')) state.ids.add(id);
            }
            update();
        });
        clear?.addEventListener('click', () => {
            state.ids.clear();
            state.excluded = false;
            update();
            pages.find(page => page.getClientRects().length)?.focus();
        });
        toolbar.hidden = false;
        toolbar.removeAttribute('data-grid-pending');
        // Rows a refresh restores as selected show their ticks at once instead of drawing them in (choice.css).
        grid.setAttribute('data-checks-settling', '');
        update();
        requestAnimationFrame(() => requestAnimationFrame(() => grid.removeAttribute('data-checks-settling')));
    }

    function selectionFields(grid) {
        const selected = massSelections.get(grid);
        if (selected?.excluded) {
            return selected.ids.size ? [...selected.ids].map(id => ['excluded[]', id]) : [['excluded', 'false']];
        }
        if (!selected?.count) return [];
        const toolbar = grid.querySelector('[data-grid-massaction]');
        const field = toolbar.dataset.gridMassaction;
        if (toolbar.hasAttribute('data-grid-selection-array')) {
            return [...selected.ids].map(id => [field + '[]', id]);
        }
        return [[field, [...selected.ids].join(',')], ['massaction_prepare_key', field]];
    }

    function writeActionFields(form, fields) {
        form.querySelectorAll('[data-grid-post-field]').forEach(input => input.remove());
        for (const [name, value] of fields) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            input.dataset.gridPostField = '';
            form.append(input);
        }
    }

    function addActionFields(form, grid, button) {
        const fields = Object.entries(json(button, 'gridActionData', {}));
        if (button.hasAttribute('data-grid-action-mass')) {
            if (!massSelections.get(grid)?.count) return false;
            fields.push(...selectionFields(grid));
        }
        writeActionFields(form, fields);
        return true;
    }

    function setActionOption(form, grid, button) {
        const field = form.querySelector('[data-grid-confirm-option]');
        if (!field) return;
        const previous = field.querySelector('select');
        const control = previous.cloneNode(false);
        control.classList.remove('ha-picker-source');
        for (const attribute of ['tabindex', 'aria-hidden', 'aria-invalid', 'name']) control.removeAttribute(attribute);
        const option = json(button, 'gridActionOption');
        field.hidden = !option;
        control.disabled = !option;
        if (option) {
            field.querySelector('[data-grid-confirm-option-label], span').textContent = option.label;
            control.name = option.name;
            control.replaceChildren(...option.values.map(({ label, value }) => new Option(label, value)));
            control.value = '';
        }
        previous.replaceWith(control);
        grid.dispatchEvent(new CustomEvent('hyva:admin-grid:control-replaced', {
            bubbles: true,
            detail: { previous, control },
        }));
    }

    function position(menu, anchor) {
        const rect = anchor.getBoundingClientRect();
        const width = menu.offsetWidth;
        const height = menu.offsetHeight;
        // Menus open towards the page by default (end-aligned); a menu under a heading opens from its trigger's start.
        // A row's "⋯" on the left half of its row (grid rows shown as cards) opens to the right, over its own row.
        // Only the part of the row in view counts: a wide table scrolls sideways under its sticky actions column.
        const row = menu.dataset.menuAlign ? null : anchor.closest('tr');
        const rowRect = row?.getBoundingClientRect();
        const view = row?.closest('table')?.parentElement?.getBoundingClientRect();
        const rowLeft = rowRect && view ? Math.max(rowRect.left, view.left) : rowRect?.left;
        const rowRight = rowRect && view ? Math.min(rowRect.right, view.right) : rowRect?.right;
        const fromLeft = rowRect
            ? rect.left + rect.width / 2 < (rowLeft + rowRight) / 2
            : menu.dataset.menuAlign === 'start' && document.dir !== 'rtl';
        const start = fromLeft ? rect.left : rect.right - width;
        const left = Math.max(8, Math.min(start, innerWidth - width - 8));
        const below = rect.bottom + 4;
        const top = below + height <= innerHeight - 8 ? below : Math.max(8, rect.top - height - 4);
        menu.style.left = left + 'px';
        menu.style.top = top + 'px';
    }

    function clearPosition(menu) {
        if (openMenu?.menu === menu) {
            openMenu.observer.disconnect();
            openMenu = null;
        }
        menu.removeAttribute('data-positioned');
    }

    document.addEventListener('toggle', event => {
        const menu = event.target;
        if (!menu.matches?.(menuSelector)) return;
        const anchor = menu.previousElementSibling;
        const trigger = anchor?.matches('[data-grid-actions-trigger]') ? anchor : null;
        if (trigger?.hasAttribute('aria-expanded')) trigger.setAttribute('aria-expanded', String(event.newState === 'open'));
        if (event.newState === 'closed') {
            clearPosition(menu);
            return;
        }
        if (!trigger) return;
        openMenu?.observer.disconnect();
        const observer = new IntersectionObserver(([entry]) => {
            if (openMenu?.observer !== observer || entry.isIntersecting) return;
            if (menu.isConnected && menu.matches(':popover-open')) menu.hidePopover();
            clearPosition(menu);
        });
        openMenu = { menu, anchor, observer };
        observer.observe(anchor);
        position(menu, anchor);
        menu.dataset.positioned = '';
        const items = menuItems(menu);
        (menu.dataset.focusLast !== undefined ? items.at(-1) : items[0])?.focus({ preventScroll: true });
        delete menu.dataset.focusLast;
    }, true);

    // Menus with role="menu" (the row "⋯" menu): arrow keys move and wrap, Home and End jump, a letter jumps to the
    // next item starting with it, Tab closes the menu; Escape closes it (popover) and focus returns to the trigger.
    function menuItems(menu) {
        return [...menu.querySelectorAll('a,button')].filter(item => !item.hidden && item.getClientRects().length);
    }

    document.addEventListener('keydown', event => {
        if (event.altKey || event.ctrlKey || event.metaKey) return;
        const trigger = event.target.closest?.('[data-grid-actions-trigger][aria-haspopup="menu"]');
        const triggered = trigger?.nextElementSibling;
        if (trigger && triggered?.matches(menuSelector) && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            if (event.key === 'ArrowUp') triggered.dataset.focusLast = '';
            if (!triggered.matches(':popover-open')) triggered.showPopover();
            return;
        }
        const menu = event.target.closest?.(menuSelector + '[role="menu"]');
        if (!menu) return;
        const items = menuItems(menu);
        const index = items.indexOf(event.target.closest('a,button'));
        let next = null;
        if (event.key === 'ArrowDown') next = items[(index + 1) % items.length];
        else if (event.key === 'ArrowUp') next = items[(index - 1 + items.length) % items.length];
        else if (event.key === 'Home') next = items[0];
        else if (event.key === 'End') next = items.at(-1);
        else if (event.key === 'Tab') {
            event.preventDefault();
            menu.hidePopover();
            menu.previousElementSibling?.focus({ preventScroll: true });
            return;
        } else if (event.key.length === 1 && event.key.trim()) {
            const letter = event.key.toLocaleLowerCase();
            const order = [...items.slice(index + 1), ...items.slice(0, index + 1)];
            next = order.find(item => item.textContent.trim().toLocaleLowerCase().startsWith(letter)) ?? null;
        } else return;
        event.preventDefault();
        next?.focus({ preventScroll: true });
    });

    // The row "⋯" buttons stay visible while the grid is used from the keyboard (ControlClasses::ROW_MORE).
    document.addEventListener('keydown', event => {
        if (event.key === 'Tab') event.target.closest?.('[data-admin-grid]')?.setAttribute('data-grid-keys', '');
    }, true);
    document.addEventListener('pointerdown', event => {
        event.target.closest?.('[data-admin-grid][data-grid-keys]')?.removeAttribute('data-grid-keys');
    }, true);

    function queuePosition(event) {
        if (!openMenu || positionFrame || event.target instanceof Node && openMenu.menu.contains(event.target)) return;
        positionFrame = requestAnimationFrame(() => {
            positionFrame = null;
            if (openMenu?.menu.matches(':popover-open') && openMenu.anchor.isConnected) {
                position(openMenu.menu, openMenu.anchor);
            }
        });
    }

    window.addEventListener('resize', queuePosition);
    document.addEventListener('scroll', queuePosition, true);
    document.addEventListener('hyva:admin-grid:updated', event => {
        if (openMenu && !openMenu.menu.isConnected) clearPosition(openMenu.menu);
        bindMassActions(event.target, event.detail?.previous);
    });
    document.querySelectorAll('[data-admin-grid]').forEach(grid => bindMassActions(grid));

    function previewUrl(value) {
        if (!value?.trim()) return null;
        try {
            const url = new URL(value, location.href);
            if (/^https?:$/.test(url.protocol) && !url.username && !url.password) return url;
        } catch {
            return null;
        }
        return null;
    }

    function openImagePreview(trigger) {
        const grid = trigger.closest('[data-admin-grid]');
        const dialog = grid?.querySelector('[data-grid-image-preview]');
        if (!dialog || dialog.open || grid.hasAttribute('aria-busy')) return;
        const url = previewUrl(trigger.dataset.gridImageOpen);
        if (!url) return;

        const image = dialog.querySelector('[data-grid-image-full]');
        const details = dialog.querySelector('[data-grid-image-details]');
        const link = previewUrl(trigger.dataset.gridImageLink);
        const showDetails = link?.origin === location.origin;
        dialog.querySelector('[data-grid-image-heading]').textContent = trigger.dataset.gridImageTitle;
        image.alt = trigger.querySelector('img').alt;
        image.src = url.href;
        if (showDetails) details.href = link.href;
        else details.removeAttribute('href');
        details.parentElement.hidden = !showDetails;
        imagePreviewTriggers.set(dialog, trigger);
        dialog.showModal();
    }

    document.addEventListener('click', event => {
        const preview = event.target.closest('[data-grid-image-open]');
        if (preview) {
            openImagePreview(preview);
            return;
        }
        const closePreview = event.target.closest('[data-grid-image-close]');
        if (closePreview) {
            closePreview.closest('dialog')?.close();
            return;
        }
        const button = event.target.closest('[data-grid-action-post], [data-grid-action-get], [data-grid-confirm-cancel]');
        if (!button) return;

        if (button.hasAttribute('data-grid-confirm-cancel')) {
            button.closest('dialog')?.close();
            return;
        }

        const grid = button.closest('[data-grid-action-scope], [data-admin-grid]');
        const dialog = grid?.querySelector('[data-grid-action-confirm]');
        const form = dialog?.querySelector('[data-grid-confirm-form]');
        if (!form || dialog.open || grid.hasAttribute('aria-busy')) return;
        const navigate = button.hasAttribute('data-grid-action-get');
        const url = new URL(button.dataset.gridActionGet ?? button.dataset.gridActionPost, location.href);
        if (url.origin !== location.origin) return;
        if (!addActionFields(form, grid, button)) return;
        setActionOption(form, grid, button);
        const menu = button.closest(menuSelector);
        const massMenu = button.closest('[data-grid-mass-options]');
        form.action = url.href;
        if (button.hasAttribute('data-grid-action-direct')) {
            // A row menu item that runs at once (a PDF download) closes its menu and gives the focus back to the "⋯".
            if (menu?.matches(':popover-open')) {
                menu.hidePopover();
                menu.previousElementSibling?.focus({ preventScroll: true });
            }
            massMenu?.removeAttribute('open');
            massMenu?.querySelector('summary')?.focus({ preventScroll: true });
            HTMLFormElement.prototype.submit.call(form);
            return;
        }
        confirmationTrigger = menu?.previousElementSibling ?? massMenu?.querySelector('summary') ?? button;
        dialog.querySelector('[data-grid-confirm-title]').textContent = button.dataset.gridActionTitle;
        const selectionCount = massMenu?.closest('[data-grid-massaction]')?.querySelector('[data-grid-selection-count]');
        dialog.querySelector('[data-grid-confirm-message]').textContent = selectionCount
            ? `${button.dataset.gridActionMessage} ${selectionCount.textContent}.` : button.dataset.gridActionMessage;
        const submit = dialog.querySelector('[data-grid-confirm-submit]');
        // "Cancel order…" opens this dialog; its own button just says what it does.
        submit.textContent = button.textContent.trim().replace(/…$/, '');
        submit.disabled = false;
        // Two buttons reading "Cancel" and "Cancel order" leave it unclear which one keeps the record.
        const dismiss = dialog.querySelector('[data-grid-confirm-dismiss]');
        if (dismiss?.dataset.defaultLabel) {
            const fallback = dismiss.dataset.defaultLabel;
            dismiss.textContent = submit.textContent.toLocaleLowerCase().startsWith(fallback.toLocaleLowerCase())
                ? dismiss.dataset.alternateLabel || fallback : fallback;
        }
        const download = button.hasAttribute('data-grid-action-download');
        submit.toggleAttribute('data-download', download);
        const neutral = download || button.hasAttribute('data-grid-action-neutral');
        submit.toggleAttribute('data-neutral', neutral);
        // Only irreversible actions get the destructive button; exports and status changes are a plain primary.
        submit.className = neutral ? submit.dataset.neutralClass : submit.dataset.destructiveClass;
        form.toggleAttribute('data-grid-confirm-navigate', navigate);
        form.dataset.ready = '';
        if (menu?.matches(':popover-open')) menu.hidePopover();
        if (massMenu) massMenu.open = false;
        dialog.showModal();
    });

    document.addEventListener('submit', event => {
        const form = event.target;
        if (form.matches('[data-grid-export]')) {
            const grid = form.closest('[data-admin-grid]');
            if (grid?.hasAttribute('aria-busy')) {
                event.preventDefault();
                return;
            }
            // Export selected (in the bulk bar) sends the selection; the page's Export sends everything filtered.
            const selection = event.submitter?.closest('[data-grid-massaction]') ? selectionFields(grid) : [];
            writeActionFields(form, selection.length ? selection : [['selected', 'false']]);
            const menu = event.submitter?.closest(menuSelector);
            if (menu?.matches(':popover-open')) {
                menu.hidePopover();
                menu.previousElementSibling?.focus({ preventScroll: true });
            }
            return;
        }
        if (!form.matches('[data-grid-confirm-form]')) return;
        const dialog = form.closest('dialog');
        if (!dialog?.open || !form.hasAttribute('data-ready')) {
            event.preventDefault();
            return;
        }
        form.removeAttribute('data-ready');
        const submit = form.querySelector('[data-grid-confirm-submit]');
        submit.disabled = true;
        if (form.hasAttribute('data-grid-confirm-navigate')) {
            event.preventDefault();
            location.assign(form.action);
        } else if (submit.hasAttribute('data-download')) {
            dialog.close();
        }
    });

    document.addEventListener('close', event => {
        if (event.target.matches?.('[data-grid-image-preview]')) {
            const dialog = event.target;
            if (dialog.open) return;
            dialog.querySelector('[data-grid-image-full]').removeAttribute('src');
            dialog.querySelector('[data-grid-image-details]').removeAttribute('href');
            imagePreviewTriggers.get(dialog)?.focus({ preventScroll: true });
            imagePreviewTriggers.delete(dialog);
            return;
        }
        if (!event.target.matches?.('[data-grid-action-confirm]')) return;
        event.target.querySelector('form')?.removeAttribute('data-ready');
        confirmationTrigger?.focus({ preventScroll: true });
        confirmationTrigger = null;
    }, true);

    document.addEventListener('hyva:admin-grid:before-refresh', event => {
        event.target.querySelector('[data-grid-image-preview][open]')?.close();
        if (event.target.querySelector('[data-grid-action-confirm][open]')) event.preventDefault();
    });
})();
