(() => {
    const editor = document.querySelector('[data-product-editor]');
    const form = editor?.querySelector('[data-product-form]');
    const search = editor?.querySelector('[data-product-search]');
    if (!form || !search) return;

    const linkSelector = '[data-product-section-link], [data-product-toolbar-link], [data-product-aside-link]';
    const getLinks = () => [...editor.querySelectorAll(linkSelector)];
    // Keep sidebar cards out of the main column's active section tracking.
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
    const disclosure = editor.querySelector('[data-product-section-nav]');
    const toolbar = editor.querySelector('[data-product-toolbar]');
    const toolbarSections = toolbar.querySelectorAll('[data-product-toolbar-section]');
    const toolbarNavigation = toolbar.querySelector('[data-product-toolbar-navigation]');
    const searchWrap = search.closest('[data-product-search-wrap]');
    const toolbarSearch = toolbarNavigation?.querySelector('[data-product-toolbar-search]');
    const sidebarSearch = editor.querySelector('[data-product-sidebar-search]');
    const defaultSectionLabel = toolbarSections[0]?.textContent.trim() ?? '';
    const pane = form.closest('.ha-main');
    if (!pane) return;
    const content = form.closest('.ha-main-content');
    const workspace = form.closest('[data-product-workspace]');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const wide = window.matchMedia('(min-width: 64rem)');
    let scrollUpdate = 0;
    let layoutUpdate = 0;
    let toolbarHeight = 0;
    let endSpace = 0;
    let active;
    let followedSection;
    const sectionForHash = hash => sections.find(({ element }) =>
        `#${element.id}` === hash || `#${element.id.slice('product-section-'.length)}` === hash
    );

    function scrollBoundary() {
        return pane.getBoundingClientRect().top + toolbarHeight + 12;
    }

    function setActive(section) {
        if (section === active) return;
        active = section;
        const label = active?.title.textContent.trim() ?? defaultSectionLabel;
        toolbarSections.forEach(caption => { caption.textContent = label; });
        for (const link of links) {
            if (link.hash === '#' + active?.element.id) {
                link.setAttribute('aria-current', 'location');
                if (disclosure.contains(link) && disclosure.scrollHeight > disclosure.clientHeight) {
                    const bounds = disclosure.getBoundingClientRect();
                    const target = link.getBoundingClientRect();
                    if (target.bottom > bounds.bottom) disclosure.scrollTop += target.bottom - bounds.bottom;
                    if (target.top < bounds.top) disclosure.scrollTop += target.top - bounds.top;
                }
            } else {
                link.removeAttribute('aria-current');
            }
        }
    }

    function syncActive() {
        scrollUpdate = 0;
        toolbar.toggleAttribute('data-scrolled', pane.scrollTop > 2);
        const visible = sections.filter(({ element, aside }) => !aside && !element.hidden);
        const atEnd = pane.scrollTop > 0 && pane.scrollHeight - pane.clientHeight - pane.scrollTop <= 2;
        const boundary = scrollBoundary();
        const viewportBottom = pane.getBoundingClientRect().bottom;
        if (followedSection?.aside && !followedSection.element.hidden
            && followedSection.element.getBoundingClientRect().top < viewportBottom
            && links.some(link => link.hasAttribute('data-product-aside-link') && link.hash === '#' + followedSection.element.id)) {
            setActive(followedSection);
            return;
        }
        const endSection = visible.includes(followedSection) ? followedSection : visible.at(-1);
        if (atEnd && endSection && endSection.element.getBoundingClientRect().top < viewportBottom) {
            setActive(endSection);
            return;
        }
        setActive(visible.findLast(({ element }) => element.getBoundingClientRect().top <= boundary + 2) ?? visible[0]);
    }

    function scheduleSync() {
        if (!scrollUpdate) scrollUpdate = requestAnimationFrame(syncActive);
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
        const text = [
            title,
            field.querySelector('label')?.textContent,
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
            const fields = section.element.querySelectorAll('[data-product-field]');
            let sectionMatches = fields.length === 0 && words.every(word => title.includes(word)) ? 1 : 0;
            for (const field of fields) {
                field.hidden = field.dataset.productConditionMet === 'false'
                    || (query !== '' && !matchesField(field, title, words));
                if (!field.hidden) sectionMatches++;
            }
            section.element.hidden = words.length > 0 && sectionMatches === 0;
            matches += sectionMatches;
        }
        status.textContent = words.length > 0 ? status.dataset.matches.replace('%1', matches) : '';
        noResults.hidden = words.length === 0 || matches > 0;
        scheduleSync();
    }

    function placeSearch() {
        const destination = wide.matches ? sidebarSearch : toolbarSearch;
        if (destination && searchWrap.parentElement !== destination) destination.append(searchWrap);
        if (wide.matches && toolbarNavigation) toolbarNavigation.open = false;
    }

    placeSearch();
    wide.addEventListener('change', placeSearch);
    searchWrap.hidden = false;
    function releaseAnchor() {
        if (!followedSection) return;
        followedSection = null;
        pane.removeAttribute('data-product-following-section');
    }
    form.addEventListener('focusin', ({ target }) => {
        if (!target.matches('[data-product-section-title]')) releaseAnchor();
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
        if (sectionId) {
            const refreshed = sectionForHash('#' + sectionId);
            if (refreshed) followedSection = refreshed;
            else releaseAnchor();
        }
        render();
        scheduleLayout();
    });
    form.addEventListener('change', event => {
        if (event.target.matches('input[id^="product_website_ids_"]')) render();
    });
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape' && search.value) {
            event.stopPropagation();
            search.value = '';
            render();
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
                toolbarNavigation?.removeAttribute('open');
                target.focus({ preventScroll: true });
                const field = target.closest('[data-product-field]') ?? target;
                pane.scrollTo({ top: pane.scrollTop + field.getBoundingClientRect().top - scrollBoundary() });
            }
        }
    });

    function alignSection(section, behavior = 'instant') {
        if (section.element.hidden) return;
        if (window.scrollX || window.scrollY) window.scrollTo({ top: 0, left: 0, behavior: 'instant' });
        const offset = section.element.getBoundingClientRect().top - scrollBoundary();
        if (Math.abs(offset) < 1) return;
        pane.scrollTo({
            top: pane.scrollTop + offset,
            behavior,
        });
    }

    function goTo(section, focus = false) {
        history.scrollRestoration = 'manual';
        followedSection = section;
        pane.setAttribute('data-product-following-section', '');
        if (search.value) {
            search.value = '';
            render();
        }
        if (focus) {
            toolbarNavigation?.removeAttribute('open');
            if (disclosure.querySelector('summary').getClientRects().length) disclosure.open = false;
            section.title.focus({ preventScroll: true });
        }
        alignSection(section, focus && !reduceMotion.matches ? 'smooth' : 'instant');
    }

    for (const event of ['wheel', 'touchmove']) {
        pane.addEventListener(event, releaseAnchor, { passive: true });
    }
    for (const event of ['pointerdown', 'keydown']) {
        pane.addEventListener(event, ({ target }) => {
            if (!toolbar.contains(target)) releaseAnchor();
        }, { passive: true });
    }
    document.addEventListener('click', ({ target }) => {
        if (toolbarNavigation?.open && !toolbarNavigation.contains(target)) toolbarNavigation.open = false;
    });
    toolbarNavigation?.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !toolbarNavigation.open) return;
        toolbarNavigation.open = false;
        toolbarNavigation.querySelector('summary').focus({ preventScroll: true });
        event.stopPropagation();
    });
    toolbarNavigation?.addEventListener('toggle', () => {
        if (!toolbarNavigation.open) return;
        const item = toolbarNavigation.querySelector('[aria-current="location"]');
        const list = item?.parentElement;
        if (list) list.scrollTop = item.offsetTop - list.clientHeight / 2 + item.offsetHeight / 2;
    });

    editor.addEventListener('click', event => {
        const link = event.target.closest(linkSelector);
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const section = sectionForHash(link.hash);
        if (!section) return;
        event.preventDefault();
        if (window.location.hash !== link.hash) {
            if (!window.location.hash) {
                history.replaceState({ ...history.state, hyvaAdminProductScrollTop: pane.scrollTop }, '');
            }
            history.pushState(null, '', link.hash);
        }
        goTo(section, true);
    });

    function restoreAnchor(restoreScroll = false) {
        const section = sectionForHash(window.location.hash);
        if (section) {
            goTo(section);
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

    function syncLayout() {
        layoutUpdate = 0;
        const height = toolbar.offsetHeight;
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
        if (followedSection) alignSection(followedSection);
        scheduleSync();
    }

    function scheduleLayout() {
        if (!layoutUpdate) layoutUpdate = requestAnimationFrame(syncLayout);
    }

    syncLayout();
    window.addEventListener('pageshow', scheduleLayout);
    const resize = new ResizeObserver(scheduleLayout);
    resize.observe(form);
    resize.observe(toolbar);
    resize.observe(pane);
    if (content) resize.observe(content);

    let revealPending = false;
    form.addEventListener('invalid', ({ target }) => {
        if (revealPending) return;
        const section = sections.find(({ element }) => element.contains(target));
        if (!section) return;
        revealPending = true;
        queueMicrotask(() => { revealPending = false; });
        history.replaceState(null, '', '#' + section.element.id);
        goTo(section);
    }, true);
    render();
    restoreAnchor();
})();
