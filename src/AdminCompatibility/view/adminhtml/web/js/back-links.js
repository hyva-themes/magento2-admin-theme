/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Back links return to a grid as the admin left it in this tab (search, filters, sort, page, view):
 * - a page with a native grid remembers its address when it is left; the grid keeps its state in the query string;
 * - a back link ([data-admin-back]) to the same grid takes that query string, set on load so a new tab or a copied
 *   link gets it too. Menu and Quick Search links still open grids clean.
 */
(() => {
    'use strict';

    const storageKey = 'hyva-admin:grid-return';
    const limit = 20;

    // The same page whatever its secret key, query or trailing default action: /admin/sales/order/index/key/ab12/
    // and /admin/sales/order/ are both /admin/sales/order.
    const pageOf = url => url.pathname
        .replace(/\/key\/[0-9a-f]+(?=\/|$)/i, '')
        .replace(/\/+$/, '')
        .replace(/(?:\/index)+$/, '');

    function read() {
        try {
            const saved = JSON.parse(sessionStorage.getItem(storageKey));
            return saved && typeof saved === 'object' && !Array.isArray(saved) ? saved : {};
        } catch {
            return {};
        }
    }

    // A grid inside another page (such as a customer's orders) does not own the address.
    const ownsAddress = grid => grid.querySelector('[data-grid-viewport]') && !grid.closest('[data-customer-section]');

    function remember() {
        if (![...document.querySelectorAll('[data-admin-grid][data-grid-endpoint]')].some(ownsAddress)) return;
        const saved = read();
        const page = pageOf(location);
        delete saved[page];
        saved[page] = location.href;
        const pages = Object.keys(saved);
        pages.slice(0, Math.max(0, pages.length - limit)).forEach(name => delete saved[name]);
        try {
            sessionStorage.setItem(storageKey, JSON.stringify(saved));
        } catch {
            // Storage full or unavailable: back links stay as they are.
        }
    }

    window.addEventListener('pagehide', remember);
    // A link opened in a new tab may take this tab's storage with it.
    const rememberForLink = event => {
        if (event.target instanceof Element && event.target.closest('a[href]')) remember();
    };
    document.addEventListener('click', rememberForLink, true);
    document.addEventListener('auxclick', rememberForLink, true);

    const saved = read();
    for (const link of document.querySelectorAll('a[data-admin-back][href]')) {
        const target = new URL(link.href);
        if (target.origin !== location.origin || target.search !== '') continue;
        const remembered = saved[pageOf(target)];
        if (typeof remembered !== 'string') continue;
        let url;
        try {
            url = new URL(remembered);
        } catch {
            continue;
        }
        if (url.origin !== target.origin || pageOf(url) !== pageOf(target) || url.search.length > 4000) continue;
        // Keep the link's own path, so its secret key is the current one.
        target.search = url.search;
        link.href = target.href;
    }
})();
