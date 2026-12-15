/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The order page's tabs ([data-order-tabs] in the header, one [data-order-panel] per tab with a panel). Printed as
 * links: to a section below ([data-order-tab]) or, for another module's tab that needs Magento's page, to that page.
 * Without this script the sections follow one another. With it the row becomes a tab list and one panel shows at a
 * time:
 * - the tabs are role="tab" with aria-selected, the panels role="tabpanel"; Tab reaches the selected tab only, the
 *   arrow keys (mirrored right to left), Home and End move between the tabs and open a panel's tab at once; a tab that
 *   leads to another page only takes the focus there, and Enter follows it;
 * - the address names the panel (#invoices); Information has none. Opening the order with a hash opens that tab;
 *   nothing else is remembered;
 * - the slim bar's copy of the row ([data-order-slim-tabs], links) opens the same panels, at the top of the page;
 * - a module's tab whose content Magento loads by URL ([data-order-tab-url]) is loaded the first time it is opened,
 *   with Magento's form key, as Magento's own tabs do;
 * - after a note is added, order-view.js replaces the header and the Comments panel (adding it for the order's first
 *   note); the tabs are set up again with the open tab kept.
 */
(() => {
    'use strict';

    // Every order tab row (the order, a document list, an invoice, shipment or credit memo page): the row scrolls
    // sideways when the tabs do not fit, the side with hidden tabs fades out, and the current tab starts in view.
    const rows = new ResizeObserver(entries => entries.forEach(entry => edges(entry.target)));
    function edges(row) {
        const start = Math.abs(row.scrollLeft);
        const end = row.scrollWidth - row.clientWidth - start;
        row.toggleAttribute('data-scroll-start', start > 1);
        row.toggleAttribute('data-scroll-end', end > 1);
    }
    function reveal(row, tab) {
        const box = tab.getBoundingClientRect();
        const bounds = row.getBoundingClientRect();
        if (box.left < bounds.left) row.scrollLeft += box.left - bounds.left;
        else if (box.right > bounds.right) row.scrollLeft += box.right - bounds.right;
    }
    function watchRow(row) {
        if (row.dataset.orderTabRowWatched !== undefined) return;
        row.dataset.orderTabRowWatched = '';
        rows.observe(row);
        row.addEventListener('scroll', () => edges(row), { passive: true });
        const current = row.querySelector('[aria-current]');
        if (current) reveal(row, current);
    }
    document.querySelectorAll('[data-order-tab-row]').forEach(watchRow);

    const order = document.querySelector('[data-order-detail]');
    const container = order?.querySelector('[data-order-panels]');
    if (!order || !container) return;

    const scan = () => new Map([...container.querySelectorAll(':scope > [data-order-panel]')]
        .map(panel => [panel.dataset.orderPanel, panel]));
    let panels = scan();
    let tablist = null;
    let current = null;

    const tabs = () => [...(tablist?.querySelectorAll('[data-order-tab]') ?? [])];
    // Every tab of the row, also those leading to another page.
    const allTabs = () => [...(tablist?.querySelectorAll(':scope > a') ?? [])];
    const slimTabs = () => [...order.querySelectorAll('[data-order-slim-tabs] [data-order-tab]')];
    const fromHash = () => {
        const slug = decodeURIComponent(location.hash.slice(1));
        return panels.has(slug) ? slug : null;
    };

    function setup() {
        tablist = order.querySelector('[data-order-tabs]');
        if (!tablist) return;
        watchRow(tablist);
        tablist.setAttribute('role', 'tablist');
        for (const tab of allTabs()) {
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-selected', 'false');
            tab.tabIndex = -1;
            const panel = panels.get(tab.dataset.orderTab);
            if (panel) tab.setAttribute('aria-controls', panel.id);
        }
        for (const panel of panels.values()) {
            panel.setAttribute('role', 'tabpanel');
            panel.tabIndex = 0;
        }
    }

    // Opens the tab on a fresh copy of the page: a tab the page has no panel for.
    function reloadAt(slug) {
        history.replaceState(history.state, '', '#' + slug);
        location.reload();
    }

    function mark(slug) {
        for (const tab of allTabs()) {
            const selected = tab.dataset.orderTab === slug;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
            // Into view sideways only, so the page itself does not move.
            if (selected) reveal(tablist, tab);
        }
        for (const tab of slimTabs()) {
            if (tab.dataset.orderTab === slug) tab.setAttribute('aria-current', 'true');
            else tab.removeAttribute('aria-current');
        }
    }

    function select(slug, { push = false } = {}) {
        if (!panels.has(slug)) slug = 'information';
        current = slug;
        mark(slug);
        for (const [key, panel] of panels) panel.hidden = key !== slug;
        if (push) {
            const url = new URL(location.href);
            url.hash = slug === 'information' ? '' : slug;
            history.replaceState(history.state, '', url.href.replace(/#$/, ''));
        }
        load(panels.get(slug));
    }

    async function load(panel) {
        const content = panel?.querySelector('[data-order-tab-content]');
        const body = content?.querySelector('[data-order-tab-body]');
        if (!body || body.firstChild || content.hasAttribute('aria-busy')) return;
        const status = content.querySelector('[data-order-tab-status]');
        const retry = content.querySelector('[data-order-tab-retry]');
        content.setAttribute('aria-busy', 'true');
        status.textContent = content.dataset.loading;
        retry.hidden = true;
        try {
            const url = new URL(content.dataset.orderTabUrl, location.href);
            url.searchParams.set('isAjax', 'true');
            const response = await window.hyvaAdminUtils.post(url, {}, { as: 'response', timeout: 20000 });
            if (!response.ok) throw new Error();
            const text = await response.text();
            if (response.headers.get('Content-Type')?.includes('application/json')) throw new Error();
            // Magento's tab content; its scripts do not run here (the original page link is beside the title).
            const markup = document.createElement('template');
            markup.innerHTML = text;
            markup.content.querySelectorAll('script, iframe, object, embed').forEach(node => node.remove());
            body.replaceChildren(markup.content);
            status.textContent = '';
        } catch {
            status.textContent = content.dataset.error;
            retry.hidden = false;
        } finally {
            content.removeAttribute('aria-busy');
        }
    }

    order.addEventListener('click', event => {
        const retry = event.target.closest('[data-order-tab-retry]');
        if (retry) {
            load(retry.closest('[data-order-panel]'));
            return;
        }
        const tab = event.target.closest('[data-order-tabs] [data-order-tab], [data-order-slim-tabs] [data-order-tab]');
        if (!tab || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) return;
        event.preventDefault();
        if (!panels.has(tab.dataset.orderTab)) {
            reloadAt(tab.dataset.orderTab);
            return;
        }
        select(tab.dataset.orderTab, { push: true });
        // From the slim bar: the panel from its top, under the bar.
        if (tab.closest('[data-order-slim-tabs]')) container.scrollIntoView({ block: 'start' });
    });

    order.addEventListener('keydown', event => {
        const tab = event.target.closest('[data-order-tabs] > [role="tab"]');
        if (!tab || event.altKey || event.ctrlKey || event.metaKey) return;
        const list = allTabs();
        const index = list.indexOf(tab);
        const rtl = getComputedStyle(tablist).direction === 'rtl';
        const step = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[event.key];
        let next = null;
        if (step) next = list[(index + step + list.length) % list.length];
        else if (event.key === 'Home') next = list[0];
        else if (event.key === 'End') next = list[list.length - 1];
        else if (event.key === ' ' && tab.dataset.orderTab === undefined) {
            event.preventDefault();
            tab.click();
            return;
        }
        if (!next) return;
        event.preventDefault();
        if (next.dataset.orderTab !== undefined && panels.has(next.dataset.orderTab)) {
            select(next.dataset.orderTab, { push: true });
        } else {
            for (const other of list) other.tabIndex = other === next ? 0 : -1;
        }
        next.focus();
        reveal(tablist, next);
    });

    addEventListener('hashchange', () => select(fromHash() ?? 'information'));

    order.addEventListener('hyva:admin-order:toolbar-updated', () => {
        panels = scan();
        setup();
        mark(current);
        for (const [key, panel] of panels) panel.hidden = key !== current;
    });

    setup();
    const initial = fromHash() ?? tablist?.dataset.orderTabsActive ?? 'information';
    select(initial);
    // Opening #invoices lands on the tabs, not halfway down the page at the panel.
    if (fromHash() && initial !== 'information') {
        requestAnimationFrame(() => scrollTo({ top: 0 }));
    }
})();
