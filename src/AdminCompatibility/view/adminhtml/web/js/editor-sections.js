/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The section list beside a long form (editor/sections.phtml). Links come from the form's [data-editor-find-section]
 * sections, titled by their h2, summary or legend. A link opens a closed section and scrolls to it below the save bar;
 * the list marks the section in view and skips sections the field search has hidden.
 */
(() => {
    'use strict';

    let uid = 0;

    for (const aside of document.querySelectorAll('[data-editor-sections]')) {
        const form = document.querySelector(aside.dataset.editorSections);
        const nav = aside.querySelector('[data-editor-section-nav]');
        if (!form || !nav) continue;
        const pane = form.closest('.ha-main') ?? document.scrollingElement;
        const bar = form.querySelector('[data-editor-toolbar]') ?? document.querySelector('[data-editor-toolbar]');
        const entries = [];

        for (const section of form.querySelectorAll('[data-editor-find-section]')) {
            const title = section.querySelector('h2, summary, legend');
            const text = title?.textContent.replace(/\s+/g, ' ').trim();
            if (!text) continue;
            if (!section.id) section.id = 'hyva-admin-section-' + (++uid);
            const link = document.createElement('a');
            link.className = 'ha-editor-section-link flex shrink-0 items-center rounded-control px-2.5 py-1.5 text-[.8125rem]'
                + ' font-medium whitespace-nowrap text-muted hover:bg-control-hover hover:text-ink pointer-coarse:min-h-11'
                + ' aria-[current=location]:bg-accent-subtle aria-[current=location]:font-semibold'
                + ' aria-[current=location]:text-ink';
            link.href = '#' + section.id;
            link.textContent = text;
            nav.append(link);
            entries.push({ section, link });
        }
        if (entries.length < 2) {
            nav.hidden = true;
            continue;
        }

        // Beside the form the list leaves the save bar as the top edge; as a tab strip above the form, the strip is.
        const offset = () => (getComputedStyle(nav).flexDirection === 'row'
            ? aside.getBoundingClientRect().bottom
            : (bar ? bar.getBoundingClientRect().bottom : pane.getBoundingClientRect().top)) + 16;
        let active;
        let followed;
        let frame = 0;

        const setActive = entry => {
            if (entry === active) return;
            active?.link.removeAttribute('aria-current');
            active = entry;
            active?.link.setAttribute('aria-current', 'location');
            // Keep the marked link visible in a list that scrolls (sideways on narrow screens).
            active?.link.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        };

        const sync = () => {
            frame = 0;
            const visible = entries.filter(({ section, link }) => {
                const shown = section.getClientRects().length > 0;
                link.classList.toggle('ha-find-miss', !shown);
                return shown;
            });
            if (followed && visible.includes(followed)) {
                setActive(followed);
                return;
            }
            const atEnd = pane.scrollTop > 0 && pane.scrollHeight - pane.clientHeight - pane.scrollTop <= 2;
            const cutoff = offset() + 2;
            setActive(atEnd ? visible.at(-1) : (visible.findLast(({ section }) => section.getBoundingClientRect().top <= cutoff) ?? visible[0]));
        };
        const queue = () => {
            if (!frame) frame = requestAnimationFrame(sync);
        };

        nav.addEventListener('click', event => {
            const link = event.target instanceof Element ? event.target.closest('.ha-editor-section-link') : null;
            const entry = entries.find(candidate => candidate.link === link);
            if (!entry) return;
            event.preventDefault();
            if (entry.section instanceof HTMLDetailsElement) entry.section.open = true;
            const top = entry.section.getBoundingClientRect().top - offset() + pane.scrollTop;
            followed = entry;
            setActive(entry);
            pane.scrollTo({ top, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
            entry.section.querySelector('h2, summary, legend')?.focus?.({ preventScroll: true });
            history.replaceState(null, '', link.hash);
        });
        // A scroll the user starts lets the list follow the page again.
        for (const type of ['wheel', 'touchmove', 'keydown']) {
            pane.addEventListener(type, () => { followed = undefined; }, { passive: true });
        }
        pane.addEventListener('scroll', queue, { passive: true });
        form.addEventListener('hyva:editor-find', queue);
        form.addEventListener('toggle', queue, true);
        new ResizeObserver(queue).observe(form);
        sync();
    }
})();
