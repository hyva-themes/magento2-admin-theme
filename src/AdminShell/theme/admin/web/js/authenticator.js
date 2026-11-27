/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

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
