/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * window.hyvaAdminCategorySelector from the start, with category-selector.js (the selector template's data-script)
 * loaded only when it is needed: straight away when the page has a category field, else on the first call or
 * hyva:admin-category-selector:mount. Until then open() and lookup() wait for it, attach() and mount() run once it has
 * loaded, and close() and isOpen have nothing to act on. category-selector.js replaces this object and fires
 * hyva:admin-category-selector:ready.
 */
(() => {
    'use strict';

    let loading = null;
    const real = () => (window.hyvaAdminCategorySelector === stub ? null : window.hyvaAdminCategorySelector);
    // Resolves with the selector; a failed load rejects, and the next use tries again.
    function load() {
        const src = document.querySelector('template[data-category-selector][data-script]')?.dataset.script;
        if (!src) return Promise.reject(new Error('[Hyvä Admin] The page has no category selector template'));
        loading ??= window.hyvaAdminUtils.loadScript(src, () => Boolean(real())).then(real, error => {
            loading = null;
            throw error;
        });
        return loading;
    }
    const later = call => load().then(call).catch(error => console.error(error));

    const stub = {
        open: options => load().then(selector => selector.open(options)),
        lookup: (ids, store) => load().then(selector => selector.lookup(ids, store)),
        attach(control, options) {
            later(selector => selector.attach(control, options));
        },
        mount(root = document) {
            later(selector => selector.mount(root));
        },
        close() {},
        get isOpen() { return false; },
        [Symbol.for('hyva-admin-loader')]: true,
    };
    window.hyvaAdminCategorySelector = stub;

    document.addEventListener('hyva:admin-category-selector:mount', ({ target }) => {
        if (!real()) stub.mount(target);
    });
    if (document.querySelector('[data-category-selector-field]')) stub.mount();
})();
