/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Menus (docs/scripts.md#menus), on every page.
 *
 * A popover menu needs no script of its own: a `popover="auto"` panel with data-menu (or the older
 * data-grid-actions-menu) right after its trigger button (data-menu-trigger or data-grid-actions-trigger, with
 * popovertarget) opens beside the trigger, inside the viewport, and follows it while the page scrolls; the trigger's
 * aria-expanded follows; the first item takes the focus (the last one when Arrow Up opened it); it closes when its
 * trigger scrolls out of sight. In a role="menu" panel the arrow keys move and wrap, Home and End jump, a letter
 * jumps to the next item starting with it, Tab closes it and returns to the trigger (Escape is the popover's own).
 * A trigger in a table row opens its menu over its own row (to the right when the trigger is on the row's left).
 * data-menu-align="start" lines the menu up with its trigger's start edge instead of its end edge.
 *
 * Menus a script opens itself use window.hyvaAdminMenus:
 *   items(menu)                   its usable items, in order
 *   navigate(event, menu)         arrow keys, Home, End and type-ahead; true when it handled the key
 *   place(menu, anchor)           places a fixed menu beside its trigger, as the popover menus above are
 *   openAt(menu, x, y, details)   a context menu: shows a manual popover menu at a point, inside the viewport, with
 *                                 its first usable item focused. details: { trigger (gets the focus back), button
 *                                 (its aria-expanded follows), closeOnScroll, ...anything the caller wants back }.
 *                                 One context menu is open at a time; a press outside it, a resize, Escape, Tab or
 *                                 (with closeOnScroll) a scroll outside it closes it. Returns the open record.
 *   current()                     the open context menu's record (details plus menu), or null
 *   close(restoreFocus)           closes the open context menu, focusing its trigger when restoreFocus
 */
(() => {
    'use strict';

    const MENU = '[data-menu], [data-grid-actions-menu]';
    const TRIGGER = '[data-menu-trigger], [data-grid-actions-trigger]';
    let open = null;
    let frame = 0;
    let context = null;

    function items(menu) {
        const roles = menu.querySelectorAll('[role="menuitem"], [role="menuitemradio"], [role="menuitemcheckbox"]');
        return [...(roles.length ? roles : menu.querySelectorAll('a[href], button'))]
            .filter(item => !item.hidden && item.getClientRects().length);
    }

    function navigate(event, menu) {
        if (event.altKey || event.ctrlKey || event.metaKey) return false;
        const list = items(menu);
        if (!list.length) return false;
        const index = list.indexOf(event.target.closest?.('[role^="menuitem"], a, button'));
        let next;
        if (event.key === 'ArrowDown') next = list[(index + 1) % list.length];
        else if (event.key === 'ArrowUp') next = list[(index - 1 + list.length) % list.length];
        else if (event.key === 'Home') next = list[0];
        else if (event.key === 'End') next = list.at(-1);
        else if (event.key.length === 1 && event.key.trim()) {
            const letter = event.key.toLocaleLowerCase();
            next = [...list.slice(index + 1), ...list.slice(0, index + 1)]
                .find(item => item.textContent.trim().toLocaleLowerCase().startsWith(letter));
        } else return false;
        event.preventDefault();
        next?.focus({ preventScroll: true });
        return true;
    }

    // Context menus are manual popovers this script dismisses itself: an automatic one would be light-dismissed by the
    // very mouse-up that ends a right-click where the browser opens context menus on mouse-down. A closed one stays
    // [hidden], so its display utility cannot leave it on screen.
    function close(restoreFocus = false) {
        if (!context) return;
        const { menu, trigger, button } = context;
        context = null;
        if (menu.matches(':popover-open')) menu.hidePopover();
        menu.hidden = true;
        button?.setAttribute('aria-expanded', 'false');
        if (restoreFocus && trigger?.isConnected) trigger.focus({ preventScroll: true });
    }

    function openAt(menu, x, y, details = {}) {
        close();
        context = { ...details, menu };
        details.button?.setAttribute('aria-expanded', 'true');
        menu.popover = 'manual';
        menu.hidden = false;
        menu.showPopover();
        const { width, height } = menu.getBoundingClientRect();
        menu.style.left = `${Math.max(8, Math.min(x, innerWidth - width - 8))}px`;
        menu.style.top = `${Math.max(8, Math.min(y, innerHeight - height - 8))}px`;
        items(menu).find(item => item.getAttribute('aria-disabled') !== 'true')?.focus({ preventScroll: true });
        return context;
    }

    function place(menu, anchor) {
        const rect = anchor.getBoundingClientRect();
        const width = menu.offsetWidth;
        const height = menu.offsetHeight;
        // Menus open towards the page by default (end-aligned); a menu under a heading opens from its trigger's start.
        // A row's "⋯" on the left half of its row (grid rows shown as cards) opens to the right, over its own row.
        // Only the part of the row in view counts: a wide table scrolls sideways under its sticky actions column.
        const row = menu.dataset.menuAlign ? null : anchor.closest('tr');
        const rowRect = row?.getBoundingClientRect();
        const view = row?.closest('table')?.parentElement?.getBoundingClientRect();
        const rowLeft = rowRect && view ? Math.max(rowRect.left, view.left) : rowRect?.left;
        const rowRight = rowRect && view ? Math.min(rowRect.right, view.right) : rowRect?.right;
        const fromLeft = rowRect
            ? rect.left + rect.width / 2 < (rowLeft + rowRight) / 2
            : menu.dataset.menuAlign === 'start' && document.dir !== 'rtl';
        const start = fromLeft ? rect.left : rect.right - width;
        // 6px from the trigger (Hum Backstage Menu), below it or, without room there, above it.
        const below = rect.bottom + 6;
        menu.style.left = Math.max(8, Math.min(start, innerWidth - width - 8)) + 'px';
        menu.style.top = (below + height <= innerHeight - 8 ? below : Math.max(8, rect.top - height - 6)) + 'px';
    }

    // Placed before the menu first paints (utils.js); the toggle event below comes after a paint.
    window.hyvaAdminUtils.placeOnOpen(MENU, menu => {
        const anchor = menu.previousElementSibling;
        if (context?.menu === menu || !anchor?.matches(TRIGGER)) return;
        place(menu, anchor);
        menu.dataset.positioned = '';
    });

    function release(menu) {
        if (open?.menu === menu) {
            open.observer.disconnect();
            open = null;
        }
        menu.removeAttribute('data-positioned');
    }

    document.addEventListener('toggle', event => {
        const menu = event.target;
        if (!menu.matches?.(MENU)) return;
        const anchor = menu.previousElementSibling;
        const trigger = anchor?.matches(TRIGGER) ? anchor : null;
        if (trigger?.hasAttribute('aria-expanded')) trigger.setAttribute('aria-expanded', String(event.newState === 'open'));
        if (event.newState === 'closed') {
            release(menu);
            return;
        }
        if (!trigger) return;
        open?.observer.disconnect();
        const observer = new IntersectionObserver(([entry]) => {
            if (open?.observer !== observer || entry.isIntersecting) return;
            if (menu.isConnected && menu.matches(':popover-open')) menu.hidePopover();
            release(menu);
        });
        open = { menu, anchor, observer };
        observer.observe(anchor);
        place(menu, anchor);
        menu.dataset.positioned = '';
        const list = items(menu);
        (menu.dataset.focusLast !== undefined ? list.at(-1) : list[0])?.focus({ preventScroll: true });
        delete menu.dataset.focusLast;
    }, true);

    document.addEventListener('keydown', event => {
        if (context && (event.key === 'Escape' || event.key === 'Tab' && context.menu.contains(event.target))) {
            event.preventDefault();
            close(true);
            return;
        }
        if (context?.menu.contains(event.target)) {
            navigate(event, context.menu);
            return;
        }
        if (event.altKey || event.ctrlKey || event.metaKey) return;
        const trigger = event.target.closest?.(`:is(${TRIGGER})[aria-haspopup="menu"]`);
        const triggered = trigger?.nextElementSibling;
        if (trigger && triggered?.matches(MENU) && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            if (event.key === 'ArrowUp') triggered.dataset.focusLast = '';
            if (!triggered.matches(':popover-open')) triggered.showPopover();
            return;
        }
        // A menu that has just opened may not have moved focus to its first item yet: Tab from its trigger closes it too.
        const menu = event.target.closest?.(`:is(${MENU})[role="menu"]`)
            ?? (event.key === 'Tab' && triggered?.matches(`:is(${MENU})[role="menu"]:popover-open`) ? triggered : null);
        if (!menu) return;
        if (event.key === 'Tab') {
            event.preventDefault();
            menu.hidePopover();
            menu.previousElementSibling?.focus({ preventScroll: true });
            return;
        }
        navigate(event, menu);
    });

    function follow(event) {
        if (!open || frame || event.target instanceof Node && open.menu.contains(event.target)) return;
        frame = requestAnimationFrame(() => {
            frame = 0;
            if (open?.menu.matches(':popover-open') && open.anchor.isConnected) place(open.menu, open.anchor);
            else if (open && !open.menu.isConnected) release(open.menu);
        });
    }
    addEventListener('resize', follow);
    document.addEventListener('scroll', follow, true);

    document.addEventListener('pointerdown', event => {
        if (context && !context.menu.contains(event.target) && !context.button?.contains(event.target)) close();
    }, true);
    addEventListener('resize', () => close());
    document.addEventListener('scroll', event => {
        if (context?.closeOnScroll && !context.menu.contains(event.target)) close();
    }, true);
    document.addEventListener('toggle', event => {
        if (context?.menu === event.target && event.newState === 'closed') close();
    }, true);

    window.hyvaAdminMenus = Object.freeze({ items, navigate, place, openAt, close, current: () => context });
})();
