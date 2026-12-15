/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// A visual swatch is a colour field (ui-colour-field.js, Ui\ColourField) on its hidden value; the field shows the
// option's admin label as the colour's name, so it follows that label while it is typed.
(initialize => {
    initialize(document.getElementById('hyva-admin-product-attribute'));
    document.addEventListener('hyva:admin-product-attribute:mounted', ({ target }) => initialize(target));
})(form => {
    'use strict';

    if (!form) return;

    form.addEventListener('input', event => {
        if (!event.target.matches('[data-option-store="0"]')) return;
        const swatch = event.target.closest('[data-option-row]')?.querySelector('[data-swatch-value]');
        if (swatch) swatch.dataset.colourFieldName = event.target.value;
    });
});
