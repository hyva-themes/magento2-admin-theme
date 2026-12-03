/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const panel = document.querySelector('[data-editor-recovery]');
    if (!panel || !window.crypto?.subtle) return;
    const form = panel.closest('form');
    const names = Object.entries(JSON.parse(panel.dataset.fields));
    if (!names.length) return;
    panel.dataset.recoveryReady = '';
    const storageKey = 'hyva-admin:pending-edit:' + panel.dataset.record;
    const keyBytes = Uint8Array.from(panel.dataset.key.match(/../g), hex => parseInt(hex, 16));
    const key = crypto.subtle.importKey('raw', keyBytes, 'AES-GCM', false, ['encrypt', 'decrypt']);
    const session = panel.dataset.session;
    const pending = new Map();
    let observer;

    function textControl(name) {
        const control = form.elements.namedItem(name);
        return control instanceof HTMLTextAreaElement || (control instanceof HTMLInputElement
            && ['text', 'number', 'date', 'url', 'email', 'search', 'tel'].includes(control.type)) ? control : null;
    }

    function encode(bytes) {
        let binary = '';
        for (let i = 0; i < bytes.length; i += 8192) binary += String.fromCharCode(...bytes.subarray(i, i + 8192));
        return btoa(binary);
    }

    const decode = value => Uint8Array.from(atob(value), char => char.charCodeAt(0));

    async function remember(afterSave) {
        await loaded;
        const changes = new Map(pending);
        for (const [name] of names) {
            const input = textControl(name);
            if (input && !input.matches(':disabled') && !input.readOnly && input.value !== input.defaultValue) {
                changes.set(name, {name, original: input.defaultValue, value: input.value});
            }
        }
        if (!changes.size) {
            sessionStorage.removeItem(storageKey);
            return;
        }
        const iv = crypto.getRandomValues(new Uint8Array(12));
        const data = new TextEncoder().encode(JSON.stringify([...changes.values()]));
        const sealed = await crypto.subtle.encrypt({name: 'AES-GCM', iv}, await key, data);
        sessionStorage.setItem(storageKey, JSON.stringify({
            session, afterSave, expires: Date.now() + 86400000, iv: encode(iv), ciphertext: encode(new Uint8Array(sealed)),
        }));
    }

    async function showRecovery() {
        const record = JSON.parse(sessionStorage.getItem(storageKey));
        if (!record || (record.afterSave && record.session === session) || record.expires <= Date.now()) return;
        const plain = await crypto.subtle.decrypt({name: 'AES-GCM', iv: decode(record.iv)}, await key, decode(record.ciphertext));
        const values = JSON.parse(new TextDecoder().decode(plain));
        const list = panel.querySelector('[data-recovery-values]');
        const labels = Object.fromEntries(names);
        const availability = new Map();
        const syncButtons = () => {
            for (const [input, {button, hint}] of availability) {
                const locked = input.readOnly || input.matches(':disabled');
                if (button.disabled !== locked) button.disabled = locked;
                if (hint) hint.hidden = !locked;
            }
        };
        for (const {name, value, original} of values) {
            const input = textControl(name);
            if (!input || !Object.hasOwn(labels, name) || input.value === value) continue;
            pending.set(name, {name, value, original});
            const row = panel.querySelector('template').content.firstElementChild.cloneNode(true);
            row.querySelector('[data-recovery-label]').textContent = labels[name];
            row.querySelector('[data-recovery-value]').textContent = value;
            if (input.value !== original) {
                const warning = row.querySelector('[data-recovery-warning]');
                warning.textContent = panel.dataset.changed;
                warning.hidden = false;
            }
            const apply = row.querySelector('[data-recovery-apply]');
            availability.set(input, {button: apply, hint: row.querySelector('[data-recovery-locked]')});
            apply.addEventListener('click', () => {
                if (input.readOnly || input.matches(':disabled')) return;
                input.dispatchEvent(new Event('hyva:admin-editor:recover-value'));
                input.value = value;
                input.dispatchEvent(new Event('input', {bubbles: true}));
                input.dispatchEvent(new Event('change', {bubbles: true}));
                row.remove();
                availability.delete(input);
                pending.delete(name);
                if (!list.childElementCount) dismiss();
            });
            list.append(row);
        }
        if (list.childElementCount) {
            syncButtons();
            observer = new MutationObserver(syncButtons);
            observer.observe(form, {attributes: true, subtree: true, attributeFilter: ['disabled', 'readonly']});
            panel.hidden = false;
        } else dismiss();
    }

    function dismiss() {
        panel.hidden = true;
        observer?.disconnect();
        pending.clear();
        sessionStorage.removeItem(storageKey);
    }

    panel.querySelector('[data-recovery-discard]').addEventListener('click', dismiss);
    for (const event of ['hyva:admin-product:prepare-save', 'hyva:admin-cms:prepare-save']) {
        form.addEventListener(event, e => e.detail.waitUntil(remember(true).catch(() => {})));
    }
    document.addEventListener('hyva:admin-session:before-login', e => e.detail.waitUntil(remember(false)));
    const loaded = showRecovery().catch(() => {});
})();
