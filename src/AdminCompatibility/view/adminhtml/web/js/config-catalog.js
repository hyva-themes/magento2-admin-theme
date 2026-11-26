(() => {
    function bindConnection(row, widget) {
        const button = row.querySelector('[data-config-test-connection]');
        const status = row.querySelector('[data-config-test-result]');
        const formKey = button.form?.elements.namedItem('form_key');
        if (!formKey) {
            button.disabled = true;
            return;
        }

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
                    body.set(name, document.getElementById(id)?.value ?? '');
                }
                const response = await fetch(url, {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    redirect: 'error',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const result = await response.json();
                if (response.ok && result.success) {
                    message = widget.success;
                } else if (typeof result.errorMessage === 'string') {
                    status.textContent = result.errorMessage;
                }
            } catch {
                // Keep the translated failure message when the endpoint is unavailable.
            } finally {
                button.textContent = message;
                button.disabled = false;
                button.removeAttribute('aria-busy');
            }
        });
    }

    for (const row of document.querySelectorAll('[data-config-widget]')) {
        const widget = JSON.parse(row.dataset.configWidget);
        if (widget.kind === 'searchConnection') {
            bindConnection(row, widget);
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
