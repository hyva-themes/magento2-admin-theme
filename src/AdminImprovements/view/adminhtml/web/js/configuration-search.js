/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const { post } = window.hyvaAdminUtils;
    const widget = document.querySelector('[data-setting-search-url]');
    const directory = widget?.closest('.ha-config-directory');
    if (!directory || !widget) {
        return;
    }

    const search = widget.querySelector('[data-setting-search-input]');
    const sections = directory.querySelector('[data-setting-search-directory]');
    const results = widget.querySelector('[data-setting-search-results]');
    const status = results.querySelector('[role="status"]');
    const groups = Array.from(results.querySelectorAll('[data-setting-search-kind]'), group => ({
        element: group,
        list: group.querySelector('ul'),
        kind: group.dataset.settingSearchKind,
    }));
    // The page's width, not the window's: a docked second menu level narrows the page (shell.js).
    const wide = (window.hyvaAdminPageQuery?.('52rem') ?? window.matchMedia('(min-width: 68rem)'));
    let timer;
    let request;
    // Enter pressed while the results are still on their way opens the first one when they arrive.
    let openFirst = false;

    function setStatus(message, hasResults = false) {
        status.textContent = message;
        status.classList.toggle('sr-only', hasResults);
    }

    function clearResults() {
        clearTimeout(timer);
        request?.abort();
        results.removeAttribute('aria-busy');
        for (const { element, list } of groups) {
            list.replaceChildren();
            element.hidden = true;
        }
    }

    function getLink({ title, context, url, value }) {
        const href = new URL(url, window.location.href);
        if (href.origin !== window.location.origin || href.username || href.password) {
            return null;
        }

        const item = document.createElement('li');
        const link = document.createElement('a');
        const label = document.createElement('strong');
        const path = document.createElement('span');
        link.className = 'grid gap-0.5 rounded-control px-2.5 py-1.75 text-ink wrap-anywhere hover:bg-control-hover'
            + ' focus-visible:bg-control-hover';
        label.className = 'text-[.8125rem] font-semibold';
        path.className = 'text-xs text-muted';
        link.href = href.href;
        label.textContent = title;
        path.textContent = context.join(' / ');
        link.append(label, path);
        // A match by the setting's value here shows that value.
        if (typeof value === 'string') {
            const matched = document.createElement('span');
            matched.className = 'text-xs text-secondary';
            matched.textContent = widget.dataset.searchValue.replace('%1', () => value);
            link.append(matched);
        }
        item.append(link);
        return item;
    }

    async function loadResults(query, currentRequest) {
        try {
            const data = await post(widget.dataset.settingSearchUrl, { q: query, form_key: widget.dataset.formKey }, {
                signal: currentRequest.signal,
            });
            if (currentRequest.signal.aborted) {
                return;
            }

            let hasResults = false;
            for (const { element, list, kind } of groups) {
                const items = data.results.filter(record => record.kind === kind).map(getLink).filter(Boolean);
                list.replaceChildren(...items);
                element.hidden = !items.length;
                hasResults ||= items.length > 0;
            }
            setStatus(hasResults ? widget.dataset.searchReady : widget.dataset.searchEmpty, hasResults);
            if (openFirst && hasResults && document.activeElement === search) {
                results.querySelector('a')?.click();
            }
            openFirst = false;
        } catch {
            if (!currentRequest.signal.aborted) {
                setStatus(widget.dataset.searchError);
                sections.hidden = false;
            }
        } finally {
            if (!currentRequest.signal.aborted) {
                results.removeAttribute('aria-busy');
            }
        }
    }

    function findSettings() {
        openFirst = false;
        clearResults();
        const query = search.value.trim();
        const isSearchable = [...query].length >= 2;
        results.hidden = !query;
        sections.hidden = isSearchable;
        if (!isSearchable) {
            setStatus(query ? widget.dataset.searchIdle : '');
            return;
        }

        const currentRequest = new AbortController();
        request = currentRequest;
        results.setAttribute('aria-busy', 'true');
        setStatus(widget.dataset.searchLoading);
        timer = setTimeout(() => loadResults(query, currentRequest), 160);
    }

    function getLinkedControl(hash) {
        const control = document.getElementById(hash.slice(1));
        return control?.matches('[data-config-input]') ? control : null;
    }

    function focusLinkedSetting() {
        const id = window.location.hash.slice(1);
        const input = getLinkedControl(window.location.hash);
        const field = input?.closest('[data-config-field]');
        if (!field) {
            return;
        }

        const fieldGroups = [];
        for (let group = field.closest('[data-config-group]'); group; group = group.parentElement.closest('[data-config-group]')) {
            group.dataset.settingJump = '';
            group.open = true;
            fieldGroups.push(group);
        }

        const fieldVisible = field.closest('[hidden]') === null;
        const picker = document.getElementById(id + '-trigger');
        const inherit = field.querySelector('[data-config-inherit]');
        const target = fieldVisible
            ? [picker, input, inherit].find(element => element && !element.matches(':disabled') && element.getClientRects().length)
            : fieldGroups.find(group => group.closest('[hidden]') === null)?.querySelector(':scope > summary');
        if (fieldVisible) {
            field.dataset.settingMatch = '';
            if (!target) {
                field.tabIndex = -1;
            }
        }

        const focus = target || (fieldVisible ? field : null);
        focus?.focus({ preventScroll: true });
        (fieldVisible ? field : focus)?.scrollIntoView({ block: 'center', behavior: 'instant' });
        requestAnimationFrame(() => fieldGroups.forEach(group => delete group.dataset.settingJump));
    }

    directory.addEventListener('keydown', event => {
        const active = document.activeElement;
        if (active !== search && !results.contains(active)) {
            return;
        }
        if (event.key === 'Escape' && search.value) {
            event.preventDefault();
            search.value = '';
            findSettings();
            search.focus();
            return;
        }

        const links = [...results.querySelectorAll('a')];
        if (!links.length) {
            if (event.key === 'Enter' && active === search && results.hasAttribute('aria-busy')) {
                event.preventDefault();
                openFirst = true;
            }
            return;
        }
        if (event.key === 'Enter' && active === search) {
            event.preventDefault();
            links[0].click();
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const index = links.indexOf(active);
            const next = event.key === 'ArrowDown' ? index + 1 : (index === -1 ? links.length - 1 : index - 1);
            (links[next] || search).focus();
        }
    });

    search.addEventListener('input', findSettings);
    // The field shows before this script runs; pick up anything typed into it meanwhile.
    if (search.value) {
        findSettings();
    }
    window.addEventListener('pageshow', () => {
        if (search.value && results.hidden) {
            findSettings();
        }
    });

    results.addEventListener('click', event => {
        const link = event.target.closest('a');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey
            || !getLinkedControl(link.hash)) {
            return;
        }

        event.preventDefault();
        if (window.location.hash !== link.hash) {
            window.history.pushState(null, '', link.hash);
        }
        if (!wide.matches) {
            directory.open = false;
        }
        requestAnimationFrame(focusLinkedSetting);
    });

    window.addEventListener('hashchange', () => requestAnimationFrame(focusLinkedSetting));
    if (document.readyState === 'complete') {
        focusLinkedSetting();
    } else {
        window.addEventListener('load', focusLinkedSetting, { once: true });
    }
})();
