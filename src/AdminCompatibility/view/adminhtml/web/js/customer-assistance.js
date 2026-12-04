/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    function bind(root) {
        const dialog = root.querySelector('[data-customer-assistance]');
        const open = root.querySelector('[data-customer-assistance-open]');
        if (!dialog || !open) return;

        const trigger = open.closest('[data-grid-action-scope]')?.querySelector('[data-grid-actions-trigger]') ?? open;
        const closers = [...dialog.querySelectorAll('[data-customer-assistance-close]')];
        const form = dialog.querySelector('[data-customer-assistance-form]');
        const error = dialog.querySelector('[data-customer-assistance-error]');
        let pending = false;

        open.addEventListener('click', () => {
            open.closest('[popover]')?.hidePopover();
            if (error) error.hidden = true;
            dialog.showModal();
        });
        closers.forEach(close => close.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('close', () => trigger.focus({preventScroll: true}));
        dialog.addEventListener('cancel', event => { if (pending) event.preventDefault(); });
        if (!form) return;

        const submit = form.querySelector('[type="submit"]');
        submit.disabled = false;
        const destination = new URL(form.action);
        const showError = message => {
            error.textContent = message;
            error.hidden = false;
        };

        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (pending || destination.origin !== location.origin) return;

            const storefront = window.open('about:blank', '_blank');
            if (!storefront) {
                showError(dialog.dataset.popupError);
                return;
            }
            storefront.opener = null;
            error.hidden = true;
            pending = submit.disabled = true;
            closers.forEach(close => { close.disabled = true; });
            form.setAttribute('aria-busy', 'true');
            let opened = false;
            try {
                const response = await fetch(destination, {
                    method: 'POST', credentials: 'same-origin', redirect: 'error',
                    headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                    body: new URLSearchParams(new FormData(form)),
                });
                const data = await response.json();
                if (response.ok && typeof data.redirectUrl === 'string' && !storefront.closed) {
                    const url = new URL(data.redirectUrl);
                    if (['http:', 'https:'].includes(url.protocol) && !url.username && !url.password) {
                        storefront.location.replace(url.href);
                        opened = true;
                        dialog.close();
                        return;
                    }
                }
                const messages = Array.isArray(data.messages) ? data.messages.filter(message => typeof message === 'string') : [];
                showError(messages.join(' ') || dialog.dataset.requestError);
            } catch {
                showError(dialog.dataset.requestError);
            } finally {
                if (!opened) storefront.close();
                form.removeAttribute('aria-busy');
                pending = submit.disabled = false;
                closers.forEach(close => { close.disabled = false; });
            }
        });
    }

    bind(document);
    document.addEventListener('hyva:admin-order:toolbar-updated', event => bind(event.target));
})();
