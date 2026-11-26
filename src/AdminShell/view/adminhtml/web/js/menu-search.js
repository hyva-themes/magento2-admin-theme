(() => {
    const trigger = document.querySelector('[data-admin-menu-find]');
    if (!trigger || typeof HTMLDialogElement === 'undefined' || !('showModal' in HTMLDialogElement.prototype)) return;

    const menu = document.querySelector('.ha-navigation');
    const dialog = document.querySelector('[data-admin-menu-find-dialog]')?.content.firstElementChild?.cloneNode(true);
    if (!dialog) return;

    const input = dialog.querySelector('input');
    const close = dialog.querySelector('button');
    const results = dialog.querySelector('.ha-menu-dialog-results');
    const destinations = results.querySelector('[data-admin-search-destinations]') ?? results;
    const sources = [...results.querySelectorAll('[data-admin-search-source]')].map(element => ({
        element,
        results: element.querySelector('[data-admin-search-results]'),
        status: element.querySelector('[data-admin-search-status]'),
        isMagento: element.dataset.format === 'magento',
    })).filter(source => source.results && source.status);
    if (!menu?.querySelector('a[href]') && !sources.length) return;

    const resultClasses = 'grid min-h-(--size-control) items-center rounded-control px-2.5 py-1.75';
    let entries;
    let opener;

    function getEntries() {
        if (entries) return entries;
        const branchLinks = new Map(Array.from(menu?.querySelectorAll('[data-nav-forward]') ?? [], button => [
            button.dataset.navForward, button,
        ]));
        // Pinned and recent shortcuts repeat real menu links, so search only the originals.
        entries = Array.from(menu?.querySelectorAll('a[href]:not([data-nav-copy])') ?? [], link => {
            const levels = [];
            let branch = branchLinks.get(link.closest('[data-nav-pane]')?.id);
            while (branch) {
                const label = branch.querySelector('.ha-menu-label')
                    ?? branch.closest('li').querySelector(':scope > a .ha-menu-label');
                if (label) levels.unshift(label.textContent.trim());
                branch = branchLinks.get(branch.closest('[data-nav-pane]')?.id);
            }
            const label = link.textContent.trim();
            const context = levels.join(' / ');
            const searchLabel = label.toLocaleLowerCase();
            return { link, label, context, searchLabel, searchText: searchLabel + ' ' + context.toLocaleLowerCase() };
        });
        return entries;
    }

    function resultLink(href, label, context, target = '') {
        const result = document.createElement('a');
        result.className = resultClasses + ' hover:bg-accent-subtle focus-visible:-outline-offset-2 focus-visible:bg-accent-subtle';
        result.href = href;
        const title = document.createElement('span');
        title.textContent = label;
        result.append(title);
        if (context) {
            const path = document.createElement('small');
            path.className = 'text-xs/[inherit] text-muted wrap-anywhere';
            path.textContent = context;
            result.append(path);
        }
        if (target) {
            result.target = target;
            result.rel = 'noopener';
        }
        return result;
    }

    function filter() {
        const query = input.value.trim();
        const term = query.toLocaleLowerCase();
        let matches = getEntries();
        if (query) {
            const terms = term.split(/\s+/);
            matches = matches.filter(({ searchText }) => terms.every(word => searchText.includes(word)));
            matches.sort((first, second) => Number(second.searchLabel.startsWith(term))
                - Number(first.searchLabel.startsWith(term)));
        }
        const visible = matches.slice(0, 24).map(({ link, label, context }) => resultLink(
            link.href, label, context, link.target
        ));
        if (!visible.length) {
            const empty = document.createElement('p');
            empty.className = resultClasses;
            empty.textContent = trigger.dataset.emptyMessage;
            empty.setAttribute('role', 'status');
            visible.push(empty);
        }
        destinations.replaceChildren(...visible);
        for (const source of sources) scheduleSearch(source, query);
    }

    function stopSearch(source) {
        clearTimeout(source.timer);
        source.request?.abort();
        source.request = null;
    }

    function showStatus(source, text) {
        source.status.textContent = text;
        source.status.hidden = !text;
    }

    function scheduleSearch(source, query) {
        stopSearch(source);
        source.results.replaceChildren();
        source.element.hidden = [...query].length < Number(source.element.dataset.minLength || 2);
        if (source.element.hidden) return;

        showStatus(source, source.element.dataset.loading);
        source.timer = setTimeout(() => search(source, query), 220);
    }

    function sourceLink(source, record) {
        const label = source.isMagento ? record?.name : record?.title;
        if (typeof label !== 'string' || typeof record.url !== 'string' || !record.url) return null;

        try {
            const url = new URL(record.url, location.href);
            if (url.origin !== location.origin || url.username || url.password) return null;

            const parts = source.isMagento ? [record.type, record.description] : record.context;
            const context = Array.isArray(parts) ? parts.filter(text => typeof text === 'string' && text.trim()) : [];
            return resultLink(url.href, label, context.join(source.isMagento ? ' · ' : ' / '));
        } catch {
            return null;
        }
    }

    async function search(source, query) {
        const controller = new AbortController();
        source.request = controller;
        try {
            const url = new URL(source.element.dataset.url, location.href);
            if (source.isMagento) url.searchParams.set('isAjax', '1');
            url.searchParams.set(source.isMagento ? 'query' : 'q', query);
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                mode: 'same-origin', redirect: 'error', signal: controller.signal,
            });
            const data = await response.json();
            const records = source.isMagento ? data : data?.results;
            if (!response.ok || !Array.isArray(records) || (source.isMagento && records.some(item => item?.id === 'error'))) {
                throw new Error('Search failed');
            }
            if (controller.signal.aborted) return;

            const links = records.map(record => sourceLink(source, record)).filter(Boolean);
            source.results.replaceChildren(...links);
            showStatus(source, links.length ? '' : source.element.dataset.empty);
        } catch {
            if (!controller.signal.aborted) showStatus(source, source.element.dataset.error);
        } finally {
            if (source.request === controller) source.request = null;
        }
    }

    function open() {
        if (document.querySelector('dialog[open]')) return;
        opener = document.activeElement;
        input.value = '';
        filter();
        dialog.showModal();
    }

    input.addEventListener('input', filter);
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        sources.forEach(stopSearch);
        (opener?.isConnected ? opener : trigger).focus({ preventScroll: true });
    });
    dialog.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            dialog.close();
            return;
        }
        const links = [...results.querySelectorAll('a')];
        const index = links.indexOf(document.activeElement);
        if (event.key === 'Enter' && event.target === input && links.length) {
            event.preventDefault();
            links[0].click();
        } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && (event.target === input || index !== -1)) {
            event.preventDefault();
            const next = event.key === 'ArrowDown' ? index + 1 : (index === -1 ? links.length - 1 : index - 1);
            (links[next] ?? input).focus();
        }
    });
    document.addEventListener('keydown', event => {
        if (event.repeat || (!event.metaKey && !event.ctrlKey) || event.key.toLowerCase() !== 'k') return;
        if (dialog.open) {
            event.preventDefault();
            dialog.close();
        } else if (!document.querySelector('dialog[open]')) {
            event.preventDefault();
            open();
        }
    });

    document.body.append(dialog);
    trigger.hidden = false;
    trigger.addEventListener('click', open);
})();
