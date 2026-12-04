/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Asks the server to build the admin stylesheet when the page has none (the build screen is shown) or only an
 * outdated one (the page keeps it until the new one has loaded), then swaps the new stylesheet in. While another
 * request builds the same theme the server answers `pending` and the page asks again a bounded number of times.
 */
(() => {
    'use strict';

    const config = document.getElementById('hyva-admin-styles-build');
    if (!config) return;

    const { url, formKey, theme, surface } = config.dataset;
    const screen = () => document.querySelector('[data-hyva-admin-building]');
    const RETRY_DELAY = 2000;
    const MAX_ATTEMPTS = 30;
    // This script is served from the static base, which may be another origin than the admin.
    const staticOrigin = document.currentScript ? new URL(document.currentScript.src, window.location.href).origin : null;

    // Only an http(s) stylesheet under _cache/admin on the admin or static origin is accepted.
    const stylesheetUrl = (value) => {
        if (typeof value !== 'string') return null;
        try {
            const parsed = new URL(value, window.location.href);
            return ['http:', 'https:'].includes(parsed.protocol)
                && [window.location.origin, staticOrigin].includes(parsed.origin)
                && /\/_cache\/admin\/[^/]+\/[^/]+\.css$/.test(parsed.pathname)
                ? parsed.href
                : null;
        } catch {
            return null;
        }
    };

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

    // A page with a stylesheet keeps it; a page without one reports the error on the build screen.
    const fail = (message) => {
        console.warn(`Hyvä Admin styles could not be built: ${message}`);
        const element = screen();
        if (!element) return;
        element.dataset.state = 'failed';
        element.setAttribute('aria-busy', 'false');
        element.querySelector('[data-hyva-admin-building-error]').textContent = message;
        element.querySelector('[data-hyva-admin-building-failure]').hidden = false;
        const retry = element.querySelector('[data-hyva-admin-building-retry]');
        retry.addEventListener('click', () => window.location.reload(), { once: true });
        retry.focus();
    };

    const wait = (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds));

    const request = async (attempt = 1) => {
        const response = await fetch(url, {
            method: 'POST',
            body: new URLSearchParams({ form_key: formKey, theme, surface }),
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const result = await response.json().catch(() => ({}));
        if (response.status === 202 && result.pending === true && attempt < MAX_ATTEMPTS) {
            await wait(RETRY_DELAY);
            return request(attempt + 1);
        }
        if (!result.url) {
            throw new Error(result.error || `The server answered ${response.status}.`);
        }
        const href = stylesheetUrl(result.url);
        if (!href) {
            throw new Error('The server answered with an unexpected stylesheet address.');
        }
        return href;
    };

    request()
        .then(async (href) => reveal(await load(href)))
        .catch((error) => fail(error.message));
})();
