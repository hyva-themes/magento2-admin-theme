/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The downloadable kind of product collection (links and samples). Printed by product/collection/downloadable.phtml
 * and registered before product-collections.js draws the section; see docs/form-extensions.md "Add or restyle a
 * product collection kind".
 *
 * Magento's "Is this downloadable Product?" switch sits above the lists, which show only while it is on. A product
 * with weight cannot be downloadable, so the switch turns off and locks until the weight goes.
 */
(() => {
    'use strict';

    (window.hyvaAdminProductCollectionKinds ??= {}).downloadable = {
        setup(api) {
            const { config, form, make, classes, control, sync } = api;
            const flag = config.downloadable?.control;
            if (!flag) return {};
            const weightField = form.elements.namedItem('product[product_has_weight]');
            const hasWeight = () => weightField ? weightField.value === '1' : config.downloadable.hasWeight;
            const panel = make('div', classes.list);
            const message = make('p', classes.help, config.downloadable.weightMessage);
            const switcher = control(flag, flag.value, value => {
                flag.value = value;
                render();
                sync();
            });

            function render() {
                if (hasWeight()) flag.value = '0';
                switcher.input.checked = flag.value === '1';
                switcher.input.disabled = Boolean(hasWeight()) || flag.disabled;
                panel.hidden = flag.value !== '1';
                // Hidden lists must not block the save; each control gets its own disabled state back.
                panel.querySelectorAll('input,select,textarea').forEach(input => {
                    if (panel.hidden) {
                        if (input.dataset.collectionDisabled === undefined) {
                            input.dataset.collectionDisabled = input.disabled ? '1' : '0';
                        }
                        input.disabled = true;
                    } else if (input.dataset.collectionDisabled !== undefined) {
                        input.disabled = input.dataset.collectionDisabled === '1';
                        delete input.dataset.collectionDisabled;
                    }
                });
                message.hidden = !hasWeight();
            }

            weightField?.addEventListener('change', () => {
                render();
                sync();
            });
            api.target.append(switcher.wrapper, message, panel);

            return {
                container: panel,
                // The switch is posted unless the product has weight and it is off (Magento then leaves it alone).
                payload(append) {
                    if (!hasWeight() || flag.value === '1') append(flag.name, flag.value);
                },
                // The lists and their fields are posted only while the product is downloadable.
                posts: () => flag.value === '1',
                ready: render,
            };
        },
    };
})();
