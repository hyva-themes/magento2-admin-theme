/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Magento's own variation wizard in a dialog (a part of product-configurations.js), for what the native wizard does
 * not cover. The wizard runs in a frame (configurations-frame.js inside it); the two talk by postMessage on this origin:
 * the frame says ready, active, attribute-set, failed or output (with the staged fields), and this side sends the
 * product's defaults and row changes, apply, and commit or discard of the row changes.
 */
(() => {
    'use strict';

    const ns = window.hyvaAdminConfigurable;
    const origin = window.location.origin;
    const editableDefaults = ['name', 'sku', 'price', 'weight', 'quantity_and_stock_status.qty'];

    ns.table.magento = t => {
        const { widget, form, open, countLabels, state: s } = t;
        const dialog = widget.querySelector('[data-configurations-dialog]');
        const frame = widget.querySelector('[data-configurations-frame]');
        const apply = widget.querySelector('[data-configurations-apply]');
        const message = widget.querySelector('[data-configurations-status]');
        let ready = false;
        let timer;

        function send(type, data = {}) {
            frame.contentWindow.postMessage({ ...data, type }, origin);
        }

        // The product's own values the wizard starts new variations from, and the row changes staged on the table.
        function defaults() {
            const values = {};
            for (const key of editableDefaults) {
                const name = key.split('.').map(part => '[' + part + ']').join('');
                const input = form.elements.namedItem('product' + name);
                if (input && !input.disabled) values[key] = input.value;
            }
            send('hyva:configurations:defaults', { values, rowActions: {
                removed: [...s.removed], statuses: Object.fromEntries(s.statuses),
                added: [...s.added.values()],
            } });
        }

        function onTimeout() {
            t.status(message.dataset.error);
            apply.disabled = !ready;
        }

        window.addEventListener('message', event => {
            if (!dialog.open || event.origin !== origin || event.source !== frame.contentWindow) return;
            const { type, draft, count } = event.data ?? {};
            switch (type) {
                case 'hyva:configurations:ready':
                    ready = true;
                    clearTimeout(timer);
                    t.status('');
                    frame.hidden = false;
                    apply.disabled = false;
                    defaults();
                    break;
                case 'hyva:configurations:active':
                    clearTimeout(timer);
                    t.status(message.dataset.active);
                    apply.disabled = false;
                    break;
                case 'hyva:configurations:attribute-set':
                    clearTimeout(timer);
                    t.status(message.dataset.attributeSet);
                    apply.disabled = false;
                    break;
                case 'hyva:configurations:failed':
                    clearTimeout(timer);
                    onTimeout();
                    break;
                case 'hyva:configurations:output':
                    clearTimeout(timer);
                    apply.disabled = false;
                    if (t.accept(draft, count)) {
                        send('hyva:configurations:commit-row-actions');
                        dialog.close();
                    }
                    break;
            }
        });

        open.addEventListener('click', () => {
            const count = t.visibleRows().length;
            const productName = form.elements.namedItem('product[name]')?.value?.trim() ?? '';
            const counted = count ? ns.count(count, countLabels) : '';
            dialog.querySelector('[data-configurations-dialog-description]').textContent = productName && counted
                ? widget.dataset.dialogDescription.replace('%1', () => productName).replace('%2', counted)
                : productName || counted;
            dialog.showModal();
            t.status(ready ? '' : message.dataset.loading);
            if (ready) {
                defaults();
            } else {
                frame.src = open.dataset.url;
                timer = setTimeout(onTimeout, 25000);
            }
        });

        apply.addEventListener('click', () => {
            apply.disabled = true;
            timer = setTimeout(onTimeout, 10000);
            send('hyva:configurations:apply');
        });

        widget.querySelectorAll('[data-configurations-close]').forEach(button =>
            button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('close', () => {
            clearTimeout(timer);
            apply.disabled = !ready;
            if (ready) send('hyva:configurations:discard-row-actions');
            else frame.removeAttribute('src');
        });
    };
})();
