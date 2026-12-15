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

    /*
     * The form's data-leave-guard carries data-dirty while a value differs from the one the page loaded with, so
     * leave-guard.js asks before the page is left. The current password only confirms a save and is left out, and so
     * is a field a password manager filled in (until it is edited). A refused save's draft (data-dirty printed by the
     * server) stays unsaved until it is saved or reset.
     */
    const drafted = form.hasAttribute('data-dirty');
    const autofilled = field => {
        for (const selector of [':autofill', ':-webkit-autofill']) {
            try {
                return field.matches(selector);
            } catch {
                // This browser spells the selector the other way.
            }
        }
        return false;
    };
    const fields = () => [...form.elements].filter(field => field.name && field.name !== 'current_password' && !field.disabled
        && !['button', 'submit', 'reset', 'file'].includes(field.type));
    const valueOf = field => {
        if (field.type === 'checkbox' || field.type === 'radio') return String(field.checked);
        if (field.type === 'select-multiple') return [...field.selectedOptions].map(option => option.value).join('\n');
        return field.value;
    };
    const initial = new Map(fields().map(field => [field, valueOf(field)]));
    const sync = () => {
        const dirty = drafted || fields().some(field => !autofilled(field) && initial.get(field) !== valueOf(field));
        if (form.hasAttribute('data-dirty') !== dirty) form.toggleAttribute('data-dirty', dirty);
    };

    form.addEventListener('input', validate);
    form.addEventListener('input', sync);
    form.addEventListener('change', sync);
    // The fields hold their restored values only after the reset listeners (and their microtasks) have run.
    form.addEventListener('reset', () => setTimeout(() => {
        validate();
        sync();
    }));
    form.addEventListener('submit', event => {
        validate();
        if (!form.reportValidity()) event.preventDefault();
    });
})();
