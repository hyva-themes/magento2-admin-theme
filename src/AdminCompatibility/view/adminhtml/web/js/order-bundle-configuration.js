/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const initialized = new WeakSet();

    function initialize(container) {
        for (const choice of container.querySelectorAll('[data-order-bundle-choice]')) {
            if (initialized.has(choice)) continue;
            initialized.add(choice);
            const group = choice.closest('[data-order-bundle-option]');
            const label = group.querySelector('[data-order-bundle-quantity]');
            const units = label.querySelector('input');
            function synchronize(preserveUnits = false) {
                const selection = choice.selectedOptions[0];
                const editable = selection?.dataset.bundleEditable === 'true';
                label.hidden = !selection?.value;
                units.disabled = !editable;
                units.required = editable;
                if (!preserveUnits || !editable || !units.value || !units.validity.valid) {
                    units.value = selection?.dataset.bundleDefault ?? '';
                }
            }

            choice.addEventListener('change', () => synchronize());
            if (container !== document) synchronize(true);
        }
    }

    initialize(document);
    document.addEventListener('hyva:admin-order-configuration:mounted', event => initialize(event.target));
})();
