/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const settings = document.querySelector('[data-variable-validate]');
    if (!settings) return;

    const form = settings.closest('form');
    const error = settings.querySelector('[data-variable-error]');
    const inherit = form.elements.namedItem('variable[use_default_value]');
    if (inherit) {
        const values = ['variable[html_value]', 'variable[plain_value]'].map(name => form.elements.namedItem(name));
        inherit.addEventListener('change', () => {
            for (const value of values) value.disabled = inherit.value === '1';
        });
    }

    const scope = settings.querySelector('[data-variable-scope]');
    if (scope) {
        const dialog = settings.querySelector('[data-variable-scope-dialog]');
        const original = scope.value;
        scope.addEventListener('change', () => {
            if (scope.value === original) return;
            if (dialog) requestAnimationFrame(() => dialog.showModal());
            else window.location.assign(scope.value);
        });
        if (dialog) {
            dialog.querySelectorAll('[data-variable-scope-cancel]').forEach(button => button.addEventListener('click', () => dialog.close()));
            dialog.querySelector('[data-variable-scope-accept]').addEventListener('click', () => {
                document.dispatchEvent(new Event('hyva:admin-editor:leave'));
                window.location.assign(scope.value);
            });
            dialog.addEventListener('close', () => {
                scope.value = original;
                scope.dispatchEvent(new Event('change', { bubbles: true }));
                scope.focus();
            });
        }
    }

    let validating = false;
    let approved = false;
    const serialize = () => new URLSearchParams(new FormData(form)).toString();
    function showError(message) {
        error.textContent = message || settings.dataset.variableValidationError;
        error.hidden = false;
        error.focus({ preventScroll: true });
        error.scrollIntoView({ block: 'center' });
    }

    form.addEventListener('submit', async event => {
        if (approved || event.defaultPrevented) return;
        event.preventDefault();
        if (validating) return;

        validating = true;
        error.hidden = true;
        form.setAttribute('aria-busy', 'true');
        const payload = serialize();
        try {
            const response = await fetch(settings.dataset.variableValidate, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
                redirect: 'error',
                body: payload,
            });
            if (!response.ok) throw new Error('Validation request failed');
            const result = await response.json();
            if (result.error !== false) {
                const messages = new DOMParser().parseFromString(result.html_message || '', 'text/html');
                showError(messages.querySelector('.message-error, .error-msg')?.textContent.trim());
                return;
            }
            if (serialize() !== payload) {
                showError(settings.dataset.variableChanged);
                return;
            }
            approved = true;
            form.requestSubmit(event.submitter || undefined);
        } catch {
            showError();
        } finally {
            form.removeAttribute('aria-busy');
            approved = false;
            validating = false;
        }
    });
})();
