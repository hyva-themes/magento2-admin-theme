(() => {
    const editor = document.querySelector('[data-customer-editor]');
    const form = editor?.querySelector('[data-customer-form]');
    const toolbar = editor?.querySelector('[data-customer-toolbar]');
    const pane = toolbar?.closest('.ha-main');
    pane?.addEventListener('scroll', () => toolbar.toggleAttribute('data-scrolled', pane.scrollTop > 0), { passive: true });
    if (!form) return;

    const saves = editor.querySelectorAll('[data-customer-save], [data-customer-save-option]');
    const continueValue = form.querySelector('[data-customer-continue-value]');
    const errors = form.querySelector('[data-customer-errors]');
    const state = toolbar?.querySelector('[data-customer-edit-state]');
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
    let submitting = false;

    const setSaving = saving => saves.forEach(button => { button.disabled = saving; });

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

    form.addEventListener('formdata', ({ formData }) => {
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
    const initial = serialized();
    const syncState = () => {
        const dirty = serialized() !== initial;
        editor.toggleAttribute('data-customer-dirty', dirty);
        if (state) state.textContent = submitting ? state.dataset.saving : (dirty ? state.dataset.unsaved : '');
    };
    form.addEventListener('input', syncState);
    form.addEventListener('change', syncState);

    // Sections that switch in place (customer-sections.js) keep the form on the page, so only other links warn.
    for (const tab of editor.querySelectorAll('[data-customer-tab]:not([data-customer-section-target])')) {
        tab.addEventListener('click', event => {
            if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
            if (serialized() !== initial && !window.confirm(form.dataset.leaveMessage)) event.preventDefault();
        });
    }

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
        submitting = true;
        setSaving(true);
        syncState();
        errors.hidden = true;
        let saved = false;
        try {
            if (form.dataset.validateUrl) {
                const response = await fetch(form.dataset.validateUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    redirect: 'error',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new URLSearchParams(body)
                });
                if (!response.ok) throw new Error('Customer validation request failed');
                const result = await response.json();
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
            HTMLFormElement.prototype.submit.call(form);
            saved = true;
        } catch {
            showErrors([form.dataset.validationError]);
        } finally {
            if (!saved) {
                submitting = false;
                if (continueValue) continueValue.disabled = true;
                setSaving(false);
                syncState();
            }
        }
    });

    window.addEventListener('pageshow', () => {
        submitting = false;
        if (continueValue) continueValue.disabled = true;
        setSaving(false);
        syncState();
    });
})();
