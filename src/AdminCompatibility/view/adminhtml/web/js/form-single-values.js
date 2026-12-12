/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * A form marked [data-form-single-values] posts every name once, as Magento's UI forms do: where the page sends a
 * name more than once (a switch's hidden "off" input beside its checkbox, a value a section also keeps), only the last
 * value is kept, which is the one PHP reads anyway. Names ending in [] are lists and keep every value.
 * The listener runs after the page's own formdata listeners: it is added once the page has loaded and moved to the end
 * again on every submit.
 */
(() => {
    'use strict';

    const collapse = ({ formData }) => {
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
