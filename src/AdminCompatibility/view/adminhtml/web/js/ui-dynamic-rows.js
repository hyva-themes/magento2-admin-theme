/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const urlPattern = /^(http|https|ftp):\/\/(([A-Z0-9]([A-Z0-9_-]*[A-Z0-9]|))(\.[A-Z0-9]([A-Z0-9_-]*[A-Z0-9]|))*)(:(\d+))?(\/[A-Z0-9~](([A-Z0-9_~-]|\.)*[A-Z0-9~]|))*\/?(.*)?$/i;

    for (const widget of document.querySelectorAll('[data-ui-rows]')) {
        const form = widget.closest('form');
        const list = widget.querySelector('[data-ui-row-list]');
        const template = widget.querySelector('[data-ui-row-template]');
        const add = widget.querySelector('[data-ui-row-action="add"]');
        const error = widget.querySelector('[data-ui-rows-limit-error]');
        const name = widget.dataset.uiRows;
        const limit = Number(widget.dataset.uiRowsInputLimit);
        const initialRows = list.cloneNode(true);
        let nextIndex = list.children.length;

        function validateUrl(control) {
            const value = control.value.trim();
            control.setCustomValidity(value && !urlPattern.test(value) ? widget.dataset.uiRowsUrlError : '');
        }

        function updateRows() {
            const rows = [...list.children];
            const active = rows.filter(row => !row.hidden);
            active.forEach((row, index) => {
                const up = row.querySelector('[data-ui-row-action="up"]');
                const down = row.querySelector('[data-ui-row-action="down"]');
                if (up) up.disabled = index === 0;
                if (down) down.disabled = index === active.length - 1;
            });
            rows.forEach((row, index) => {
                for (const control of row.querySelectorAll('[data-ui-row-name]')) {
                    control.name = name + '[' + index + '][' + control.dataset.uiRowName + ']';
                }
            });
        }

        function canSubmit(additional = 0, submitter = undefined) {
            const valid = limit < 0 || [...new FormData(form, submitter)].length + additional <= limit;
            error.hidden = valid;
            if (!valid) error.focus();
            return valid;
        }

        widget.addEventListener('input', event => {
            if (event.target.matches('[data-ui-row-url]')) validateUrl(event.target);
        });

        widget.addEventListener('click', event => {
            const button = event.target.closest('[data-ui-row-action]');
            if (!button || button.disabled) return;
            const action = button.dataset.uiRowAction;
            if (action === 'add') {
                const row = template.content.firstElementChild.cloneNode(true);
                if (!canSubmit(row.querySelectorAll('input:not(:disabled)').length)) return;
                for (const control of row.querySelectorAll('[id], [for]')) {
                    const attribute = control.hasAttribute('id') ? 'id' : 'for';
                    control.setAttribute(attribute, control.getAttribute(attribute).replace('-__row__-', '-' + nextIndex + '-'));
                }
                row.querySelector('[data-ui-row-name="record_id"]').value = nextIndex++;
                list.append(row);
                row.querySelector('input[type="text"]').focus();
                row.querySelectorAll('[data-ui-row-url]').forEach(validateUrl);
            } else {
                const row = button.closest('[data-ui-row]');
                const active = [...list.children].filter(child => !child.hidden);
                const index = active.indexOf(row);
                const previous = active[index - 1];
                const next = active[index + 1];
                if (action === 'remove') {
                    row.remove();
                    list.querySelectorAll('[data-ui-row][hidden]').forEach(deleted => deleted.remove());
                    error.hidden = true;
                    const other = next || previous;
                    (other?.querySelector('[data-ui-row-action="remove"]') || add).focus();
                } else if (action === 'up' && previous) {
                    previous.before(row);
                } else if (action === 'down' && next) {
                    next.after(row);
                }
                updateRows();
                if (action === 'up' || action === 'down') {
                    (button.disabled ? row.querySelector('[data-ui-row-action="remove"]') : button).focus();
                }
                return;
            }
            updateRows();
        });

        form.addEventListener('submit', event => {
            if (!event.defaultPrevented && !canSubmit(0, event.submitter ?? undefined)) {
                event.preventDefault();
            }
        }, true);
        // After the browser has put the other fields back (a Reset button's microtasks run before that).
        form.addEventListener('reset', event => setTimeout(() => {
            if (event.defaultPrevented) return;
            list.replaceChildren(...initialRows.cloneNode(true).children);
            nextIndex = list.children.length;
            updateRows();
            widget.querySelectorAll('[data-ui-row-url]').forEach(validateUrl);
            error.hidden = true;
        }));
        add.hidden = false;
        updateRows();
        widget.querySelectorAll('[data-ui-row-url]').forEach(validateUrl);
    }
})();
