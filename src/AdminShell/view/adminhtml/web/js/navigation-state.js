/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// Runs straight after the menu's markup, before the rest of the page paints, so it paints with the menu as the
// visitor left it: collapsed or not, Tree or Adaptive, the right sections open and scrolled to the same place.
// Alpine (shell.js) takes over later with the same state, so nothing moves. Also shows the loader line while the
// next page loads. Loaded as a file rather than inline so the admin's Content Security Policy allows it.
(() => {
    const root = document.documentElement;
    const shell = document.currentScript.closest('.ha-shell');
    const menu = shell?.querySelector('.ha-navigation');
    if (!shell || !menu) return;
    const scope = document.querySelector('meta[name="hyva-admin-appearance-scope"]')?.content;
    const read = name => {
        try { return scope ? localStorage.getItem(`hyva-admin:${name}:${scope}`) : null; } catch { return null; }
    };
    const list = name => {
        try { const value = JSON.parse(read(name) ?? '[]'); return Array.isArray(value) ? value : []; } catch { return []; }
    };

    const desktop = matchMedia('(min-width: 48rem)').matches;
    const compact = read('navigation-compact') === 'compact';
    const model = root.dataset.navigationModel === 'adaptive' ? 'adaptive' : 'tree';
    const layout = desktop && !compact && model === 'tree' ? 'tree' : 'adaptive';
    const current = menu.querySelector('button[data-current-ancestor]')?.dataset.navForward ?? '';
    const collapsed = read('navigation-panel') === 'unpinned';
    const open = new Set(list('navigation-tree'));
    if (current) open.add(current);
    const closed = desktop && layout === 'adaptive' && (collapsed || !current);

    Object.assign(shell.dataset, {
        navigationViewport: desktop ? 'desktop' : 'mobile',
        sidebarCompact: String(!desktop || compact),
        sidebarCollapsed: String(desktop && (layout === 'tree' || collapsed || !current)),
        sidebarUsed: 'false',
        navigationLayout: layout,
    });
    menu.dataset.navigationLayout = layout;
    const shownPane = current || (desktop ? '' : menu.querySelector('button[data-nav-forward]')?.dataset.navForward);
    for (const button of menu.querySelectorAll('button[data-nav-forward]')) {
        const pane = document.getElementById(button.dataset.navForward);
        if (!pane) continue;
        const shown = layout === 'tree' ? open.has(pane.id) : pane.id === shownPane;
        if (layout === 'tree') button.parentElement.append(pane);
        pane.classList.toggle('is-shown', shown);
        pane.inert = !shown || closed;
        button.setAttribute('aria-expanded', String(shown && !closed));
    }
    menu.setAttribute('data-navigation-ready', '');

    // Search and its shortcut are revealed by their own scripts later; settle them now so the menu doesn't shift.
    const search = shell.querySelector('[data-admin-menu-find]');
    if (search && typeof HTMLDialogElement !== 'undefined' && 'showModal' in HTMLDialogElement.prototype) search.hidden = false;
    const key = shell.querySelector('[data-admin-menu-find-key]');
    if (key && /Mac|iP/.test(navigator.platform)) key.textContent = '⌘K';

    // Keep the menu (and the open Adaptive panel) scrolled where it was.
    const scrollKey = scope ? `hyva-admin:navigation-scroll:${scope}` : null;
    const rail = menu.querySelector('.ha-rail');
    const openPanel = () => menu.querySelector(':scope[data-navigation-layout="adaptive"] .ha-nav-panel.is-shown');
    try {
        const saved = scrollKey && JSON.parse(sessionStorage.getItem(scrollKey) ?? 'null');
        if (Array.isArray(saved)) {
            const [railTop, panelTop, panelId] = saved;
            if (rail) rail.scrollTop = railTop ?? 0;
            const panel = openPanel();
            if (panel && panel.id === panelId) panel.scrollTop = panelTop ?? 0;
        }
    } catch {}
    addEventListener('pagehide', () => {
        if (!scrollKey) return;
        try {
            const panel = openPanel();
            sessionStorage.setItem(scrollKey, JSON.stringify([rail?.scrollTop ?? 0, panel?.scrollTop ?? 0, panel?.id]));
        } catch {}
    });

    // Loader line: shown from the moment a same-site page is requested until it replaces this one.
    let timer;
    const stop = () => { clearTimeout(timer); delete root.dataset.navigating; };
    const start = () => { clearTimeout(timer); root.dataset.navigating = ''; timer = setTimeout(stop, 20000); };
    const quiet = element => !!element?.closest?.('[download], [data-navigation-progress="off"]');
    if ('navigation' in window) {
        navigation.addEventListener('navigate', event => {
            if (event.hashChange || event.downloadRequest !== null || event.destination.sameDocument
                || new URL(event.destination.url).origin !== location.origin || quiet(event.sourceElement)) return;
            start();
        });
        navigation.addEventListener('navigateerror', stop);
    } else {
        const sameTab = target => !target || target.toLowerCase() === '_self';
        addEventListener('click', event => {
            const link = event.target.closest?.('a[href]');
            if (!link || link.origin !== location.origin || event.defaultPrevented || event.button || event.metaKey
                || event.ctrlKey || event.shiftKey || event.altKey || !sameTab(link.target) || quiet(link)) return;
            const fragment = link.href.includes('#') && link.pathname === location.pathname && link.search === location.search;
            if (!fragment) start();
        });
        addEventListener('submit', event => {
            const { target: form, submitter } = event;
            if (!(form instanceof HTMLFormElement) || event.defaultPrevented || quiet(form) || quiet(submitter)) return;
            const target = submitter?.getAttribute('formtarget') ?? form.target;
            const method = submitter?.getAttribute('formmethod') ?? form.method;
            if (!sameTab(target) || method.toLowerCase() === 'dialog') return;
            const action = submitter?.getAttribute('formaction') ?? form.getAttribute('action');
            try {
                if (new URL(action || location.href, document.baseURI).origin === location.origin) start();
            } catch {}
        });
    }
    // Hide it before the browser captures this page for the transition, and when a page returns from the back/forward cache.
    addEventListener('pageswap', stop);
    addEventListener('pageshow', stop);
})();
