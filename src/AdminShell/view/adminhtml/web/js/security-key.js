/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-admin-security-key]');
    if (!form) return;

    const submit = form.querySelector('[type="submit"]');
    const status = form.querySelector('[role="status"]');
    const error = form.querySelector('[role="alert"]');
    const success = new URL(form.dataset.successUrl, location.href);
    const action = new URL(form.action, location.href);
    const enrollment = form.hasAttribute('data-security-key-enrollment');
    const method = enrollment ? 'create' : 'get';
    action.searchParams.set('isAjax', 'true');

    if (!window.isSecureContext || !window.PublicKeyCredential || !navigator.credentials?.[method]) {
        error.textContent = form.dataset.unsupported;
        error.hidden = false;
        return;
    }

    const publicKey = JSON.parse(form.dataset.publicKey);
    publicKey.challenge = Uint8Array.from(publicKey.challenge);
    if (enrollment) {
        publicKey.user.id = Uint8Array.from(publicKey.user.id);
    } else {
        publicKey.allowCredentials = publicKey.allowCredentials.map(credential => ({
            ...credential,
            id: Uint8Array.from(credential.id),
        }));
    }

    function base64(buffer) {
        let binary = '';
        for (const byte of new Uint8Array(buffer)) binary += String.fromCharCode(byte);
        return window.btoa(binary);
    }

    submit.disabled = false;
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled) return;

        submit.disabled = true;
        status.textContent = form.dataset.waiting;
        status.hidden = false;
        error.hidden = true;

        let failure = form.dataset.error;
        try {
            if (action.origin !== location.origin || success.origin !== location.origin) {
                throw new Error('Unexpected admin origin');
            }
            const credential = await navigator.credentials[method]({ publicKey });
            const clientDataJSON = new TextDecoder().decode(credential.response.clientDataJSON);
            const clientData = JSON.parse(clientDataJSON);
            const body = new URLSearchParams(new FormData(form));
            const responseField = 'publicKeyCredential[response]';
            body.set('publicKeyCredential[id]', base64(credential.rawId));
            if (enrollment) {
                body.set(`${responseField}[attestationObject]`, base64(credential.response.attestationObject));
            } else {
                body.set('publicKeyCredential[type]', credential.type);
                body.set(`${responseField}[authenticatorData]`, base64(credential.response.authenticatorData));
                body.set(`${responseField}[clientDataJSON]`, clientDataJSON);
                body.set(`${responseField}[signature]`, base64(credential.response.signature));
            }
            for (const [name, value] of Object.entries(clientData)) {
                if (['string', 'boolean', 'number'].includes(typeof value)) {
                    body.set(`${responseField}[clientData][${name}]`, String(value));
                }
            }

            const response = await fetch(action, {
                method: 'POST', body, credentials: 'same-origin', mode: 'same-origin', redirect: 'error',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (response.ok && (await response.json()).success === true) {
                location.assign(success);
                return;
            }
        } catch (exception) {
            if (exception.name === 'AbortError' || exception.name === 'NotAllowedError') {
                failure = form.dataset.cancelled;
            }
        }

        status.hidden = true;
        error.textContent = failure;
        error.hidden = false;
        submit.disabled = false;
        submit.focus();
    });
})();
