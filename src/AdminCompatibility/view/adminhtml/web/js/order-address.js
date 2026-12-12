/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    for (const section of document.querySelectorAll('[data-order-address-region]')) {
        const settings = window.hyvaAdminUtils.json(section, 'orderAddressRegion');
        if (!settings) continue;
        const { countryId, regions, required, placeholder, postcodeId, optionalPostcodes, hiddenCountries } = settings;
        const country = document.getElementById(countryId);
        const postcode = postcodeId ? document.getElementById(postcodeId) : null;
        const textField = section.querySelector('[data-order-region-text]');
        const selectField = section.querySelector('[data-order-region-select]');
        const text = textField?.querySelector('input');
        const select = selectField?.querySelector('select');
        const emptyRegion = selectField?.querySelector('[data-order-region-empty]');
        if (!country || !text || !select || !emptyRegion) continue;
        const originalCountry = country.value;
        const originalText = text.value;
        const originalRegion = select.value;

        country.addEventListener('change', () => {
            const options = regions[country.value] ?? [];
            const hasOptions = options.length > 0;
            const visible = !hiddenCountries?.includes(country.value);
            const isRequired = visible && required.includes(country.value);
            const isOriginal = country.value === originalCountry;
            if (postcode) postcode.required = !optionalPostcodes.includes(country.value);
            section.hidden = !visible;
            textField.hidden = hasOptions;
            selectField.hidden = !hasOptions;
            text.disabled = !visible || hasOptions;
            select.disabled = emptyRegion.disabled = !visible || !hasOptions;
            text.required = !hasOptions && isRequired;
            select.required = hasOptions && isRequired;
            text.value = isOriginal ? originalText : '';
            select.replaceChildren(new Option(placeholder, ''), ...options.map(({ label, value }) => new Option(label, value)));
            select.value = isOriginal ? originalRegion : '';
            select.dispatchEvent(new Event('change'));
        });
    }
})();
