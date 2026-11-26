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
})();
