/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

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
