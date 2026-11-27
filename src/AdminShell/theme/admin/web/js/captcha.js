/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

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
