/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    function bindAction(row, widget) {
        const button = row.querySelector('[data-config-form-action], [data-config-test-connection]');
        const status = row.querySelector('[data-config-test-result]');
        if (!button || !status) return;
        const form = button.form;
        const formKey = form?.elements.namedItem('form_key');
        if (!formKey) {
            button.disabled = true;
            return;
        }
        const formAction = widget.kind === 'formAction';

        button.addEventListener('click', async () => {
            if (button.disabled) {
                return;
            }

            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            status.textContent = '';
            let message = widget.failure;
            try {
                const url = new URL(widget.url, document.baseURI);
                if (url.origin !== window.location.origin) {
                    return;
                }
                const body = new URLSearchParams({ form_key: formKey.value });
                for (const [name, id] of Object.entries(widget.fields)) {
                    if (name === 'form_key') continue;
                    const input = document.getElementById(id);
                    if (formAction && (input?.form !== form || input.matches(':disabled'))) continue;
                    body.set(name, input?.form === form ? input.value : '');
                }
                for (const [name, required] of Object.entries(widget.requiredFields ?? {})) {
                    if (!body.get(name)) {
                        message = required;
                        return;
                    }
                }
                const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
                if (formAction) headers['X-Hyva-Config-Action'] = '1';
                const response = await fetch(url, {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    redirect: 'error',
                    headers,
                });
                const result = await response.json();
                if (response.ok && (formAction ? result.success === true : result.success)) {
                    message = widget.success;
                    if (typeof result.message === 'string') status.textContent = result.message;
                } else if (typeof result.errorMessage === 'string') {
                    status.textContent = result.errorMessage;
                } else if (formAction && typeof result.message === 'string') {
                    status.textContent = result.message;
                }
            } catch {
                // Keep the translated failure message when the endpoint is unavailable.
            } finally {
                if (formAction) {
                    status.textContent ||= message;
                } else {
                    button.textContent = message;
                }
                button.disabled = false;
                button.removeAttribute('aria-busy');
            }
        });
    }

    for (const row of document.querySelectorAll('[data-config-widget]')) {
        const widget = JSON.parse(row.dataset.configWidget);
        if (widget.kind === 'searchConnection' || widget.kind === 'formAction') {
            bindAction(row, widget);
        } else if (widget.kind === 'categoryRewrites') {
            const control = row.querySelector('[data-config-input]');
            control.addEventListener('change', () => {
                if (control.value === '0' && !window.confirm(widget.confirm)) {
                    control.value = '1';
                }
            });
        }
    }
})();
