/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Back links return to a grid as the admin left it in this tab (search, filters, sort, page, view):
 * - a page with a native grid remembers its address when it is left; the grid keeps its state in the query string;
 * - a back link ([data-admin-back]) to the same grid takes that query string, set on load so a new tab or a copied
 *   link gets it too. Menu and Quick Search links still open grids clean;
 * - a grid link to another kind of record (a customer's name in the Orders grid) remembers the grid it was on, and
 *   that record's back link returns there, named after it, until the record is reached some other way;
 * - opening a record from a grid remembers the grid page's records in order, so the record's header can say where it
 *   is in the list ("3 of 16") and step to the previous and next record on that page ([data-admin-record-nav]), with
 *   the grid's view named beside the back link ([data-admin-back-view]).
 */
(() => {
    'use strict';

    const storageKey = 'hyva-admin:grid-return';
    const originKey = 'hyva-admin:grid-origin';
    const originLinks = 'a[href][data-grid-customer], a[href][data-admin-return]';
    const recordsKey = 'hyva-admin:grid-records';
    // A record's page without its ID: /admin/catalog/product/edit/id/5 is /admin/catalog/product/edit/id/*, and
    // /admin/sales/order/view/order_id/9 is /admin/sales/order/view/order_id/*. The ID is the path's first
    // parameter named id or ending in _id (page_id, invoice_id…), as the grid's row link has it.
    const idParameter = /\/((?:[a-z0-9]+_)*id)\/(\d+)(?=\/|$)/i;
    const recordId = url => pageOf(url).match(idParameter)?.[2] ?? null;
    const routeOf = url => pageOf(url).replace(idParameter, '/$1/*');
    const limit = 20;

    // The same page whatever its secret key, query or trailing default action: /admin/sales/order/index/key/ab12/
    // and /admin/sales/order/ are both /admin/sales/order.
    const pageOf = url => url.pathname
        .replace(/\/key\/[0-9a-f]+(?=\/|$)/i, '')
        .replace(/\/+$/, '')
        .replace(/(?:\/index)+$/, '');

    function read(key = storageKey) {
        try {
            const saved = JSON.parse(sessionStorage.getItem(key));
            return saved && typeof saved === 'object' && !Array.isArray(saved) ? saved : {};
        } catch {
            return {};
        }
    }

    function write(key, saved) {
        const pages = Object.keys(saved);
        pages.slice(0, Math.max(0, pages.length - limit)).forEach(name => delete saved[name]);
        try {
            sessionStorage.setItem(key, JSON.stringify(saved));
        } catch {
            // Storage full or unavailable: back links stay as they are.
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
        write(storageKey, saved);
    }

    // The record a grid link opens returns to this grid, not to the list of its own kind.
    function rememberOrigin(link) {
        const grid = link.closest('[data-admin-grid][data-grid-endpoint]');
        if (!grid || !ownsAddress(grid)) return;
        let target;
        try {
            target = new URL(link.href);
        } catch {
            return;
        }
        if (target.origin !== location.origin) return;
        const origins = read(originKey);
        const page = pageOf(target);
        delete origins[page];
        origins[page] = {
            url: location.href,
            label: (document.querySelector('h1')?.textContent ?? '').replace(/\s+/g, ' ').trim().slice(0, 60),
        };
        write(originKey, origins);
    }

    // The records of the grid page a record was opened from, in the grid's order.
    function rememberRecords(link) {
        const grid = link.closest('[data-admin-grid][data-grid-endpoint]');
        if (!grid || !ownsAddress(grid)) return;
        let target;
        try {
            target = new URL(link.href);
        } catch {
            return;
        }
        if (target.origin !== location.origin || !recordId(target)) return;
        const route = routeOf(target);
        const records = [];
        const seen = new Set();
        for (const row of grid.querySelectorAll('a[href]')) {
            let url;
            try {
                url = new URL(row.href);
            } catch {
                continue;
            }
            const id = recordId(url);
            if (!id || seen.has(id) || url.origin !== location.origin || routeOf(url) !== route) continue;
            seen.add(id);
            records.push([id, url.href]);
        }
        if (records.length > 200) return;
        const numbers = (grid.dataset.gridSummary ?? '').match(/\d[\d,.\s]*/g)?.map(value => Number(value.replace(/\D/g, ''))) ?? [];
        // A view other than the grid's first one is named beside the back link.
        const current = grid.querySelector('[data-grid-view][aria-current="page"]');
        // Its name, without the count and the screen reader's "Team view:" (the view's data has the label).
        let view = '';
        if (current && current !== grid.querySelector('[data-grid-view]')) {
            try {
                view = String(JSON.parse(current.dataset.gridView).label ?? '');
            } catch {
                view = '';
            }
            view = (view || current.textContent).replace(/\s+/g, ' ').trim();
        }
        try {
            sessionStorage.setItem(recordsKey, JSON.stringify({
                route,
                grid: pageOf(location),
                records,
                first: numbers.length >= 3 ? numbers[0] : 1,
                total: numbers.length >= 3 ? numbers[2] : records.length,
                view: view.slice(0, 60),
            }));
        } catch {
            // Storage full or unavailable: the record shows no place in the list.
        }
    }

    window.addEventListener('pagehide', remember);
    // A link opened in a new tab may take this tab's storage with it.
    const rememberForLink = event => {
        if (!(event.target instanceof Element) || !event.target.closest('a[href]')) return;
        remember();
        const origin = event.target.closest(originLinks);
        if (origin) rememberOrigin(origin);
        rememberRecords(event.target.closest('a[href]'));
    };
    document.addEventListener('click', rememberForLink, true);
    document.addEventListener('auxclick', rememberForLink, true);

    // Arriving from the remembered grid, or reloading this record after a save, keeps the way back to that grid.
    // Reached any other way, the record goes back to its own list again.
    function originOf() {
        const origins = read(originKey);
        const here = pageOf(location);
        const origin = origins[here];
        if (!origin || typeof origin.url !== 'string') return null;
        let url;
        let from = null;
        try {
            url = new URL(origin.url);
            from = document.referrer ? new URL(document.referrer) : null;
        } catch {
            url = null;
        }
        const kept = url && url.origin === location.origin && url.href.length <= 4000 && from
            && from.origin === location.origin && [pageOf(url), here].includes(pageOf(from));
        if (!kept) {
            delete origins[here];
            write(originKey, origins);
            return null;
        }
        return { url, label: typeof origin.label === 'string' ? origin.label : '' };
    }

    const origin = originOf();
    const saved = read();
    for (const link of document.querySelectorAll('a[data-admin-back][href]')) {
        if (origin) {
            link.href = origin.url.href;
            const text = link.querySelector('[data-admin-back-text]');
            if (origin.label && text) text.textContent = origin.label;
            if (origin.label && link.dataset.adminBackLabel && link.hasAttribute('aria-label')) {
                link.setAttribute('aria-label', link.dataset.adminBackLabel.replace('%1', origin.label));
            }
            continue;
        }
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

    // Arriving from the grid, or from the record before or after this one, the header shows the place in the list.
    const nav = document.querySelector('[data-admin-record-nav][data-record-id]');
    let list = null;
    try {
        list = JSON.parse(sessionStorage.getItem(recordsKey));
    } catch {
        list = null;
    }
    let from = null;
    try {
        from = document.referrer ? new URL(document.referrer) : null;
    } catch {
        from = null;
    }
    const position = list && Array.isArray(list.records)
        ? list.records.findIndex(([id]) => id === recordId(location)) : -1;
    if (nav && position !== -1 && list.route === routeOf(location) && from && from.origin === location.origin
        && (pageOf(from) === list.grid || routeOf(from) === list.route)) {
        const count = nav.querySelector('[data-admin-record-count]');
        const number = Number(list.first) + position;
        const total = Number(list.total) || list.records.length;
        if (count) count.textContent = nav.dataset.count.replace('%1', number).replace('%2', total);
        nav.setAttribute('aria-label', nav.dataset.label.replace('%1', number).replace('%2', total));
        for (const step of nav.querySelectorAll('[data-admin-record-step]')) {
            const record = list.records[position + Number(step.dataset.adminRecordStep)];
            let url = null;
            try {
                url = record ? new URL(record[1]) : null;
            } catch {
                url = null;
            }
            if (url && url.origin === location.origin) {
                step.href = url.href;
                step.removeAttribute('aria-disabled');
            } else {
                step.removeAttribute('href');
                step.setAttribute('aria-disabled', 'true');
                step.setAttribute('role', 'link');
            }
        }
        nav.hidden = false;
        if (list.view) {
            for (const view of document.querySelectorAll('[data-admin-back-view]')) {
                view.textContent = list.view;
                view.hidden = false;
            }
        }
    }
})();
