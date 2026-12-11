/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

((mountSearch) => {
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

    let search;
    const open = (term = '') => {
        if (document.querySelector('dialog[open]')) return;
        search ??= mountSearch(trigger, template, recordReference);
        search.open(typeof term === 'string' ? term : '');
    };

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
        if (search?.dialog.open) {
            search.dialog.close();
        } else if (document.querySelector('dialog[open]')) {
            return false;
        } else {
            open();
        }
        return true;
    }));
})(function mountSearch(trigger, template, recordReference) {
    const fragment = template.content.cloneNode(true);
    const dialog = fragment.querySelector('[data-quick-search]');
    const input = dialog.querySelector('[data-quick-search-input]');
    const store = dialog.querySelector('[data-quick-search-store]');
    const storeLabel = dialog.querySelector('[data-quick-search-store-label]');
    const categories = [...dialog.querySelectorAll('[data-quick-search-category]')];
    const results = dialog.querySelector('[data-quick-search-results]');
    const scroller = dialog.querySelector('[data-quick-search-scroll]') ?? results;
    const matches = dialog.querySelector('[data-quick-search-matches]');
    const resultsHeading = matches.querySelector('h2');
    const status = dialog.querySelector('[data-quick-search-status]');
    const icons = new Map([...dialog.querySelector('[data-quick-search-icons]').content.children].map(
        icon => [icon.dataset.icon, icon]
    ));
    const menu = document.querySelector('.ha-navigation');
    const newTabLinks = new Set(Array.from(menu?.querySelectorAll('a[target="_blank"]') ?? [], link => link.href));
    let menuPins;
    const shortcuts = [...dialog.querySelectorAll('[data-quick-search-shortcuts]')];
    const groups = [...shortcuts, matches];
    const review = dialog.querySelector('[data-quick-search-review]');
    const form = review.querySelector('form');
    const back = form.querySelector('[data-quick-search-review-back]');
    const submit = form.querySelector('[data-quick-search-review-run]');
    const actionStatus = review.querySelector('[data-quick-search-action-status]');
    const messages = dialog.dataset;
    const requestOptions = {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        mode: 'same-origin',
        redirect: 'error',
    };
    let category = 'all';
    let opener;
    let request;
    let timer;
    let pendingAction;
    let running = false;
    let active = null;
    let rowCount = 0;
    // Suggestions for an empty field, kept for one opening of the dialog per category and store view.
    const suggestionCache = new Map();

    // Results you pin are kept for your account in this browser, beside the menu's own pinned pages.
    const scope = document.querySelector('meta[name="hyva-admin-appearance-scope"]')?.content;
    const pinStorage = scope ? `hyva-admin:quick-search-refs:${scope}` : null;
    const MAX_PINS = 12;
    let pins = readPins();
    const resolvedPins = new Map();
    let pinRequest;

    function readPins() {
        try {
            const value = JSON.parse(pinStorage ? window.localStorage.getItem(pinStorage) ?? '[]' : '[]');
            return Array.isArray(value) ? [...new Set(value.filter(ref => typeof ref === 'string'
                && /^[a-zA-Z0-9_-]{1,64}\|[a-zA-Z0-9_/.:+-]{1,192}$/.test(ref)))].slice(-MAX_PINS) : [];
        } catch {
            return [];
        }
    }

    function writePins() {
        try {
            if (pinStorage) window.localStorage.setItem(pinStorage, JSON.stringify(pins));
        } catch {
            // Pinning is a convenience; search keeps working without storage.
        }
    }

    // Compare menu links and search results independently of session-specific secret keys.
    function withoutKey(href) {
        try {
            const url = new URL(href, location.href);
            url.pathname = url.pathname.replace(/\/key\/[0-9a-z]+(?=\/|$)/i, '');
            url.searchParams.delete('key');
            return url.href;
        } catch {
            return '';
        }
    }

    function pinKey(record) {
        if (typeof record.action === 'string' && record.action) return 'action:' + record.action;
        const url = typeof record.url === 'string' ? withoutKey(record.url) : '';
        return url ? 'url:' + url : '';
    }

    async function resolvePins() {
        pinRequest?.abort();
        resolvedPins.clear();
        if (!pins.length || !dialog.open) return;
        const controller = pinRequest = new AbortController();
        const body = new URLSearchParams({ form_key: form.elements.namedItem('form_key').value, store: store.value });
        for (const pin of pins) body.append('pins[]', pin);
        try {
            const response = await fetch(messages.pinsUrl, {
                ...requestOptions, method: 'POST', body, signal: controller.signal,
            });
            if (!response.ok) return;
            const data = await response.json();
            if (!controller.signal.aborted && Array.isArray(data.results)) {
                for (const record of data.results) {
                    if (pins.includes(record?.pin)) resolvedPins.set(record.pin, record);
                }
                refreshPins();
            }
        } catch {
            // A pin without an authorized, current result stays hidden.
        }
    }

    // A menu page pins through the menu itself, so it shows as pinned in both places.
    function menuPin(record) {
        if (typeof record.url !== 'string' || !menu) return null;
        if (!menuPins) {
            menuPins = new Map();
            for (const link of menu.querySelectorAll('a[data-nav-item]:not([data-nav-copy])')) {
                const key = pinKey({ url: link.href });
                if (!menuPins.has(key)) menuPins.set(key, link.parentElement.querySelector(':scope > [data-nav-pin]'));
            }
        }
        return menuPins.get(pinKey(record)) ?? null;
    }

    function isPinned(record) {
        const button = menuPin(record);
        if (button) return button.getAttribute('aria-pressed') === 'true';
        return pins.includes(record.pin);
    }

    function syncPinButton(button, record) {
        const pinned = isPinned(record);
        button.setAttribute('aria-pressed', String(pinned));
        button.setAttribute('aria-label', (pinned ? messages.labelUnpin : messages.labelPin).replace('%1', record.title));
    }

    function togglePin(record) {
        const button = menuPin(record);
        const pinned = isPinned(record);
        if (button) {
            button.click();
        } else {
            if (!record.pin) return;
            pins = pinned ? pins.filter(pin => pin !== record.pin) : [...pins, record.pin].slice(-MAX_PINS);
            if (pinned) resolvedPins.delete(record.pin);
            else resolvedPins.set(record.pin, record);
            writePins();
        }
        input.focus({ preventScroll: true });
        showStatus(status, (pinned ? messages.unpinned : messages.pinned).replace('%1', record.title), true);
        refreshPins();
    }

    function refreshPins() {
        for (const button of results.querySelectorAll('.ha-quick-search-pin')) syncPinButton(button, button.record);
        if (!input.value.trim() && category === 'all') {
            const current = active?.closest('li')?.pinRecord;
            showShortcuts('');
            if (current) {
                const key = pinKey(current);
                active = rows().find(row => pinKey(row.closest('li').pinRecord) === key) ?? null;
            }
            settleActive();
        }
    }

    window.addEventListener('storage', event => {
        if (event.key !== pinStorage && event.key !== null) return;
        pins = readPins();
        resolvePins();
        if (dialog.open) refreshPins();
    });

    function showStatus(element, message, screenReaderOnly = false) {
        element.textContent = message;
        element.classList.toggle('sr-only', screenReaderOnly || !message);
    }

    function showResults(section, entries) {
        section.querySelector('ul').replaceChildren(...entries);
        section.hidden = !entries.length;
    }

    function storeName() {
        return store.selectedOptions[0]?.textContent.trim() ?? '';
    }

    function syncStoreLabel() {
        storeLabel.textContent = storeName();
    }

    // Lists and records scoped to one store view open the search on that store view.
    function pageStore() {
        const scoped = document.querySelector('.ha-main [data-admin-store-scope]')
            ?? document.querySelector('[data-admin-store-scope]');
        const value = scoped?.dataset.adminStoreScope;
        if (value === undefined) return null;
        return value === '' || [...store.options].some(option => option.value === value) ? value : null;
    }

    function highlight(target, text, query) {
        const terms = query.toLocaleLowerCase().split(/\s+/).filter(Boolean).sort((a, b) => b.length - a.length);
        const lower = text.toLocaleLowerCase();
        const term = terms.find(word => lower.includes(word));
        if (!term) {
            target.textContent = text;
            return;
        }
        const start = lower.indexOf(term);
        const mark = document.createElement('mark');
        mark.textContent = text.slice(start, start + term.length);
        target.append(text.slice(0, start), mark, text.slice(start + term.length));
    }

    function makeRow(record, query = '') {
        const isAction = typeof record.action === 'string' && record.action !== '';
        if (typeof record.title !== 'string' || !record.title
            || (isAction && (typeof record.confirmation !== 'string' || !record.confirmation.trim()))) return null;

        const control = document.createElement(isAction ? 'button' : 'a');
        control.className = 'ha-quick-search-row' + (isAction ? ' is-action' : '');
        control.id = 'hyva-quick-search-option-' + (++rowCount);
        control.tabIndex = -1;
        control.setAttribute('role', 'option');
        control.setAttribute('aria-selected', 'false');
        if (isAction) {
            control.type = 'button';
            control.addEventListener('click', () => openReview(record));
        } else {
            try {
                if (typeof record.url !== 'string' || !record.url) return null;
                const url = new URL(record.url, location.href);
                if (!['http:', 'https:'].includes(url.protocol) || url.username || url.password
                    || (url.origin !== location.origin && record.category !== 'navigation')) return null;
                control.href = url.href;
                if (record.target === '_blank' || newTabLinks.has(url.href) || url.origin !== location.origin) {
                    control.target = '_blank';
                    control.rel = 'noopener noreferrer';
                }
            } catch {
                return null;
            }
        }

        // A result may name one of the icons shipped in the template; its markup never comes from the response.
        const named = typeof record.icon === 'string' && !['enter', 'star'].includes(record.icon)
            ? icons.get(record.icon) : undefined;
        const icon = named ?? icons.get(record.category) ?? icons.get(isAction ? 'actions' : 'record');
        const copy = document.createElement('span');
        copy.className = 'ha-quick-search-row-copy';
        const title = document.createElement('span');
        title.className = 'ha-quick-search-row-title';
        highlight(title, record.title, query);
        copy.append(title);
        if (Array.isArray(record.context)) {
            const context = document.createElement('span');
            context.className = 'ha-quick-search-row-context';
            context.textContent = record.context.filter(part => typeof part === 'string' && part).join(' · ');
            if (context.textContent) copy.append(context);
        }
        control.append(icon.cloneNode(true), copy);
        const kind = isAction ? messages.actionKind : record.type;
        if (typeof kind === 'string' && kind) {
            const type = document.createElement('span');
            type.className = 'ha-quick-search-row-type';
            type.textContent = kind;
            control.append(type);
        }
        const go = icons.get('enter').cloneNode(true);
        go.className = 'ha-quick-search-row-go';
        control.append(go);

        const row = document.createElement('li');
        row.setAttribute('role', 'none');
        row.pinRecord = record;
        row.append(control);
        if (!record.pin && !menuPin(record)) return row;
        // The pin sits beside the option rather than inside it, so a link never contains a button.
        const pin = document.createElement('button');
        pin.type = 'button';
        pin.className = 'ha-quick-search-pin ha-quick-search-star';
        pin.tabIndex = -1;
        pin.record = record;
        pin.append(icons.get('star').querySelector('svg').cloneNode(true));
        pin.addEventListener('click', event => {
            event.preventDefault();
            event.stopPropagation();
            togglePin(record);
        });
        syncPinButton(pin, record);
        row.append(pin);
        return row;
    }

    function rows() {
        return [...results.querySelectorAll('.ha-quick-search-row')].filter(row => !row.closest('[hidden]'));
    }

    const enterLabel = dialog.querySelector('[data-quick-search-enter-label]');
    function describeEnter(row) {
        if (!enterLabel) return;
        const kind = !row ? 'open' : row.classList.contains('is-action') ? 'review' : row.target === '_blank' ? 'newTab' : 'open';
        enterLabel.textContent = enterLabel.dataset[kind] ?? enterLabel.dataset.open;
    }

    function setActive(row, scroll = true) {
        if (active && active !== row) active.setAttribute('aria-selected', 'false');
        active = row ?? null;
        describeEnter(active);
        if (active) {
            active.setAttribute('aria-selected', 'true');
            input.setAttribute('aria-activedescendant', active.id);
            if (scroll) active.scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
        // The combobox is expanded while the listbox shows options; the review and empty states collapse it.
        input.setAttribute('aria-expanded', String(rows().length > 0));
    }

    function settleActive() {
        const current = rows();
        setActive(active && current.includes(active) ? active : current[0], false);
    }

    function showShortcuts(query) {
        const urls = new Set();
        for (const section of shortcuts) {
            const source = section.dataset.quickSearchShortcuts === 'pinned' ? 'pin' : 'recent';
            // Pages aren't tied to a store view, so pinned and recent stay when the search is scoped.
            const links = query || category !== 'all'
                ? [] : menu?.querySelectorAll(`[data-nav-${source}-list] a[href]`) ?? [];
            const pinned = source === 'pin';
            const records = [...links].map(link => {
                const title = link.textContent.trim();
                const context = link.title.startsWith(title + ' · ') ? [link.title.slice(title.length + 3)] : [];
                return { title, context, url: link.href, target: link.target, category: 'navigation', type: messages.destination, pin: recordReference(link.href) };
            });
            if (pinned && !query && category === 'all') {
                records.push(...pins.map(pin => resolvedPins.get(pin)).filter(Boolean));
            }
            const entries = [];
            for (const record of records) {
                const key = pinKey(record);
                if (!key || urls.has(key)) continue;
                const row = makeRow(record);
                if (row) {
                    urls.add(key);
                    entries.push(row);
                }
                if (!pinned && entries.length === 5) break;
            }
            showResults(section, entries);
        }
        return urls;
    }

    function stopSearch() {
        clearTimeout(timer);
        request?.abort();
        request = undefined;
    }

    // Suggestions follow the page you're on: before anything is typed, the other pages in its menu section lead.
    function sectionSuggestions() {
        if (category !== 'all') return [];
        const current = menu?.querySelector('.ha-nav-panel a[aria-current="page"]');
        const panel = current?.closest('.ha-nav-panel');
        if (!panel) return [];
        const section = panel.querySelector('.ha-nav-panel-title')?.textContent.replace(/\s+/g, ' ').trim() ?? '';
        return [...panel.querySelectorAll('a[href]:not([aria-current])')]
            .filter(link => !link.closest('.ha-nav-panel-title') && link.textContent.trim())
            .slice(0, 4)
            .map(link => ({
                title: link.textContent.replace(/\s+/g, ' ').trim(),
                context: section ? [section] : [],
                url: link.href,
                target: link.target,
                category: 'navigation',
                type: messages.destination,
                pin: recordReference(link.href),
            }));
    }

    async function search(query, shortcutUrls) {
        const controller = new AbortController();
        request = controller;
        try {
            const cacheKey = query ? '' : category + '|' + store.value;
            let data = cacheKey ? suggestionCache.get(cacheKey) : undefined;
            if (!data) {
                const url = new URL(messages.searchUrl, location.href);
                const body = new URLSearchParams({
                    q: query, category, store: store.value, form_key: form.elements.namedItem('form_key').value,
                });
                const response = await fetch(url, { ...requestOptions, method: 'POST', body, signal: controller.signal });
                data = await response.json();
                if (!response.ok || !Array.isArray(data?.results)) throw new Error('Search failed');
                if (cacheKey && !data.partial) suggestionCache.set(cacheKey, data);
            }
            if (controller.signal.aborted) return;

            const records = [...(query ? [] : sectionSuggestions()), ...data.results];
            const seenKeys = new Set(shortcutUrls);
            const entries = records.filter(record => {
                if (!record) return false;
                const key = pinKey(record);
                if (key && seenKeys.has(key)) return false;
                if (key) seenKeys.add(key);
                return true;
            }).map(record => makeRow(record, query)).filter(Boolean);
            resultsHeading.textContent = query ? messages.resultsHeading : messages.suggestions;
            showResults(matches, entries);
            const empty = entries.length || shortcutUrls.size ? '' : query ? messages.empty : messages.noSuggestions;
            const visibleStatus = data.partial ? messages.partial : empty;
            showStatus(status, visibleStatus || messages.ready, !visibleStatus);
        } catch {
            if (!controller.signal.aborted) showStatus(status, messages.error);
        } finally {
            if (request === controller) request = undefined;
            settleActive();
        }
    }

    function scheduleSearch() {
        closeReview(false);
        stopSearch();
        showResults(matches, []);
        scroller.scrollTop = 0;
        active = null;
        const query = input.value.trim();
        const shortcutUrls = showShortcuts(query);
        settleActive();
        if ([...query].length === 1) {
            showStatus(status, messages.idle);
            return;
        }
        showStatus(status, query || !shortcutUrls.size ? messages.loading : '');
        timer = setTimeout(() => search(query, shortcutUrls), query ? 200 : 0);
    }

    // Actions that change something are reviewed in place: what runs, and on which store view.
    function openReview(record) {
        const global = record.global === true;
        const scope = global ? store.options[0].textContent.trim() : storeName();
        pendingAction = { action: record.action, store: global ? '' : store.value };
        review.querySelector('h2').textContent = record.title;
        review.querySelector('#hyva-quick-search-action-message').textContent = record.confirmation;
        review.querySelector('[data-quick-search-review-scope]').textContent = messages.reviewScope.replace('%1', scope);
        actionStatus.hidden = true;
        actionStatus.textContent = '';
        groups.forEach(group => { group.dataset.reviewHidden = String(!group.hidden); group.hidden = true; });
        status.classList.add('sr-only');
        review.hidden = false;
        dialog.dataset.reviewing = '';
        setActive(null);
        submit.focus();
    }

    function closeReview(restore = true) {
        if (review.hidden) return;
        review.hidden = true;
        delete dialog.dataset.reviewing;
        pendingAction = undefined;
        if (restore) {
            groups.forEach(group => { group.hidden = group.dataset.reviewHidden !== 'true'; });
            settleActive();
            input.focus();
        }
    }

    function setRunning(value) {
        running = value;
        back.disabled = value;
        submit.disabled = value;
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!pendingAction || running) return;

        setRunning(true);
        actionStatus.hidden = false;
        actionStatus.textContent = messages.actionRunning;
        const body = new URLSearchParams(new FormData(form));
        body.set('action', pendingAction.action);
        body.set('store', pendingAction.store);
        try {
            const response = await fetch(messages.actionUrl, { ...requestOptions, method: 'POST', body });
            const data = await response.json();
            const message = typeof data?.message === 'string' ? data.message : '';
            if (response.ok && data?.error !== true && typeof data?.message === 'string') {
                closeReview();
                showStatus(status, message || messages.actionComplete);
                status.classList.add('is-success');
                status.scrollIntoView({ block: 'nearest' });
            } else {
                actionStatus.textContent = message || messages.actionError;
            }
        } catch {
            actionStatus.textContent = messages.actionError;
        } finally {
            setRunning(false);
        }
    });
    back.addEventListener('click', () => closeReview());

    function selectCategory(selected) {
        category = selected;
        for (const button of categories) {
            button.setAttribute('aria-pressed', String(button.dataset.quickSearchCategory === selected));
        }
    }

    function open(term = '') {
        opener = document.activeElement;
        menuPins = undefined;
        suggestionCache.clear();
        input.value = term.slice(0, 200);
        const scoped = pageStore();
        if (scoped !== null) store.value = scoped;
        syncStoreLabel();
        selectCategory('all');
        dialog.showModal();
        resolvePins();
        scheduleSearch();
    }

    input.addEventListener('input', event => {
        status.classList.remove('is-success');
        if (!event.isComposing) scheduleSearch();
    });
    input.addEventListener('compositionend', scheduleSearch);
    store.addEventListener('change', () => {
        resolvePins();
        syncStoreLabel();
        scheduleSearch();
        input.focus();
    });
    for (const button of categories) {
        button.addEventListener('click', event => {
            if (category === button.dataset.quickSearchCategory) return;
            selectCategory(button.dataset.quickSearchCategory);
            scheduleSearch();
            if (event.detail) input.focus();
        });
    }
    results.addEventListener('pointermove', event => {
        const row = event.target.closest('li')?.querySelector(':scope > .ha-quick-search-row');
        if (row && row !== active) setActive(row, false);
    });
    results.addEventListener('mousedown', event => {
        // Keep focus in the field so the arrow keys keep working after a click.
        if (event.target.closest('.ha-quick-search-row')) event.preventDefault();
    });

    dialog.querySelector('[data-quick-search-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const { left, right, top, bottom } = dialog.getBoundingClientRect();
        if (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom) dialog.close();
    });
    dialog.addEventListener('cancel', event => {
        // Escape steps back out of a review first, and never interrupts a running action.
        if (running || !review.hidden) {
            event.preventDefault();
            if (!running) closeReview();
        }
    });
    window.addEventListener('pagehide', () => {
        if (dialog.open) dialog.close();
    });
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        pinRequest?.abort();
        resolvedPins.clear();
        stopSearch();
        closeReview(false);
        groups.forEach(group => { group.hidden = !group.querySelector('li'); });
        (opener?.isConnected && opener !== document.body ? opener : trigger).focus({ preventScroll: true });
    });
    dialog.addEventListener('keydown', event => {
        if (event.isComposing || !review.hidden || event.target !== input) return;
        if (event.metaKey || event.ctrlKey) {
            // Ctrl+Enter or Cmd+Enter opens the highlighted link in a new tab and keeps the search open.
            if (event.key === 'Enter' && !event.altKey && !event.shiftKey && active?.tagName === 'A') {
                event.preventDefault();
                window.open(active.href, '_blank', 'noopener');
            }
            return;
        }
        if (event.altKey) {
            if (event.code === 'KeyS' && active) {
                event.preventDefault();
                togglePin(active.closest('li').pinRecord);
            }
            return;
        }
        const all = rows();
        if (event.key === 'Enter' && active) {
            event.preventDefault();
            active.click();
        } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && all.length) {
            event.preventDefault();
            const index = all.indexOf(active);
            const step = event.key === 'ArrowDown' ? 1 : -1;
            setActive(all[(index + step + all.length) % all.length]);
        } else if (['Home', 'End'].includes(event.key) && !event.shiftKey && all.length) {
            event.preventDefault();
            setActive(event.key === 'Home' ? all[0] : all[all.length - 1]);
        }
    });
    if (/Mac|iP/.test(navigator.platform)) {
        dialog.querySelectorAll('[data-quick-search-alt-key]').forEach(key => { key.textContent = '⌥'; });
    }
    document.body.append(fragment);
    return { dialog, open, get running() { return running; } };
});
