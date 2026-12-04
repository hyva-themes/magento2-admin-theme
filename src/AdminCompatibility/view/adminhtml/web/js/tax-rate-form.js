/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const dependency = document.querySelector('[data-tax-rate-form]');
    const form = dependency && document.getElementById(dependency.dataset.taxRateForm);
    if (!form) return;

    const country = form.elements.namedItem('tax_country_id');
    const regions = JSON.parse(dependency.dataset.taxRateRegions);
    country?.addEventListener('change', () => {
        const previous = form.elements.namedItem('tax_region_id');
        if (!previous) return;

        const options = Object.hasOwn(regions, country.value) ? Object.entries(regions[country.value]) : [];
        const control = previous.cloneNode(false);
        control.classList.remove('ha-picker-source');
        control.disabled = options.length === 0;
        control.add(new Option('*', ''));
        options.sort(([, first], [, second]) => first.name.localeCompare(second.name));
        for (const [value, { name }] of options) {
            control.add(new Option(name, value));
        }
        previous.replaceWith(control);
        control.dispatchEvent(new CustomEvent('hyva-admin-config-control-replaced', {
            bubbles: true,
            detail: { previous, control },
        }));
    });

    const range = form.elements.namedItem('zip_is_range');
    const zip = ['tax_postcode', 'zip_from', 'zip_to'].map(name => form.elements.namedItem(name));
    const updateZip = () => zip.forEach((input, index) => {
        const row = input?.closest('[data-product-field]');
        if (!row) return;
        row.hidden = input.disabled = index === 0 ? range.checked : !range.checked;
    });
    if (range) {
        range.addEventListener('change', updateZip);
        window.addEventListener('pageshow', updateZip);
        updateZip();
    }

    const deleteButton = form.querySelector('[data-tax-rate-delete]');
    const dialog = document.querySelector('[data-tax-rate-delete-dialog]');
    if (deleteButton && dialog) {
        deleteButton.addEventListener('click', () => dialog.showModal());
        for (const cancel of dialog.querySelectorAll('[data-tax-rate-delete-cancel]')) {
            cancel.addEventListener('click', () => dialog.close());
        }
        dialog.querySelector('form').addEventListener('submit', event => {
            const submit = event.currentTarget.querySelector('[type=submit]');
            if (submit.disabled) event.preventDefault();
            submit.disabled = true;
        });
    }
})();
