/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    function recordReference(href) {
        try {
            const url = new URL(href, location.href);
            if (url.origin !== location.origin) return null;
            const routes = [
                ['customers', /\/customer\/index\/edit\/id\/(\d+)(?:\/|$)/],
                ['orders', /\/sales\/order\/view\/order_id\/(\d+)(?:\/|$)/],
                ['products', /\/catalog\/product\/edit\/id\/(\d+)(?:\/|$)/],
                ['cms_pages', /\/cms\/page\/edit\/page_id\/(\d+)(?:\/|$)/],
                ['cms_blocks', /\/cms\/block\/edit\/block_id\/(\d+)(?:\/|$)/],
            ];
            for (const [provider, pattern] of routes) {
                const id = pattern.exec(url.pathname)?.[1];
                if (id) return provider + '|' + id;
            }
        } catch {
            // Unrecognized legacy destinations are discarded.
        }
        return null;
    }

    // Remove saved names, emails and URLs for every account that used this browser. Runs once per browser.
    try {
        const prefix = 'hyva-admin:quick-search-pins:';
        const migrated = 'hyva-admin:quick-search-migrated';
        const keys = window.localStorage.getItem(migrated) ? []
            : Object.keys(window.localStorage).filter(key => key.startsWith(prefix));
        for (const key of keys) {
            const old = window.localStorage.getItem(key);
            window.localStorage.removeItem(key);
            try {
                const records = JSON.parse(old);
                if (!Array.isArray(records)) continue;
                const refs = records.map(record => record?.action === 'flush_cache' ? 'cache_actions|flush_cache'
                    : recordReference(record?.url)).filter(Boolean);
                const destination = 'hyva-admin:quick-search-refs:' + key.slice(prefix.length);
                if (refs.length && !window.localStorage.getItem(destination)) {
                    window.localStorage.setItem(destination, JSON.stringify([...new Set(refs)].slice(-12)));
                }
            } catch {
                // Ignore malformed or unsupported entries.
            }
        }
        window.localStorage.setItem(migrated, '1');
    } catch {
        // Search also works with browser storage disabled.
    }
    const trigger = document.querySelector('[data-admin-menu-find]');
    const template = document.querySelector('[data-quick-search-template]');
    if (!trigger || !template || typeof HTMLDialogElement === 'undefined' || !('showModal' in HTMLDialogElement.prototype)) {
        return;
    }

    // The palette itself is fetched on first use. Its URL comes from the page, so script merging and minification
    // never change where it is loaded from.
    const paletteUrl = trigger.dataset.quickSearchPalette;
    let search;
    let loading;
    // An open requested while the palette loads, with the keys typed meanwhile.
    let pending = null;

    const load = () => {
        loading ??= new Promise((resolve, reject) => {
            const loaded = () => typeof window.hyvaAdminQuickSearch?.mount === 'function';
            if (loaded()) {
                resolve();
                return;
            }
            if (!paletteUrl) {
                reject(new Error('Quick Search palette URL is missing.'));
                return;
            }
            const script = document.createElement('script');
            script.src = paletteUrl;
            script.async = true;
            script.addEventListener('load', () => (loaded() ? resolve() : reject(new Error('Quick Search failed to load.'))));
            script.addEventListener('error', () => reject(new Error('Quick Search failed to load.')));
            document.head.append(script);
        }).catch(error => {
            // A later attempt may succeed, for example after a dropped connection.
            loading = undefined;
            throw error;
        });
        return loading;
    };

    const typeAhead = event => {
        if (!pending || event.isComposing || event.ctrlKey || event.metaKey || event.altKey) return;
        if (event.key === 'Escape') {
            pending = null;
        } else if (event.key === 'Backspace') {
            pending.term = pending.term.slice(0, -1);
        } else if ([...event.key].length === 1) {
            pending.term += event.key;
        } else {
            return;
        }
        event.preventDefault();
    };

    const open = (term = '') => {
        if (document.querySelector('dialog[open]')) return;
        term = typeof term === 'string' ? term : '';
        if (search) {
            search.open(term);
            return;
        }
        if (pending) {
            if (term) pending.term = term;
            return;
        }
        pending = { term };
        document.addEventListener('keydown', typeAhead, true);
        load().then(() => {
            search ??= window.hyvaAdminQuickSearch.mount(trigger, template, recordReference);
        }).catch(error => {
            console.error(error);
        }).finally(() => {
            document.removeEventListener('keydown', typeAhead, true);
            const queued = pending;
            pending = null;
            if (queued && search && !document.querySelector('dialog[open]')) search.open(queued.term);
        });
    };

    // Warm up before the first open, so the dialog appears without waiting for the palette.
    const warmUp = () => load().catch(() => {});
    trigger.addEventListener('pointerenter', warmUp, { once: true });
    trigger.addEventListener('focus', warmUp, { once: true });

    trigger.hidden = false;
    trigger.addEventListener('click', () => open());
    // Other parts of the admin (the composer) can open Quick Search with a term already typed.
    document.addEventListener('hyva-admin:quick-search-open', event => {
        event.preventDefault();
        open(event.detail?.term ?? '');
    });
    // The global.search keyboard shortcut (hyvaAdminShortcuts) opens it, and closes it again; it works while this
    // dialog is open, but not while another one is.
    (window.hyvaAdminShortcuts ||= []).push(shortcuts => shortcuts.on('global.search', () => {
        if (search?.running) return false;
        if (pending) {
            // Pressed again while the palette loads: the open is cancelled, as closing the dialog would.
            pending = null;
        } else if (search?.dialog.open) {
            search.dialog.close();
        } else if (document.querySelector('dialog[open]')) {
            return false;
        } else {
            open();
        }
        return true;
    }));
})();
