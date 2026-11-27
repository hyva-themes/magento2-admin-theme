/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-currency-symbols]');
    if (!form) return;

    for (const row of form.querySelectorAll('[data-currency-symbol-row]')) {
        const inherit = row.querySelector('[data-currency-symbol-inherit]');
        const input = row.querySelector('[data-currency-symbol-default]');
        const validate = () => input.setCustomValidity(input.disabled || input.value.trim() ? '' : form.dataset.currencySymbols);
        const sync = () => {
            input.disabled = inherit.checked;
            if (inherit.checked) input.value = input.dataset.currencySymbolDefault;
            validate();
        };
        inherit.addEventListener('change', sync);
        input.addEventListener('input', validate);
        window.addEventListener('pageshow', sync);
        sync();
    }
})();
