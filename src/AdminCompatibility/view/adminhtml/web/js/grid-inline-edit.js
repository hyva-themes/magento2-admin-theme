/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    if (typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) return;

    const dialogSelector = '[data-grid-inline-dialog]';
    const sessions = new WeakMap();
    const urlKey = /^[a-z0-9][a-z0-9_\/-]+(\.[a-z0-9_-]+)?$/;
    const extendedLetters = '\\u00A0-\\uD7FF\\uF900-\\uFDCF\\uFDF0-\\uFFEF';
    const emailAtom = `[a-z0-9,!#$%&'*+/=?^_\`{|}~${extendedLetters}-]+`;
    const domainLabel = `[a-z0-9${extendedLetters}-]+`;
    const email = new RegExp(`^${emailAtom}(?:\\.${emailAtom})*@${domainLabel}(?:\\.${domainLabel})*\\.[a-z${extendedLetters}]{2,}$`, 'i');

    function enhance(grid) {
        for (const button of grid.querySelectorAll('[data-grid-inline-open]')) {
            button.hidden = false;
            button.removeAttribute('data-grid-pending');
        }
    }

    function validate(control, dialog) {
        const value = control.value;
        let message = '';
        if (control.required && !value.trim()) message = dialog.dataset.required;
        else if (control.hasAttribute('data-grid-inline-trim') && value.trim() !== value) {
            message = dialog.dataset.invalidWhitespace;
        } else if (control.hasAttribute('data-grid-inline-identifier') && value && !urlKey.test(value)) {
            message = dialog.dataset.invalidIdentifier;
        } else if (control.hasAttribute('data-grid-inline-email') && value && !email.test(value)) {
            message = dialog.dataset.invalidEmail;
        } else if (control.maxLength >= 0 && value.length > control.maxLength) {
            message = control.dataset.gridInlineTooLong;
        }
        control.setCustomValidity(message);
    }

    function setValue(control, value) {
        if (control.tagName === 'SELECT') {
            control.querySelector('[data-grid-inline-unavailable]')?.remove();
            if (![...control.options].some(option => option.value === value)) {
                const previous = new Option(value, value);
                previous.disabled = true;
                previous.dataset.gridInlineUnavailable = '';
                control.append(previous);
            }
        }
        control.value = value;
        control.removeAttribute('aria-invalid');
        control.dispatchEvent(new Event('change'));
    }

    function isDirty(row) {
        return !row.saved && row.controls.some(control => control.value !== row.initial.get(control.name));
    }

    function sharedValues(state) {
        return state.shared?.controls.filter(control => control.value !== '') ?? [];
    }

    function canClose(dialog, state) {
        return !state.busy && ((!state.rows.some(isDirty) && !sharedValues(state).length)
            || window.confirm(dialog.dataset.discard));
    }

    function setBusy(state, busy) {
        state.busy = busy;
        state.form.setAttribute('aria-busy', String(busy));
        state.form.querySelector('[data-grid-inline-fields]').disabled = busy;
        state.save.disabled = busy || state.unconfirmed || sharedValues(state).length > 0;
        for (const button of state.form.querySelectorAll('[data-grid-inline-cancel]')) {
            button.disabled = busy;
        }
    }

    function showError(state, message) {
        state.error.textContent = message;
        state.error.hidden = false;
        state.error.focus();
    }

    function togglePickers(grid, rows, remove = false) {
        grid.dispatchEvent(new CustomEvent('hyva:admin-grid:inline-edit-rows', {
            bubbles: true,
            detail: { rows: rows.map(row => row.element), remove },
        }));
    }

    function openEditor(grid, dialog, trigger, buttons, batch) {
        const form = dialog.querySelector('[data-grid-inline-form]');
        const fields = form.querySelector('[data-grid-inline-rows]');
        const template = form.querySelector('[data-grid-inline-row-template]');
        const sharedPanel = form.querySelector('[data-grid-inline-shared]');
        const sharedFields = form.querySelector('[data-grid-inline-shared-fields]');
        const apply = form.querySelector('[data-grid-inline-apply]');

        function makeRow(index, label, values, shared = false) {
            const element = template.content.firstElementChild.cloneNode(true);
            const error = element.querySelector('[data-grid-inline-row-error]');
            error.id = `${dialog.id}-row-${index}-error`;
            element.setAttribute('aria-describedby', error.id);
            element.querySelector('[data-grid-inline-row-legend]').textContent = label;
            element.querySelector('[data-grid-inline-row-heading]').hidden = !batch || shared;
            element.querySelector('[data-grid-inline-row-label]').textContent = label;
            for (const fieldLabel of element.querySelectorAll('label[for]')) fieldLabel.htmlFor += `-${index}`;
            const controls = [...element.querySelectorAll('[data-grid-inline-field]')];
            const initial = new Map();
            for (const control of controls) {
                control.id += `-${index}`;
                if (shared) {
                    control.required = false;
                    control.dataset.gridInlineSharedField = '';
                    if (control.tagName === 'SELECT') {
                        for (const option of control.options) option.label = option.value === ''
                            ? dialog.dataset.sharedBlank : option.label;
                        if (![...control.options].some(option => option.value === '')) {
                            control.prepend(new Option(dialog.dataset.sharedBlank, ''));
                        }
                    }
                }
                setValue(control, values[control.name] ?? '');
                initial.set(control.name, control.value);
                validate(control, dialog);
            }
            return { values, element, error, controls, initial, saved: false };
        }

        const rows = buttons.map((button, index) => {
            const { gridInlineId: id, gridInlineLabel: label } = button.dataset;
            const row = makeRow(index, label, window.hyvaAdminUtils.json(button, 'gridInlineValues', {}));
            fields.append(row.element);
            return { id, ...row };
        });
        const shared = batch && rows.length > 1 ? makeRow('shared', sharedPanel.querySelector('summary').textContent, {}, true) : null;
        sharedPanel.hidden = !shared;
        sharedPanel.open = false;
        apply.disabled = true;
        if (shared) {
            shared.element.removeAttribute('data-grid-inline-row');
            sharedFields.append(shared.element);
        }
        const state = {
            grid,
            form,
            rows,
            batch,
            shared,
            apply,
            error: form.querySelector('[data-grid-inline-error]'),
            save: form.querySelector('[data-grid-inline-save]'),
            unconfirmed: false,
            refreshOnClose: false,
        };
        sessions.set(dialog, state);
        state.error.hidden = true;
        setBusy(state, false);
        dialog.querySelector('[data-grid-inline-title]').textContent = batch
            ? dialog.dataset.batchTitle : dialog.dataset.quickTitle;
        dialog.querySelector('[data-grid-inline-record]').textContent = batch
            ? dialog.dataset.batchRecords.replace('%1', rows.length) : buttons[0].dataset.gridInlineLabel;
        const mountedRows = shared ? [...rows, shared] : rows;
        togglePickers(grid, mountedRows);
        // Several rows (and the shared fields that open above them) get the fixed-height wide tier, so the box
        // doesn't grow as sections open; a single row is a short form.
        dialog.classList.toggle('ha-dialog-wide', batch);
        dialog.classList.toggle('ha-dialog-form', !batch);
        dialog.showModal();
        if (window.matchMedia('(pointer: fine)').matches) rows[0].controls[0]?.focus();

        const guard = leave => {
            if (!dialog.open || (!state.busy && !state.rows.some(isDirty) && !sharedValues(state).length)) return;
            leave.preventDefault();
            leave.returnValue = '';
        };
        window.addEventListener('beforeunload', guard);
        dialog.addEventListener('close', () => {
            window.removeEventListener('beforeunload', guard);
            togglePickers(grid, mountedRows, true);
            fields.replaceChildren();
            sharedFields.replaceChildren();
            if (trigger.isConnected) trigger.focus({ preventScroll: true });
            if (state.refreshOnClose) grid.dispatchEvent(new CustomEvent('hyva:admin-grid:refresh', { bubbles: true }));
        }, { once: true });
    }

    document.addEventListener('click', event => {
        const opener = event.target.closest('[data-grid-inline-open], [data-grid-inline-batch]');
        if (opener) {
            const grid = opener.closest('[data-admin-grid]');
            const dialog = grid.querySelector(dialogSelector);
            if (!dialog || dialog.open || grid.getAttribute('aria-busy') === 'true') return;
            const batch = opener.hasAttribute('data-grid-inline-batch');
            const menu = opener.closest('[data-grid-mass-options]');
            const buttons = batch ? [...grid.querySelectorAll('[data-grid-select-row]:checked')]
                .map(row => row.closest('[data-grid-row]').querySelector('[data-grid-inline-open]')).filter(Boolean) : [opener];
            if (!buttons.length) return;
            if (menu) menu.open = false;
            // Quick edit in a row's "⋯" menu: close the menu and give focus back to its trigger afterwards.
            const rowMenu = opener.closest('[data-grid-actions-menu]');
            if (rowMenu?.matches(':popover-open')) rowMenu.hidePopover();
            openEditor(grid, dialog, menu?.querySelector('summary') ?? rowMenu?.previousElementSibling ?? opener, buttons, batch);
            return;
        }

        const apply = event.target.closest('[data-grid-inline-apply]');
        if (apply) {
            const dialog = apply.closest(dialogSelector);
            const state = sessions.get(dialog);
            const changes = sharedValues(state);
            if (!changes.length || changes.some(control => !control.reportValidity())) return;
            const values = new Map(changes.map(control => [control.name, control.value]));
            for (const row of state.rows.filter(row => !row.saved)) {
                for (const control of row.controls) {
                    if (!values.has(control.name)) continue;
                    setValue(control, values.get(control.name));
                    validate(control, dialog);
                }
            }
            for (const control of changes) {
                setValue(control, '');
                validate(control, dialog);
            }
            apply.disabled = true;
            setBusy(state, false);
            state.save.focus({ preventScroll: true });
            return;
        }

        const closer = event.target.closest('[data-grid-inline-cancel]');
        if (closer) {
            const dialog = closer.closest(dialogSelector);
            if (canClose(dialog, sessions.get(dialog))) dialog.close();
        }
    });

    document.addEventListener('cancel', event => {
        if (event.target.matches(dialogSelector) && !canClose(event.target, sessions.get(event.target))) {
            event.preventDefault();
        }
    }, true);

    for (const eventName of ['input', 'change']) {
        document.addEventListener(eventName, event => {
            if (event.target.matches('[data-grid-inline-field]')) {
                const dialog = event.target.closest(dialogSelector);
                validate(event.target, dialog);
                if (event.target.hasAttribute('data-grid-inline-shared-field')) {
                    const state = sessions.get(dialog);
                    const dirty = sharedValues(state).length > 0;
                    state.apply.disabled = state.busy || !dirty;
                    state.save.disabled = state.busy || state.unconfirmed || dirty;
                }
            }
        });
    }

    function showRowErrors(dialog, state, rows, messages) {
        const prefix = `[${dialog.dataset.batchErrorPrefix}: `;
        const errors = new Map();
        for (const message of messages) {
            const separator = message.indexOf('] ');
            const id = message.slice(prefix.length, separator);
            if (!message.startsWith(prefix) || separator < prefix.length || !rows.some(row => row.id === id)) return false;
            if (!errors.has(id)) errors.set(id, []);
            errors.get(id).push(message.slice(separator + 2));
        }
        if (!errors.size) return false;

        for (const row of rows) {
            if (errors.has(row.id)) {
                row.error.textContent = errors.get(row.id).join('\n');
                row.error.hidden = false;
            } else {
                row.saved = true;
                row.element.disabled = true;
                const status = row.element.querySelector('[data-grid-inline-row-status]');
                status.textContent = dialog.dataset.rowSaved;
                status.hidden = false;
                state.refreshOnClose = true;
            }
        }
        showError(state, dialog.dataset.batchRejected);
        return true;
    }

    document.addEventListener('submit', async event => {
        if (!event.target.matches('[data-grid-inline-form]')) return;
        event.preventDefault();

        const dialog = event.target.closest(dialogSelector);
        const state = sessions.get(dialog);
        if (!state || state.busy || state.unconfirmed || sharedValues(state).length) return;
        const rows = state.rows.filter(isDirty);
        if (!rows.length) {
            dialog.close();
            return;
        }

        const body = new URLSearchParams({ form_key: state.form.elements.form_key.value, isAjax: 'true' });
        for (const row of rows) {
            const values = { ...row.values };
            for (const control of row.controls) {
                if (control.value !== row.initial.get(control.name)) values[control.name] = control.value;
            }
            for (const [name, value] of Object.entries(values)) {
                body.set(`items[${row.id}][${name}]`, value);
            }
        }
        const limit = Number(dialog.dataset.inputLimit);
        if (limit > 0 && body.size > limit) {
            showError(state, dialog.dataset.batchLimit);
            return;
        }

        state.error.hidden = true;
        state.rows.forEach(row => { row.error.hidden = true; });
        setBusy(state, true);
        try {
            const response = await fetch(state.form.action, {
                method: 'POST',
                mode: 'same-origin',
                redirect: 'error',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body,
            });
            if (!response.ok) throw new Error('Unexpected save response');
            const result = await response.json();
            if (!result || !Object.hasOwn(result, 'error')) throw new Error('Unexpected save response');
            if (result.error !== false && result.error !== 0) {
                const messages = Array.isArray(result.messages) ? result.messages.filter(message => typeof message === 'string') : [];
                if (!state.batch) {
                    showError(state, messages.join('\n') || dialog.dataset.rejected);
                } else if (messages.length !== result.messages?.length || !showRowErrors(dialog, state, rows, messages)) {
                    state.unconfirmed = true;
                    showError(state, [...messages, dialog.dataset.unconfirmed].join('\n'));
                }
                return;
            }

            state.refreshOnClose = true;
            dialog.close();
        } catch (error) {
            state.unconfirmed = true;
            showError(state, dialog.dataset.unconfirmed);
        } finally {
            setBusy(state, false);
        }
    });

    document.addEventListener('hyva:admin-grid:before-refresh', event => {
        const dialog = event.target.querySelector(dialogSelector + '[open]');
        if (!dialog) return;
        const state = sessions.get(dialog);
        if (event.detail.followHistory && canClose(dialog, state)) {
            state.refreshOnClose = false;
            dialog.close();
        } else {
            event.preventDefault();
        }
    });
    document.addEventListener('hyva:admin-grid:updated', event => enhance(event.target));
    document.querySelectorAll('[data-admin-grid]').forEach(enhance);
})();
