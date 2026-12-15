/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Find a setting (config/search.phtml), at the top of Configuration's Tree panel:
 * - from two characters it asks the server (sections and settings by name, and settings by their value at the scope
 *   being edited, up to 12) and the results replace the Tree until the field is cleared;
 * - each result is a Tree item: its name with the match in bold, then where it is ("Group › Section › Group"); a match
 *   by value reads “value” · Label;
 * - Enter opens the first result (also when pressed before the results arrive), Down moves into them (ui-tree.js
 *   gives them the Tree's keys), Up from the first goes back to the field, Escape clears;
 * - a result in the section on the page opens its group and focuses the setting without leaving the page, as a
 *   link with that setting's hash does.
 */
(() => {
    const { post, fill } = window.hyvaAdminUtils;
    const widget = document.querySelector('[data-setting-search-url]');
    const panel = widget?.closest('[data-config-nav]');
    const results = panel?.querySelector('[data-setting-search-results]');
    if (!widget || !panel || !results) {
        return;
    }

    const search = widget.querySelector('[data-setting-search-input]');
    const sections = panel.querySelector('[data-setting-search-directory]');
    const status = results.querySelector('[role="status"]');
    const list = results.querySelector('[data-setting-search-list]');
    const template = results.querySelector('template[data-setting-search-item]');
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
        list.replaceChildren();
    }

    // The text with the first match of the query (or else of its first word found) in bold.
    function highlight(element, text, query) {
        const lower = text.toLocaleLowerCase();
        const words = [query, ...query.split(/\s+/)].map(word => word.toLocaleLowerCase()).filter(Boolean);
        const word = words.find(candidate => lower.includes(candidate));
        if (!word) {
            element.append(text);
            return;
        }
        const at = lower.indexOf(word);
        const bold = document.createElement('b');
        bold.textContent = text.slice(at, at + word.length);
        element.append(text.slice(0, at), bold, text.slice(at + word.length));
    }

    function getItem({ title, context, url, value }, query) {
        const href = new URL(url, window.location.href);
        if (href.origin !== window.location.origin || href.username || href.password) {
            return null;
        }

        const item = template.content.firstElementChild.cloneNode(true);
        const link = item.querySelector('a');
        const name = item.querySelector('[data-setting-search-title]');
        link.href = href.href;
        // A match by the setting's value here shows that value first: “value” · Label.
        if (typeof value === 'string') {
            const [before, after] = fill(widget.dataset.searchValue, '\u0000', title).split('\u0000');
            name.append(before);
            highlight(name, value, query);
            name.append(after);
        } else {
            highlight(name, title, query);
        }
        item.querySelector('[data-setting-search-path]').textContent = context.join(' › ');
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

            // Sections first, then settings, as the server ranks them; at most 12.
            const records = [...data.results.filter(record => record.kind === 'section'),
                ...data.results.filter(record => record.kind !== 'section')].slice(0, 12);
            const items = records.map(record => getItem(record, query)).filter(Boolean);
            list.replaceChildren(...items);
            const hasResults = items.length > 0;
            setStatus(hasResults ? widget.dataset.searchReady : fill(widget.dataset.searchEmpty, query), hasResults);
            document.dispatchEvent(new Event('hyva:ui-tree:refresh'));
            if (openFirst && hasResults && document.activeElement === search) {
                list.querySelector('a')?.click();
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

    panel.addEventListener('keydown', event => {
        const active = document.activeElement;
        if (active !== search && !results.contains(active)) {
            return;
        }
        if (event.key === 'Escape' && search.value) {
            event.preventDefault();
            event.stopPropagation();
            search.value = '';
            findSettings();
            search.focus();
            return;
        }

        const links = [...list.querySelectorAll('a')];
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
        } else if (event.key === 'ArrowDown' && active === search) {
            event.preventDefault();
            links[0].focus();
        } else if (event.key === 'ArrowUp' && active === links[0]) {
            event.preventDefault();
            search.focus();
        }
    });

    search.addEventListener('input', findSettings);
    // The field shows before this script runs; pick up anything typed into it meanwhile.
    if (search.value) {
        findSettings();
    }
    window.addEventListener('pageshow', () => {
        if (search.value && !list.children.length) {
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
        // Over the page, the panel steps aside for the setting.
        if (panel.matches(':popover-open')) {
            panel.hidePopover();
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
