/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const dialog = document.querySelector('[data-product-category-dialog]');
    if (!dialog) return;
    const editor = dialog.closest('[data-product-editor]');
    const open = editor.querySelector('[data-product-category-open]');
    const close = dialog.querySelector('[data-product-category-close]');
    const productField = document.getElementById(dialog.dataset.target);
    const form = dialog.querySelector('[data-product-category-form]');
    const parent = form.elements.namedItem('parent');
    const status = form.querySelector('[data-product-category-status]');
    const save = form.querySelector('button[type="submit"]');
    const formKey = window.hyvaAdminUtils.formKey(productField);
    const defaults = window.hyvaAdminUtils.json(dialog, 'defaults', {});
    let pending = false;

    function message(text = '', error = false) {
        status.textContent = text;
        status.hidden = !text;
        status.toggleAttribute('data-error', error);
        if (error) status.scrollIntoView({block: 'nearest'});
    }

    function appendDefaults(data, values, prefix = '') {
        for (const [key, value] of Object.entries(values)) {
            const name = prefix ? `${prefix}[${key}]` : key;
            if (value === null) continue;
            if (typeof value === 'object') appendDefaults(data, value, name);
            else if (!data.has(name)) data.set(name, value);
        }
    }

    function messages(result) {
        if (typeof result?.messages !== 'string') return '';
        const markup = document.createElement('template');
        markup.innerHTML = result.messages;
        return markup.content.textContent.trim();
    }

    open.addEventListener('click', () => {
        if (productField.matches(':disabled')) return;
        form.reset();
        message();
        dialog.showModal();
    });
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (pending) event.preventDefault(); });
    dialog.addEventListener('invalid', event => { event.target.closest('details')?.setAttribute('open', ''); }, true);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (pending) return;
        const body = new FormData(form);
        appendDefaults(body, defaults);
        body.set('form_key', formKey);
        const path = parent.selectedOptions[0].textContent.trim();
        pending = close.disabled = save.disabled = true;
        message(dialog.dataset.saving);
        try {
            const response = await fetch(form.action, {
                mode: 'same-origin', redirect: 'error', method: 'POST', body, signal: AbortSignal.timeout(30000),
                headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'},
            });
            const result = response.ok ? await response.json() : null;
            const {entity_id: id, name} = result?.category ?? {};
            if (result?.error !== false || !/^[1-9]\d*$/.test(String(id)) || typeof name !== 'string' || !name) {
                message(messages(result) || dialog.dataset.error, true);
                return;
            }
            const label = `${path} / ${name}`;
            productField.add(new Option(label, id, false, true));
            parent.add(new Option(label, id));
            productField.dispatchEvent(new Event('change', {bubbles: true}));
            dialog.close();
        } catch {
            message(dialog.dataset.error, true);
        } finally {
            pending = close.disabled = save.disabled = false;
        }
    });
})();
