/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const root = document.querySelector('[data-order-shipping]');
    if (!root) return;

    const status = root.querySelector('[data-order-shipping-status]');
    let pending = false;

    function disableActions() {
        for (const button of root.querySelectorAll('button[type="submit"]')) {
            button.disabled = pending;
        }
        root.setAttribute('aria-busy', String(pending));
    }

    function announce(message, error = false) {
        status.textContent = message;
        status.classList.toggle('text-danger', error);
        status.classList.toggle('text-muted', !error);
    }

    root.addEventListener('change', event => {
        const form = event.target.closest('[data-order-shipping-rates]');
        if (!form) return;
        const rate = form.querySelector('input[name="shipping_method"]:checked');
        const pickup = form.querySelector('[data-order-pickup-location]');
        const isPickup = rate?.hasAttribute('data-order-pickup-method');
        if (pickup) {
            form.querySelector('[data-order-pickup-panel]').hidden = !isPickup;
            pickup.disabled = !isPickup;
        }
        const matchesLocation = !isPickup || (pickup.value !== '' && pickup.selectedOptions[0]?.defaultSelected);
        root.querySelector('[data-order-shipping-continue]').hidden = !rate?.defaultChecked || !matchesLocation;
    });

    root.addEventListener('submit', async event => {
        const form = event.target.closest('[data-order-shipping-form]');
        if (!form) return;
        event.preventDefault();
        if (pending) return;

        const data = new URLSearchParams(new FormData(form));
        data.set('form_key', root.dataset.formKey);
        data.set('hyva_admin_order_quote', root.dataset.quoteToken);
        pending = true;
        disableActions();
        announce(root.dataset.working);

        try {
            let refused = false;
            const result = await window.hyvaAdminUtils.post(form.action, data, {ajax: false, timeout: 0, cache: 'no-store'})
                .catch(failure => {
                    if (!failure.response) throw failure;
                    refused = !failure.response.ok;
                    return failure.body;
                });
            if (refused || typeof result?.message !== 'string') {
                announce(typeof result?.error === 'string' ? result.error : root.dataset.error, true);
                return;
            }

            const parser = new DOMParser();
            const error = parser.parseFromString(result.message, 'text/html').querySelector('.message-error, .message-warning, .error');
            const page = await window.hyvaAdminUtils.get(location.href, null, { as: 'text', ajax: false, timeout: 0 });
            const next = parser.parseFromString(page, 'text/html').querySelector('[data-order-shipping]');
            if (!next || next.dataset.quoteToken !== root.dataset.quoteToken) {
                location.reload();
                return;
            }

            const panels = '[data-order-shipping-panels]';
            const previous = root.querySelector(panels);
            const replacement = next.querySelector(panels);
            previous.dispatchEvent(new Event('hyva:admin-picker:unmounting', { bubbles: true }));
            previous.replaceWith(replacement);
            replacement.dispatchEvent(new Event('hyva:admin-picker:mounted', { bubbles: true }));
            const continuation = '[data-order-shipping-continue]';
            root.querySelector(continuation).replaceWith(next.querySelector(continuation));
            const collecting = data.get('operation') === 'collect_shipping';
            const hasQuotes = Boolean(root.querySelector('[data-order-shipping-rates]'));
            announce(error?.textContent.trim() || (collecting ? (hasQuotes ? root.dataset.collected : root.dataset.empty) : root.dataset.saved),
                Boolean(error));
            const focus = collecting ? 'button[type="submit"]' : '[data-order-shipping-continue]:not([hidden])';
            root.querySelector(focus)?.focus({ preventScroll: true });
        } catch (error) {
            announce(root.dataset.error, true);
        } finally {
            pending = false;
            disableActions();
        }
    });

    disableActions();
})();
