/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

'use strict';

(() => {
    const selector = '[data-fixed-tax]';
    const mounted = new WeakSet();
    function mount(field) {
        if (mounted.has(field)) return;
        mounted.add(field);
        const add = field.querySelector('[data-fixed-tax-add]');
        if (!add) return;

        const rows = field.querySelector('[data-fixed-tax-rows]');
        const empty = field.querySelector('[data-fixed-tax-empty]');
        const template = field.querySelector('[data-fixed-tax-template]');
        const regions = JSON.parse(field.dataset.fixedTaxRegions);
        let index = rows.children.length;

        function control(row, name) {
            return row.querySelector(`[data-fixed-tax-input="${name}"]`);
        }

        function updateRegions(row) {
            const options = regions[control(row, 'country').value] || [];
            const state = control(row, 'state');
            state.replaceChildren(new Option(field.dataset.fixedTaxRegionCaption, '0'),
                ...options.map(([value, label]) => new Option(label, value)));
            row.querySelector('[data-fixed-tax-region]').hidden = !options.length;
            state.dispatchEvent(new Event('change'));
        }

        function validateRows() {
            const seen = new Set();
            for (const row of rows.children) {
                const country = control(row, 'country');
                const area = [control(row, 'website_id').value, country.value, control(row, 'state').value].join(':');
                country.setCustomValidity(country.value && seen.has(area) ? field.dataset.fixedTaxDuplicate : '');
                seen.add(area);
            }
        }

        rows.addEventListener('change', ({ target }) => {
            const row = target.closest('[data-fixed-tax-row]');
            if (!row) return;
            if (target.dataset.fixedTaxInput === 'country') updateRegions(row);
            validateRows();
        });

        add.addEventListener('click', () => {
            const row = template.content.firstElementChild.cloneNode(true);
            for (const input of row.querySelectorAll('[data-fixed-tax-input]')) {
                const key = input.dataset.fixedTaxInput;
                input.name = `${field.dataset.fixedTaxName}[${index}][${key}]`;
                input.id = `${field.dataset.fixedTaxId}-${index}-${key}`;
            }
            for (const label of row.querySelectorAll('[data-fixed-tax-label]')) {
                label.htmlFor = control(row, label.dataset.fixedTaxLabel).id;
            }
            index += 1;
            rows.append(row);
            empty.hidden = true;
            row.dispatchEvent(new Event('hyva:admin-picker:mounted', { bubbles: true }));
            const country = control(row, 'country');
            (document.getElementById(country.id + '-trigger') || country).focus();
            row.dispatchEvent(new Event('input', { bubbles: true }));
        });

        rows.addEventListener('click', ({ target }) => {
            const remove = target.closest('[data-fixed-tax-remove]');
            if (!remove) return;
            const row = remove.closest('[data-fixed-tax-row]');
            const next = row.nextElementSibling || row.previousElementSibling;
            row.dispatchEvent(new Event('hyva:admin-picker:unmounting', { bubbles: true }));
            row.remove();
            empty.hidden = !!rows.children.length;
            validateRows();
            (next?.querySelector('[data-fixed-tax-remove]') || add).focus();
            rows.dispatchEvent(new Event('input', { bubbles: true }));
        });

        validateRows();
    }

    document.addEventListener('formdata', ({ target, formData }) => {
        const end = target.querySelector('[data-product-payload-end]');
        if (!end) return;
        formData.delete(end.name);
        formData.append(end.name, end.value);
    });

    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll(selector).forEach(mount));
    document.addEventListener('hyva:admin-product:fields-inserted', ({ detail: { fields } }) => {
        fields.filter(field => field.matches(selector)).forEach(mount);
    });
})();
