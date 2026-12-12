/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The order page's tabs ([data-order-tabs] in the header, one [data-order-panel] per tab with a panel). They are
 * links: to a section below ([data-order-tab]) or, for a tab with one record, to that record's page (left alone here).
 * Without this script the sections follow one another. With it one panel shows at a time, its link aria-current="true":
 * - the address names the panel (#invoices); Information has none. Opening the order with a hash opens that tab;
 *   nothing else is remembered;
 * - the links stay in the tab order as links (Tab, Enter), since the row also holds links to other pages;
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
    const fromHash = () => {
        const slug = decodeURIComponent(location.hash.slice(1));
        return panels.has(slug) ? slug : null;
    };

    function setup() {
        tablist = order.querySelector('[data-order-tabs]');
        if (!tablist) return;
        watchRow(tablist);
        for (const tab of tabs()) {
            const panel = panels.get(tab.dataset.orderTab);
            if (panel) tab.setAttribute('aria-controls', panel.id);
        }
    }

    // Opens the tab on a fresh copy of the page: a tab the page has no panel for.
    function reloadAt(slug) {
        history.replaceState(history.state, '', '#' + slug);
        location.reload();
    }

    function mark(slug) {
        for (const tab of tabs()) {
            if (tab.dataset.orderTab === slug) {
                tab.setAttribute('aria-current', 'true');
                // Into view sideways only, so the page itself does not move.
                reveal(tablist, tab);
            } else {
                tab.removeAttribute('aria-current');
            }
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
            if (url.origin !== location.origin) throw new Error();
            url.searchParams.set('isAjax', 'true');
            const response = await fetch(url, {
                method: 'POST', mode: 'same-origin', redirect: 'error', cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams({ form_key: window.hyvaAdminUtils.formKey() }),
                signal: AbortSignal.timeout(20000),
            });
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
        const tab = event.target.closest('[data-order-tabs] [data-order-tab]');
        if (!tab || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) return;
        event.preventDefault();
        if (!panels.has(tab.dataset.orderTab)) {
            reloadAt(tab.dataset.orderTab);
            return;
        }
        select(tab.dataset.orderTab, { push: true });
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
