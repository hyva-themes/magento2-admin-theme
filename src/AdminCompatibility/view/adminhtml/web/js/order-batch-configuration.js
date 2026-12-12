/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const editor = document.querySelector('[data-order-products]');
    const dialog = editor?.querySelector('[data-order-batch-configuration-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const title = dialog.querySelector('[data-order-batch-configuration-title]');
    const status = dialog.querySelector('[data-order-batch-configuration-status]');
    const content = dialog.querySelector('[data-order-batch-configuration-content]');
    const original = dialog.querySelector('[data-order-batch-configuration-original]');
    const protectedFields = new Set(['form_key', 'hyva_admin_order_quote', 'operation', 'item_id']);
    let pending;
    let trigger;

    function restore(form, fields, qty) {
        if (fields) {
            for (const field of form.elements) {
                if (!field.name || protectedFields.has(field.name)) continue;
                const values = fields.getAll(field.name);
                if (field.type === 'file') {
                    const transfer = new DataTransfer();
                    for (const file of values) {
                        if (file instanceof File && file.name) transfer.items.add(file);
                    }
                    field.files = transfer.files;
                } else if (field.type === 'checkbox' || field.type === 'radio') {
                    field.checked = values.includes(field.value);
                } else if (field instanceof HTMLSelectElement) {
                    for (const option of field.options) option.selected = values.includes(option.value);
                } else if (values.length) {
                    field.value = values[0];
                }
            }
        }
        const group = form.querySelector('[data-order-variant-choices]');
        const variant = group && window.hyvaAdminUtils.json(group, 'orderVariantChoices', {})[fields?.get('variation_id')];
        if (variant) {
            for (const select of group.querySelectorAll('[data-order-variant-attribute]')) {
                select.value = variant.attributes[select.dataset.orderVariantAttribute] ?? '';
            }
        }
        const quantity = form.elements.namedItem('qty');
        if (quantity?.type === 'number' && qty) quantity.value = qty;
    }

    function describe(form, fields) {
        const captions = [form.querySelector('[data-order-variant-sku]')?.textContent];
        for (const control of form.querySelectorAll('select[name]:enabled')) {
            const units = control.closest('[data-order-bundle-option]')?.querySelector('[data-order-bundle-quantity] input');
            for (const option of control.selectedOptions) {
                if (option.value) captions.push(units?.value ? option.label + ' × ' + units.value : option.label);
            }
        }
        for (const input of form.querySelectorAll('[data-order-configuration-item]')) {
            if (Number(input.value) > 0) captions.push(input.dataset.orderConfigurationItem + ' × ' + input.value);
        }
        for (const value of fields.values()) {
            if (value instanceof File && value.name) captions.push(value.name);
        }
        return captions.filter(Boolean).join(' · ');
    }

    async function open(selection, opener) {
        if (dialog.open || !selection.configureUrl || !/^[1-9][0-9]{0,9}$/.test(selection.id)) return;
        const url = new URL(selection.configureUrl, location.href);
        if (url.origin !== location.origin) return;
        const request = new AbortController();
        pending = request;
        trigger = opener;
        title.textContent = selection.name;
        status.textContent = dialog.dataset.loading;
        original.hidden = true;
        original.href = url.href;
        dialog.showModal();
        title.focus();
        try {
            const response = await fetch(url, {cache: 'no-store', mode: 'same-origin', redirect: 'error', signal: request.signal});
            if (!response.ok) throw new Error('Configuration unavailable');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const prepared = page.querySelector('form[data-order-configuration]');
            if (!prepared || prepared.elements.namedItem('operation')?.value !== 'configure_add'
                || prepared.elements.namedItem('item_id')?.value !== String(selection.id)
                || prepared.elements.namedItem('hyva_admin_order_quote')?.value !== editor.dataset.quoteToken
                || prepared.getAttribute('action') !== editor.querySelector('[data-order-selection-form]')?.getAttribute('action')
                || prepared.querySelector('script, iframe, object, embed')) {
                throw new Error('Configuration no longer matches the order');
            }
            if (pending !== request || !dialog.open) return;
            const form = document.importNode(prepared, true);
            form.classList.remove('rounded-panel', 'border', 'border-line', 'bg-surface', 'p-4', 'sm:p-5');
            form.dataset.orderBatchConfiguration = '';
            form.querySelector('button[type="submit"]').textContent = dialog.dataset.stageLabel;
            form.querySelector('[data-order-configuration-cancel]')?.addEventListener('click', event => {
                event.preventDefault();
                dialog.close();
            });
            if (selection.fields || selection.qty) restore(form, selection.fields, selection.qty);
            form.addEventListener('submit', event => {
                event.preventDefault();
                const fields = new FormData(form);
                editor.dispatchEvent(new CustomEvent('hyva:admin-order-selection:configured', {detail: {
                    ...selection, fields, qty: fields.get('qty'), summary: describe(form, fields),
                    quantityEditable: form.elements.namedItem('qty')?.type === 'number',
                }}));
                dialog.close();
            });
            status.textContent = '';
            content.replaceChildren(form);
            form.dispatchEvent(new Event('hyva:admin-order-configuration:mounted', {bubbles: true}));
            form.dispatchEvent(new Event('hyva:admin-picker:mounted', {bubbles: true}));
        } catch {
            if (pending === request && dialog.open) {
                status.textContent = dialog.dataset.error;
                original.hidden = false;
            }
        }
    }

    dialog.querySelector('[data-order-batch-configuration-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        pending?.abort();
        pending = undefined;
        const form = content.querySelector('form');
        form?.dispatchEvent(new Event('hyva:admin-picker:unmounting', {bubbles: true}));
        form?.dispatchEvent(new Event('hyva:admin-order-configuration:unmounting', {bubbles: true}));
        content.replaceChildren();
        const returnFocus = trigger?.isConnected ? trigger : editor.querySelector('[data-order-selection-title]');
        returnFocus?.focus({preventScroll: true});
        trigger = undefined;
    });

    document.addEventListener('click', event => {
        const link = event.target.closest('a[data-order-configure-selection]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const {orderProductId: id, orderProductName: name, orderProductSku: sku} = link.dataset;
        open({id, name, sku, configureUrl: link.href}, link);
    });
    editor.addEventListener('hyva:admin-order-selection:configure', event => open(event.detail, event.detail.trigger ?? event.target));
})();
