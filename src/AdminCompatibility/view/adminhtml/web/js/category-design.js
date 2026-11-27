/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-category-form]');
    if (!form) return;

    const parent = document.getElementById('category_custom_use_parent_settings');
    if (parent) {
        const services = [...form.querySelectorAll('[data-category-parent-inherit]')];
        const syncParentSettings = () => {
            for (const service of services) {
                service.disabled = parent.checked;
                service.nextElementSibling.disabled = !service.disabled || !service.checked;
            }
        };
        parent.addEventListener('change', syncParentSettings);
        syncParentSettings();
    }

    const from = document.getElementById('category_custom_design_from');
    const to = document.getElementById('category_custom_design_to');
    if (from && to) {
        const syncRange = () => {
            to.min = !from.matches(':disabled') && !to.matches(':disabled') ? from.value : '';
        };
        from.addEventListener('input', syncRange);
        form.addEventListener('change', syncRange);
        syncRange();
    }
})();
