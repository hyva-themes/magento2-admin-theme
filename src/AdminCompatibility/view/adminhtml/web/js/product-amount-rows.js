/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

'use strict';

(() => {
    const selector = '[data-amount-rows-field]';
    const mounted = new WeakSet();

    function mount(field) {
        if (mounted.has(field)) return;
        mounted.add(field);
        const rows = field.querySelector('[data-amount-rows]');
        const empty = field.querySelector('[data-amount-empty]');
        const add = field.querySelector('[data-amount-add]');
        const template = field.querySelector('[data-amount-template]');
        const head = field.querySelector('[data-amount-head]');
        let index = rows.children.length;
        // Each input and remove button names its row ("Amount, row 2"), counted as the rows stand now.
        const number = () => {
            const text = field.dataset.amountRowText || '%1, row %2';
            [...rows.children].forEach((row, position) => {
                for (const label of row.querySelectorAll('[data-amount-label-text]')) {
                    label.textContent = text.replace('%1', label.dataset.amountLabelText).replace('%2', String(position + 1));
                }
                const remove = row.querySelector('[data-amount-remove]');
                if (remove?.dataset.amountRemoveText) {
                    remove.setAttribute('aria-label', remove.dataset.amountRemoveText.replace('%1', String(position + 1)));
                }
            });
            if (head) head.hidden = rows.children.length === 0;
        };

        // Magento's validate-greater-than-zero: an amount above zero.
        const validate = input => {
            input.setCustomValidity(input.value !== '' && !(Number(input.value) > 0) ? field.dataset.amountPositive : '');
        };
        rows.querySelectorAll('[data-amount-input="value"]').forEach(validate);
        rows.addEventListener('input', ({ target }) => {
            if (target.dataset.amountInput === 'value') validate(target);
        });

        add.addEventListener('click', () => {
            const row = template.content.firstElementChild.cloneNode(true);
            for (const input of row.querySelectorAll('[data-amount-input]')) {
                const key = input.dataset.amountInput;
                input.name = `${field.dataset.amountName}[${index}][${key}]`;
                input.id = `${field.dataset.amountId}-${index}-${key}`;
            }
            for (const label of row.querySelectorAll('[data-amount-label]')) {
                label.htmlFor = row.querySelector(`[data-amount-input="${label.dataset.amountLabel}"]`).id;
            }
            index += 1;
            rows.append(row);
            empty.hidden = true;
            number();
            row.dispatchEvent(new Event('hyva:admin-picker:mounted', { bubbles: true }));
            row.querySelector('[data-amount-input="value"]').focus();
            row.dispatchEvent(new Event('input', { bubbles: true }));
        });

        rows.addEventListener('click', ({ target }) => {
            const remove = target.closest('[data-amount-remove]');
            if (!remove) return;
            const row = remove.closest('[data-amount-row]');
            const next = row.nextElementSibling || row.previousElementSibling;
            row.dispatchEvent(new Event('hyva:admin-picker:unmounting', { bubbles: true }));
            row.remove();
            empty.hidden = !!rows.children.length;
            number();
            (next?.querySelector('[data-amount-remove]') || add).focus();
            rows.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }

    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll(selector).forEach(mount));
    document.addEventListener('hyva:admin-product:fields-inserted', ({ detail: { fields } }) => {
        fields.forEach(field => field.querySelectorAll(selector).forEach(mount));
    });
})();
