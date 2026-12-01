/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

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
