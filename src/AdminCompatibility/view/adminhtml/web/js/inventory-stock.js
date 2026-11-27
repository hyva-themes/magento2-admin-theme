/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const panel = document.querySelector('[data-stock-sources]');
    const template = panel?.querySelector('[data-stock-source-template]');
    if (!template) return;

    const list = panel.querySelector('[data-stock-source-list]');
    const open = panel.querySelector('[data-stock-source-open]');
    const empty = panel.querySelector('[data-stock-source-empty]');
    const status = panel.querySelector('[data-stock-source-status]');
    const error = panel.querySelector('[data-stock-source-error]');
    const rows = () => Array.from(list.children);
    const field = (row, name) => row.querySelector('[data-stock-source-field="' + name + '"]');
    const name = row => row.querySelector('[data-stock-source-name]').textContent;
    let dragged;
    let dropTarget;

    function sync() {
        const items = rows();
        for (const [index, row] of items.entries()) {
            row.draggable = items.length > 1;
            row.querySelector('[data-stock-source-actions]').hidden = false;
            row.querySelector('[data-stock-source-action="up"]').setAttribute('aria-disabled', String(index === 0));
            row.querySelector('[data-stock-source-action="down"]').setAttribute('aria-disabled', String(index === items.length - 1));
            for (const input of row.querySelectorAll('[data-stock-source-field]')) {
                input.name = 'sources[assigned_sources][' + index + '][' + input.dataset.stockSourceField + ']';
            }
        }
        empty.hidden = items.length > 0;
        error.hidden = true;
    }

    function updatePriorities() {
        for (const [index, item] of rows().entries()) {
            field(item, 'priority').value = String(index + 1);
            field(item, 'position').value = String(index + 1);
        }
    }

    function reorder(row, target, after) {
        if (after) target.after(row);
        else target.before(row);
        updatePriorities();
        sync();
        status.textContent = panel.dataset.positionLabel.replace('%1', name(row)).replace('%2', String(rows().indexOf(row) + 1));
    }

    function appendSource(code, title) {
        if (rows().some(row => field(row, 'source_code').value === code)) return;
        const row = template.content.firstElementChild.cloneNode(true);
        const priority = rows().reduce((max, item) => Math.max(max, Number(field(item, 'priority').value)), 0) + 1;
        row.querySelector('[data-stock-source-name]').textContent = title;
        row.querySelector('[data-stock-source-code]').textContent = code;
        field(row, 'source_code').value = code;
        field(row, 'priority').value = String(priority);
        field(row, 'position').value = String(priority);
        for (const button of row.querySelectorAll('[data-stock-source-action]')) {
            button.setAttribute('aria-label', button.dataset.stockSourceLabel.replace('%1', title));
        }
        list.append(row);
        if (priority > 65535) updatePriorities();
    }

    list.addEventListener('click', event => {
        const button = event.target.closest('[data-stock-source-action]');
        if (!button || button.getAttribute('aria-disabled') === 'true') return;
        const row = button.closest('[data-stock-source]');
        const action = button.dataset.stockSourceAction;
        if (action === 'remove') {
            const next = row.nextElementSibling || row.previousElementSibling;
            const title = name(row);
            row.remove();
            sync();
            (next?.querySelector('[data-stock-source-action="remove"]') || open)?.focus();
            status.textContent = panel.dataset.removedLabel.replace('%1', title);
        } else {
            const target = action === 'up' ? row.previousElementSibling : row.nextElementSibling;
            if (target) reorder(row, target, action === 'down');
            button.focus();
        }
    });

    function clearDrag() {
        dropTarget?.removeAttribute('data-drop-target');
        dropTarget = null;
        dragged = null;
    }

    list.addEventListener('dragstart', event => {
        dragged = event.target.closest('[data-stock-source]');
        if (!dragged) return;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', field(dragged, 'source_code').value);
    });
    list.addEventListener('dragover', event => {
        const target = event.target.closest('[data-stock-source]');
        if (!dragged || !target || target === dragged) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        dropTarget?.removeAttribute('data-drop-target');
        dropTarget = target;
        target.setAttribute('data-drop-target', '');
    });
    list.addEventListener('drop', event => {
        const target = event.target.closest('[data-stock-source]');
        if (!dragged || !target || target === dragged) return;
        event.preventDefault();
        reorder(dragged, target, rows().indexOf(dragged) < rows().indexOf(target));
        clearDrag();
    });
    list.addEventListener('dragend', clearDrag);
    sync();

    const form = panel.closest('form');
    const limit = Number(panel.dataset.inputLimit);
    if (limit > 0) {
        form.addEventListener('submit', event => {
            if ([...new FormData(form)].length <= limit) return;
            event.preventDefault();
            error.hidden = false;
            error.focus();
        }, true);
    }

    const dialog = panel.querySelector('[data-stock-source-picker]');
    if (!open || !dialog) return;

    const option = panel.querySelector('[data-stock-source-option]');
    window.hyvaAdminInsertListing(dialog, {
        open,
        renderItem(item) {
            const button = option.content.firstElementChild.cloneNode(true);
            button.querySelector('[data-stock-source-option-name]').textContent = item.name;
            button.querySelector('[data-stock-source-option-code]').textContent = item.source_code;
            button.querySelector('[data-stock-source-option-status]').textContent = Number(item.enabled) === 1
                ? dialog.dataset.enabled : dialog.dataset.disabled;
            return button;
        },
        includeItem(item) {
            return typeof item.source_code === 'string' && typeof item.name === 'string'
                && item.source_code !== dialog.dataset.default
                && !rows().some(row => field(row, 'source_code').value === item.source_code);
        },
        onConfirm(selected) {
            for (const item of selected) appendSource(item.source_code, item.name);
            sync();
            status.textContent = panel.dataset.addedLabel.replace('%1', String(selected.length));
        },
    });
})();
