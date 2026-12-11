/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// Shared behaviour of record fields (product/field.phtml and any template using the same data attributes):
// - [data-input-addon]: a unit, currency or address joined to an input; a click on it puts the caret in the input.
// - [data-ui-count="60"]: a recommended length; [data-ui-count-for="<input id>"] shows "43 of 60" (data-ui-count-text)
//   and gets data-over past it. Screen readers hear only the crossing of the recommendation, through the polite
//   [data-ui-count-status] region, never every keystroke; the count itself is part of the field's description.
(() => {
    'use strict';

    const format = (text, ...values) => values.reduce((out, value, index) => out.replace('%' + (index + 1), value), text);
    const length = (value) => [...value].length;

    const count = (input) => {
        const max = Number(input.dataset.uiCount);
        const n = length(input.value);
        const over = n > max;
        const target = document.querySelector('[data-ui-count-for="' + CSS.escape(input.id) + '"]');
        if (!target) {
            return;
        }
        target.textContent = format(input.dataset.uiCountText || '%1 of %2', n, max);
        const wasOver = target.hasAttribute('data-over');
        target.toggleAttribute('data-over', over);
        const status = document.querySelector('[data-ui-count-status="' + CSS.escape(input.id) + '"]');
        if (status && wasOver !== over) {
            status.textContent = over ? format(input.dataset.uiCountOver || '%1 of %2', n, max) : '';
        }
    };

    document.addEventListener('input', (event) => {
        if (event.target instanceof HTMLElement && event.target.matches('[data-ui-count]')) {
            count(event.target);
        }
    });
    // Values set by scripts (drafts, Use Default Value, attribute-set refreshes) announce themselves with change.
    document.addEventListener('change', (event) => {
        if (event.target instanceof HTMLElement && event.target.matches('[data-ui-count]')) {
            count(event.target);
        }
    });

    document.addEventListener('click', (event) => {
        const addon = event.target instanceof Element ? event.target.closest('[data-input-addon]') : null;
        const input = addon?.parentElement?.querySelector('input:not([type="hidden"])');
        if (input && !input.disabled) {
            input.focus();
        }
    });
})();
