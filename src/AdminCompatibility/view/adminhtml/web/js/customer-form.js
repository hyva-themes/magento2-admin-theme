/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const editor = document.querySelector('[data-customer-editor]');
    if (!editor) return;

    const state = editor.querySelector('[data-customer-edit-state]');
    const saveSelector = '[data-customer-save], [data-customer-save-option]';
    const mounted = new WeakSet();
    let submitting = false;

    function setSaving(saving) {
        submitting = saving;
        editor.querySelectorAll(saveSelector).forEach(button => { button.disabled = saving; });
    }

    // The save bar is the page's unsaved-changes marker; its data-leave-save tells the leave dialog (leave-guard.js)
    // which Save saves them: the one form with changes' own Save, or none while several tabs' forms have changes.
    const bar = editor.querySelector('[data-editor-toolbar]');
    function leaveSave(forms) {
        if (forms.length !== 1) return forms.length ? 'none' : null;
        const form = forms[0];
        const selector = `[data-customer-save][form="${CSS.escape(form.id)}"]`;
        const buttons = form.id ? document.querySelectorAll(selector) : [];
        return buttons.length === 1 && buttons[0].form === form ? selector : 'none';
    }

    function syncState() {
        const forms = editor.querySelectorAll('[data-customer-form][data-customer-dirty]');
        const dirty = forms.length > 0;
        editor.toggleAttribute('data-customer-dirty', dirty);
        if (state) window.hyvaAdminUtils.setText(state, submitting ? state.dataset.saving : (dirty ? state.dataset.unsaved : ''));
        const save = leaveSave(forms);
        if (bar && bar.getAttribute('data-leave-save') !== save) {
            if (save === null) bar.removeAttribute('data-leave-save');
            else bar.setAttribute('data-leave-save', save);
        }
    }

    function bind(form) {
        if (!form || mounted.has(form)) return;
        mounted.add(form);
        for (const control of form.elements) {
            if (control.matches(saveSelector)) control.disabled = submitting;
        }
        const continueValue = form.querySelector('[data-customer-continue-value]');
        const errors = form.querySelector('[data-customer-errors]');
        const dateFields = JSON.parse(form.dataset.dates);
        const omissions = Object.entries(JSON.parse(form.dataset.omitUntouched));
        const isUploading = window.hyvaAdminCustomerAttachments?.(form) ?? (() => false);
        const subscriptions = [...form.querySelectorAll('[data-newsletter-subscription]:not(:disabled)')].map(row => {
            const status = row.querySelector('[data-newsletter-status]');
            const store = row.querySelector('[data-newsletter-store]');
            return { status, store, initialStore: store?.value };
        });
        const dateFormatter = new Intl.DateTimeFormat(form.dataset.dateLocale, {
            dateStyle: 'short', timeZone: 'UTC', calendar: 'gregory'
        });
        const yearFormatter = new Intl.NumberFormat(form.dataset.dateLocale, { useGrouping: false });

        function updateWebsite(scope, requiredWebsites, website) {
            const { group, store, options } = scope[website];
            const groupField = form.elements.namedItem('customer[group_id]');
            groupField.value = group;
            groupField.dispatchEvent(new Event('change', { bubbles: true }));

            const previous = form.elements.namedItem('customer[sendemail_store_id]');
            const control = previous.cloneNode(false);
            control.classList.remove('ha-picker-source');
            control.removeAttribute('tabindex');
            control.removeAttribute('aria-hidden');
            control.removeAttribute('aria-invalid');
            control.toggleAttribute('data-config-choices',
                options.length >= 2 && options.length <= 3 && options.every(option => typeof option.value === 'string'));

            const makeOption = ({ label, value, disabled }) => {
                const option = new Option(label, value, value === store, value === store);
                option.disabled = disabled;
                return option;
            };
            for (const option of options) {
                if (Array.isArray(option.value)) {
                    const heading = document.createElement('optgroup');
                    heading.label = option.label;
                    heading.append(...option.value.map(makeOption));
                    control.append(heading);
                } else {
                    control.append(makeOption(option));
                }
            }
            previous.replaceWith(control);
            control.dispatchEvent(new CustomEvent('hyva-admin-config-control-replaced', {
                bubbles: true,
                detail: { previous, control },
            }));

            for (const [name, websites] of Object.entries(requiredWebsites)) {
                const input = form.elements.namedItem(name);
                if (input instanceof HTMLElement) input.required = websites.includes(website);
            }
        }

        if (form.dataset.customerWebsites) {
            const scope = JSON.parse(form.dataset.customerWebsites);
            const requiredWebsites = JSON.parse(form.dataset.customerRequiredWebsites);
            const website = form.elements.namedItem('customer[website_id]');
            let selectedWebsite = website.value;
            website.addEventListener('change', () => {
                if (website.value === selectedWebsite || !Object.hasOwn(scope, website.value)) return;
                selectedWebsite = website.value;
                updateWebsite(scope, requiredWebsites, selectedWebsite);
            });
        }

        for (const input of form.querySelectorAll('[data-product-no-marginal-whitespace]')) {
            const validate = () => input.setCustomValidity(
                input.value.trim() === input.value ? '' : form.dataset.invalidWhitespace
            );
            input.addEventListener('input', validate);
            validate();
        }

        // Like Magento's single-checkbox, a stored value outside the valueMap posts unchanged until the switch is toggled.
        for (const pristine of form.querySelectorAll('input[type="hidden"][data-checkbox-pristine]')) {
            const toggle = form.querySelector(`input[type="checkbox"][name="${CSS.escape(pristine.name)}"]`);
            toggle?.addEventListener('change', () => { pristine.value = pristine.dataset.checkboxPristine; }, { once: true });
        }

        // A store view list that follows a website choice and is enabled by a box (Magento_CustomerBalance's Update
        // Balance). Magento's customer form posts the list's value even while it is disabled.
        const storeOptions = [...form.querySelectorAll('[data-customer-store-options]')].map(part => {
            const { source, target, toggle, options } = JSON.parse(part.dataset.customerStoreOptions);
            const website = form.elements.namedItem(source);
            const box = form.querySelector(`input[type="checkbox"][name="${CSS.escape(toggle)}"]`);
            const list = () => form.elements.namedItem(target);
            const enable = () => {
                const control = list();
                control.disabled = !box.checked;
            };
            website?.addEventListener('change', () => {
                const previous = list();
                const control = previous.cloneNode(false);
                control.classList.remove('ha-picker-source');
                control.removeAttribute('tabindex');
                control.removeAttribute('aria-hidden');
                for (const group of options[website.value] ?? []) {
                    const heading = document.createElement('optgroup');
                    heading.label = group.label;
                    heading.append(...group.value.map(({ label, value }) => new Option(label, value)));
                    control.append(heading);
                }
                previous.replaceWith(control);
                control.dispatchEvent(new CustomEvent('hyva-admin-config-control-replaced', {
                    bubbles: true,
                    detail: { previous, control },
                }));
                enable();
            });
            box?.addEventListener('change', enable);
            return list;
        });

        form.addEventListener('formdata', ({ formData }) => {
            for (const list of storeOptions) {
                const control = list();
                if (control?.disabled) formData.set(control.name, control.value);
            }
            for (const { status, store, initialStore } of subscriptions) {
                const changed = status.checked !== status.defaultChecked || (status.checked && store?.value !== initialStore);
                if (changed) {
                    formData.set(status.name, status.checked ? '1' : '0');
                    if (store && !status.checked) formData.set(store.name, initialStore);
                } else {
                    formData.delete(status.name);
                    if (store) formData.delete(store.name);
                }
            }
            for (const [name, initial] of omissions) {
                if (formData.getAll(name).at(-1) === initial) formData.delete(name);
            }
            for (const name of dateFields) {
                const value = formData.get(name);
                if (!value) continue;
                const date = new Date(value + 'T00:00:00Z');
                const localized = dateFormatter.formatToParts(date).map(part =>
                    part.type === 'year' ? yearFormatter.format(date.getUTCFullYear()) : part.value
                ).join('');
                formData.set(name, localized);
            }
        });

        const serialized = () => new URLSearchParams(new FormData(form)).toString();
        // A form reopened with the values of a save Magento rejected starts with unsaved changes.
        const restored = form.hasAttribute('data-customer-restored');
        const initial = serialized();
        const syncForm = () => {
            form.toggleAttribute('data-customer-dirty', restored || serialized() !== initial);
            syncState();
        };
        form.addEventListener('input', syncForm);
        form.addEventListener('change', syncForm);
        if (restored) syncForm();

        function showErrors(messages) {
            errors.replaceChildren(...messages.map(message => {
                const line = document.createElement('p');
                line.textContent = message;
                return line;
            }));
            errors.hidden = false;
            errors.focus();
        }

        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (submitting) return;
            if (isUploading()) {
                showErrors([form.dataset.attachmentWait]);
                return;
            }
            const body = serialized();
            setSaving(true);
            syncForm();
            errors.hidden = true;
            let saved = false;
            try {
                if (form.dataset.validateUrl) {
                    // A refused validation answers with error: true and its messages: read them as a result.
                    const result = await window.hyvaAdminUtils.post(form.dataset.validateUrl, new URLSearchParams(body), {
                        timeout: 0,
                    }).catch(failure => { if (failure.response?.ok && failure.body) return failure.body; throw failure; });
                    if (result.error !== false && result.error !== 0) {
                        const messages = (Array.isArray(result.messages) ? result.messages : [result.message])
                            .filter(message => typeof message === 'string' && message.trim() !== '');
                        showErrors(messages.length ? messages : [form.dataset.validationError]);
                        return;
                    }
                }
                if (isUploading() || body !== serialized()) {
                    showErrors([form.dataset.changesError]);
                    return;
                }
                if (!form.reportValidity()) return;
                if (continueValue) continueValue.disabled = !event.submitter?.hasAttribute('data-customer-continue');
                // form.submit() fires no submit event, so leave-guard.js is told the page is saving.
                document.dispatchEvent(new Event('hyva:admin-editor:leave'));
                HTMLFormElement.prototype.submit.call(form);
                saved = true;
            } catch {
                showErrors([form.dataset.validationError]);
            } finally {
                if (!saved) {
                    if (continueValue) continueValue.disabled = true;
                    setSaving(false);
                    syncForm();
                }
            }
        });

        window.addEventListener('pageshow', () => {
            if (continueValue) continueValue.disabled = true;
            setSaving(false);
            syncForm();
        });
    }

    editor.querySelectorAll('[data-customer-form]').forEach(bind);
    editor.addEventListener('hyva:admin-customer-section:mounted', event => bind(event.target.querySelector('[data-customer-form]')));
})();
