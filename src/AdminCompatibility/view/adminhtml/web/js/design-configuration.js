/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-design-configuration]');
    if (!form) return;

    let submitting = false;
    const notifyPicker = (row, remove = false) => form.dispatchEvent(new CustomEvent('hyva-admin-config-rows-changed', {
        detail: {row, remove}
    }));
    function validate(control) {
        const type = control.closest('[data-design-validation]')?.dataset.designValidation;
        if (type === 'no-html') {
            control.setCustomValidity(/<\/?\w+/.test(control.value) ? form.dataset.noHtml : '');
        } else if (type === 'image-size') {
            const size = /^(\d+)x(\d+)$/.exec(control.value);
            control.setCustomValidity(control.value && !(size && Number(size[1]) > 0 && Number(size[2]) > 0)
                ? form.dataset.imageSize : '');
        }
    }
    form.querySelectorAll('[data-design-validation] input, [data-design-validation] textarea').forEach(validate);
    form.addEventListener('input', event => validate(event.target));
    form.addEventListener('invalid', event => {
        const section = event.target.closest('details');
        if (section) section.open = true;
    }, true);
    form.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        if (submitting) {
            event.preventDefault();
            return;
        }
        submitting = true;
    });
    window.addEventListener('pageshow', () => { submitting = false; });

    for (const reset of form.querySelectorAll('[data-design-reset-target]')) {
        const input = document.getElementById(reset.dataset.designResetTarget);
        if (!input) continue;
        const value = reset.dataset.designResetValue;
        if (!reset.hasAttribute('data-design-robots-reset')) {
            const update = () => { reset.hidden = input.value === value; };
            input.addEventListener('input', update);
            input.addEventListener('change', update);
            update();
        }
        reset.addEventListener('click', () => {
            if (input.matches(':disabled')) return;
            input.value = value;
            input.dispatchEvent(new Event('input', {bubbles: true}));
            input.dispatchEvent(new Event('change', {bubbles: true}));
            input.focus();
        });
    }

    for (const rules of form.querySelectorAll('[data-design-rules]')) {
        const list = rules.querySelector('[data-design-rule-list]');
        const add = rules.querySelector('[data-design-rule-add]');
        const reset = rules.querySelector('[data-design-rule-reset]');
        const template = rules.querySelector('[data-design-rule-template]');
        const defaults = reset ? JSON.parse(reset.dataset.designRuleReset) : null;
        let sequence = list.children.length;
        const compare = rows => JSON.stringify(rows.map(({search, value}) => [search, value]));
        function sync() {
            const values = [...list.children].map((row, index) => {
                const record = {};
                for (const control of row.querySelectorAll('[data-design-rule-key]')) {
                    const key = control.dataset.designRuleKey;
                    control.name = rules.dataset.designRules + '[' + index + '][' + key + ']';
                    record[key] = control.value;
                }
                return record;
            });
            if (reset) reset.hidden = compare(values) === compare(defaults);
        }
        function addRow(values = {}) {
            const row = template.content.firstElementChild.cloneNode(true);
            const theme = row.querySelector('select');
            theme.id = 'design-config-rule-theme-' + sequence++;
            row.querySelector('[data-design-rule-theme-label]').htmlFor = theme.id;
            for (const control of row.querySelectorAll('[data-design-rule-key]')) {
                if (Object.hasOwn(values, control.dataset.designRuleKey)) control.value = values[control.dataset.designRuleKey];
            }
            if (typeof values.regexp === 'string') {
                const regexp = document.createElement('input');
                regexp.type = 'hidden';
                regexp.dataset.designRuleKey = 'regexp';
                regexp.value = values.regexp;
                row.append(regexp);
            }
            list.append(row);
            notifyPicker(row);
            return row;
        }
        add.addEventListener('click', () => {
            const row = addRow();
            sync();
            row.querySelector('input').focus();
        });
        reset?.addEventListener('click', () => {
            for (const row of list.children) notifyPicker(row, true);
            list.replaceChildren();
            defaults.forEach(addRow);
            sync();
            add.focus();
        });
        list.addEventListener('click', event => {
            const row = event.target.closest('[data-design-rule-remove]')?.closest('[data-design-rule-row]');
            if (!row) return;
            notifyPicker(row, true);
            row.remove();
            sync();
            add.focus();
        });
        list.addEventListener('input', sync);
        list.addEventListener('change', sync);
        sync();
    }
})();
