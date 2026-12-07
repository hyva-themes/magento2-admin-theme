/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const editor = document.querySelector('[data-cms-editor]');
    const form = editor?.querySelector('[data-cms-form]');
    const sidebar = editor?.querySelector('[data-cms-sidebar]');
    const navigation = sidebar?.querySelector('[data-cms-navigation]');
    const mobile = editor?.querySelector('[data-cms-section-nav]');
    const pane = editor?.closest('.ha-main');
    if (!form || !navigation || !mobile || !pane) return;

    const toolbar = editor.querySelector('[data-cms-toolbar]');
    const mobileNavigation = mobile.querySelector('[data-cms-toolbar-navigation]');
    const search = navigation.querySelector('[data-cms-search]');
    const status = navigation.querySelector('[data-cms-search-status]');
    const captions = editor.querySelectorAll('[data-cms-active-section]');
    const summary = mobile.querySelector('summary');
    const defaultCaption = captions[0].textContent.trim();
    const noResults = form.querySelector('[data-cms-no-results]');
    const fieldSelector = '[data-product-field]';
    const excluded = 'data-cms-search-excluded';
    const links = new Map([...navigation.querySelectorAll('[data-cms-section-link]')].map(link => [link.hash, link]));
    const sections = [...form.querySelectorAll('[data-cms-section]')].map(element => ({
        element,
        title: element.querySelector('[data-cms-section-title]'),
        link: links.get('#' + element.id),
    }));
    if (!sections.length) return;

    // The page's width, not the window's: a docked second menu level narrows the page (shell.js).
    const wide = (window.hyvaAdminPageQuery?.('47rem') ?? window.matchMedia('(min-width: 64rem)'));
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const sectionForHash = hash => sections.find(({ element }) => '#' + element.id === hash);
    let active;
    let followed;
    let scrollFrame;
    let layoutFrame;
    let toolbarHeight = 0;

    function scrollBoundary() {
        return pane.getBoundingClientRect().top + toolbarHeight + 12;
    }

    function setActive(section) {
        if (active === section) return;
        active?.link?.removeAttribute('aria-current');
        active = section;
        active?.link?.setAttribute('aria-current', 'location');
        const label = active?.title.textContent.trim() || defaultCaption;
        for (const caption of captions) caption.textContent = label;
    }

    function syncActive() {
        scrollFrame = 0;
        toolbar.toggleAttribute('data-scrolled', pane.scrollTop > 0);
        const visible = sections.filter(({ element }) => !element.hidden && !element.hasAttribute(excluded));
        const cutoff = scrollBoundary() + 2;
        const atEnd = pane.scrollHeight - pane.clientHeight - pane.scrollTop <= 2;
        if (atEnd && visible.includes(followed)) {
            setActive(followed);
            return;
        }
        if (atEnd && pane.scrollTop > 0 && visible.length) {
            setActive(visible.at(-1));
            return;
        }
        setActive(visible.findLast(({ element }) => element.getBoundingClientRect().top <= cutoff) ?? visible[0]);
    }

    function scheduleActive() {
        if (!scrollFrame) scrollFrame = requestAnimationFrame(syncActive);
    }

    function matches(field, title, words) {
        const label = [
            title, field.dataset.productFieldCode, field.querySelector('label')?.textContent,
        ].join(' ').toLocaleLowerCase();
        const remaining = words.filter(word => !label.includes(word));
        if (!remaining.length) return true;

        const value = [...field.querySelectorAll('input:not([type=hidden],[type=password],[type=file]), textarea, select')]
            .flatMap(control => {
                if (control.tagName === 'SELECT') {
                    return [...control.selectedOptions].flatMap(option => [option.value, option.label]);
                }
                return control.matches('input[type=checkbox]:not(:checked), input[type=radio]:not(:checked)')
                    ? [] : [control.value];
            }).join(' ').toLocaleLowerCase();
        return remaining.every(word => value.includes(word));
    }

    function render() {
        const query = search.value.trim().toLocaleLowerCase();
        const words = query ? query.split(/\s+/) : [];
        let results = 0;
        for (const { element, title, link } of sections) {
            let count = 0;
            for (const field of element.querySelectorAll(fieldSelector)) {
                const visible = !field.closest('[hidden]');
                const matched = visible && (!query || matches(field, title.textContent, words));
                field.toggleAttribute(excluded, Boolean(query) && !matched);
                if (matched) count++;
            }
            const hide = Boolean(query) && count === 0;
            element.toggleAttribute(excluded, hide);
            link?.toggleAttribute(excluded, hide);
            results += count;
        }
        status.textContent = query ? status.dataset.matches.replace('%1', results) : '';
        noResults.hidden = !query || results > 0;
        scheduleActive();
    }

    function releaseAnchor() {
        followed = undefined;
    }

    function align(element, behavior = 'instant') {
        const offset = element.getBoundingClientRect().top - scrollBoundary();
        if (Math.abs(offset) > 1) pane.scrollTo({ top: pane.scrollTop + offset, behavior });
    }

    function goTo(section, focus = false) {
        history.scrollRestoration = 'manual';
        if (search.value) {
            search.value = '';
            render();
        }
        followed = section;
        if (window.scrollX || window.scrollY) window.scrollTo({ top: 0, left: 0, behavior: 'instant' });
        if (focus) {
            mobile.open = false;
            section.title.focus({ preventScroll: true });
        }
        align(section.element, focus && !reduceMotion.matches ? 'smooth' : 'instant');
        scheduleActive();
    }

    function restoreAnchor() {
        const section = sectionForHash(window.location.hash);
        if (section) {
            goTo(section);
        } else {
            history.scrollRestoration = 'auto';
            releaseAnchor();
            const previousScroll = history.state?.hyvaAdminCmsScrollTop;
            if (!window.location.hash && Number.isFinite(previousScroll)) pane.scrollTop = previousScroll;
        }
    }

    navigation.addEventListener('click', event => {
        const link = event.target.closest('[data-cms-section-link]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const section = sectionForHash(link.hash);
        if (!section) return;
        event.preventDefault();
        if (link.hash !== window.location.hash) {
            if (!window.location.hash) {
                history.replaceState({ ...history.state, hyvaAdminCmsScrollTop: pane.scrollTop }, '');
            }
            history.pushState(null, '', link.hash);
        }
        goTo(section, true);
    });
    document.addEventListener('click', ({ target }) => {
        if (mobile.open && !mobile.contains(target)) mobile.open = false;
    });
    mobile.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !mobile.open) return;
        mobile.open = false;
        summary.focus({ preventScroll: true });
        event.stopPropagation();
    });
    search.addEventListener('input', () => {
        releaseAnchor();
        render();
    });
    search.addEventListener('keydown', event => {
        if (!search.value) return;
        if (event.key === 'Escape') {
            event.stopPropagation();
            search.value = '';
            render();
        } else if (event.key === 'Enter') {
            event.preventDefault();
            const fields = form.querySelectorAll('[data-cms-section] ' + fieldSelector);
            const controls = [...fields].filter(field => !field.closest('[hidden], [' + excluded + ']'))
                .flatMap(field => [...field.querySelectorAll('input:not([type=hidden]), select, textarea, button, a[href], [contenteditable="true"]')]);
            const target = controls.find(control => control.getClientRects().length
                && (control.tabIndex >= 0 || control.isContentEditable)
                && !control.matches(':disabled, [aria-hidden=true], [readonly], [aria-readonly=true]'));
            if (!target) return;
            mobile.open = false;
            target.focus({ preventScroll: true });
            align(target.closest(fieldSelector));
        }
    });
    form.addEventListener('change', event => {
        if (search.value && event.target.name === form.dataset.cmsEditorField) render();
    });

    let revealing = false;
    form.addEventListener('invalid', ({ target }) => {
        const section = sections.find(({ element }) => element.contains(target));
        if (revealing || !section || !target.closest('[' + excluded + ']')) return;
        revealing = true;
        queueMicrotask(() => { revealing = false; });
        goTo(section);
    }, true);
    form.addEventListener('focusin', ({ target }) => {
        if (!target.matches('[data-cms-section-title]')) releaseAnchor();
    });
    for (const event of ['wheel', 'touchmove', 'pointerdown']) {
        pane.addEventListener(event, releaseAnchor, { passive: true });
    }
    pane.addEventListener('scroll', scheduleActive, { passive: true });
    window.addEventListener('hashchange', restoreAnchor);

    function updateLayout() {
        layoutFrame = 0;
        toolbarHeight = toolbar.offsetHeight;
        editor.style.setProperty('--ha-cms-toolbar-height', toolbarHeight + 'px');
        if (followed) align(followed.element);
        scheduleActive();
    }

    function resize() {
        if (!layoutFrame) layoutFrame = requestAnimationFrame(updateLayout);
    }

    const responsive = () => {
        mobile.open = false;
        mobile.hidden = wide.matches;
        sidebar.hidden = !wide.matches;
        (wide.matches ? sidebar : mobileNavigation).append(navigation);
        resize();
    };
    wide.addEventListener('change', responsive);
    window.addEventListener('pageshow', resize);
    const observer = new ResizeObserver(resize);
    for (const element of [form, toolbar, pane]) observer.observe(element);
    responsive();
    navigation.querySelector('[data-cms-search-wrap]').hidden = false;
    updateLayout();
    render();
    restoreAnchor();
})();
