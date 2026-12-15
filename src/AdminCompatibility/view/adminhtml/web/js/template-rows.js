/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Rows added from a template and removed one by one, posted as name[index][key]: the product page's amount rows
 * (data-amount-*: a Fixed amount field's value rows) and fixed product tax (data-fixed-tax-*). A field of a kind has,
 * with the kind's prefix, -rows (the list), -template, -add, -empty, and in each -row its -input="<key>" controls,
 * -label="<key>" labels and a -remove button; the field's data-<prefix>-name and -id name and number the new inputs.
 * Each kind adds its own checks (an amount above zero; one tax per website, country and state).
 */
(() => {
    'use strict';

    const { json, fill } = window.hyvaAdminUtils;

    const kinds = {
        // Amount rows: Magento's validate-greater-than-zero, and each input and remove button names its row
        // ("Amount, row 2"), counted as the rows stand now.
        '[data-amount-rows-field]': {
            prefix: 'amount',
            focus: 'value',
            setup(field, { rows, control }) {
                const validate = input => input.setCustomValidity(input.value !== '' && !(Number(input.value) > 0)
                    ? field.dataset.amountPositive : '');
                rows.querySelectorAll('[data-amount-input="value"]').forEach(validate);
                rows.addEventListener('input', ({ target }) => {
                    if (target.dataset.amountInput === 'value') validate(target);
                });
                const head = field.querySelector('[data-amount-head]');
                return () => {
                    const text = field.dataset.amountRowText || '%1, row %2';
                    [...rows.children].forEach((row, position) => {
                        for (const label of row.querySelectorAll('[data-amount-label-text]')) {
                            label.textContent = fill(text, label.dataset.amountLabelText, position + 1);
                        }
                        const remove = row.querySelector('[data-amount-remove]');
                        if (remove?.dataset.amountRemoveText) {
                            remove.setAttribute('aria-label', fill(remove.dataset.amountRemoveText, position + 1));
                        }
                    });
                    if (head) head.hidden = rows.children.length === 0;
                    return control;
                };
            },
        },
        // Fixed product tax: a country's states, and one tax per website, country and state.
        '[data-fixed-tax]': {
            prefix: 'fixed-tax',
            focus: 'country',
            setup(field, { rows, control }) {
                const regions = json(field, 'fixedTaxRegions', {});
                const update = () => {
                    const seen = new Set();
                    for (const row of rows.children) {
                        const country = control(row, 'country');
                        const area = [control(row, 'website_id').value, country.value, control(row, 'state').value].join(':');
                        country.setCustomValidity(country.value && seen.has(area) ? field.dataset.fixedTaxDuplicate : '');
                        seen.add(area);
                    }
                };
                rows.addEventListener('change', ({ target }) => {
                    const row = target.closest('[data-fixed-tax-row]');
                    if (!row) return;
                    if (target.dataset.fixedTaxInput === 'country') {
                        const options = regions[target.value] || [];
                        const state = control(row, 'state');
                        state.replaceChildren(new Option(field.dataset.fixedTaxRegionCaption, '0'),
                            ...options.map(([value, label]) => new Option(label, value)));
                        row.querySelector('[data-fixed-tax-region]').hidden = !options.length;
                        state.dispatchEvent(new Event('change'));
                    }
                    update();
                });
                return update;
            },
        },
    };

    const mounted = new WeakSet();

    function mount(field, kind) {
        if (mounted.has(field)) return;
        mounted.add(field);
        const p = kind.prefix;
        const add = field.querySelector(`[data-${p}-add]`);
        const rows = field.querySelector(`[data-${p}-rows]`);
        const empty = field.querySelector(`[data-${p}-empty]`);
        const template = field.querySelector(`[data-${p}-template]`);
        if (!add || !rows || !template) return;
        const dataset = attribute => field.getAttribute(`data-${p}-${attribute}`);
        const control = (row, key) => row.querySelector(`[data-${p}-input="${key}"]`);
        const update = kind.setup(field, { rows, control });
        let index = rows.children.length;

        add.addEventListener('click', () => {
            const row = template.content.firstElementChild.cloneNode(true);
            for (const input of row.querySelectorAll(`[data-${p}-input]`)) {
                const key = input.getAttribute(`data-${p}-input`);
                input.name = `${dataset('name')}[${index}][${key}]`;
                input.id = `${dataset('id')}-${index}-${key}`;
            }
            for (const label of row.querySelectorAll(`[data-${p}-label]`)) {
                label.htmlFor = control(row, label.getAttribute(`data-${p}-label`)).id;
            }
            index += 1;
            rows.append(row);
            if (empty) empty.hidden = true;
            update();
            row.dispatchEvent(new Event('hyva:admin-picker:mounted', { bubbles: true }));
            const first = control(row, kind.focus);
            // A select the picker enhanced is reached through its trigger.
            (document.getElementById(first.id + '-trigger') || first).focus();
            row.dispatchEvent(new Event('input', { bubbles: true }));
        });

        rows.addEventListener('click', ({ target }) => {
            const remove = target.closest(`[data-${p}-remove]`);
            if (!remove) return;
            const row = remove.closest(`[data-${p}-row]`);
            const next = row.nextElementSibling || row.previousElementSibling;
            row.dispatchEvent(new Event('hyva:admin-picker:unmounting', { bubbles: true }));
            row.remove();
            if (empty) empty.hidden = rows.children.length > 0;
            update();
            (next?.querySelector(`[data-${p}-remove]`) || add).focus();
            rows.dispatchEvent(new Event('input', { bubbles: true }));
        });

        update();
    }

    const mountIn = root => {
        for (const [selector, kind] of Object.entries(kinds)) {
            if (root instanceof Element && root.matches(selector)) mount(root, kind);
            root.querySelectorAll(selector).forEach(field => mount(field, kind));
        }
    };

    // The product form posts its end marker last, after the rows any script added (FixedProductTax::END).
    document.addEventListener('formdata', ({ target, formData }) => {
        const end = target.querySelector('[data-product-payload-end]');
        if (!end) return;
        formData.delete(end.name);
        formData.append(end.name, end.value);
    });

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => mountIn(document));
    else mountIn(document);
    document.addEventListener('hyva:admin-product:fields-inserted', ({ detail: { fields } }) => fields.forEach(mountIn));
})();
