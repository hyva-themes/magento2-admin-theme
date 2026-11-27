/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const dialog = document.querySelector('[data-tracking-dialog]');
    if (!dialog || !dialog.showModal) return;
    const status = dialog.querySelector('[data-tracking-status]');
    const result = dialog.querySelector('[data-tracking-result]');
    const original = dialog.querySelector('[data-tracking-original]');
    const header = 'X-Hyva-Admin-Tracking';
    let opener;
    let request;

    document.addEventListener('click', async event => {
        const trigger = event.target.closest('a[data-tracking-details]');
        if (!trigger || event.defaultPrevented || dialog.open || event.button !== 0
            || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        if (!URL.canParse(trigger.dataset.trackingDetails, location.href)) return;
        const endpoint = new URL(trigger.dataset.trackingDetails, location.href);
        if (endpoint.origin !== location.origin) return;

        event.preventDefault();
        opener = trigger;
        original.href = trigger.href;
        result.replaceChildren();
        status.removeAttribute('data-error');
        status.textContent = dialog.dataset.loading;
        dialog.showModal();

        const pending = new AbortController();
        request = pending;
        try {
            const response = await fetch(endpoint, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', [header]: 'fragment' },
                mode: 'same-origin', cache: 'no-store', redirect: 'error',
                signal: AbortSignal.any([pending.signal, AbortSignal.timeout(15000)]),
            });
            if (!response.ok || response.headers.get(header) !== 'fragment') throw new Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const content = page.body.firstElementChild;
            if (!content?.matches('[data-tracking-details-content]')) throw new Error();
            if (request !== pending || !dialog.open) return;
            result.replaceChildren(content);
            status.textContent = '';
        } catch {
            if (request !== pending || !dialog.open) return;
            status.setAttribute('data-error', '');
            status.textContent = dialog.dataset.error;
        }
    });

    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        request?.abort();
        request = undefined;
        if (opener?.isConnected) opener.focus({ preventScroll: true });
    });
})();
