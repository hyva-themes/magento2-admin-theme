/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('#hyva-admin-user-form');
    if (!form) return;

    const roles = [...form.querySelectorAll('[name="roles[]"]')];
    const settings = form.querySelector('[data-admin-account]');
    const dateFormatter = new Intl.DateTimeFormat(settings.dataset.dateLocale,
        { dateStyle: 'medium', timeStyle: 'medium', timeZone: 'UTC', calendar: 'gregory' });
    const expiration = form.elements.namedItem('expires_at');
    const dateSamples = Object.entries(JSON.parse(settings.dataset.dateSamples));
    const withoutDirectionMarks = value => value.replace(/[\u061c\u200e\u200f]/g, '');
    const compare = value => withoutDirectionMarks(settings.dataset.dateLocale === 'en-US' ? value.replaceAll('\u202f', ' ') : value);
    const nativeDate = expiration?.type === 'datetime-local' && dateSamples.every(([iso, localized]) =>
        typeof localized === 'string' && compare(dateFormatter.format(new Date(iso))) === compare(localized)
    );
    if (expiration && !nativeDate) {
        expiration.type = 'text';
        expiration.value = settings.dataset.dateFallback;
        expiration.placeholder = dateSamples[0]?.[1] || '';
    }
    let selected = roles.find(role => role.type === 'radio' && role.checked);
    form.addEventListener('change', ({ target }) => {
        if (!roles.includes(target)) return;
        if (target.type === 'radio') {
            if (selected?.defaultChecked && selected !== target
                && !window.confirm(settings.dataset.replaceRole)) {
                selected.checked = true;
                return;
            }
            selected = target;
        }
        const expiry = target.closest('[data-admin-user-role]').querySelector('[data-admin-user-expiry]');
        if (expiry) {
            expiry.disabled = !target.checked;
            if (expiry.disabled) expiry.value = '';
        }
    });
    form.addEventListener('formdata', ({ formData }) => {
        const selectedRoles = formData.getAll('roles[]');
        formData.set('user_roles', new URLSearchParams(selectedRoles.map(id => [id, '0'])).toString());
        for (const entry of form.querySelectorAll('[data-admin-user-expiry]:enabled')) {
            let value = entry.value.replace('T', ' ');
            if (value.length === 16) value += ':00';
            formData.set(entry.name, value);
        }
        const expiresAt = formData.get('expires_at');
        if (nativeDate && expiresAt) {
            const localized = withoutDirectionMarks(dateFormatter.format(new Date(expiresAt + 'Z')));
            formData.set('expires_at', localized);
        }
    });

    const validation = form.querySelector('[data-admin-user-validate]');
    const save = form.querySelector('[data-legacy-save]');
    const payload = () => new URLSearchParams(new FormData(form));
    let checking = false;
    let approved = false;

    function showValidationError(message) {
        validation.textContent = message || validation.dataset.validationError;
        validation.hidden = false;
        validation.focus({ preventScroll: true });
        validation.scrollIntoView({ block: 'center' });
    }

    form.addEventListener('submit', async event => {
        if (!validation || !save || approved || event.defaultPrevented) return;
        event.preventDefault();
        if (checking) return;

        checking = true;
        save.disabled = true;
        validation.hidden = true;
        form.setAttribute('aria-busy', 'true');
        try {
            const data = payload();
            const snapshot = data.toString();
            data.delete('current_password');
            const url = new URL(validation.dataset.adminUserValidate, window.location.href);
            if (url.origin !== window.location.origin) throw new Error('Invalid validation URL');
            const response = await fetch(url, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                redirect: 'error',
                body: data,
            });
            if (!response.ok) throw new Error('Validation request failed');
            const result = await response.json();
            if (result.error !== 0 && result.error !== false) {
                const contents = new DOMParser().parseFromString(result.html_message || '', 'text/html');
                const messages = [...contents.querySelectorAll('.message-error, .error-msg')].map(node => node.textContent.trim());
                showValidationError(messages.join(' '));
                return;
            }
            if (payload().toString() !== snapshot) {
                showValidationError(validation.dataset.validationChanged);
                return;
            }
            approved = true;
            save.disabled = false;
            form.requestSubmit(event.submitter || undefined);
        } catch {
            showValidationError();
        } finally {
            form.removeAttribute('aria-busy');
            if (!approved) save.disabled = false;
            approved = false;
            checking = false;
        }
    }, { capture: true });

    for (const trigger of form.querySelectorAll('[data-admin-user-open]')) {
        const dialog = document.getElementById(trigger.getAttribute('aria-controls'));
        const action = dialog.querySelector('form[method="post"]');
        const submit = action.querySelector('button[type="submit"]');
        trigger.addEventListener('click', () => dialog.showModal());
        dialog.querySelector('[data-admin-user-cancel]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => action.reset());
        action.addEventListener('submit', event => {
            if (submit.disabled) event.preventDefault();
            submit.disabled = true;
        });
        window.addEventListener('pageshow', () => { submit.disabled = false; });
    }
})();
