(() => {
    const editor = document.querySelector('[data-category-editor]');
    const form = editor?.querySelector('[data-category-form]');
    const toolbar = editor?.querySelector('[data-category-toolbar]');
    const navigation = toolbar?.querySelector('[data-category-section-nav]');
    const template = navigation?.querySelector('template')?.content.firstElementChild;
    const pane = editor?.closest('.ha-main');
    if (!form || !template || !pane) return;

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
    if (!sections.size) return;

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const scrollKeys = new Set(['ArrowDown', 'ArrowUp', 'PageDown', 'PageUp', 'Home', 'End', ' ']);
    let active;
    let followed;
    let scrollFrame;
    let layoutFrame;

    const scrollBoundary = () => pane.getBoundingClientRect().top + toolbar.offsetHeight + 12;

    function setActive(section) {
        if (active === section) return;
        active?.link.removeAttribute('aria-current');
        active = section;
        if (!active) return;

        active.link.setAttribute('aria-current', 'location');
        const bounds = navigation.getBoundingClientRect();
        const target = active.link.getBoundingClientRect();
        const shift = target.left < bounds.left ? target.left - bounds.left : Math.max(0, target.right - bounds.right);
        if (shift) navigation.scrollBy({ left: shift, behavior: 'instant' });
    }

    function syncActive() {
        scrollFrame = 0;
        const visible = [...sections.values()].filter(({ element, link }) => {
            link.hidden = !element.getClientRects().length;
            return !link.hidden;
        });
        navigation.hidden = visible.length === 0;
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
    }, { passive: true });
    pane.addEventListener('keydown', ({ key, target }) => {
        if (scrollKeys.has(key) && !target.closest('input, textarea, select, [contenteditable]')) releaseAnchor();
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
            if (followed && followed.element.getClientRects().length) align(followed.element);
            scheduleActive();
        });
    });
    for (const element of [form, toolbar, pane]) observer.observe(element);

    syncActive();
    restoreAnchor();
})();
