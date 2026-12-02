/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const editor = document.querySelector('[data-category-editor]');
    const form = editor?.querySelector('[data-category-form]');
    const toolbar = editor?.querySelector('[data-category-toolbar]');
    const sectionMenu = editor?.querySelector('[data-category-section-menu]');
    const sectionSummary = sectionMenu?.querySelector('summary');
    const navigation = sectionMenu?.querySelector('[data-category-section-nav]');
    const template = sectionMenu?.querySelector('template')?.content.firstElementChild;
    const treeMenu = editor?.querySelector('[data-category-navigation]');
    const pane = editor?.closest('.ha-main');
    if (!form || !toolbar || !navigation || !sectionSummary || !template || !pane) return;

    const sections = new Map();
    for (const element of form.querySelectorAll('[data-category-section][id]')) {
        const title = element.querySelector('[data-category-section-title]');
        if (!title) continue;
        const link = template.cloneNode(true);
        link.href = '#' + encodeURIComponent(element.id);
        link.textContent = title.textContent.trim();
        sections.set(link.hash, { element, title, link });
        navigation.append(link);
    }
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const scrollKeys = new Set(['ArrowDown', 'ArrowUp', 'PageDown', 'PageUp', 'Home', 'End', ' ']);
    const menus = [sectionMenu, treeMenu].filter(Boolean);
    const activeLabels = editor.querySelectorAll('[data-category-active-section], [data-category-toolbar-section]');
    let active;
    let followed;
    let scrollFrame;
    let layoutFrame;
    let compact;

    const scrollBoundary = () => pane.getBoundingClientRect().top + toolbar.offsetHeight + 12
        + (compact ? sectionSummary.offsetHeight + 8 : 0);

    function syncMenus() {
        const next = getComputedStyle(sectionSummary).display !== 'none';
        if (next === compact) return;
        compact = next;
        for (const menu of menus) menu.open = !compact;
    }

    function keepActiveInView() {
        if (!active || !sectionMenu.open) return;
        const bounds = navigation.getBoundingClientRect();
        const target = active.link.getBoundingClientRect();
        const shift = target.top < bounds.top ? target.top - bounds.top : Math.max(0, target.bottom - bounds.bottom);
        if (shift) navigation.scrollBy({ top: shift, behavior: 'instant' });
    }

    function setActive(section) {
        if (active === section) return;
        active?.link.removeAttribute('aria-current');
        active = section;
        if (!active) return;

        active.link.setAttribute('aria-current', 'location');
        for (const label of activeLabels) label.textContent = active.link.textContent;
        keepActiveInView();
    }

    function syncActive() {
        scrollFrame = 0;
        toolbar.toggleAttribute('data-scrolled', pane.scrollTop > 0);
        const visible = [...sections.values()].filter(({ element, link }) => {
            link.hidden = !element.getClientRects().length;
            // The link's own display utility would beat the hidden attribute.
            link.classList.toggle('ha-find-miss', link.hidden);
            return !link.hidden;
        });
        sectionMenu.hidden = visible.length === 0;
        if (visible.includes(followed)) {
            setActive(followed);
            return;
        }
        if (pane.scrollTop > 0 && pane.scrollHeight - pane.clientHeight - pane.scrollTop <= 2) {
            setActive(visible.at(-1));
            return;
        }
        const cutoff = scrollBoundary() + 2;
        setActive(visible.findLast(({ element }) => element.getBoundingClientRect().top <= cutoff) ?? visible[0]);
    }

    function scheduleActive() {
        if (!scrollFrame) scrollFrame = requestAnimationFrame(syncActive);
    }

    function align(element, behavior = 'instant') {
        const offset = element.getBoundingClientRect().top - scrollBoundary();
        if (Math.abs(offset) > 1) pane.scrollTo({ top: pane.scrollTop + offset, behavior });
    }

    function goTo(section, focus = false) {
        if (!section.element.getClientRects().length) return;
        history.scrollRestoration = 'manual';
        followed = section;
        if (section.element instanceof HTMLDetailsElement) section.element.open = true;
        if (window.scrollX || window.scrollY) window.scrollTo({ top: 0, left: 0, behavior: 'instant' });
        if (focus) section.title.focus({ preventScroll: true });
        align(section.element, focus && !reduceMotion.matches ? 'smooth' : 'instant');
        scheduleActive();
    }

    function restoreAnchor() {
        const section = sections.get(window.location.hash);
        if (section) {
            goTo(section);
            return;
        }
        followed = undefined;
        history.scrollRestoration = 'auto';
        const previousScroll = history.state?.hyvaAdminCategoryScrollTop;
        if (!window.location.hash && Number.isFinite(previousScroll)) pane.scrollTop = previousScroll;
        scheduleActive();
    }

    navigation.addEventListener('click', event => {
        const link = event.target.closest('[data-category-section-link]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const section = sections.get(link.hash);
        if (!section) return;
        event.preventDefault();
        if (link.hash !== window.location.hash) {
            if (!window.location.hash) {
                history.replaceState({ ...history.state, hyvaAdminCategoryScrollTop: pane.scrollTop }, '');
            }
            history.pushState(null, '', link.hash);
        }
        if (compact) sectionMenu.open = false;
        goTo(section, true);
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
        if (compact) {
            for (const menu of menus) {
                if (!menu.contains(target)) menu.open = false;
            }
        }
    }, { passive: true });
    pane.addEventListener('keydown', event => {
        const { key, target } = event;
        if (scrollKeys.has(key) && !target.closest('input, textarea, select, [contenteditable]')) releaseAnchor();
        if (compact && key === 'Escape') {
            const openMenu = menus.find(menu => menu.open && menu.contains(target));
            if (openMenu) {
                openMenu.open = false;
                openMenu.querySelector('summary').focus({ preventScroll: true });
                event.preventDefault();
            }
        }
    });
    form.addEventListener('focusin', ({ target }) => {
        if (!target.matches('[data-category-section-title]')) releaseAnchor();
    });
    pane.addEventListener('scroll', scheduleActive, { passive: true });
    window.addEventListener('hashchange', restoreAnchor);
    window.addEventListener('pageshow', restoreAnchor);

    const observer = new ResizeObserver(() => {
        if (layoutFrame) return;
        layoutFrame = requestAnimationFrame(() => {
            layoutFrame = 0;
            editor.style.setProperty('--ha-category-toolbar-height', toolbar.offsetHeight + 'px');
            syncMenus();
            if (followed && followed.element.getClientRects().length) align(followed.element);
            scheduleActive();
        });
    });
    for (const element of [form, toolbar, pane]) observer.observe(element);
    for (const menu of menus) {
        menu.addEventListener('toggle', () => {
            if (menu.open && compact) {
                for (const sibling of menus) {
                    if (sibling !== menu) sibling.open = false;
                }
            }
            if (menu === sectionMenu) keepActiveInView();
        });
    }

    syncActive();
    syncMenus();
    restoreAnchor();
})();
