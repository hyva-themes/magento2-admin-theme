/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The slim header of a record page (product, category, order; docs/ui-components.md#record-header). Once the
 * header ([data-slim-watch]) has scrolled out of the page's pane, the root ([data-slim-header]) gets
 * data-product-slim, so the slim bar slides in, and the header's one set of actions ([data-slim-actions]) moves from
 * [data-slim-slot="header"] into [data-slim-slot="slim"]; it moves back when the header returns. Focus stays on the
 * control that had it. Never while one of the actions' menus or dialogs is open: the move waits until it closes.
 * --ha-product-bleed on the root is how far the bar reaches past the root to the pane's edge.
 *
 * A page that replaces its header (the order view after an action) dispatches hyva:admin-slim-header:refresh on the
 * root: actions left in the slim slot go, and the new header is watched.
 */
(() => {
    'use strict';

    const bound = new WeakSet();

    function bind(root) {
        const pane = root.closest('.ha-main');
        if (!pane || bound.has(root)) return;
        bound.add(root);
        let slim = false;
        let watcher = null;
        const slot = name => root.querySelector(`[data-slim-slot="${name}"]`);
        const place = () => {
            const target = slot(slim ? 'slim' : 'header');
            const actions = root.querySelector('[data-slim-slot] [data-slim-actions]');
            if (!target || !actions || actions.parentElement === target
                || actions.querySelector(':popover-open, dialog[open], details[open]')) return;
            const focused = actions.contains(document.activeElement) ? document.activeElement : null;
            target.append(actions);
            focused?.focus({ preventScroll: true });
        };
        const watch = () => {
            watcher?.disconnect();
            const header = root.querySelector('[data-slim-watch]');
            if (!header) return;
            watcher = new IntersectionObserver(([entry]) => {
                slim = !entry.isIntersecting && entry.boundingClientRect.top < (entry.rootBounds?.top ?? 0) + 1;
                root.toggleAttribute('data-product-slim', slim);
                place();
            }, { root: pane, threshold: 0 });
            watcher.observe(header);
        };
        const bleed = () => {
            const offset = root.getBoundingClientRect().left - pane.getBoundingClientRect().left;
            root.style.setProperty('--ha-product-bleed', Math.max(0, Math.round(offset)) + 'px');
        };
        // A move held back by an open menu or dialog happens once it closes.
        root.addEventListener('toggle', () => setTimeout(place, 0), true);
        root.addEventListener('close', () => setTimeout(place, 0), true);
        root.addEventListener('hyva:admin-slim-header:refresh', () => {
            slot('slim')?.replaceChildren();
            watch();
            place();
        });
        new ResizeObserver(bleed).observe(pane);
        bleed();
        watch();
    }

    const start = () => document.querySelectorAll('[data-slim-header]').forEach(bind);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
    else start();
})();
