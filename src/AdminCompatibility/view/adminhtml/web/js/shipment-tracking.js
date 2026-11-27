/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const panel = document.querySelector('[data-document-tracking]');
    if (!panel) return;

    const add = panel.querySelector('[data-shipment-track-add]');
    const dialog = panel.querySelector('[data-shipment-track-dialog]');
    const remove = dialog.querySelector('[data-shipment-track-remove-form]');
    const status = panel.querySelector('[data-shipment-track-status]');
    const error = panel.querySelector('[data-shipment-track-error]');
    const removeSelector = '[data-shipment-track-remove]';
    let trigger;
    let locked = false;

    function parse(html) {
        const fragment = document.createElement('template');
        fragment.innerHTML = html;
        return fragment.content;
    }

    function toggleControls(disabled) {
        for (const button of panel.querySelectorAll(`button[type="submit"], ${removeSelector}`)) {
            button.disabled = disabled;
            button.hidden = false;
        }
    }

    function showError(message) {
        error.textContent = message;
        error.hidden = false;
    }

    async function refreshTracks() {
        const response = await fetch(location.href, { cache: 'no-store', redirect: 'error', mode: 'same-origin' });
        if (!response.ok) throw new Error();

        const fresh = parse(await response.text()).querySelector('[data-document-tracking]');
        const list = fresh?.querySelector('[data-shipment-tracks]');
        if (fresh?.dataset.shipmentId !== panel.dataset.shipmentId || !list || list.querySelector('script, iframe, object, embed')) {
            throw new Error();
        }
        panel.querySelector('[data-shipment-tracks]').replaceWith(list);
    }

    if (add) {
        const carrier = add.elements.namedItem('carrier');
        carrier.addEventListener('change', () => {
            add.elements.namedItem('title').value = carrier.value === 'custom' ? '' : carrier.selectedOptions[0].text;
        });
        add.hidden = false;
    }
    toggleControls(false);

    panel.addEventListener('click', event => {
        if (event.target.closest('[data-shipment-track-cancel]')) {
            dialog.close();
            return;
        }
        const button = event.target.closest(removeSelector);
        if (!button || locked) return;

        trigger = button;
        remove.action = button.dataset.shipmentTrackRemove;
        dialog.showModal();
    });

    dialog.addEventListener('close', () => {
        if (!locked) trigger?.focus({ preventScroll: true });
    });

    panel.addEventListener('submit', async event => {
        const form = event.target;
        if (form !== add && form !== remove) return;
        event.preventDefault();
        if (locked || (form === remove && !dialog.open)) return;

        locked = true;
        const adding = form === add;
        const data = new FormData(form);
        toggleControls(true);
        panel.setAttribute('aria-busy', 'true');
        status.hidden = error.hidden = true;
        if (!adding) dialog.close();
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: new URLSearchParams(data), mode: 'same-origin', redirect: 'error',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error();
            if (response.headers.get('Content-Type')?.includes('application/json')) {
                const result = await response.json();
                if (!result.error || typeof result.message !== 'string') throw new Error();
                locked = false;
                showError(result.message);
                return;
            }

            // Magento returns legacy tracking HTML after saving. Read the refreshed native list separately.
            if (!parse(await response.text()).querySelector('#shipment_tracking_info')) throw new Error();
            await refreshTracks();
            if (adding) {
                form.reset();
                form.elements.namedItem('carrier').dispatchEvent(new Event('change', { bubbles: true }));
            }
            locked = false;
            status.textContent = adding ? panel.dataset.added : panel.dataset.removed;
            status.hidden = false;
        } catch {
            showError(panel.dataset.uncertain);
        } finally {
            toggleControls(locked);
            panel.removeAttribute('aria-busy');
            const next = adding ? add.elements.namedItem('number')
                : trigger?.isConnected && !locked ? trigger : panel.querySelector('h2');
            next.focus({ preventScroll: true });
        }
    });
})();
