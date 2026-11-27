/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    function value(control, values) {
        if (control.multiple) return [...control.selectedOptions].map(option => option.value).join(',');
        if (control.type === 'checkbox' && !control.checked) {
            return values.querySelector('input[type="hidden"]')?.value ?? '0';
        }

        return control.value;
    }

    for (const form of document.querySelectorAll('[data-product-form]')) {
        const scoped = [];
        function register(toggle) {
            const field = toggle.closest('[data-product-field]');
            const values = field.querySelector('[data-product-scope-values]');
            const control = document.getElementById(toggle.dataset.productInherit);
            const defaultValue = toggle.dataset.productInheritDefault;
            scoped.push({
                toggle, values, control, defaultValue,
                initial: toggle.dataset.productInheritInitial ?? value(control, values),
                inherited: (toggle.dataset.productInheritOriginal ?? String(Number(toggle.checked))) === '1',
            });
            let override = toggle.checked ? (toggle.dataset.productInheritInitial ?? control.value) : control.value;
            if (defaultValue !== undefined && toggle.checked) control.value = defaultValue;
            toggle.addEventListener('change', () => {
                values.disabled = toggle.checked;
                if (defaultValue === undefined) return;
                if (toggle.checked) override = control.value;
                control.value = toggle.checked ? defaultValue : override;
                control.dispatchEvent(new Event('change', { bubbles: true }));
            });
        }
        form.querySelectorAll('[data-product-inherit]').forEach(register);
        form.addEventListener('hyva:admin-product:fields-inserted', ({ detail: { fields } }) => {
            fields.forEach(field => field.querySelectorAll('[data-product-inherit]').forEach(register));
        });

        form.addEventListener('formdata', ({ formData }) => {
            for (const { toggle, values, control, defaultValue, initial, inherited } of scoped) {
                const current = value(control, values);
                const name = control.multiple ? control.name.slice(0, -2) : control.name;
                if (defaultValue !== undefined && inherited === toggle.checked && (inherited || current === initial)) {
                    formData.delete(toggle.name);
                    formData.delete(name);
                } else if (toggle.checked) {
                    formData.set(toggle.name, '1');
                    formData.set(name, current);
                } else if (!inherited && current === initial) {
                    formData.delete(toggle.name);
                    formData.delete(name);
                    formData.delete(control.name);
                } else {
                    formData.set(toggle.name, '0');
                }
            }
        });
    }
})();
