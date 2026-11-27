/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const form = document.getElementById('hyva-admin-inventory-source');
    if (!form) return;

    const regionBox = form.querySelector('[data-source-region]');
    if (regionBox) {
        const config = JSON.parse(regionBox.dataset.sourceRegion);
        const country = form.elements.namedItem('general[country_id]');
        const region = regionBox.querySelector('select');
        const freeText = form.elements.namedItem('general[region]');
        const freeTextBox = freeText.closest('[data-product-field]');
        const caption = region.options[0]?.textContent.trim() ?? '';
        const setName = () => {
            if (region.value) freeText.value = region.selectedOptions[0].label;
            else if (!regionBox.hidden) freeText.value = '';
        };

        const updateRegion = reset => {
            const options = config.regions[country.value] ?? [];
            const visibility = config.countries[country.value] ?? {};
            const visible = Boolean(country.value) && visibility.visible !== false;
            const showSelect = visible && options.length > 0;
            if (reset) {
                const previous = region.value;
                region.replaceChildren(new Option(caption, ''),
                    ...options.map(({ label, value }) => new Option(label, value)));
                region.value = [...region.options].some(option => option.value === previous) ? previous : '';
                freeText.value = '';
            }
            regionBox.hidden = !showSelect;
            freeTextBox.hidden = !visible || showSelect;
            region.required = showSelect && !!visibility.required;
            freeText.required = visible && !showSelect && !!visibility.required;
            if (reset) region.dispatchEvent(new Event('change'));
        };

        country.addEventListener('change', () => updateRegion(true));
        region.addEventListener('change', setName);
        updateRegion(false);
    }

    const pickup = form.querySelector('input[type=checkbox][name="general[extension_attributes][is_pickup_location_active]"]');
    const fields = [...form.querySelectorAll('[data-source-pickup-required] input')];
    const pickupDetails = form.querySelector('[data-source-pickup-field]')?.closest('fieldset');
    if (pickup && pickupDetails) {
        const updatePickup = () => {
            pickupDetails.hidden = !pickup.checked;
            for (const field of fields) field.required = pickup.checked;
        };
        pickup.addEventListener('change', updatePickup);
        updatePickup();
    }

    for (const wrapper of form.querySelectorAll('[data-source-no-spaces]')) {
        const field = wrapper.querySelector('input:not([type=hidden])');
        const validate = () => field.setCustomValidity(/\s/u.test(field.value) ? wrapper.dataset.sourceNoSpaces : '');
        field.addEventListener('input', validate);
        validate();
    }
})();
