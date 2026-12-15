/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * A form marked [data-form-single-values] posts its fields as Magento's UI forms do. Each name once: where the page
 * sends a name more than once (a switch's hidden "off" input beside its checkbox, a value a section also keeps), only
 * the last value is kept, which is the one PHP reads anyway. Names ending in [] are lists and keep every value.
 * The listener runs after the page's own formdata listeners: it is added once the page has loaded and moved to the end
 * again on every submit. A field disabled while it inherits still posts its value (see collapse below).
 */
(() => {
    'use strict';

    // What a control would post if it were enabled (the browser's own rules for a form's entry list).
    const entries = control => {
        if (!control.name || ['submit', 'button', 'reset', 'image', 'file'].includes(control.type)) return [];
        if (control instanceof HTMLSelectElement) return [...control.selectedOptions].map(option => [control.name, option.value]);
        if ((control.type === 'checkbox' || control.type === 'radio') && !control.checked) return [];
        return [[control.name, control.value]];
    };
    const collapse = ({ target, formData }) => {
        // A field that inherits ("Use Default Value", "Use Config Settings") is disabled, which a browser leaves out of
        // the request; Magento's form posts its value with the flag. A fieldset marked [data-form-disabled-values]
        // posts its controls while disabled, unless the page already posts their names.
        for (const fieldset of target.querySelectorAll('fieldset[data-form-disabled-values]:disabled')) {
            const own = [...fieldset.elements].flatMap(entries).filter(([name]) => !formData.has(name));
            own.forEach(([name, value]) => formData.append(name, value));
        }
        for (const name of new Set(formData.keys())) {
            if (name.endsWith('[]')) continue;
            const values = formData.getAll(name);
            if (values.length > 1) formData.set(name, values.at(-1));
        }
    };
    const attach = form => {
        form.removeEventListener('formdata', collapse);
        form.addEventListener('formdata', collapse);
    };

    window.addEventListener('load', () => document.querySelectorAll('form[data-form-single-values]').forEach(attach));
    window.addEventListener('submit', event => {
        if (event.target instanceof HTMLFormElement && event.target.matches('[data-form-single-values]')) attach(event.target);
    }, true);
})();
