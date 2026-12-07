/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Scripts for the sign-in, password and two-step verification pages. Hand-written, not compiled; every section only
 * runs when its form is on the page. Published as pub/static/scripts.js (see Hyva\AdminShell\Model\LoginAssets),
 * without the comments at the top of this file.
 */

// Sign-in: show or hide the password.
(() => {
    const reveal = document.querySelector('[data-password-reveal]');
    if (!reveal) return;

    const password = document.getElementById(reveal.getAttribute('aria-controls'));
    const showLabel = reveal.getAttribute('aria-label');
    if (reveal.form.querySelector('.message-error')) password.setAttribute('aria-invalid', 'true');
    reveal.hidden = false;
    reveal.addEventListener('click', () => {
        const show = password.type === 'password';
        password.type = show ? 'text' : 'password';
        reveal.setAttribute('aria-pressed', String(show));
        reveal.setAttribute('aria-label', show ? reveal.dataset.hideLabel : showLabel);
        password.focus();
    });
})();

// New password: the confirmation must match.
(() => {
    const form = document.getElementById('reset-password-form');
    if (!form) return;

    const password = form.elements.namedItem('password');
    const confirmation = form.elements.namedItem('confirmation');
    form.addEventListener('input', () => confirmation.setCustomValidity(''));
    form.addEventListener('submit', event => {
        if (password.value === confirmation.value) return;

        event.preventDefault();
        confirmation.setCustomValidity(form.dataset.mismatch);
        confirmation.reportValidity();
    });
})();

// CAPTCHA: refresh the image.
(() => {
    const challenge = document.querySelector('[data-captcha]');
    if (!challenge) return;

    const refresh = challenge.querySelector('[data-captcha-refresh]');
    const image = challenge.querySelector('[data-captcha-image]');
    const input = challenge.querySelector('[data-captcha-value]');
    const status = challenge.querySelector('[data-captcha-status]');
    const key = input.form.elements.namedItem('form_key');
    refresh.hidden = false;
    refresh.addEventListener('click', async () => {
        refresh.disabled = true;
        status.textContent = '';
        try {
            const response = await fetch(challenge.dataset.refreshUrl, {
                method: 'POST', credentials: 'same-origin', mode: 'same-origin', redirect: 'error',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams({ formId: challenge.dataset.formId, form_key: key.value }),
            });
            if (!response.ok) throw new Error();
            const result = await response.json();
            if (result.error || typeof result.imgSrc !== 'string' || !result.imgSrc) throw new Error();

            const source = new URL(result.imgSrc, image.src);
            if (!['https:', 'http:'].includes(source.protocol) || source.origin !== new URL(image.src).origin) throw new Error();
            image.src = source.href;
            input.value = '';
            input.focus();
        } catch {
            status.textContent = challenge.dataset.refreshError;
        } finally {
            refresh.disabled = false;
        }
    });
})();

// reCAPTCHA: render the challenge and add its token to the form.
(() => {
    const container = document.querySelector('[data-sign-in-recaptcha]');
    const form = container?.closest('form');
    if (!form) return;

    const { invisible, rendering: { hl, ...options } } = JSON.parse(container.dataset.signInRecaptcha);
    const widget = container.querySelector('[data-recaptcha-widget]');
    const message = container.querySelector('[data-recaptcha-message]');
    let widgetId;
    let token = '';
    let pending;
    let submitted;
    let unavailable = false;
    let needsReset = false;

    function report(text) {
        message.textContent = text;
        message.hidden = !text;
    }

    function fail(text) {
        pending = null;
        token = '';
        needsReset = true;
        report(text);
    }

    function markUnavailable() {
        unavailable = true;
        fail(container.dataset.challengeUnavailable);
    }

    function resetWidget() {
        window.grecaptcha.reset(widgetId);
        needsReset = false;
    }

    function complete(value) {
        if (!value || (invisible && !pending)) return;
        token = value;
        needsReset = false;
        report('');
        if (pending) {
            const { submitter } = pending;
            pending = null;
            setTimeout(() => {
                if (token === value) form.requestSubmit(submitter?.form === form ? submitter : undefined);
            }, 0);
        }
    }

    async function execute() {
        const submission = pending;
        try {
            if (needsReset) resetWidget();
            const value = await window.grecaptcha.execute(widgetId);
            if (pending === submission && typeof value === 'string') complete(value);
        } catch {
            if (pending === submission) fail(container.dataset.challengeFailed);
        }
    }

    form.addEventListener('submit', event => {
        if (submitted && !submitted.defaultPrevented) {
            event.preventDefault();
            return;
        }
        if (token) {
            submitted = event;
            return;
        }
        event.preventDefault();
        if (unavailable) {
            report(container.dataset.challengeUnavailable);
        } else if (!invisible) {
            if (needsReset && widgetId !== undefined) resetWidget();
            report(container.dataset.challengeRequired);
        } else if (!pending) {
            report('');
            pending = { submitter: event.submitter };
            if (widgetId !== undefined) execute();
        }
    });

    form.addEventListener('formdata', event => {
        if (token) event.formData.set('g-recaptcha-response', token);
    });

    const ready = 'loginRecaptchaReady';
    window[ready] = () => {
        clearTimeout(timeout);
        delete window[ready];
        unavailable = false;
        try {
            widgetId = window.grecaptcha.render(widget, {
                ...options,
                callback: complete,
                'expired-callback': () => fail(container.dataset.challengeFailed),
                'error-callback': () => fail(container.dataset.challengeFailed),
            });
            report('');
            if (pending) execute();
        } catch {
            markUnavailable();
        }
    };

    window.addEventListener('pageshow', event => {
        if (!event.persisted || widgetId === undefined) return;
        submitted = null;
        fail('');
        resetWidget();
    });

    const api = new URL('https://www.google.com/recaptcha/api.js');
    api.searchParams.set('onload', ready);
    api.searchParams.set('render', 'explicit');
    if (hl) api.searchParams.set('hl', hl);
    const script = document.createElement('script');
    script.async = true;
    script.src = api.href;
    const timeout = setTimeout(markUnavailable, 15000);
    script.addEventListener('error', () => {
        clearTimeout(timeout);
        markUnavailable();
    }, { once: true });
    document.head.append(script);
})();

// Authenticator app: one box per digit and inline verification.
(() => {
    const form = document.querySelector('[data-admin-authenticator]');
    if (!form) return;

    const input = form.elements.namedItem('tfa_code');
    const submit = form.querySelector('[type="submit"]');
    const error = form.querySelector('[role="alert"]');
    const confirm = submit.textContent;
    const success = new URL(form.dataset.successUrl, location.href);
    const action = new URL(form.action, location.href);
    action.searchParams.set('isAjax', 'true');

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled) return;

        submit.disabled = true;
        submit.textContent = form.dataset.waiting;
        input.readOnly = true;
        error.hidden = true;
        error.textContent = '';
        input.removeAttribute('aria-invalid');

        let message = form.dataset.verificationError;
        try {
            if (success.origin !== location.origin) throw new Error('Unexpected admin origin');
            const response = await fetch(action, {
                method: 'POST', body: new URLSearchParams(new FormData(form)),
                credentials: 'same-origin', mode: 'same-origin', redirect: 'error',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error('Could not verify the authenticator code');
            const result = await response.json();
            if (result.success === true) {
                location.assign(success);
                return;
            }
            if (typeof result.message === 'string' && result.message !== '') {
                message = result.message;
                input.value = '';
                input.setAttribute('aria-invalid', 'true');
            }
        } catch {
            // The code stays available when a request could not be completed.
        }

        error.textContent = message;
        error.hidden = false;
        input.readOnly = false;
        submit.disabled = false;
        submit.textContent = confirm;
        input.focus();
    });

    // Six boxes for the 6-digit code, kept in step with the real tfa_code field the server reads.
    const code = input;
    const otp = form.querySelector('[data-login-otp]');
    if (!otp) return;
    const boxes = [...otp.querySelectorAll('input')];
    code.hidden = true;
    otp.hidden = false;
    const sync = () => { code.value = boxes.map(box => box.value).join(''); };
    const fill = (digits, start = 0) => {
        digits.replace(/\D/g, '').slice(0, boxes.length - start).split('').forEach((digit, index) => {
            boxes[start + index].value = digit;
        });
        sync();
        const next = boxes.find(box => box.value === '') ?? boxes.at(-1);
        next.focus();
        if (code.value.length === boxes.length) code.form.requestSubmit();
    };
    boxes.forEach((box, index) => {
        box.addEventListener('input', () => {
            otp.removeAttribute('data-invalid');
            const value = box.value;
            box.value = '';
            fill(value, index);
        });
        box.addEventListener('keydown', event => {
            if (event.key === 'Backspace' && box.value === '' && index > 0) {
                boxes[index - 1].value = '';
                boxes[index - 1].focus();
                sync();
                event.preventDefault();
            } else if (event.key === 'ArrowLeft' && index > 0) {
                boxes[index - 1].focus();
            } else if (event.key === 'ArrowRight' && index < boxes.length - 1) {
                boxes[index + 1].focus();
            }
        });
        box.addEventListener('paste', event => {
            event.preventDefault();
            fill(event.clipboardData.getData('text'), index);
        });
    });
    if (code.hasAttribute('autofocus')) boxes[0].focus();

    // authenticator.js marks the code invalid and clears it after a wrong code: show that on the boxes.
    new MutationObserver(() => {
        boxes.forEach(box => { box.readOnly = code.readOnly; });
        if (code.getAttribute('aria-invalid') !== 'true') return;
        code.removeAttribute('aria-invalid');
        boxes.forEach(box => { box.value = ''; });
        otp.removeAttribute('data-invalid');
        void otp.offsetWidth;
        otp.setAttribute('data-invalid', '');
        boxes[0].focus();
    }).observe(code, { attributes: true, attributeFilter: ['aria-invalid', 'readonly'] });
})();

// Security key: WebAuthn sign-in and registration.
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
