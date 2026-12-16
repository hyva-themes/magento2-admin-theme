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
            // An answer with `error: true` is the validation result, not a failure.
            window.hyvaAdminUtils.post(url, body, { timeout: 0 }).catch(failure => {
                if (failure.response?.ok) return failure.body;
                throw failure;
            }).then(result => {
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
    // A Reset button's listeners, and the microtasks they queue, run before the browser puts the fields back. Work
    // that follows a reset waits for the next task, so it reads the restored values, and skips a cancelled reset.
    const afterReset = (form, callback) => form.addEventListener('reset', event => setTimeout(() => {
        if (!event.defaultPrevented) callback();
    }));

    // Magento_Ui's utils.parseNumber: a comma is the decimal mark unless a dot follows it.
    const parseNumber = value => {
        if (typeof value !== 'string') return parseFloat(value);
        const dot = value.indexOf('.');
        const comma = value.indexOf(',');
        if (dot !== -1 && comma !== -1) {
            value = comma > dot ? value.replace('.', '').replace(',', '.') : value.replace(',', '');
        } else if (comma !== -1) {
            value = value.replace(',', '.');
        }
        return parseFloat(value);
    };
    // Magento_Ui's validate-greater-than-zero (lib/validation/rules.js): an empty value passes; otherwise the text
    // must read as a number above 0 without a comma or other characters ("1,5" fails, as JavaScript's > compares it).
    const greaterThanZero = value => value === '' || (!Number.isNaN(parseNumber(value)) && Number(value) > 0
        && /^\s*-?\d+([,.]\d+)*\s*%?\s*$/.test(value));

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
        afterReset(form, () => { storage.value = original; });
    }

    for (const form of document.querySelectorAll('form[data-legacy-form]')) {
        for (const input of form.querySelectorAll('input[data-ui-datetime]')) bindDateTime(form, input);
        for (const select of form.querySelectorAll('select[data-ui-multiselect-order]')) {
            const initial = JSON.parse(select.dataset.uiMultiselectOrder);
            let changed = false;
            select.addEventListener('change', () => { changed = true; });
            afterReset(form, () => { changed = false; });
            form.addEventListener('formdata', ({ formData }) => {
                if (changed) return;
                const submitted = formData.getAll(select.name);
                if (submitted.length !== initial.length || !initial.every(value => submitted.includes(value))) return;

                formData.delete(select.name);
                for (const value of initial) formData.append(select.name, value);
            });
        }
        // A UI form checkbox set posts its list as Knockout's checked binding builds it: the stored order, each
        // newly ticked value added at the end and an unticked one taken out. Required, it needs one ticked box.
        for (const group of form.querySelectorAll('[data-ui-checkbox-order]')) {
            const boxes = [...group.querySelectorAll('input[type=checkbox][name]')];
            if (!boxes.length) continue;
            const name = boxes[0].name;
            const initial = JSON.parse(group.dataset.uiCheckboxOrder);
            const message = group.dataset.uiRequiredGroup;
            let order = [...initial];
            const validate = () => {
                if (message !== undefined) boxes[0].setCustomValidity(boxes.some(box => box.checked) ? '' : message);
            };
            group.addEventListener('change', ({ target }) => {
                if (!boxes.includes(target)) return;
                order = order.filter(value => value !== target.value);
                if (target.checked) order.push(target.value);
                validate();
            });
            afterReset(form, () => {
                order = [...initial];
                validate();
            });
            form.addEventListener('formdata', ({ formData }) => {
                const posted = formData.getAll(name);
                formData.delete(name);
                const sorted = [...order.filter(value => posted.includes(value)), ...posted.filter(value => !order.includes(value))];
                for (const value of sorted) formData.append(name, value);
            });
            validate();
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
        // Values of a refused save come back as unsaved changes.
        let dirty = form.hasAttribute('data-legacy-draft');

        const syncState = () => {
            if (state) window.hyvaAdminUtils.setText(state, submitting ? state.dataset.saving : (dirty ? state.dataset.unsaved : ''));
            // A form without the editor's save bar carries the marker leave-guard.js reads itself.
            if (form.hasAttribute('data-leave-guard') && form.hasAttribute('data-dirty') !== dirty) form.toggleAttribute('data-dirty', dirty);
        };
        const trackChange = event => {
            // The field search sits in the form; looking for a field is not an edit.
            if (event?.target instanceof Element && event.target.closest('[data-editor-sections]')) return;
            dirty = true;
            syncState();
        };
        form.addEventListener('input', trackChange);
        form.addEventListener('change', trackChange);
        afterReset(form, () => {
            dirty = false;
            syncState();
        });
        pane?.addEventListener('scroll', () => toolbar.toggleAttribute('data-scrolled', pane.scrollTop > 0), { passive: true });

        const blankMessage = form.dataset.legacyRejectBlankText;
        const requiredText = form.querySelectorAll(blankMessage
            ? 'input[type=text][required], textarea[required]' : '[data-ui-required-text]');
        for (const control of requiredText) {
            const message = blankMessage || control.dataset.uiRequiredText;
            const validate = () => control.setCustomValidity(control.value && !control.value.trim() ? message : '');
            control.addEventListener('input', validate);
            control.addEventListener('change', validate);
            afterReset(form, validate);
            validate();
        }
        for (const control of form.querySelectorAll('[data-product-no-marginal-whitespace]')) {
            const validate = () => control.setCustomValidity(
                control.value.trim() === control.value ? '' : form.dataset.invalidWhitespace
            );
            control.addEventListener('input', validate);
            afterReset(form, validate);
            validate();
        }
        for (const control of form.querySelectorAll('[data-ui-greater-than-zero]')) {
            const validate = () => control.setCustomValidity(
                greaterThanZero(control.value) ? '' : control.dataset.uiGreaterThanZero
            );
            control.addEventListener('input', validate);
            control.addEventListener('change', validate);
            afterReset(form, validate);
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
        // On the document, so a page script's own submit check on the form (the attribute editor's) runs first.
        document.addEventListener('submit', event => {
            if (event.target !== form || event.defaultPrevented) return;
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
    // The toolbar's More menu (a shared popover menu, menus.js) closes once an entry is chosen.
    document.addEventListener('click', event => {
        const item = event.target instanceof Element ? event.target.closest('[role="menuitem"]') : null;
        const menu = item?.closest('#hyva-admin-toolbar-more');
        if (menu?.matches(':popover-open')) menu.hidePopover();
    });
})();

(() => {
    // Field dependencies a PHP form's script declared (LegacyCompanionInterface, LegacyPreparedFields): per value of a
    // source field, each target is shown, hidden (Magento hides the row and still posts it), turned on or turned off
    // (hidden and not posted), a list can keep only some options, and a field can be required while other fields have
    // given values. They apply after the page's other change handlers.
    for (const form of document.querySelectorAll('form[data-legacy-form][data-legacy-dependencies]')) {
        const {fields = [], options = [], required = []} = JSON.parse(form.dataset.legacyDependencies);
        // A field is named by its code (input name), or by `#` and its ID where several fields share a name.
        const wrapper = code => code.startsWith('#')
            ? form.querySelector(`#${CSS.escape(code.slice(1))}`)?.closest('[data-product-field]')
            : form.querySelector(`[data-product-field-code="${CSS.escape(code)}"]`);
        const controls = code => [...(wrapper(code)?.querySelectorAll('input[name], select[name], textarea[name]') ?? [])];
        const source = code => controls(code).find(control => control.type !== 'hidden');
        const initial = new Map([...form.elements].map(control => [control, {disabled: control.disabled, required: control.required}]));
        const lists = new Map(options.map(rule => {
            const select = source(rule.target);
            return [rule, select ? [...select.options].map(option => option.cloneNode(true)) : []];
        }));
        const setState = (code, state) => {
            const field = wrapper(code);
            if (!field) return;
            field.hidden = state === 'hide' || state === 'off';
            for (const control of controls(code)) {
                const {disabled, required} = initial.get(control) ?? {disabled: control.disabled, required: control.required};
                control.disabled = state === 'off' ? true : (state === 'on' ? false : disabled);
                // Magento's validation skips hidden rows.
                control.required = required && !field.hidden;
            }
        };
        const apply = () => {
            for (const rule of fields) {
                const value = source(rule.source)?.value ?? '';
                for (const [code, state] of Object.entries(rule.cases[value] ?? rule.otherwise ?? {})) setState(code, state);
            }
            for (const rule of options) {
                const select = source(rule.target);
                const allowed = rule.cases[source(rule.source)?.value ?? ''] ?? rule.otherwise ?? null;
                if (!select || !allowed) continue;
                const current = select.value;
                // Magento keeps the first (empty) option and lists the allowed ones after it.
                const kept = lists.get(rule).filter((option, index) => index === 0 || allowed.includes(option.value));
                if (kept.map(option => option.value).join('\n') === [...select.options].map(option => option.value).join('\n')) continue;
                select.replaceChildren(...kept.map(option => option.cloneNode(true)));
                select.value = [...select.options].some(option => option.value === current) ? current : select.options[0]?.value ?? '';
                // Only a dropped choice is an edit (the picker's label and the fields that depend on the list follow
                // its change event); a shorter list that keeps the value leaves an untouched form clean.
                if (select.value !== current) select.dispatchEvent(new Event('change', {bubbles: true}));
            }
            // A field required only while other fields have given values (`when`: field code => values).
            for (const rule of required) {
                const on = Object.entries(rule.when).every(([code, values]) => values.includes(source(code)?.value ?? ''));
                for (const control of controls(rule.target)) {
                    if (control.type !== 'hidden') control.required = on && !wrapper(rule.target).hidden;
                }
            }
        };
        // Other scripts of the page may change the same fields on any change, so every change applies them again.
        form.addEventListener('change', () => setTimeout(apply));
        setTimeout(apply);
    }
})();

(() => {
    // A "Use Default Value" checkbox beside a field (UseDefaultElementRenderer) leaves the field's own value out of
    // the post while it is checked, as Magento's toggleValueElements() does.
    document.addEventListener('change', ({target}) => {
        if (!target.matches?.('form[data-legacy-form] [data-product-inherit]')) return;
        const values = target.closest('[data-product-field]')?.querySelector('[data-product-scope-values]');
        if (values) values.disabled = target.checked;
    });
})();
