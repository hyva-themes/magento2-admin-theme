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
    const records = results.querySelector('[data-admin-search-records]');
    if (!menu?.querySelector('a[href]') && !records) return;

    const recordResults = records?.querySelector('[data-admin-search-results]');
    const recordStatus = records?.querySelector('[data-admin-search-status]');
    const resultClasses = 'grid min-h-(--size-control) items-center rounded-control px-2.5 py-1.75';
    let entries;
    let opener;
    let searchTimer;
    let activeRequest;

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
        scheduleRecords(query);
    }

    function stopSearch() {
        clearTimeout(searchTimer);
        activeRequest?.abort();
        activeRequest = null;
    }

    function showStatus(text) {
        recordStatus.textContent = text;
        recordStatus.hidden = !text;
    }

    function scheduleRecords(query) {
        if (!records) return;

        stopSearch();
        recordResults.replaceChildren();
        records.hidden = query.length < Number(records.dataset.minLength);
        if (records.hidden) return;

        showStatus(records.dataset.loading);
        searchTimer = setTimeout(() => searchRecords(query), 220);
    }

    function recordLink(record) {
        if (typeof record?.name !== 'string' || typeof record.url !== 'string' || !record.url) return null;

        try {
            const url = new URL(record.url, location.href);
            if (url.origin !== location.origin || url.username || url.password) return null;

            const context = [record.type, record.description].filter(text => typeof text === 'string' && text.trim())
                .join(' · ');
            return resultLink(url.href, record.name, context);
        } catch {
            return null;
        }
    }

    async function searchRecords(query) {
        const controller = new AbortController();
        activeRequest = controller;
        try {
            const url = new URL(records.dataset.url, location.href);
            url.searchParams.set('isAjax', '1');
            url.searchParams.set('query', query);
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                mode: 'same-origin', redirect: 'error', signal: controller.signal,
            });
            const data = await response.json();
            if (!response.ok || !Array.isArray(data) || data.some(item => item?.id === 'error')) {
                throw new Error('Record search failed');
            }
            if (controller.signal.aborted) return;

            const links = data.map(recordLink).filter(Boolean);
            recordResults.replaceChildren(...links);
            showStatus(links.length ? '' : records.dataset.empty);
        } catch {
            if (!controller.signal.aborted) showStatus(records.dataset.error);
        } finally {
            if (activeRequest === controller) activeRequest = null;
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
        stopSearch();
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
