/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Asks the server to build the admin stylesheet when the page has none (the build screen is shown) or only an
 * outdated one (the page keeps it until the new one has loaded), then swaps the new stylesheet in.
 */
(() => {
    'use strict';

    const config = document.getElementById('hyva-admin-styles-build');
    if (!config) return;

    const { url, formKey, theme, surface, state, fallback } = config.dataset;
    const screen = () => document.querySelector('[data-hyva-admin-building]');

    const load = (href) => new Promise((resolve, reject) => {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = href;
        link.dataset.hyvaAdminStyles = '';
        link.addEventListener('load', () => resolve(link), { once: true });
        link.addEventListener('error', () => reject(new Error(`The stylesheet ${href} did not load.`)), { once: true });
        const current = document.querySelector('link[data-hyva-admin-styles]');
        (current ?? config).before(link);
    });

    const reveal = (link) => {
        document.querySelectorAll('link[data-hyva-admin-styles]').forEach((other) => other !== link && other.remove());
        const element = screen();
        if (element) {
            element.dataset.state = 'done';
            element.setAttribute('aria-busy', 'false');
            const remove = () => element.remove();
            element.addEventListener('transitionend', remove, { once: true });
            setTimeout(remove, 400);
        }
        // Scripts that measured the unstyled page measure again.
        window.dispatchEvent(new Event('resize'));
        window.dispatchEvent(new CustomEvent('hyva-admin-styles-ready', { detail: { href: link.href } }));
    };

    const fail = async (message) => {
        console.warn(`Hyvä Admin styles could not be built: ${message}`);
        const element = screen();
        if (state !== 'missing' || !element) return;
        let link = null;
        try {
            link = await load(fallback);
        } catch (error) {
            console.warn(error.message);
        }
        element.dataset.state = 'failed';
        element.setAttribute('aria-busy', 'false');
        element.querySelector('[data-hyva-admin-building-error]').textContent = message;
        element.querySelector('[data-hyva-admin-building-failure]').hidden = false;
        const button = element.querySelector('[data-hyva-admin-building-continue]');
        button.addEventListener('click', () => reveal(link ?? document.createElement('link')), { once: true });
        button.focus();
    };

    const body = new URLSearchParams({ form_key: formKey, theme, surface });
    fetch(url, {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
        .then(async (response) => {
            const result = await response.json().catch(() => ({}));
            if (!result.url) {
                throw new Error(result.error || `The server answered ${response.status}.`);
            }
            reveal(await load(result.url));
        })
        .catch((error) => fail(error.message));
})();
