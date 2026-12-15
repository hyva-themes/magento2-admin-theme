/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const settings = document.querySelector('[data-admin-account]');
    const form = settings?.closest('form');
    if (!form) return;

    const password = form.elements.namedItem('password');
    const confirmation = form.elements.namedItem('password_confirmation');
    const minimum = Number(settings.dataset.passwordMinimum);

    function validate() {
        const value = password.value;
        const adequate = value === '' || (value.trim().length >= minimum && /[a-z]/i.test(value) && /\d/.test(value));
        password.setCustomValidity(adequate ? '' : settings.dataset.passwordMessage);
        confirmation.setCustomValidity(value === confirmation.value ? '' : settings.dataset.confirmationMessage);
    }

    // Any edit marks the form's data-leave-guard, so leave-guard.js asks before the page is left; Reset puts it back.
    const edited = () => {
        if (!form.hasAttribute('data-dirty')) form.setAttribute('data-dirty', '');
    };

    form.addEventListener('input', validate);
    form.addEventListener('input', edited);
    form.addEventListener('change', edited);
    // The fields hold their restored values only after the reset listeners (and their microtasks) have run.
    form.addEventListener('reset', () => setTimeout(() => {
        validate();
        form.removeAttribute('data-dirty');
    }));
    form.addEventListener('submit', event => {
        validate();
        if (!form.reportValidity()) event.preventDefault();
    });
})();
