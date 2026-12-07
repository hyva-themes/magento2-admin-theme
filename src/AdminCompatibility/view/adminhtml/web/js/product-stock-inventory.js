/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    for (const settings of document.querySelectorAll('[data-product-stock-inventory]')) {
        const form = settings.closest('form');
        if (!form) continue;

        const config = JSON.parse(settings.dataset.productStockInventory);
        const section = settings.closest('[data-product-section]');
        const configurations = form.querySelector('[data-configurable-product="1"], [data-configurable-conversion]');
        const hasDerivedQuantity = key => key === 'qty' && configurations?.dataset.hasVariants === '1';
        const value = control => control.type === 'checkbox' && !control.checked ? '0' : control.value;
        const enabled = control => value(control) === '1';
        const fields = {};
        let updating = false;

        for (const [key, field] of Object.entries(config.fields)) {
            const control = document.getElementById(field.id);
            if (!control) continue;
            const row = control.closest('[data-product-field]');
            const toggle = row.querySelector('[data-product-stock-inherit]');
            const primary = field.alias ? form.elements.namedItem(field.name) : null;
            fields[key] = {
                ...field, control, row, toggle, primary,
                area: toggle && row.querySelector('[data-product-scope-values]'),
                groups: toggle && row.querySelector('[data-product-stock-groups]'),
                initial: field.initial ?? value(control),
                inherited: field.inherited ?? Boolean(toggle?.checked),
                primaryDisabled: Boolean(primary?.disabled),
            };
        }

        function set(control, current) {
            if (value(control) === current) return;
            if (control.type === 'checkbox') {
                control.checked = current === control.value;
            } else {
                control.value = current;
            }
            control.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function refresh() {
            const manage = fields.manage_stock ? enabled(fields.manage_stock.control) : config.managed;
            const decimal = fields.is_qty_decimal ? enabled(fields.is_qty_decimal.control) : config.decimal;
            for (const [key, field] of Object.entries(fields)) {
                const { control, row, toggle, primary } = field;
                const derived = hasDerivedQuantity(key);
                // Magento shows a dependent setting while the controlling one is set to anything but zero.
                const shown = field.depends.every(key => fields[key] ? Number(value(fields[key].control)) !== 0 : key === 'manage_stock' && manage);
                const inherited = Boolean(toggle?.checked);
                row.hidden = !shown;
                row.dataset.productConditionMet = String(shown);
                control.disabled = field.disabled || !shown || inherited || derived;
                if (toggle) {
                    toggle.disabled = field.disabled || !shown;
                    field.area.disabled = inherited;
                    if (field.groups) {
                        control.hidden = inherited;
                        field.groups.hidden = !inherited;
                    }
                }
                if (primary && primary.type !== 'hidden') {
                    const quick = primary.closest('[data-product-field]');
                    quick.hidden = !shown;
                    quick.dataset.productConditionMet = String(shown);
                    primary.disabled = field.primaryDisabled || !shown || derived;
                }
                if (field.decimal) {
                    control.step = decimal ? 'any' : '1';
                    if (primary?.type === 'number') primary.step = control.step;
                    if (field.maximum !== null) {
                        control.max = decimal && Number(field.maximum) === 99999999 ? '99999999.9999' : field.maximum;
                        if (primary?.type === 'number') primary.max = control.max;
                    }
                }
                if (field.positive) {
                    control.setCustomValidity(control.value === '' || Number(control.value) <= 0 ? config.positiveMessage : '');
                }
            }
        }

        function update(event) {
            if (updating) return;
            const node = event.target;
            const field = Object.values(fields).find(item => item.control === node || item.toggle === node || item.primary === node);
            if (!field) return;
            updating = true;
            if (node === field.toggle && node.checked && field.inherit.configured !== null) {
                set(field.control, field.inherit.configured);
            } else if (node === field.primary) {
                set(field.control, value(node));
            } else if (node === field.control && field.primary) {
                set(field.primary, value(node));
            }
            refresh();
            updating = false;
            section.dispatchEvent(new CustomEvent('product:fields-updated', { bubbles: true }));
        }

        form.addEventListener('input', update);
        form.addEventListener('change', update);
        form.addEventListener('product:variants-updated', refresh);
        form.addEventListener('formdata', ({ formData }) => {
            for (const [key, { control, disabled, initial, inherit, inherited, alias, primary, name, toggle }] of Object.entries(fields)) {
                if (disabled || hasDerivedQuantity(key)) continue;
                const current = value(control);
                const toggled = toggle && toggle.checked !== inherited;
                if (toggled) {
                    formData.set(inherit.name, toggle.checked ? '1' : '0');
                }
                // Magento posts every stock setting, also one the saved record has no value for yet.
                if (current !== initial || toggled && (!toggle.checked || inherit.configured !== null)
                    || alias && primary?.disabled && current !== '' || !alias && !formData.has(name)
                ) {
                    formData.set(name, current);
                }
            }
        });
        refresh();
        section.dispatchEvent(new CustomEvent('product:fields-updated', { bubbles: true }));
    }
})();
