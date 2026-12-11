/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The order page's tabs ([data-order-tabs] in the header, one [data-order-panel] per tab). Without this script they
 * are links to sections one after another. With it they are a tab list showing one panel at a time:
 * - the address names the panel (#invoices); Information has none. Opening the order with a hash opens that tab;
 *   nothing else is remembered;
 * - arrow keys, Home and End move between tabs and open them (roving tabindex);
 * - a module's tab whose content Magento loads by URL ([data-order-tab-url]) is loaded the first time it is opened,
 *   with Magento's form key, as Magento's own tabs do;
 * - after a note is added, order-view.js replaces the header; the tabs are set up again, and the Comments panel is
 *   reloaded with the page the next time it is opened.
 */
(() => {
    'use strict';

    const order = document.querySelector('[data-order-detail]');
    const container = order?.querySelector('[data-order-panels]');
    if (!order || !container) return;

    const panels = new Map([...container.querySelectorAll(':scope > [data-order-panel]')]
        .map(panel => [panel.dataset.orderPanel, panel]));
    const stale = new Set();
    let tablist = null;
    let current = null;

    const tabs = () => [...(tablist?.querySelectorAll('[data-order-tab]') ?? [])];
    const fromHash = () => {
        const slug = decodeURIComponent(location.hash.slice(1));
        return panels.has(slug) ? slug : null;
    };

    // The row scrolls sideways when the tabs do not fit; the side with hidden tabs fades out.
    function edges() {
        if (!tablist) return;
        const start = Math.abs(tablist.scrollLeft);
        const end = tablist.scrollWidth - tablist.clientWidth - start;
        tablist.toggleAttribute('data-scroll-start', start > 1);
        tablist.toggleAttribute('data-scroll-end', end > 1);
    }
    const resizes = new ResizeObserver(edges);

    function setup() {
        tablist = order.querySelector('[data-order-tabs]');
        if (!tablist) return;
        resizes.disconnect();
        resizes.observe(tablist);
        tablist.addEventListener('scroll', edges, { passive: true });
        tablist.setAttribute('role', 'tablist');
        for (const tab of tabs()) {
            const panel = panels.get(tab.dataset.orderTab);
            tab.setAttribute('role', 'tab');
            if (panel) {
                tab.setAttribute('aria-controls', panel.id);
                panel.setAttribute('role', 'tabpanel');
            }
        }
    }

    // Opens the tab on a fresh copy of the page: a tab the page has no panel for, or whose panel is out of date.
    function reloadAt(slug) {
        history.replaceState(history.state, '', '#' + slug);
        location.reload();
    }

    function mark(slug, focus = false) {
        for (const tab of tabs()) {
            const selected = tab.dataset.orderTab === slug;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
            if (selected && focus) {
                tab.focus();
                tab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            }
        }
    }

    function select(slug, { focus = false, push = false } = {}) {
        if (!panels.has(slug)) slug = 'information';
        if (stale.has(slug)) {
            reloadAt(slug);
            return;
        }
        current = slug;
        mark(slug, focus);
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
                body: new URLSearchParams({ form_key: window.FORM_KEY ?? '' }),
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

    order.addEventListener('keydown', event => {
        const tab = event.target.closest('[data-order-tabs] [data-order-tab]');
        if (!tab) return;
        const all = tabs();
        const index = all.indexOf(tab);
        const rtl = getComputedStyle(tablist).direction === 'rtl';
        const next = {
            ArrowRight: rtl ? index - 1 : index + 1,
            ArrowLeft: rtl ? index + 1 : index - 1,
            Home: 0,
            End: all.length - 1,
        }[event.key];
        if (next === undefined) {
            if (event.key === ' ') {
                event.preventDefault();
                select(tab.dataset.orderTab, { push: true });
            }
            return;
        }
        event.preventDefault();
        const target = all[(next + all.length) % all.length];
        select(target.dataset.orderTab, { focus: true, push: true });
    });

    addEventListener('hashchange', () => select(fromHash() ?? 'information'));

    order.addEventListener('hyva:admin-order:toolbar-updated', () => {
        // A note was added: Magento's comments list in the Comments panel no longer has it.
        if (panels.has('comments')) stale.add('comments');
        setup();
        mark(current);
    });

    setup();
    const initial = fromHash() ?? tablist?.dataset.orderTabsActive ?? 'information';
    select(initial);
    // Opening #invoices lands on the tabs, not halfway down the page at the panel.
    if (fromHash() && initial !== 'information') {
        requestAnimationFrame(() => scrollTo({ top: 0 }));
    }
})();
