/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The product page's section index ("On this page") and its search:
 * - the section in view is the current entry (aria-current), and its cards show under it as sub-entries;
 * - an entry carries data-dirty once a field in its section changed, data-error while one is invalid;
 * - links in the index and in the header's More menu ("Go to section") scroll the section under the slim bar;
 * - the search narrows the sections to the fields whose label, help, code or value match;
 * - without room for the side column, its frames' cards join the section named by data-product-join (Availability
 *   after General's first card, Stock before Stock and shipping's cards), and go back once there is room.
 */
(() => {
    const editor = document.querySelector('[data-product-editor]');
    const form = editor?.querySelector('[data-product-form]');
    const search = editor?.querySelector('[data-product-search]');
    if (!form || !search) return;

    // data-product-jump: a link inside the page (a card's "Edit in …") to a section or a card.
    const linkSelector = '[data-product-section-link], [data-product-toolbar-link], [data-product-card-link], [data-product-jump]';
    const getLinks = () => [...editor.querySelectorAll(linkSelector)];
    const getSections = () => [...form.querySelectorAll('[data-product-section]')].map(element => ({
        element,
        title: element.querySelector('[data-product-section-title]'),
        aside: Boolean(element.closest('[data-product-aside]')),
    }));
    let links = getLinks();
    let sections = getSections();
    if (sections.length === 0) return;

    const status = editor.querySelector('[data-product-search-status]');
    const noResults = form.querySelector('[data-product-no-results]');
    const index = editor.querySelector('[data-product-section-nav]');
    const toolbar = editor.querySelector('[data-product-toolbar]');
    const searchWrap = search.closest('[data-product-search-wrap]');
    const searchToggle = editor.querySelector('[data-product-search-toggle]');
    const pane = form.closest('.ha-main');
    if (!pane) return;
    const content = form.closest('.ha-main-content');
    const workspace = form.closest('[data-product-workspace]');
    const frames = form.querySelector('[data-product-frames]');
    const aside = form.querySelector('[data-product-aside]');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    // Matches the form's two columns: @min-[64rem]/workspace in the layout's classes.
    const SIDE_COLUMN = 64 * parseFloat(getComputedStyle(document.documentElement).fontSize || '16');
    let scrollUpdate = 0;
    let layoutUpdate = 0;
    let toolbarHeight = 0;
    let endSpace = 0;
    let active;
    let followedSection;
    const sectionOf = element => sections.find(section => section.element.contains(element))
        ?? sections.find(section => section.element.id === element.closest('[data-product-joined]')?.dataset.productJoined);
    const sectionForHash = hash => sections.find(({ element }) =>
        `#${element.id}` === hash || `#${element.id.slice('product-section-'.length)}` === hash
    );
    const cardForHash = hash => (hash?.startsWith('#product-card-') ? document.getElementById(hash.slice(1)) : null);
    const entriesFor = section => links.filter(link => link.hash === '#' + section?.element.id);

    function scrollBoundary() {
        return pane.getBoundingClientRect().top + toolbarHeight + 12;
    }

    function setActive(section) {
        if (section === active) return;
        active = section;
        for (const link of links) {
            if (link.matches('[data-product-card-link], [data-product-jump]')) continue;
            if (link.hash === '#' + active?.element.id) {
                link.setAttribute('aria-current', 'location');
            } else {
                link.removeAttribute('aria-current');
            }
        }
        for (const cards of editor.querySelectorAll('[data-product-index-cards]')) {
            // A list of one (a section whose other cards are in the side column) says nothing the entry doesn't.
            const shown = [...cards.querySelectorAll('[data-product-card-link]')].filter(link => !link.hidden);
            cards.hidden = cards.dataset.for !== active?.element.id || shown.length < 2;
        }
        const current = index?.querySelector('[data-product-section-link][aria-current]');
        if (current && index.scrollHeight > index.clientHeight) {
            const bounds = index.getBoundingClientRect();
            const target = (current.nextElementSibling?.matches('[data-product-index-cards]:not([hidden])')
                ? current.nextElementSibling : current).getBoundingClientRect();
            if (target.bottom > bounds.bottom) index.scrollTop += target.bottom - bounds.bottom;
            if (current.getBoundingClientRect().top < bounds.top) index.scrollTop += current.getBoundingClientRect().top - bounds.top;
        }
    }

    function syncCards() {
        if (!active) return;
        const boundary = scrollBoundary();
        const cards = [...active.element.querySelectorAll('[data-product-card][id]')].filter(card => !card.hidden);
        const current = cards.findLast(card => card.getBoundingClientRect().top <= boundary + 2) ?? cards[0];
        for (const link of editor.querySelectorAll('[data-product-card-link]')) {
            link.toggleAttribute('data-on', link.hash === '#' + current?.id);
        }
    }

    function syncActive() {
        scrollUpdate = 0;
        const visible = sections.filter(({ element, aside: inAside }) => !inAside && !element.hidden);
        const atEnd = pane.scrollTop > 0 && pane.scrollHeight - pane.clientHeight - pane.scrollTop <= 2;
        const boundary = scrollBoundary();
        const viewportBottom = pane.getBoundingClientRect().bottom;
        const endSection = visible.includes(followedSection) ? followedSection : visible.at(-1);
        if (atEnd && endSection && endSection.element.getBoundingClientRect().top < viewportBottom) {
            setActive(endSection);
        } else {
            setActive(visible.findLast(({ element }) => element.getBoundingClientRect().top <= boundary + 2) ?? visible[0]);
        }
        syncCards();
    }

    function scheduleSync() {
        if (!scrollUpdate) scrollUpdate = requestAnimationFrame(syncActive);
    }

    // Unsaved and invalid marks on the index
    function mark(element, attribute, on) {
        const section = sectionOf(element);
        if (!section || section.aside) return;
        for (const link of entriesFor(section)) {
            if (link.matches('[data-product-section-link]')) link.toggleAttribute(attribute, on);
        }
        const card = element.closest('[data-product-card][id]');
        const cardLink = card && editor.querySelector(`[data-product-card-link][href="#${CSS.escape(card.id)}"]`);
        cardLink?.toggleAttribute(attribute, on);
    }

    function syncErrors(section) {
        if (!section || section.aside) return;
        const invalid = section.element.querySelector(':invalid:not(fieldset, form), [aria-invalid="true"]');
        for (const link of entriesFor(section)) {
            if (link.matches('[data-product-section-link]')) link.toggleAttribute('data-error', Boolean(invalid));
        }
    }

    for (const type of ['input', 'change']) {
        form.addEventListener(type, ({ target, isTrusted }) => {
            if (!(target instanceof Element) || target.closest('[data-product-search-wrap]')) return;
            if (isTrusted) mark(target, 'data-dirty', true);
            const section = sectionOf(target);
            if (section && entriesFor(section).some(link => link.hasAttribute('data-error'))) syncErrors(section);
        });
    }

    function values(field) {
        return [...field.querySelectorAll('input:not([type="hidden"]):not([type="password"]):not([type="file"]), textarea, select')]
            .flatMap(control => {
                if (control.tagName === 'SELECT') {
                    return [...control.selectedOptions].flatMap(option => [option.value, option.label]);
                }
                return (control.type === 'checkbox' || control.type === 'radio') && !control.checked ? [] : [control.value];
            });
    }

    function matchesField(field, title, words) {
        const card = field.closest('[data-product-card]')?.querySelector('[data-product-card-title]')?.textContent;
        const text = [
            title,
            card,
            field.querySelector('label')?.textContent,
            field.dataset.productFieldAlias,
            field.querySelector('p')?.textContent,
            field.dataset.productFieldCode,
            field.querySelector('[data-product-readout]')?.textContent,
        ].join(' ').toLocaleLowerCase();
        const remaining = words.filter(word => !text.includes(word));
        if (!remaining.length) return true;

        const currentValues = values(field).join(' ').toLocaleLowerCase();
        return remaining.every(word => currentValues.includes(word));
    }

    function render() {
        const query = search.value.trim().toLocaleLowerCase();
        const words = query ? query.split(/\s+/) : [];
        let matches = 0;
        for (const section of sections) {
            const title = query ? section.title.textContent.toLocaleLowerCase() : '';
            let sectionMatches = 0;
            for (const card of section.element.querySelectorAll('[data-product-card]')) {
                const fields = card.querySelectorAll('[data-product-field]');
                const cardTitle = query ? (card.querySelector('[data-product-card-title]')?.textContent ?? '').toLocaleLowerCase() : '';
                let cardMatches = fields.length === 0 && words.every(word => (title + ' ' + cardTitle).includes(word)) ? 1 : 0;
                for (const field of fields) {
                    field.hidden = field.dataset.productConditionMet === 'false'
                        || (query !== '' && !matchesField(field, title, words));
                    if (!field.hidden && !field.closest('[data-product-fields][hidden]')) cardMatches++;
                }
                // A card is never hidden by its own fields' conditions alone, only by a search.
                card.hidden = words.length > 0 && cardMatches === 0;
                // An Advanced card opens to show what the search found in it.
                if (words.length > 0 && cardMatches > 0 && card.matches('details:not([open])')) card.open = true;
                // So does a card folded behind a summary (Scheduled design update), without taking the search's focus.
                const folded = words.length > 0 && cardMatches > 0 ? card.querySelector('[data-card-summary-body][hidden]') : null;
                if (folded) {
                    folded.hidden = false;
                    const summary = folded.previousElementSibling?.matches('[data-card-summary]') ? folded.previousElementSibling : null;
                    summary?.querySelector('[data-card-summary-open]')?.setAttribute('aria-expanded', 'true');
                    if (summary) summary.hidden = true;
                }
                sectionMatches += cardMatches;
            }
            // A section joined into another one, or one the product's type does not use yet (data-product-dormant),
            // stays hidden. The search hides and shows only what it hid itself: other scripts hide sections too
            // (Free previews while the product has no files).
            const away = section.element.hasAttribute('data-product-joined-away')
                || section.element.hasAttribute('data-product-dormant');
            if (away || (words.length > 0 && sectionMatches === 0)) {
                if (!away && !section.element.hidden) section.element.dataset.productSearchHidden = '';
                section.element.hidden = true;
            } else if ('productSearchHidden' in section.element.dataset) {
                delete section.element.dataset.productSearchHidden;
                section.element.hidden = false;
            }
            matches += sectionMatches;
        }
        status.textContent = words.length > 0 ? status.dataset.matches.replace('%1', matches) : '';
        noResults.hidden = words.length === 0 || matches > 0;
        scheduleSync();
    }

    searchToggle?.addEventListener('click', () => {
        const open = searchWrap.hidden;
        searchWrap.hidden = !open;
        searchToggle.setAttribute('aria-expanded', String(open));
        if (open) {
            search.focus();
        } else if (search.value) {
            search.value = '';
            render();
        }
    });
    if (!searchToggle && searchWrap && !index) searchWrap.hidden = false;

    function releaseAnchor() {
        if (!followedSection) return;
        followedSection = null;
        pane.removeAttribute('data-product-following-section');
    }
    form.addEventListener('focusin', ({ target }) => {
        if (!target.matches('[data-product-section-title], [data-product-card-title]')) releaseAnchor();
    });
    for (const type of ['input', 'change']) {
        form.addEventListener(type, event => { if (event.isTrusted) releaseAnchor(); });
    }
    search.addEventListener('input', () => {
        releaseAnchor();
        render();
    });
    form.addEventListener('product:fields-updated', render);
    form.addEventListener('hyva:admin-product:fields-inserted', () => {
        const sectionId = followedSection?.element.id;
        links = getLinks();
        sections = getSections();
        active = undefined;
        if (sectionId) {
            const refreshed = sectionForHash('#' + sectionId);
            if (refreshed) followedSection = refreshed;
            else releaseAnchor();
        }
        join();
        render();
        scheduleLayout();
    });
    form.addEventListener('change', event => {
        if (event.target.matches('input[id^="product_website_ids_"]')) render();
    });
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.stopPropagation();
            if (search.value) {
                search.value = '';
                render();
            } else if (searchToggle) {
                searchToggle.click();
                searchToggle.focus();
            }
        }
        if (event.key === 'Enter' && search.value) {
            event.preventDefault();
            const fields = form.querySelectorAll('[data-product-section]:not([hidden]) [data-product-field]:not([hidden])');
            const controls = [...fields].flatMap(field => [...field.querySelectorAll(
                'input:not([type="hidden"]), select, textarea, [contenteditable="true"], .ha-picker button'
            )]);
            const target = controls.find(control => control.getClientRects().length
                && (control.tabIndex >= 0 || control.isContentEditable)
                && !control.matches(':disabled, [aria-hidden="true"], [readonly], [aria-readonly="true"]'))
                ?? fields[0]?.querySelector('[data-product-readout]')
                ?? form.querySelector('[data-product-section]:not([hidden]) [data-product-section-title]');
            if (target) {
                target.focus({ preventScroll: true });
                const field = target.closest('[data-product-field]') ?? target;
                pane.scrollTo({ top: pane.scrollTop + field.getBoundingClientRect().top - scrollBoundary() });
            }
        }
    });

    function align(element, behavior = 'instant') {
        if (element.hidden) return;
        if (window.scrollX || window.scrollY) window.scrollTo({ top: 0, left: 0, behavior: 'instant' });
        const offset = element.getBoundingClientRect().top - scrollBoundary();
        if (Math.abs(offset) < 1) return;
        pane.scrollTo({ top: pane.scrollTop + offset, behavior });
    }

    function goTo(section, focus = false, card = null) {
        history.scrollRestoration = 'manual';
        followedSection = card ? null : section;
        if (!card) pane.setAttribute('data-product-following-section', '');
        if (search.value) {
            search.value = '';
            render();
        }
        if (card?.matches('details:not([open])')) card.open = true;
        if (focus) {
            const menu = editor.querySelector('[data-product-toolbar-link]')?.closest('[popover]');
            if (menu?.matches(':popover-open')) menu.hidePopover();
            (card?.querySelector('[data-product-card-title]') ?? section.title).focus({ preventScroll: true });
        }
        align(card ?? section.element, focus && !reduceMotion.matches ? 'smooth' : 'instant');
    }

    for (const event of ['wheel', 'touchmove']) {
        pane.addEventListener(event, releaseAnchor, { passive: true });
    }
    for (const event of ['pointerdown', 'keydown']) {
        pane.addEventListener(event, ({ target }) => {
            if (!toolbar?.contains(target) && !target.closest?.('[data-product-actions]')) releaseAnchor();
        }, { passive: true });
    }

    // More › Go to section lists the sections the page shows: one out of sight (Free previews while there are no
    // files, a section of a type the product is not) is left out, one the index search hid is not.
    document.getElementById('hyva-admin-product-more')?.addEventListener('beforetoggle', event => {
        if (event.newState !== 'open') return;
        for (const link of editor.querySelectorAll('[data-product-toolbar-link]')) {
            const target = document.getElementById(decodeURIComponent(link.hash.slice(1)));
            link.hidden = !target || (target.hidden && !('productSearchHidden' in target.dataset));
        }
    });

    // More › Add variants (or files): the section of a type the product can still become comes into the page and
    // the index, and the page goes to it.
    editor.addEventListener('click', event => {
        const wake = event.target.closest('[data-product-wake]');
        const section = wake && sections.find(({ element }) => element.id === wake.dataset.productWake);
        if (!section) return;
        section.element.removeAttribute('data-product-dormant');
        section.element.hidden = false;
        for (const link of links) {
            if (link.hash === '#' + section.element.id) link.hidden = false;
        }
        wake.hidden = true;
        wake.closest('[popover]')?.hidePopover?.();
        render();
        history.pushState(null, '', '#' + section.element.id);
        goTo(section, true);
    });

    editor.addEventListener('click', event => {
        const link = event.target.closest(linkSelector);
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const card = link.matches('[data-product-card-link], [data-product-jump]') ? cardForHash(link.hash) : null;
        const section = card ? sectionOf(card) : sectionForHash(link.hash);
        if (!section) return;
        event.preventDefault();
        if (window.location.hash !== link.hash) {
            if (!window.location.hash) {
                history.replaceState({ ...history.state, hyvaAdminProductScrollTop: pane.scrollTop }, '');
            }
            history.pushState(null, '', link.hash);
        }
        goTo(section, true, card);
    });

    function restoreAnchor(restoreScroll = false) {
        const section = sectionForHash(window.location.hash);
        if (section) {
            goTo(section);
            return;
        }
        const card = cardForHash(window.location.hash);
        if (card && sectionOf(card)) {
            goTo(sectionOf(card), false, card);
            return;
        }
        history.scrollRestoration = 'auto';
        releaseAnchor();
        const previousTop = history.state?.hyvaAdminProductScrollTop;
        if (restoreScroll && !window.location.hash && Number.isFinite(previousTop)) {
            pane.scrollTo({ top: previousTop, behavior: 'instant' });
            scheduleSync();
        }
    }
    window.addEventListener('hashchange', () => restoreAnchor(true));
    pane.addEventListener('scroll', scheduleSync, { passive: true });

    // Side column cards join the main sections when there is no room for the column
    function join() {
        if (!aside || !frames || !workspace) return;
        const together = workspace.clientWidth < SIDE_COLUMN;
        for (const side of aside.querySelectorAll(':scope > [data-product-section][data-product-join]')) {
            const target = frames.querySelector(`:scope > [data-product-node="${CSS.escape(side.dataset.productJoin)}"]`);
            const own = side.querySelector('[data-product-cards]');
            if (!own) continue;
            if (together && target) {
                const cards = target.querySelector('[data-product-cards]');
                const moving = [...own.children];
                if (!moving.length) continue;
                const first = side.dataset.productJoinAt === 'start';
                const after = cards.firstElementChild;
                for (const card of moving.reverse()) {
                    card.dataset.productJoined = side.id;
                    if (first) cards.prepend(card);
                    else (after ? after.after(card) : cards.append(card));
                }
                side.setAttribute('data-product-joined-away', '');
                side.hidden = true;
                for (const entry of editor.querySelectorAll(`[data-product-join-entry="${CSS.escape(side.id)}"]`)) entry.hidden = false;
            } else if (!together && side.hasAttribute('data-product-joined-away')) {
                const joined = [...form.querySelectorAll(`[data-product-joined="${CSS.escape(side.id)}"]`)];
                for (const card of joined) {
                    delete card.dataset.productJoined;
                    own.append(card);
                }
                side.removeAttribute('data-product-joined-away');
                side.hidden = false;
                for (const entry of editor.querySelectorAll(`[data-product-join-entry="${CSS.escape(side.id)}"]`)) entry.hidden = true;
            }
        }
        aside.toggleAttribute('data-product-aside-empty',
            ![...aside.children].some(child => !child.hidden && !child.hasAttribute('data-product-joined-away')));
    }

    function syncLayout() {
        layoutUpdate = 0;
        join();
        const height = toolbar?.offsetHeight ?? 0;
        const trailingSpace = content && workspace
            ? Math.max(0, Math.ceil(content.getBoundingClientRect().bottom - workspace.getBoundingClientRect().bottom))
            : 0;
        if (height !== toolbarHeight) {
            toolbarHeight = height;
            pane.style.setProperty('--ha-product-toolbar-height', toolbarHeight + 'px');
        }
        if (trailingSpace !== endSpace) {
            endSpace = trailingSpace;
            pane.style.setProperty('--ha-product-workspace-end', endSpace + 'px');
        }
        if (followedSection) align(followedSection.element);
        scheduleSync();
    }

    function scheduleLayout() {
        if (!layoutUpdate) layoutUpdate = requestAnimationFrame(syncLayout);
    }

    syncLayout();
    window.addEventListener('pageshow', scheduleLayout);
    const resize = new ResizeObserver(scheduleLayout);
    resize.observe(form);
    if (toolbar) resize.observe(toolbar);
    resize.observe(pane);
    if (workspace) resize.observe(workspace);
    if (content) resize.observe(content);

    let revealPending = false;
    form.addEventListener('invalid', ({ target }) => {
        // A field folded under Advanced opens, so the browser can show and focus it.
        const folded = target.closest('details[data-product-advanced]:not([open])');
        if (folded) folded.open = true;
        mark(target, 'data-error', true);
        if (revealPending) return;
        const section = sectionOf(target);
        if (!section) return;
        revealPending = true;
        queueMicrotask(() => { revealPending = false; });
        history.replaceState(null, '', '#' + section.element.id);
        goTo(section);
    }, true);
    render();
    restoreAnchor();
})();
