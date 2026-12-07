/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    // A Magento PHP form container can name a validation URL: Magento posts the form there first and saves only when
    // the answer carries no error, which it shows instead.
    for (const form of document.querySelectorAll('form[data-legacy-form][data-legacy-validation-url]')) {
        const message = form.querySelector('[data-legacy-validation-message]');
        let pending = false;
        let approved = null;
        const show = text => {
            if (!message) return;
            message.textContent = text;
            message.hidden = text === '';
            if (text !== '') message.focus();
        };
        form.addEventListener('submit', event => {
            if (event.defaultPrevented) return;
            if (approved && approved.submitter === (event.submitter ?? null)) {
                approved = null;
                return;
            }
            event.preventDefault();
            if (pending) return;
            pending = true;
            const submitter = event.submitter ?? null;
            const body = new URLSearchParams();
            for (const [name, value] of new FormData(form)) {
                if (typeof value === 'string') body.append(name, value);
            }
            // Magento's admin AJAX setup marks the request with isAjax, which its controllers read.
            const url = new URL(form.dataset.legacyValidationUrl, location.href);
            url.searchParams.set('isAjax', 'true');
            fetch(url, {
                method: 'POST',
                body,
                credentials: 'same-origin',
                headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'}
            }).then(response => response.ok ? response.json() : Promise.reject(response)).then(result => {
                if (result && !result.error) {
                    show('');
                    approved = {submitter};
                    form.requestSubmit(submitter || undefined);
                    return;
                }
                const markup = String(result?.html_message || result?.message || '');
                const text = new DOMParser().parseFromString(markup, 'text/html').body.textContent.trim();
                show(text || form.dataset.legacyValidationFailed);
            }).catch(() => show(form.dataset.legacyValidationFailed)).finally(() => { pending = false; });
        }, true);
    }
})();

(() => {
    function bindDateTime(form, input) {
        const storage = input.nextElementSibling;
        if (!storage || storage.disabled) return;
        const options = {
            timeZone: input.dataset.uiDatetime, calendar: 'gregory', numberingSystem: 'latn', hourCycle: 'h23',
            year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit'
        };
        let format;
        try {
            format = new Intl.DateTimeFormat('en-GB', options);
        } catch (error) {
            if (!(error instanceof RangeError)) throw error;
            format = new Intl.DateTimeFormat('en-GB', {...options, timeZone: 'UTC'});
            input.defaultValue = input.value = storage.value.slice(0, 19);
            storage.nextElementSibling.textContent = 'UTC';
        }
        const wallTime = instant => {
            const parts = Object.fromEntries(format.formatToParts(instant).map(({type, value}) => [type, value]));
            return Date.parse(`${parts.year.padStart(4, '0')}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}Z`);
        };
        const initial = input.value;
        const original = storage.value;
        const utc = () => {
            if (input.value === initial) return original;
            if (!input.value) return '';
            const local = Date.parse(input.value + 'Z');
            if (!Number.isFinite(local)) return '';
            const day = 86400000;
            // Moment picks the earlier occurrence at an overlap and moves forward across a gap.
            const offsets = [local - day, local + day].map(instant => wallTime(instant) - instant);
            const choices = offsets.map(offset => local - offset).sort((a, b) => a - b);
            const instant = choices.find(candidate => wallTime(candidate) === local)
                ?? choices.find(candidate => wallTime(candidate) > local);
            return Number.isFinite(instant) ? new Date(instant).toISOString() : '';
        };
        input.disabled = false;
        input.addEventListener('input', () => { storage.value = utc(); });
        input.addEventListener('change', () => { storage.value = utc(); });
        form.addEventListener('formdata', ({formData}) => { formData.set(storage.name, utc()); });
        form.addEventListener('reset', event => queueMicrotask(() => {
            if (!event.defaultPrevented) storage.value = original;
        }));
    }

    for (const form of document.querySelectorAll('form[data-legacy-form]')) {
        for (const input of form.querySelectorAll('input[data-ui-datetime]')) bindDateTime(form, input);
        for (const select of form.querySelectorAll('select[data-ui-multiselect-order]')) {
            const initial = JSON.parse(select.dataset.uiMultiselectOrder);
            let changed = false;
            select.addEventListener('change', () => { changed = true; });
            form.addEventListener('reset', event => queueMicrotask(() => {
                if (!event.defaultPrevented) changed = false;
            }));
            form.addEventListener('formdata', ({ formData }) => {
                if (changed) return;
                const submitted = formData.getAll(select.name);
                if (submitted.length !== initial.length || !initial.every(value => submitted.includes(value))) return;

                formData.delete(select.name);
                for (const value of initial) formData.append(select.name, value);
            });
        }

        const save = form.querySelector('[data-legacy-save]');
        if (!save) continue;
        const toolbar = form.querySelector('[data-legacy-form-toolbar]');
        const state = form.querySelector('[data-legacy-edit-state]');
        const pane = toolbar?.closest('.ha-main');
        const deleteTrigger = form.querySelector('[data-legacy-open-delete]');
        const deleteDialog = deleteTrigger && document.getElementById(deleteTrigger.getAttribute('aria-controls'));
        const dialog = form.querySelector('[data-legacy-confirm-dialog]');
        const confirmation = dialog ? JSON.parse(form.dataset.legacyConfirmation) : null;
        let approved = false;
        let submitting = false;
        let dirty = false;

        const syncState = () => {
            if (state) state.textContent = submitting ? state.dataset.saving : (dirty ? state.dataset.unsaved : '');
        };
        const trackChange = event => {
            // The field search sits in the form; looking for a field is not an edit.
            if (event?.target instanceof Element && event.target.closest('[data-editor-sections]')) return;
            dirty = true;
            syncState();
        };
        form.addEventListener('input', trackChange);
        form.addEventListener('change', trackChange);
        form.addEventListener('reset', event => queueMicrotask(() => {
            if (event.defaultPrevented) return;
            dirty = false;
            syncState();
        }));
        pane?.addEventListener('scroll', () => toolbar.toggleAttribute('data-scrolled', pane.scrollTop > 0), { passive: true });

        const blankMessage = form.dataset.legacyRejectBlankText;
        const requiredText = form.querySelectorAll(blankMessage
            ? 'input[type=text][required], textarea[required]' : '[data-ui-required-text]');
        for (const control of requiredText) {
            const message = blankMessage || control.dataset.uiRequiredText;
            const validate = () => control.setCustomValidity(control.value && !control.value.trim() ? message : '');
            control.addEventListener('input', validate);
            control.addEventListener('change', validate);
            form.addEventListener('reset', event => queueMicrotask(() => { if (!event.defaultPrevented) validate(); }));
            validate();
        }
        for (const control of form.querySelectorAll('[data-product-no-marginal-whitespace]')) {
            const validate = () => control.setCustomValidity(
                control.value.trim() === control.value ? '' : form.dataset.invalidWhitespace
            );
            control.addEventListener('input', validate);
            form.addEventListener('reset', event => queueMicrotask(() => { if (!event.defaultPrevented) validate(); }));
            validate();
        }

        if (deleteDialog) {
            deleteTrigger.addEventListener('click', () => deleteDialog.showModal());
            for (const cancel of deleteDialog.querySelectorAll('[data-legacy-cancel-delete]')) {
                cancel.addEventListener('click', () => deleteDialog.close());
            }
            const deleteButton = deleteDialog.querySelector('button[type=submit]');
            deleteDialog.querySelector('form').addEventListener('submit', event => {
                if (deleteButton.disabled) event.preventDefault();
                deleteButton.disabled = true;
            });
            window.addEventListener('pageshow', () => { deleteButton.disabled = false; });
        }
        if (dialog) {
            for (const cancel of dialog.querySelectorAll('[data-legacy-confirm-cancel]')) {
                cancel.addEventListener('click', () => dialog.close());
            }
            dialog.querySelector('[data-legacy-confirm-accept]').addEventListener('click', () => {
                dialog.close();
                approved = true;
                form.requestSubmit(save);
                approved = false;
            });
        }
        form.addEventListener('submit', event => {
            if (event.defaultPrevented) return;
            if (submitting) {
                event.preventDefault();
                return;
            }
            if (confirmation && !approved) {
                const values = new FormData(form);
                const changed = Object.entries(confirmation.values).some(([name, value]) => values.has(name) && values.get(name) !== value);
                if (confirmation.always || changed) {
                    event.preventDefault();
                    if (!dialog.open) dialog.showModal();
                    return;
                }
            }
            submitting = true;
            save.disabled = true;
            syncState();
        });
        window.addEventListener('pageshow', () => {
            submitting = false;
            save.disabled = false;
            syncState();
        });
    }
})();

(() => {
    // The toolbar's More menu closes on a click elsewhere, after choosing an entry, or with Escape.
    document.addEventListener('click', event => {
        for (const menu of document.querySelectorAll('details[data-toolbar-more][open]')) {
            if (!menu.contains(event.target) || event.target.closest('[role="menuitem"]')) menu.open = false;
        }
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const menu = document.querySelector('details[data-toolbar-more][open]');
        if (!menu) return;
        menu.open = false;
        menu.querySelector('summary').focus();
    });
})();
