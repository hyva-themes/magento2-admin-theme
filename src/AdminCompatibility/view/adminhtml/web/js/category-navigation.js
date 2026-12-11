/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * "On this page" (category/navigation.phtml): a link for each of the form's sections and, under the section in view,
 * a link for each of its cards. The links follow the scroll of the page pane; a link scrolls its section or card to
 * just under the header. Below 64rem the list folds into a picker above the form (its summary names the section in
 * view); the summary's display tells which layout is on.
 */
(() => {
    const editor = document.querySelector('[data-category-editor]');
    const form = editor?.querySelector('[data-category-form]');
    const toolbar = editor?.querySelector('[data-category-toolbar]');
    const sectionMenu = editor?.querySelector('[data-category-section-menu]');
    const sectionSummary = sectionMenu?.querySelector('summary');
    const navigation = sectionMenu?.querySelector('[data-category-section-nav]');
    const sectionTemplate = sectionMenu?.querySelector('template[data-category-index-section]')?.content.firstElementChild;
    const cardTemplate = sectionMenu?.querySelector('template[data-category-index-card]')?.content.firstElementChild;
    const findToggle = sectionMenu?.querySelector('[data-category-find-toggle]');
    const find = sectionMenu?.querySelector('[data-category-find]');
    const pane = editor?.closest('.ha-main');
    if (!form || !toolbar || !navigation || !sectionSummary || !sectionTemplate || !cardTemplate || !pane) return;

    // Targets in page order: each section, then its cards (only cards with a title are listed).
    const targets = new Map();
    const sections = [];
    for (const element of form.querySelectorAll(':scope > [data-category-section][id]:not([hidden])')) {
        const title = element.querySelector('[data-category-section-title]');
        if (!title) continue;
        const group = sectionTemplate.cloneNode(true);
        const link = group.querySelector('[data-category-section-link]');
        const list = group.querySelector('[data-category-index-cards]');
        link.href = '#' + encodeURIComponent(element.id);
        link.textContent = title.textContent.trim();
        const section = { element, title, link, group, list, cards: [] };
        targets.set(link.hash, section);
        for (const cardElement of element.querySelectorAll('[data-category-subsection][id]')) {
            if (cardElement.parentElement.closest('[data-category-subsection]')) continue;
            const cardTitle = cardElement.querySelector('[data-category-subsection-title]');
            if (!cardTitle) continue;
            const cardLink = cardTemplate.cloneNode(true);
            cardLink.href = '#' + encodeURIComponent(cardElement.id);
            cardLink.textContent = cardTitle.textContent.trim();
            const card = { element: cardElement, title: cardTitle, link: cardLink, section };
            section.cards.push(card);
            targets.set(cardLink.hash, card);
            list.append(cardLink);
        }
        if (section.cards.length < 2) list.replaceChildren();
        sections.push(section);
        navigation.append(group);
    }
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const scrollKeys = new Set(['ArrowDown', 'ArrowUp', 'PageDown', 'PageUp', 'Home', 'End', ' ']);
    const activeLabels = editor.querySelectorAll('[data-category-active-section]');
    let active;
    let activeCard;
    let followed;
    let scrollFrame;
    let layoutFrame;
    let compact;

    const shown = element => element.getClientRects().length > 0;
    const scrollBoundary = () => pane.getBoundingClientRect().top + toolbar.offsetHeight + 12
        + (compact ? sectionSummary.offsetHeight + 8 : 0);

    function syncMenu() {
        const next = getComputedStyle(sectionSummary).display !== 'none';
        if (next === compact) return;
        compact = next;
        sectionMenu.open = !compact;
    }

    function setActive(section, card) {
        if (active !== section) {
            active?.link.removeAttribute('aria-current');
            if (active) active.list.hidden = true;
            active = section;
            if (active) {
                active.link.setAttribute('aria-current', 'location');
                active.list.hidden = active.list.childElementCount === 0;
                for (const label of activeLabels) label.textContent = active.link.textContent;
            }
        }
        if (activeCard !== card) {
            activeCard?.link.removeAttribute('aria-current');
            activeCard = card;
            activeCard?.link.setAttribute('aria-current', 'location');
        }
    }

    function syncActive() {
        scrollFrame = 0;
        const visible = sections.filter(section => {
            section.group.hidden = !shown(section.element);
            // The link's own display utility would beat the hidden attribute.
            section.group.classList.toggle('ha-find-miss', section.group.hidden);
            for (const card of section.cards) {
                card.link.hidden = !shown(card.element);
                card.link.classList.toggle('ha-find-miss', card.link.hidden);
            }
            return !section.group.hidden;
        });
        sectionMenu.hidden = visible.length === 0;
        if (followed && shown(followed.element)) {
            const section = followed.section ?? followed;
            setActive(section, followed.section ? followed : undefined);
            return;
        }
        let section;
        if (pane.scrollTop > 0 && pane.scrollHeight - pane.clientHeight - pane.scrollTop <= 2) {
            section = visible.at(-1);
        } else {
            const cutoff = scrollBoundary() + 2;
            section = visible.findLast(({ element }) => element.getBoundingClientRect().top <= cutoff) ?? visible[0];
        }
        const cutoff = scrollBoundary() + 24;
        const card = section?.cards.filter(({ element }) => shown(element))
            .findLast(({ element }) => element.getBoundingClientRect().top <= cutoff);
        setActive(section, card);
    }

    function scheduleActive() {
        if (!scrollFrame) scrollFrame = requestAnimationFrame(syncActive);
    }

    function align(element, behavior = 'instant') {
        const offset = element.getBoundingClientRect().top - scrollBoundary();
        if (Math.abs(offset) > 1) pane.scrollTo({ top: pane.scrollTop + offset, behavior });
    }

    function goTo(target, focus = false) {
        if (!shown(target.element)) return;
        history.scrollRestoration = 'manual';
        followed = target;
        if (window.scrollX || window.scrollY) window.scrollTo({ top: 0, left: 0, behavior: 'instant' });
        if (focus) target.title.focus({ preventScroll: true });
        align(target.element, focus && !reduceMotion.matches ? 'smooth' : 'instant');
        scheduleActive();
    }

    function restoreAnchor() {
        const target = targets.get(window.location.hash);
        if (target) {
            goTo(target);
            return;
        }
        followed = undefined;
        history.scrollRestoration = 'auto';
        const previousScroll = history.state?.hyvaAdminCategoryScrollTop;
        if (!window.location.hash && Number.isFinite(previousScroll)) pane.scrollTop = previousScroll;
        scheduleActive();
    }

    navigation.addEventListener('click', event => {
        const link = event.target.closest('[data-category-section-link], [data-category-card-link]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const target = targets.get(link.hash);
        if (!target) return;
        event.preventDefault();
        if (link.hash !== window.location.hash) {
            if (!window.location.hash) {
                history.replaceState({ ...history.state, hyvaAdminCategoryScrollTop: pane.scrollTop }, '');
            }
            history.pushState(null, '', link.hash);
        }
        if (compact) sectionMenu.open = false;
        goTo(target, true);
    });

    findToggle?.addEventListener('click', () => {
        const open = !find.hasAttribute('data-open');
        find.toggleAttribute('data-open', open);
        findToggle.setAttribute('aria-expanded', String(open));
        if (open) find.querySelector('input')?.focus();
    });
    find?.querySelector('input')?.addEventListener('keydown', event => {
        if (event.key === 'Escape' && event.target.value === '' && find.hasAttribute('data-open') && !compact) {
            find.removeAttribute('data-open');
            findToggle?.setAttribute('aria-expanded', 'false');
            findToggle?.focus();
        }
    });

    function releaseAnchor() {
        followed = undefined;
        scheduleActive();
    }

    for (const event of ['wheel', 'touchmove']) {
        pane.addEventListener(event, releaseAnchor, { passive: true });
    }
    pane.addEventListener('pointerdown', ({ target }) => {
        if (!navigation.contains(target)) releaseAnchor();
        if (compact && !sectionMenu.contains(target)) sectionMenu.open = false;
    }, { passive: true });
    pane.addEventListener('keydown', event => {
        const { key, target } = event;
        if (scrollKeys.has(key) && !target.closest('input, textarea, select, [contenteditable]')) releaseAnchor();
        if (compact && key === 'Escape' && sectionMenu.open && sectionMenu.contains(target)) {
            sectionMenu.open = false;
            sectionSummary.focus({ preventScroll: true });
            event.preventDefault();
        }
    });
    form.addEventListener('focusin', ({ target }) => {
        if (!target.matches('[data-category-section-title], [data-category-subsection-title]')) releaseAnchor();
    });
    form.addEventListener('hyva:editor-find', scheduleActive);
    pane.addEventListener('scroll', scheduleActive, { passive: true });
    window.addEventListener('hashchange', restoreAnchor);
    window.addEventListener('pageshow', restoreAnchor);

    const observer = new ResizeObserver(() => {
        if (layoutFrame) return;
        layoutFrame = requestAnimationFrame(() => {
            layoutFrame = 0;
            // The header scrolls away; what stays at the top is the slim bar (when the page has one).
            const top = editor.querySelector('[data-category-slim]') ?? toolbar;
            editor.style.setProperty('--ha-category-toolbar-height', top.offsetHeight + 'px');
            syncMenu();
            if (followed && shown(followed.element)) align(followed.element);
            scheduleActive();
        });
    });
    for (const element of [form, toolbar, pane]) observer.observe(element);

    syncActive();
    syncMenu();
    restoreAnchor();
})();
