/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/* Composer (Hum Backstage): a bar that floats at the bottom of the Stage, centred or bottom right (Appearance).
   It tucks into a pill and stays tucked across pages until it's opened; Ctrl J (⌘ J on a Mac) toggles it, and
   opens it even when Appearance hides it. Sending dispatches a cancelable hyva-admin:composer-submit event for an
   assistant to handle; when nothing handles it, Quick Search opens with the text. Toasts rise above it. */
(() => {
    'use strict';

    const root = document.documentElement;
    const composer = document.querySelector('[data-admin-composer]');
    if (!composer) return;

    const form = composer.querySelector('[data-admin-composer-form]');
    const field = composer.querySelector('[data-admin-composer-field]');
    const send = composer.querySelector('[data-admin-composer-send]');
    const tuck = composer.querySelector('[data-admin-composer-tuck]');
    const pill = composer.querySelector('[data-admin-composer-pill]');
    const key = composer.querySelector('[data-admin-composer-key]');
    const scope = document.querySelector('meta[name="hyva-admin-appearance-scope"]')?.content;
    const storageKey = scope ? `hyva-admin:composer:${scope}` : null;
    const mac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
    if (key && mac) key.textContent = '⌘ J';

    let summoned = false;

    function readState() {
        try {
            const saved = storageKey ? localStorage.getItem(storageKey) : null;
            if (saved === 'open' || saved === 'tucked') return saved;
        } catch {
            // Fall back to the Appearance setting.
        }
        return window.hyvaAdminAppearance?.get('composerTucked') ? 'tucked' : 'open';
    }

    function saveState(value) {
        try {
            if (storageKey) localStorage.setItem(storageKey, value);
        } catch {
            // The state still applies on this page.
        }
    }

    let state = readState();

    function enabled() {
        return root.dataset.composer !== 'off';
    }

    function render() {
        const shown = enabled() || summoned;
        composer.hidden = !shown;
        composer.dataset.state = state;
        form.hidden = state !== 'open';
        pill.hidden = state !== 'tucked';
        // Toasts read this to sit 12px above the bar or the pill.
        if (shown) root.dataset.composerShown = state === 'open' ? 'bar' : 'pill';
        else delete root.dataset.composerShown;
    }

    function setState(value, focus) {
        state = value;
        saveState(value);
        render();
        if (focus) (value === 'open' ? field : pill).focus({ preventScroll: true });
    }

    function syncSend() {
        send.disabled = field.value.trim() === '';
    }

    // Buttons don't take focus on click, so the bar never changes width under the pointer.
    composer.addEventListener('mousedown', event => {
        if (event.target.closest('button')) event.preventDefault();
    });
    field.addEventListener('input', syncSend);
    tuck.addEventListener('click', () => setState('tucked', true));
    pill.addEventListener('click', () => setState('open', true));
    form.addEventListener('submit', event => {
        event.preventDefault();
        const text = field.value.trim();
        if (!text) return;
        const handled = !composer.dispatchEvent(new CustomEvent('hyva-admin:composer-submit', {
            bubbles: true, cancelable: true, detail: { text, url: location.href },
        }));
        if (!handled) {
            document.dispatchEvent(new CustomEvent('hyva-admin:quick-search-open', { cancelable: true, detail: { term: text } }));
        }
        field.value = '';
        syncSend();
    });
    document.addEventListener('keydown', event => {
        if (event.repeat || event.isComposing || event.defaultPrevented || event.altKey || event.shiftKey
            || (!event.metaKey && !event.ctrlKey) || event.key.toLowerCase() !== 'j') return;
        if (document.querySelector('dialog[open]')) return;
        event.preventDefault();
        if (!enabled() && !summoned) {
            summoned = true;
            setState('open', true);
        } else if (state === 'open' && composer.contains(document.activeElement)) {
            setState('tucked', true);
        } else {
            setState('open', true);
        }
    });
    field.addEventListener('keydown', event => {
        if (event.key === 'Escape' && summoned && !enabled()) {
            summoned = false;
            render();
        }
    });
    window.addEventListener('hyva-admin-appearance-change', render);
    window.addEventListener('storage', event => {
        if (event.key !== storageKey) return;
        state = readState();
        render();
    });

    syncSend();
    render();
})();
