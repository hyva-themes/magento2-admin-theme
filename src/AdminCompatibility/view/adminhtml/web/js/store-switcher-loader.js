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
    let loading = null;

    // Resolves once store-switcher.js runs; a failed load resolves too, and the next use tries again.
    function load(root) {
        if (window.hyvaAdminStoreSwitcher) return Promise.resolve();
        loading ??= new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = root.dataset.svScript;
            script.addEventListener('load', () => resolve(), { once: true });
            script.addEventListener('error', () => {
                script.remove();
                reject(new Error(`The store view switcher could not be loaded from ${script.src}.`));
            }, { once: true });
            document.head.append(script);
        }).catch(error => {
            loading = null;
            console.error(error);
        });

        return loading;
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
