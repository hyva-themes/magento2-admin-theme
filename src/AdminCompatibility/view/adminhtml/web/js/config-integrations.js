/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const root = document.querySelector('[data-validation-messages]');
    if (!root) {
        return;
    }

    function bindTwoFactorProviders(row, widget) {
        const control = row.querySelector('select[data-config-input]');
        if (!control?.form) {
            return;
        }
        const selection = () => Array.from(control.selectedOptions, option => option.value);
        const initial = selection();
        const duoFields = widget.duoFields.map(id => document.getElementById(id)).filter(Boolean);
        const updateDuoFields = () => {
            const required = selection().includes('duo_security');
            for (const field of duoFields) {
                field.required = required;
            }
        };

        updateDuoFields();
        control.addEventListener('change', updateDuoFields);
        control.form.addEventListener('submit', event => {
            if (control.disabled || !initial.length || selection().some(value => initial.includes(value))) {
                return;
            }
            if (!window.confirm(widget.confirm)) {
                event.preventDefault();
                event.stopImmediatePropagation();
                for (const option of control.options) {
                    option.selected = initial.includes(option.value);
                }
                control.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }, { capture: true });
    }

    function bindPageBuilderEnabled(row, widget) {
        const control = row.querySelector('[data-config-input]');
        if (control?.value === '1') {
            control.addEventListener('change', () => {
                if (control.value === '0' && !window.confirm(widget.confirm)) {
                    control.value = '1';
                }
            });
        }
    }

    function bindGoogleMapsKey(row, widget) {
        const source = document.getElementById(widget.source);
        const button = row.querySelector('[data-config-test-maps-key]');
        const status = row.querySelector('[data-config-maps-key-result]');
        const formKey = button?.form?.elements.namedItem('form_key');
        if (!source || !formKey || !status || !widget.url) {
            return;
        }
        const url = new URL(widget.url, document.baseURI);
        if (url.origin !== window.location.origin) {
            return;
        }

        let pending = null;
        function resetStatus() {
            pending?.abort();
            pending = null;
            status.textContent = '';
            button.removeAttribute('aria-busy');
            button.disabled = !source.value.trim();
        }

        resetStatus();
        source.addEventListener('input', resetStatus);
        source.addEventListener('change', resetStatus);
        button.addEventListener('click', async () => {
            const request = new AbortController();
            pending = request;
            status.textContent = '';
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');

            let message = widget.invalid;
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    redirect: 'error',
                    signal: request.signal,
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: new URLSearchParams({ form_key: formKey.value, googleMapsApiKey: source.value }),
                });
                if (response.ok && (await response.json()).success) {
                    message = widget.valid;
                }
            } catch {
                // Use the translated failure message when the validation endpoint is unavailable.
            } finally {
                if (pending === request) {
                    resetStatus();
                    status.textContent = message;
                }
            }
        });
    }

    function bindPaypalButtonLabel(row, widget) {
        const label = row.querySelector('select[data-config-input]');
        const funding = document.getElementById(widget.fundingId);
        if (!label || !funding) {
            return;
        }

        const update = (addCredit) => {
            const creditLabel = [...label.options].find(option => option.value === 'credit');
            const creditFunding = [...funding.options].find(option => option.value === 'CREDIT');
            if (!creditFunding || creditFunding.selected) {
                const previous = label.value;
                creditLabel?.remove();
                if (label.value !== previous) label.dispatchEvent(new Event('change', { bubbles: true }));
            } else if (addCredit && !creditLabel) {
                label.add(new Option(widget.creditLabel, 'credit'));
            }
        };
        update(false);
        if (widget.canAddCredit) {
            funding.addEventListener('change', () => update(true));
        }
    }

    const widgets = {
        twoFactorProviders: bindTwoFactorProviders,
        pageBuilderEnabled: bindPageBuilderEnabled,
        googleMapsKey: bindGoogleMapsKey,
        paypalButtonLabel: bindPaypalButtonLabel,
    };
    for (const row of root.querySelectorAll('[data-config-widget]')) {
        const widget = JSON.parse(row.dataset.configWidget);
        if (Object.hasOwn(widgets, widget.kind)) {
            widgets[widget.kind](row, widget);
        }
    }
})();
