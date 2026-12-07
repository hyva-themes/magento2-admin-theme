/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.getElementById('hyva-admin-integration');
    if (!form) return;

    const error = form.querySelector('[data-integration-error]');
    const saveReview = form.querySelector('[data-integration-save-review]');
    const authorize = form.querySelector('[data-integration-authorize]');
    const dialog = document.querySelector('[data-integration-tokens]');
    const ajax = { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store', redirect: 'error' };

    function sameOrigin(value) {
        const url = new URL(value, location.href);
        if (url.origin !== location.origin) throw new Error('Unexpected integration origin');
        return url;
    }

    if (saveReview) {
        saveReview.hidden = false;
        saveReview.addEventListener('click', async () => {
            if (!form.reportValidity()) return;
            const save = form.querySelector('[data-legacy-save]');
            const blockSubmit = event => { event.preventDefault(); };
            form.addEventListener('submit', blockSubmit, true);
            saveReview.disabled = save.disabled = true;
            error.hidden = true;
            try {
                const body = new FormData(form);
                body.set('hyva_admin_integration_save_review', '1');
                const response = await fetch(sameOrigin(form.action), { ...ajax, method: 'POST', body });
                if (!response.ok) throw new Error('Integration save failed');
                const result = await response.json();
                if (!result._redirect && !result.reviewUrl) throw new Error('Missing integration review URL');
                // Saved: leave-guard.js lets the page go without asking.
                document.dispatchEvent(new Event('hyva:admin-editor:leave'));
                location.assign(sameOrigin(result._redirect || result.reviewUrl));
            } catch {
                error.hidden = false;
                form.removeEventListener('submit', blockSubmit, true);
                saveReview.disabled = save.disabled = false;
            }
        });
    }

    if (!authorize) return;
    if (authorize.dataset.integrationExchange) {
        const status = form.querySelector('[data-integration-exchange-status]');
        const errorMessage = error.textContent.trim();

        authorize.addEventListener('click', async () => {
            if (authorize.disabled) return;
            error.hidden = true;
            const popup = window.open('', '', 'popup,width=680,height=510');
            if (!popup) {
                error.textContent = status.dataset.popupBlocked;
                error.hidden = false;
                return;
            }

            authorize.disabled = true;
            status.textContent = status.dataset.pending;
            try {
                popup.opener = null;
                popup.document.body.textContent = status.dataset.pending;
                const exchange = sameOrigin(authorize.dataset.integrationAuthorize);
                const callback = sameOrigin(authorize.dataset.integrationCallback);
                const returnTo = sameOrigin(authorize.dataset.integrationReturn);
                exchange.searchParams.set('form_key', form.elements.namedItem('form_key').value);
                const response = await fetch(exchange, {
                    ...ajax,
                    headers: { ...ajax.headers, 'X-Hyva-Admin-Integration-Exchange': authorize.dataset.integrationExchange },
                });
                if (!response.ok) throw new Error('Integration exchange failed');
                const result = await response.json();
                if (result._redirect) {
                    popup.close();
                    location.assign(sameOrigin(result._redirect));
                    return;
                }

                const identity = new URL(result.identity_link_url);
                if (identity.href !== new URL(authorize.dataset.integrationIdentity).href
                    || identity.protocol !== 'https:' || identity.username || identity.password
                    || typeof result.oauth_consumer_key !== 'string' || !result.oauth_consumer_key
                ) {
                    throw new Error('Unexpected identity link');
                }
                identity.searchParams.set('oauth_consumer_key', result.oauth_consumer_key);
                identity.searchParams.set('success_call_back', callback.href);

                if (popup.closed) {
                    location.assign(returnTo);
                    return;
                }
                popup.location.replace(identity.href);
                status.textContent = status.dataset.signIn;
                const watch = setInterval(() => {
                    try {
                        if (!popup.closed && popup.location.href !== callback.href) return;
                    } catch {
                        return;
                    }
                    clearInterval(watch);
                    if (!popup.closed) popup.close();
                    location.assign(returnTo);
                }, 500);
            } catch {
                popup.close();
                status.textContent = '';
                error.textContent = errorMessage;
                error.hidden = false;
            }
        });
        return;
    }

    if (!dialog) return;
    const fields = [...dialog.querySelectorAll('[data-integration-token]')];
    authorize.addEventListener('click', async () => {
        authorize.disabled = true;
        error.hidden = true;
        try {
            const response = await fetch(sameOrigin(authorize.dataset.integrationAuthorize), ajax);
            if (!response.ok) throw new Error('Integration authorization failed');
            if (response.headers.get('content-type')?.includes('application/json')) {
                const result = await response.json();
                if (result._redirect) {
                    location.assign(sameOrigin(result._redirect));
                    return;
                }
                throw new Error('Missing integration authorization response');
            }
            const document = new DOMParser().parseFromString(await response.text(), 'text/html');
            const values = fields.map(field => document.getElementById('integration_token_' + field.dataset.integrationToken)?.value);
            if (values.some(value => !value)) throw new Error('Missing credentials');
            fields.forEach((field, index) => { field.value = values[index]; });
            dialog.showModal();
        } catch {
            error.hidden = false;
        }
    });
    dialog.querySelector('[data-integration-tokens-done]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        fields.forEach(field => { field.value = ''; });
        const target = sameOrigin(location.href);
        target.searchParams.delete('hyva_admin_integration_review');
        location.assign(target);
    });
})();
