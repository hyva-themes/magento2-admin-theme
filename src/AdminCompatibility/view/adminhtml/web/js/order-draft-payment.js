/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const root = document.querySelector('[data-order-payment]');
    if (!root) return;

    const status = root.querySelector('[data-order-payment-status]');
    let pending = false;

    function announce(message, error = false) {
        status.textContent = message;
        status.classList.toggle('text-danger', error);
        status.classList.toggle('text-muted', !error);
    }

    function sync() {
        for (const balance of root.querySelectorAll('[data-order-payment-balance] input[type="checkbox"]')) {
            balance.disabled = pending;
        }
        const form = root.querySelector('[data-order-payment-form]');
        if (!form) return;
        const method = form.querySelector('input[type="radio"]:checked')?.value;
        let field;
        for (const details of form.querySelectorAll('[data-payment-details]')) {
            details.hidden = details.dataset.paymentDetails !== method;
            const control = details.querySelector('[data-payment-saved-value]');
            if (!control) continue;
            control.disabled = details.hidden;
            if (!details.hidden) field = control;
        }
        form.querySelector('button[type="submit"]').disabled = !method || pending;
        form.querySelector('fieldset').disabled = pending;
        const ready = Boolean(method && method === form.dataset.savedMethod
            && (!field || (field.value.trim() && field.value === field.dataset.paymentSavedValue)));
        root.querySelector('[data-order-payment-next]').hidden = !ready;
    }

    root.addEventListener('input', event => {
        if (event.target.closest('[data-order-payment-form]')) sync();
    });

    // Magento saves store credit and reward points as soon as their checkbox changes.
    root.addEventListener('change', event => {
        const balance = event.target.closest('[data-order-payment-balance]');
        if (balance && !pending) balance.requestSubmit();
    });

    root.addEventListener('submit', async event => {
        const form = event.target.closest('[data-order-payment-form], [data-order-payment-balance]');
        if (!form) return;
        event.preventDefault();
        if (pending) return;

        const data = new URLSearchParams(new FormData(form));
        pending = true;
        root.setAttribute('aria-busy', 'true');
        sync();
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
            const message = parser.parseFromString(result.message, 'text/html').querySelector('.message-error, .message-warning, .error');
            if (message) {
                announce(message.textContent.trim() || root.dataset.error, true);
                return;
            }
            const page = await window.hyvaAdminUtils.get(location.href, null, { as: 'text', ajax: false, timeout: 0 });
            const next = parser.parseFromString(page, 'text/html').querySelector('[data-order-payment]');
            if (!next || next.dataset.quoteToken !== root.dataset.quoteToken) {
                location.reload();
                return;
            }
            const panelSelector = '[data-order-payment-panel]';
            const previous = root.querySelector(panelSelector);
            const panel = next.querySelector(panelSelector);
            previous.dispatchEvent(new CustomEvent('hyva:admin-picker:unmounting', { bubbles: true }));
            previous.replaceWith(panel);
            panel.dispatchEvent(new CustomEvent('hyva:admin-picker:mounted', { bubbles: true }));
            const nextSelector = '[data-order-payment-next]';
            root.querySelector(nextSelector).replaceWith(next.querySelector(nextSelector));
            if (form.matches('[data-order-payment-balance]')) {
                announce(root.dataset.balanceSaved);
                return;
            }
            const saved = root.querySelector('[data-order-payment-next]:not([hidden])');
            announce(saved ? root.dataset.saved : root.dataset.error, !saved);
            saved?.focus({ preventScroll: true });
        } catch {
            announce(root.dataset.error, true);
        } finally {
            pending = false;
            root.removeAttribute('aria-busy');
            sync();
        }
    });

    sync();
})();
