/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Loads store-switcher.js only where a store view switcher (scope/switcher.phtml) is: straight away when the page
 * renders one, else the first time a switcher that arrived later (a grid refresh, a fragment) is pointed at, focused
 * or submitted with. The script's URL is the switcher's data-sv-script.
 */
(() => {
    'use strict';

    const ROOT = '[data-scope-switcher][data-sv-script]';
    // A menu opened before store-switcher.js ran stays see-through until that script places it.
    window.hyvaAdminUtils.awaitPlacer('[data-sv-menu]');

    // Resolves once store-switcher.js runs; a failed load resolves too, and the next use tries again.
    function load(root) {
        return window.hyvaAdminUtils.loadScript(root.dataset.svScript, () => Boolean(window.hyvaAdminStoreSwitcher))
            .catch(error => console.error(error));
    }

    const use = event => {
        const root = event.target instanceof Element ? event.target.closest(ROOT) : null;
        if (root) load(root);
    };
    ['pointerdown', 'focusin', 'keydown'].forEach(type => document.addEventListener(type, use, true));

    // A required switcher keeps its form from submitting until a scope is picked: hold the submit, then submit again
    // once store-switcher.js can say why.
    document.addEventListener('submit', event => {
        const form = event.target;
        if (window.hyvaAdminStoreSwitcher || !(form instanceof HTMLFormElement)) return;
        const field = [...form.querySelectorAll('[data-sv-field][data-sv-required]')].find(input => input.value === '');
        const root = field?.closest(ROOT);
        if (!root) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        const submitter = event.submitter && form.contains(event.submitter) ? event.submitter : undefined;
        load(root).then(() => {
            if (window.hyvaAdminStoreSwitcher && form.isConnected) form.requestSubmit(submitter);
        });
    }, true);

    const first = document.querySelector(ROOT);
    if (first) load(first);
})();
