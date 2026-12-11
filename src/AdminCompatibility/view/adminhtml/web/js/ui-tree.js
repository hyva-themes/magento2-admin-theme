/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The Tree's keyboard (Hyva\AdminCompatibility\Ui\Tree), for any ul[role=tree][data-ui-tree] whose treeitems are the
 * rows' links (navigation tree):
 * - one tab stop: the current row (aria-current), else the first; the row in focus also lets Tab reach its "⋯";
 * - Up and Down move between visible rows, Home and End to the first and last;
 * - Right opens a closed row (its [aria-controls] toggle in the row), or moves into an open one; Left closes an open
 *   row or moves to its parent; Enter follows the link;
 * - Shift+F10 or the context menu key opens the row's "⋯" ([data-ui-tree-more]);
 * - a toggle's aria-expanded is mirrored on its row's treeitem, so the row reads as open or closed.
 * Rows load and open through their own page script (the toggle's click); this file only moves focus.
 */
(() => {
    'use strict';

    const ITEM = '[role="treeitem"]';
    const ROW = '[data-category-row], [data-ui-tree-row]';
    const TOGGLE = 'button[aria-controls][aria-expanded]';
    const MORE = '[data-ui-tree-more]';

    const rowOf = item => item.closest(ROW) ?? item.parentElement;
    const toggleOf = item => rowOf(item)?.querySelector(TOGGLE);
    // Shown when no closed group holds it (the tree itself may be in a closed drawer).
    // A row a branch reload has just replaced is no longer in the page: it is not visible.
    const visible = element => element.isConnected
        && !element.parentElement?.closest('[role="group"][hidden], [role="tree"] [hidden]');

    function setup(tree) {
        if (tree.dataset.uiTreeReady) return;
        tree.dataset.uiTreeReady = '1';

        const items = () => [...tree.querySelectorAll(ITEM)].filter(visible);
        const focusItem = item => {
            if (!item) return;
            roam(item);
            item.focus();
            item.scrollIntoView({ block: 'nearest' });
        };
        const roam = active => {
            if (!active) return;
            for (const item of tree.querySelectorAll(ITEM)) item.tabIndex = item === active ? 0 : -1;
            for (const more of tree.querySelectorAll(MORE)) more.tabIndex = rowOf(active)?.contains(more) ? 0 : -1;
        };
        const parentItem = item => {
            const owner = item.closest('[role="group"]')?.parentElement;
            return owner?.querySelector(':scope > [data-category-row] ' + ITEM + ', :scope > [data-ui-tree-row] ' + ITEM) ?? null;
        };
        const reset = () => {
            const all = items();
            const current = all.find(item => item.getAttribute('aria-current') === 'page') ?? all[0];
            if (!all.some(item => item.tabIndex === 0)) roam(current);
        };

        tree.addEventListener('keydown', event => {
            const item = event.target.closest(ITEM);
            const more = event.target.closest(MORE);
            if (!item && !more) return;
            const from = item ?? rowOf(more)?.querySelector(ITEM);
            if (!from) return;
            const all = items();
            const index = all.indexOf(from);
            const toggle = toggleOf(from);
            const expanded = toggle?.getAttribute('aria-expanded') === 'true';
            let handled = true;

            if ((event.key === 'F10' && event.shiftKey) || event.key === 'ContextMenu') {
                rowOf(from)?.querySelector(MORE)?.click();
            } else if (more) {
                handled = false;
            } else if (event.key === 'ArrowDown') {
                focusItem(all[index + 1]);
            } else if (event.key === 'ArrowUp') {
                focusItem(all[index - 1]);
            } else if (event.key === 'Home') {
                focusItem(all[0]);
            } else if (event.key === 'End') {
                focusItem(all.at(-1));
            } else if (event.key === 'ArrowRight') {
                if (toggle && !expanded) toggle.click();
                else if (toggle) {
                    const group = document.getElementById(toggle.getAttribute('aria-controls'));
                    focusItem(group?.querySelector(ITEM));
                }
            } else if (event.key === 'ArrowLeft') {
                if (toggle && expanded) toggle.click();
                else focusItem(parentItem(from));
            } else if (event.key === ' ') {
                from.click();
            } else {
                handled = false;
            }
            if (handled) event.preventDefault();
        });
        tree.addEventListener('focusin', event => {
            const item = event.target.closest(ITEM);
            if (item) roam(item);
        });

        // Keep each row's treeitem in step with its toggle, and the tab stop on a visible row.
        const sync = () => {
            for (const toggle of tree.querySelectorAll(TOGGLE)) {
                const item = rowOf(toggle)?.querySelector(ITEM);
                const state = toggle.getAttribute('aria-expanded');
                // Only on a change: the observer watches this attribute too.
                if (item && item.getAttribute('aria-expanded') !== state) item.setAttribute('aria-expanded', state);
            }
            const stop = tree.querySelector(ITEM + '[tabindex="0"]');
            if (!stop || !visible(stop)) {
                for (const item of tree.querySelectorAll(ITEM)) item.tabIndex = -1;
                reset();
            }
        };
        new MutationObserver(sync).observe(tree, {
            subtree: true, childList: true, attributes: true, attributeFilter: ['aria-expanded', 'hidden'],
        });
        reset();
    }

    const init = () => document.querySelectorAll('ul[role="tree"][data-ui-tree]').forEach(setup);
    init();
    document.addEventListener('hyva:ui-tree:refresh', init);
})();
