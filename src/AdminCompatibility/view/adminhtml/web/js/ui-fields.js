/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// Shared behaviour of record fields (product/field.phtml and any template using the same data attributes):
// - [data-input-addon]: a unit, currency or address joined to an input; a click on it puts the caret in the input.
(() => {
    'use strict';

    document.addEventListener('click', (event) => {
        const addon = event.target instanceof Element ? event.target.closest('[data-input-addon]') : null;
        const input = addon?.parentElement?.querySelector('input:not([type="hidden"])');
        if (input && !input.disabled) {
            input.focus();
        }
    });
})();
