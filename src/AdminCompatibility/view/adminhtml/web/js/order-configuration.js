/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const initialized = new WeakSet();

    function bindVariantChoices(group, restoredByHistory) {
        const variants = Object.entries(window.hyvaAdminUtils.json(group, 'orderVariantChoices', {}));
        const input = group.querySelector('[name="variation_id"]');
        const sku = group.querySelector('[data-order-variant-sku]');
        const fields = [...group.querySelectorAll('[data-order-variant-attribute]')].map(select => ({
            select,
            attribute: select.dataset.orderVariantAttribute,
            placeholder: select.options[0],
            options: [...select.options].slice(1),
        }));

        function updateChoices() {
            let remaining = variants;
            for (const { select, attribute, placeholder, options } of fields) {
                const available = new Set(remaining.map(([, variant]) => variant.attributes[attribute]));
                const visible = options.filter(option => available.has(option.value));
                const previous = select.value;
                select.replaceChildren(placeholder, ...visible);
                select.disabled = !visible.length;
                select.value = available.has(previous) ? previous : '';
                if (select.value !== previous) select.dispatchEvent(new Event('change'));
                remaining = select.value ? remaining.filter(([, variant]) => variant.attributes[attribute] === select.value) : [];
            }

            const [id, variant] = remaining[0] ?? [];
            input.value = id ?? '';
            sku.textContent = variant ? sku.dataset.skuLabel.replace('%1', () => variant.sku) : '';
        }

        group.addEventListener('change', updateChoices);
        if (restoredByHistory) window.addEventListener('pageshow', updateChoices);
        updateChoices();
    }

    function initialize(form) {
        if (!form?.matches('[data-order-configuration]') || initialized.has(form)) return;
        initialized.add(form);
        const staged = form.hasAttribute('data-order-batch-configuration');
        const button = form.querySelector('button[type="submit"]');
        const variantChoices = form.querySelector('[data-order-variant-choices]');
        if (variantChoices) bindVariantChoices(variantChoices, !staged);
        button.disabled = false;

        form.addEventListener('change', ({ target }) => {
            if (target.matches('[data-order-file-remove]')) {
                target.closest('[data-order-file]').querySelector('input[type="file"]').disabled = target.checked;
            }
        });
        if (!staged) {
            form.addEventListener('submit', submit);
        }
    }

    function announce(form, message, error = false) {
        const status = form.querySelector('[data-order-configuration-status]');
        status.textContent = message;
        status.classList.toggle('text-danger', error);
        status.classList.toggle('text-muted', !error);
    }

    async function submit(event) {
        const form = event.currentTarget;
        const button = form.querySelector('button[type="submit"]');
        event.preventDefault();
        if (button.disabled) return;
        const fields = new FormData(form);
        for (const input of form.querySelectorAll('input[type="file"]')) {
            // Magento checks each option's upload, including explicit empty file parts.
            if (!fields.has(input.name)) fields.set(input.name, new File([], ''));
        }
        const body = form.enctype === 'multipart/form-data' ? fields : new URLSearchParams(fields);
        button.disabled = true;
        announce(form, form.dataset.working);
        let leaving = false;
        try {
            let refused = false;
            const result = await window.hyvaAdminUtils.post(form.action, body, {ajax: false, timeout: 0, cache: 'no-store'})
                .catch(failure => {
                    if (!failure.response) throw failure;
                    refused = !failure.response.ok;
                    return failure.body;
                });
            if (refused || typeof result?.message !== 'string') {
                announce(form, typeof result?.error === 'string' ? result.error : form.dataset.error, true);
                return;
            }
            const message = new DOMParser().parseFromString(result.message, 'text/html').querySelector('.message-error, .message-warning, .error');
            if (message) {
                announce(form, message.textContent.trim() || form.dataset.error, true);
                return;
            }
            location.assign(form.dataset.back);
            leaving = true;
        } catch {
            announce(form, form.dataset.error, true);
        } finally {
            if (!leaving) button.disabled = false;
        }
    }

    initialize(document.querySelector('[data-order-configuration]'));
    document.addEventListener('hyva:admin-order-configuration:mounted', event => initialize(event.target));
})();
