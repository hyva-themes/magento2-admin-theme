/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    for (const form of document.querySelectorAll('form[data-ui-switchers]')) {
        const bindings = window.hyvaAdminUtils.json(form, 'uiSwitchers', {});
        const fields = new Map();
        for (const wrapper of form.querySelectorAll('[data-product-field-code]')) {
            const control = wrapper.querySelector('[name]:not([type=hidden])');
            if (!control) continue;
            fields.set(wrapper.dataset.productFieldCode, {
                wrapper,
                control,
                defaultInput: wrapper.querySelector('input[type=hidden][name]'),
                hidden: wrapper.hidden,
                disabled: control.disabled,
            });
        }

        // A PHP form's element dependence (LegacyFormDependence) disables only the visible inputs it hides, and the
        // form posts nothing for them, as Magento's FormElementDependenceController does.
        const legacy = new Set();
        const update = field => {
            const inactive = field.hidden || field.disabled;
            field.wrapper.hidden = field.hidden;
            field.control.disabled = inactive;
            if (field.defaultInput && !legacy.has(field)) field.defaultInput.disabled = inactive;
        };
        const actions = {
            show: field => { field.hidden = false; },
            hide: field => { field.hidden = true; },
            enable: field => { field.disabled = false; },
            disable: field => { field.disabled = true; },
        };
        const sources = new Map();
        const targets = new Set();
        for (const [name, binding] of Object.entries(bindings)) {
            const source = fields.get(name)?.control;
            if (!source) continue;
            sources.set(source, () => {
                const value = binding.valueMap ? binding.valueMap[String(source.checked)] : source.value;
                for (const rule of binding.rules) {
                    // Magento compares the XML rule value with the prepared field value using loose equality.
                    if (rule.value != value) continue;
                    for (const [target, method] of rule.actions) {
                        const field = fields.get(target);
                        if (field) {
                            actions[method](field);
                            update(field);
                        }
                    }
                }
            });
            for (const rule of binding.rules) {
                for (const [target] of rule.actions) {
                    if (fields.has(target)) targets.add(fields.get(target));
                    if (fields.has(target) && binding.legacyDependence) legacy.add(fields.get(target));
                }
            }
        }
        const refresh = () => sources.forEach(apply => apply());

        form.addEventListener('change', event => sources.get(event.target)?.());
        form.addEventListener('reset', event => requestAnimationFrame(() => { if (!event.defaultPrevented) refresh(); }));
        window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });
        form.addEventListener('formdata', ({ formData }) => {
            // Magento skips validation while a field is inactive and still submits its provider value.
            for (const field of targets) {
                const { control, defaultInput, hidden, disabled } = field;
                if ((!hidden && !disabled) || legacy.has(field)) continue;
                const value = control.type === 'checkbox' && !control.checked ? defaultInput.value : control.value;
                formData.append(control.name, value);
            }
        });
        targets.forEach(update);
        refresh();
    }
})();
