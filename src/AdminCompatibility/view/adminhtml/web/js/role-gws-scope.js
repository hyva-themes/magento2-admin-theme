/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// Role Scopes (Adobe Commerce): the same rules as Magento's gwsController and its validate-one-gws-store rule.
(() => {
    for (const scope of document.querySelectorAll('[data-role-gws]')) {
        const mode = scope.querySelector('[data-role-gws-mode]');
        const custom = scope.querySelector('[data-role-gws-custom]');
        const websites = [...scope.querySelectorAll('[data-role-gws-website]')];
        const groups = [...scope.querySelectorAll('[data-role-gws-group]')];
        const byId = new Map(websites.map(input => [input.value, input]));

        // A checked website grants all of its store groups, so the groups mirror their website and lock.
        const syncGroups = userChange => {
            const websiteChosen = websites.some(input => input.checked);
            for (const group of groups) {
                if (group.hasAttribute('data-role-gws-disallowed')) {
                    group.disabled = true;
                    group.checked = false;
                } else if (websiteChosen) {
                    group.disabled = true;
                    group.checked = byId.get(group.dataset.roleGwsGroup)?.checked ?? false;
                } else {
                    group.disabled = false;
                    if (userChange) group.checked = false;
                }
            }
        };
        const validate = () => {
            const chosen = mode.value === '1' || groups.some(input => input.checked) || websites.some(input => input.checked);
            (websites[0] ?? groups[0])?.setCustomValidity(chosen ? '' : scope.dataset.roleGwsMessage);
        };

        mode.addEventListener('change', () => {
            custom.hidden = mode.value === '1';
            validate();
        });
        websites.forEach(input => input.addEventListener('change', () => {
            syncGroups(true);
            validate();
        }));
        groups.forEach(input => input.addEventListener('change', validate));
        syncGroups(false);
        validate();
    }
})();
