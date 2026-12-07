/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-customer-address-form]');
    if (!form) return;

    const save = form.querySelector('button[type="submit"]');
    const errors = form.querySelector('[data-customer-address-errors]');
    const status = form.querySelector('[data-customer-address-status]');
    const reset = form.querySelector('[data-customer-address-reset]');
    const isUploading = window.hyvaAdminCustomerAttachments?.(form) ?? (() => false);
    let saving = false;
    save.disabled = false;

    const serialise = () => {
        const data = new URLSearchParams(new FormData(form));
        const region = form.querySelector('select[name="region_id"]:not(:disabled)');
        if (region?.value) data.set('region', region.selectedOptions[0].textContent.trim());
        return data.toString();
    };

    async function post(url, body) {
        const response = await fetch(url, {
            method: 'POST',
            mode: 'same-origin',
            redirect: 'error',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new URLSearchParams(body)
        });
        return response.json();
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving) return;
        if (isUploading()) {
            errors.textContent = form.dataset.attachmentWait;
            errors.hidden = false;
            errors.focus();
            return;
        }
        const values = serialise();
        saving = save.disabled = true;
        status.textContent = form.dataset.workingMessage;
        errors.hidden = true;
        let submitted = false;

        try {
            let result = await post(form.dataset.validateUrl, values);
            if (isUploading()) {
                errors.textContent = form.dataset.attachmentWait;
                return;
            }
            if (result.error === false && values === serialise() && form.reportValidity()) {
                result = await post(form.action, values);
                if (result.error === false && Number.isInteger(Number(result.data?.entity_id)) && Number(result.data?.entity_id) > 0) {
                    submitted = true;
                    // Saved: leave-guard.js lets the page go without asking.
                    document.dispatchEvent(new Event('hyva:admin-editor:leave'));
                    location.assign(form.dataset.returnUrl);
                    return;
                }
            }
            const draft = result.hyva_address_draft;
            if (draft && typeof draft.resume === 'string' && typeof draft.reset === 'string') {
                const resume = new URL(draft.resume);
                const discard = new URL(draft.reset);
                if (resume.origin === location.origin && discard.origin === location.origin) {
                    history.replaceState(history.state, '', resume);
                    if (reset) reset.href = discard.href;
                }
            }
            const messages = Array.isArray(result.messages) ? result.messages : [result.messages];
            errors.textContent = messages.filter(message => typeof message === 'string').join(' ') || form.dataset.errorMessage;
        } catch {
            errors.textContent = form.dataset.errorMessage;
        } finally {
            if (!submitted) {
                status.textContent = '';
                errors.hidden = false;
                errors.focus();
                saving = save.disabled = false;
            }
        }
    });
})();
