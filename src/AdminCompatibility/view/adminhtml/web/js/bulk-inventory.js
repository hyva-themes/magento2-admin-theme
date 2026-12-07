/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-bulk-inventory]');
    if (!form) return;

    const save = form.querySelector('[data-bulk-inventory-save]');
    const origin = form.elements.origin_source;
    const destination = form.elements.destination_source;
    const sources = form.elements['sources[]'];
    const dialog = form.querySelector('[data-bulk-inventory-confirm]');
    let approved = false;
    let submitting = false;

    function update() {
        if (origin && destination) {
            for (const option of destination.options) option.disabled = option.value !== '' && option.value === origin.value;
            if (destination.value && destination.value === origin.value) {
                destination.value = '';
                destination.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
        const ready = origin ? origin.value && destination.value : sources?.selectedOptions.length;
        save.disabled = submitting || !ready;
    }

    form.addEventListener('change', update);
    if (dialog) {
        for (const button of dialog.querySelectorAll('[data-bulk-inventory-cancel]')) {
            button.addEventListener('click', () => dialog.close());
        }
        dialog.querySelector('[data-bulk-inventory-accept]').addEventListener('click', () => {
            dialog.close();
            approved = true;
            form.requestSubmit(save);
            approved = false;
        });
    }
    form.addEventListener('submit', event => {
        if (save.disabled || submitting) {
            event.preventDefault();
            return;
        }
        if (dialog && !approved) {
            event.preventDefault();
            if (!dialog.open) dialog.showModal();
            return;
        }
        submitting = true;
        update();
    });
    window.addEventListener('pageshow', () => {
        submitting = false;
        update();
    });
    update();
})();
