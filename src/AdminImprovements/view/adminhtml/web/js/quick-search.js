(() => {
    const trigger = document.querySelector('[data-admin-menu-find]');
    const template = document.querySelector('[data-quick-search-template]');
    if (!trigger || !template || typeof HTMLDialogElement === 'undefined' || !('showModal' in HTMLDialogElement.prototype)) {
        return;
    }

    const fragment = template.content.cloneNode(true);
    const dialog = fragment.querySelector('[data-quick-search]');
    const confirmation = fragment.querySelector('[data-quick-search-confirm]');
    const input = dialog.querySelector('[data-quick-search-input]');
    const store = dialog.querySelector('[data-quick-search-store]');
    const categories = [...dialog.querySelectorAll('[data-quick-search-category]')];
    const results = dialog.querySelector('[data-quick-search-results]');
    const matches = dialog.querySelector('[data-quick-search-matches]');
    const resultsHeading = matches.querySelector('h2');
    const status = dialog.querySelector('[data-quick-search-status]');
    const icons = new Map([...dialog.querySelector('[data-quick-search-icons]').content.children].map(
        icon => [icon.dataset.icon, icon]
    ));
    const menu = document.querySelector('.ha-navigation');
    const newTabLinks = new Set(Array.from(menu?.querySelectorAll('a[target="_blank"]') ?? [], link => link.href));
    const shortcuts = [...dialog.querySelectorAll('[data-quick-search-shortcuts]')];
    const form = confirmation.querySelector('form');
    const cancel = form.querySelector('[type="button"]');
    const submit = form.querySelector('[type="submit"]');
    const actionStatus = confirmation.querySelector('[data-quick-search-action-status]');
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

    function showStatus(element, message, screenReaderOnly = false) {
        element.textContent = message;
        element.classList.toggle('sr-only', screenReaderOnly || !message);
    }

    function showResults(section, entries) {
        section.querySelector('ul').replaceChildren(...entries);
        section.hidden = !entries.length;
    }

    function makeRow(record) {
        const isAction = typeof record.action === 'string' && record.action !== '';
        if (typeof record.title !== 'string' || !record.title
            || (isAction && (typeof record.confirmation !== 'string' || !record.confirmation.trim()))) return null;

        const control = document.createElement(isAction ? 'button' : 'a');
        control.className = 'ha-quick-search-row';
        if (isAction) {
            control.type = 'button';
            control.addEventListener('click', () => openConfirmation(record));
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

        const icon = icons.get(record.category) ?? icons.get(isAction ? 'actions' : 'record');
        const copy = document.createElement('span');
        const title = document.createElement('span');
        title.className = 'ha-quick-search-row-title';
        title.textContent = record.title;
        copy.append(title);
        if (Array.isArray(record.context)) {
            const context = document.createElement('small');
            context.className = 'ha-quick-search-row-context';
            context.textContent = record.context.filter(part => typeof part === 'string' && part).join(' · ');
            if (context.textContent) copy.append(context);
        }
        control.append(icon.cloneNode(true), copy);
        if (typeof record.type === 'string' && record.type) {
            const type = document.createElement('span');
            type.className = 'ha-quick-search-row-type';
            type.textContent = record.type;
            control.append(type);
        }

        const row = document.createElement('li');
        row.append(control);
        return row;
    }

    function showShortcuts(query) {
        const urls = new Set();
        for (const section of shortcuts) {
            const source = section.dataset.quickSearchShortcuts === 'pinned' ? 'pin' : 'recent';
            const links = query || category !== 'all' || store.value
                ? [] : menu?.querySelectorAll(`[data-nav-${source}-list] a[href]`) ?? [];
            const entries = [];
            for (const link of links) {
                if (urls.has(link.href)) continue;
                const title = link.textContent.trim();
                const context = link.title.startsWith(title + ' · ') ? [link.title.slice(title.length + 3)] : [];
                const row = makeRow({
                    title, context, url: link.href, target: link.target, category: 'navigation', type: messages.destination,
                });
                if (row) {
                    urls.add(link.href);
                    entries.push(row);
                }
                if (entries.length === 5) break;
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

    async function search(query, shortcutUrls) {
        const controller = new AbortController();
        request = controller;
        try {
            const url = new URL(messages.searchUrl, location.href);
            url.searchParams.set('q', query);
            url.searchParams.set('category', category);
            url.searchParams.set('store', store.value);
            const response = await fetch(url, { ...requestOptions, signal: controller.signal });
            const data = await response.json();
            if (!response.ok || !Array.isArray(data?.results)) throw new Error('Search failed');
            if (controller.signal.aborted) return;

            const entries = data.results.filter(record => record && !shortcutUrls.has(record.url)).map(makeRow).filter(Boolean);
            resultsHeading.textContent = query ? messages.resultsHeading : messages.suggestions;
            showResults(matches, entries);
            const empty = entries.length || shortcutUrls.size ? '' : query ? messages.empty : messages.noSuggestions;
            const visibleStatus = data.partial ? messages.partial : empty;
            showStatus(status, visibleStatus || messages.ready, !visibleStatus);
        } catch {
            if (!controller.signal.aborted) showStatus(status, messages.error);
        } finally {
            if (request === controller) request = undefined;
        }
    }

    function scheduleSearch() {
        stopSearch();
        showResults(matches, []);
        results.scrollTop = 0;
        const query = input.value.trim();
        const shortcutUrls = showShortcuts(query);
        if ([...query].length === 1) {
            showStatus(status, messages.idle);
            return;
        }
        showStatus(status, query || !shortcutUrls.size ? messages.loading : '');
        timer = setTimeout(() => search(query, shortcutUrls), query ? 200 : 0);
    }

    function openConfirmation(record) {
        pendingAction = { action: record.action, store: store.value };
        confirmation.querySelector('h2').textContent = record.title;
        confirmation.querySelector('#hyva-quick-search-action-message').textContent = record.confirmation;
        showStatus(actionStatus, '');
        confirmation.showModal();
    }

    function setRunning(value) {
        running = value;
        cancel.disabled = value;
        submit.disabled = value;
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!pendingAction || running) return;

        setRunning(true);
        showStatus(actionStatus, messages.actionRunning);
        const body = new URLSearchParams(new FormData(form));
        body.set('action', pendingAction.action);
        body.set('store', pendingAction.store);
        try {
            const response = await fetch(messages.actionUrl, { ...requestOptions, method: 'POST', body });
            const data = await response.json();
            const message = typeof data?.message === 'string' ? data.message : '';
            if (response.ok && data?.error !== true && typeof data?.message === 'string') {
                confirmation.close();
                showStatus(status, message || messages.actionComplete);
                status.scrollIntoView({ block: 'nearest' });
            } else {
                showStatus(actionStatus, message || messages.actionError);
            }
        } catch {
            showStatus(actionStatus, messages.actionError);
        } finally {
            setRunning(false);
        }
    });

    cancel.addEventListener('click', () => confirmation.close());
    confirmation.addEventListener('cancel', event => {
        if (running) event.preventDefault();
    });
    confirmation.addEventListener('close', () => { if (!confirmation.open) pendingAction = undefined; });

    function selectCategory(selected) {
        category = selected;
        for (const button of categories) {
            button.setAttribute('aria-pressed', String(button.dataset.quickSearchCategory === selected));
        }
    }

    function open() {
        if (document.querySelector('dialog[open]')) return;
        opener = document.activeElement;
        input.value = '';
        selectCategory('all');
        dialog.showModal();
        scheduleSearch();
    }

    input.addEventListener('input', event => {
        if (!event.isComposing) scheduleSearch();
    });
    input.addEventListener('compositionend', scheduleSearch);
    store.addEventListener('change', scheduleSearch);
    for (const button of categories) {
        button.addEventListener('click', event => {
            if (category === button.dataset.quickSearchCategory) return;
            selectCategory(button.dataset.quickSearchCategory);
            scheduleSearch();
            if (event.detail) input.focus();
        });
    }

    dialog.querySelector('[data-quick-search-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const { left, right, top, bottom } = dialog.getBoundingClientRect();
        if (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom) dialog.close();
    });
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        stopSearch();
        (opener?.isConnected && opener !== document.body ? opener : trigger).focus({ preventScroll: true });
    });
    dialog.addEventListener('keydown', event => {
        if (event.isComposing || event.altKey || event.metaKey || event.ctrlKey || confirmation.open) return;
        const rows = [...results.querySelectorAll('.ha-quick-search-row')];
        const index = rows.indexOf(document.activeElement);
        if (event.key === 'Enter' && event.target === input && rows.length) {
            event.preventDefault();
            rows[0].click();
        } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && rows.length && (event.target === input || index !== -1)) {
            event.preventDefault();
            const next = event.key === 'ArrowDown' ? index + 1 : (index === -1 ? rows.length - 1 : index - 1);
            (rows[next] ?? input).focus();
        }
    });
    document.addEventListener('keydown', event => {
        if (event.repeat || event.isComposing || event.defaultPrevented || confirmation.open
            || (!event.metaKey && !event.ctrlKey) || event.altKey || event.key.toLowerCase() !== 'k') return;
        if (dialog.open) {
            event.preventDefault();
            dialog.close();
        } else if (!document.querySelector('dialog[open]')) {
            event.preventDefault();
            open();
        }
    });

    document.body.append(fragment);
    trigger.hidden = false;
    trigger.addEventListener('click', open);
})();
