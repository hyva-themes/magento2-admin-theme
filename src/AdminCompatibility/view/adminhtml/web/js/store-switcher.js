/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The store view switcher (scope/switcher.phtml). store-switcher-loader.js loads it on pages that render a switcher,
 * and the first time one that arrived later (grid refreshes, fragments) is used; delegated events then drive them all
 * without setup. A menu opened before this ran is placed when it starts.
 *
 * A pick first fires a cancelable hyva-admin:scope-select event on the switcher (detail: value, type, label). If no
 * listener cancels it, the switcher sets the page's own select and fires its change event (data-scope-select), sets
 * its hidden form field and fires change, submitting the form when asked (data-sv-field, data-sv-submit), or lets
 * the option's link go (links). The page's own handlers keep their unsaved-changes prompts and navigation.
 */
(() => {
    'use strict';

    if (window.hyvaAdminStoreSwitcher) return;
    window.hyvaAdminStoreSwitcher = true;

    const ROOT = '[data-scope-switcher]';
    const ITEM = '[data-sv-item]';
    const format = window.hyvaAdminUtils.fill;
    const state = new WeakMap();
    // Open menus, from their toggle events: the page follows scrolling and resizing only while one is open.
    const openMenus = new Set();
    let typed = '';
    let typedAt = 0;

    const partsOf = root => {
        if (!root) return null;
        let parts = state.get(root);
        if (parts) return parts;
        const trigger = root.querySelector('[data-sv-trigger]');
        const menu = root.querySelector('[data-sv-menu]');
        if (!trigger || !menu) return null;
        parts = {
            root,
            trigger,
            menu,
            search: menu.querySelector('input[data-sv-search]'),
            list: menu.querySelector('[data-sv-list]'),
            error: root.querySelector('[data-sv-error]'),
            none: menu.querySelector('[data-sv-none]'),
            // Read live, so rows a script adds later are found and filtered too.
            get items() { return [...menu.querySelectorAll(ITEM)]; },
            get headings() { return [...menu.querySelectorAll('[data-sv-heading]')]; },
            select: root.dataset.scopeSelect ? document.getElementById(root.dataset.scopeSelect) : null,
            field: root.querySelector('[data-sv-field]'),
            // Each row's option in the page's select, matched once by value: scripts may rewrite option values later.
            options: new WeakMap(),
            active: null,
            edge: null,
        };
        state.set(root, parts);
        connect(parts);
        return parts;
    };

    /* ---------- Current value ---------- */

    function optionFor(parts, item) {
        let option = parts.options.get(item);
        if (!option || option.parentElement === null || !parts.select.contains(option)) {
            option = [...parts.select.options].find(candidate => candidate.value === item.dataset.svValue) ?? null;
            if (option) parts.options.set(item, option);
        }
        return option;
    }

    function currentItem(parts) {
        if (parts.select) {
            const selected = parts.select.selectedOptions[0];
            return selected ? parts.items.find(item => optionFor(parts, item) === selected) : undefined;
        }
        if (parts.field) return parts.items.find(item => item.dataset.svValue === parts.field.value);
        return null;
    }

    // The trigger and the selected row follow the page's select or field, also when the page refuses a change.
    function sync(parts) {
        const current = currentItem(parts);
        if (current === null) return;
        for (const item of parts.items) item.setAttribute('aria-selected', String(item === current));
        if (current) show(parts, current);
    }

    // The trigger is redrawn only when its scope changes. sync() runs when the trigger takes focus, which is on
    // mousedown: replacing the icon under the pointer there detached the press's target, and the browser then
    // dropped the click, so the menu did not open.
    const titleOf = item => (item.querySelector('[data-sv-title]')?.dataset.svText
        ?? item.querySelector('[data-sv-title]')?.textContent ?? '').trim();
    const shownKey = item => item.dataset.svType + '\0' + item.dataset.svValue + '\0' + titleOf(item);

    function show(parts, item) {
        const label = titleOf(item);
        const key = shownKey(item);
        if (parts.shown === key) return;
        parts.shown = key;
        const slot = parts.root.querySelector('[data-sv-label]');
        if (slot && slot.textContent !== label) slot.textContent = label;
        // "All store views" shows a store in the trigger, as rendered; other rows lend the trigger their own icon.
        const icon = (item.dataset.svType === 'all' && parts.root.querySelector('[data-sv-all-icon]')?.content.querySelector('svg'))
            || item.querySelector('[data-sv-ic] svg');
        const iconSlot = parts.root.querySelector('[data-sv-icon]');
        if (icon && iconSlot) {
            const copy = icon.cloneNode(true);
            copy.removeAttribute('class');
            iconSlot.replaceChildren(copy);
        }
        const name = parts.menu.getAttribute('aria-label') ?? '';
        parts.trigger.setAttribute('aria-label', format('%1: %2', name, label));
    }

    function connect(parts) {
        const control = parts.select ?? parts.field;
        if (!control) return;
        if (parts.select) parts.items.forEach(item => optionFor(parts, item));
        // The server rendered the trigger for the current scope; the first focus has nothing to redraw.
        const current = currentItem(parts);
        if (current) parts.shown = shownKey(current);
        parts.trigger.disabled = control.disabled || parts.trigger.disabled;
        new MutationObserver(() => {
            parts.trigger.disabled = control.disabled;
            sync(parts);
        }).observe(control, { attributes: true, subtree: true, attributeFilter: ['disabled', 'selected', 'value'] });
        control.addEventListener('change', () => setTimeout(() => sync(parts), 0));
        // A confirmation the page shows after a pick can put the select back; focus returns to the trigger then.
        parts.trigger.addEventListener('focus', () => sync(parts));
    }

    /* ---------- Opening and placing ---------- */

    function place(parts) {
        const { menu, trigger } = parts;
        const rect = trigger.getBoundingClientRect();
        const vw = document.documentElement.clientWidth;
        const vh = document.documentElement.clientHeight;
        const margin = vw < 640 ? 12 : 16;
        const gap = 6;
        menu.style.maxHeight = '';
        const w = menu.offsetWidth;
        const rtl = trigger.matches(':dir(rtl)');
        const start = rtl ? rect.right - w : rect.left;
        const left = Math.max(margin, Math.min(start, vw - w - margin));
        const below = vh - rect.bottom - gap - margin;
        const above = rect.top - gap - margin;
        const up = menu.offsetHeight > below && above > below;
        menu.style.maxHeight = `${Math.max(160, up ? above : below)}px`;
        menu.style.left = `${left}px`;
        menu.style.top = up ? `${Math.max(margin, rect.top - gap - menu.offsetHeight)}px` : `${rect.bottom + gap}px`;
    }

    // Placed before the menu first paints (utils.js), not in its toggle event, which comes after a paint.
    window.hyvaAdminUtils.placeOnOpen('[data-sv-menu]', menu => {
        const parts = partsOf(menu.closest(ROOT));
        if (parts) place(parts);
    });

    const isOpen = parts => {
        try {
            return parts.menu.matches(':popover-open');
        } catch {
            // A browser without popovers.
            return false;
        }
    };
    const visible = parts => parts.items.filter(item => !item.hidden);

    function setActive(parts, item, focus = true) {
        parts.active?.removeAttribute('data-active');
        parts.active = item ?? null;
        // Focus stays in the search field, or on the list without one; the active option is its active descendant.
        const owner = parts.search ?? parts.list;
        if (!item) {
            owner?.removeAttribute('aria-activedescendant');
            return;
        }
        item.setAttribute('data-active', '');
        item.scrollIntoView({ block: 'nearest' });
        owner?.setAttribute('aria-activedescendant', item.id);
        if (focus && owner && document.activeElement !== owner) owner.focus({ preventScroll: true });
    }

    function open(parts) {
        if (parts.trigger.disabled || isOpen(parts)) return;
        try {
            parts.menu.showPopover();
        } catch {
            // Not connected or already open.
        }
    }

    // The trigger opens the menu through popovertarget, so a click on it while open closes it instead of
    // reopening it. Everything else happens here, whichever way the menu opened.
    function opened(parts) {
        sync(parts);
        if (parts.search && parts.search.value) {
            parts.search.value = '';
            filter(parts);
        }
        parts.trigger.setAttribute('aria-expanded', 'true');
        place(parts);
        const current = parts.items.find(item => item.getAttribute('aria-selected') === 'true');
        // Opened with ArrowUp: start on the last row. The toggle event comes after showPopover() returns.
        const last = parts.edge === 'last';
        parts.edge = null;
        (parts.search ?? parts.list)?.focus({ preventScroll: true });
        setActive(parts, last ? visible(parts).at(-1) : current ?? visible(parts)[0]);
    }

    function close(parts, focus = true) {
        if (isOpen(parts)) {
            try {
                parts.menu.hidePopover();
            } catch {
                // Already closed.
            }
        }
        parts.trigger.setAttribute('aria-expanded', 'false');
        setActive(parts, null);
        if (focus) parts.trigger.focus({ preventScroll: true });
    }

    /* ---------- Search ---------- */

    function mark(element, term) {
        const text = element.dataset.svText ?? (element.dataset.svText = element.textContent);
        element.textContent = '';
        if (!term) {
            element.textContent = text;
            return;
        }
        const lower = text.toLowerCase();
        let from = 0;
        let at = lower.indexOf(term);
        while (at !== -1) {
            element.append(text.slice(from, at));
            const hit = document.createElement('mark');
            hit.textContent = text.slice(at, at + term.length);
            element.append(hit);
            from = at + term.length;
            at = lower.indexOf(term, from);
        }
        element.append(text.slice(from));
    }

    function filter(parts) {
        const term = (parts.search?.value ?? '').trim().toLowerCase();
        for (const item of parts.items) {
            item.hidden = term !== '' && !item.dataset.svSearch.includes(term);
            item.querySelectorAll('[data-sv-mark]').forEach(element => mark(element, item.hidden ? '' : term));
        }
        // A store heading shows while any of its store views shows.
        for (const heading of parts.headings) {
            let next = heading.nextElementSibling;
            let any = false;
            while (next && !next.matches('[data-sv-heading], [data-sv-none]')) {
                if (next.matches(ITEM) && !next.hidden) any = true;
                next = next.nextElementSibling;
            }
            heading.hidden = !any;
        }
        const shown = visible(parts);
        if (parts.none) {
            parts.none.hidden = shown.length > 0;
            parts.none.textContent = format(parts.none.dataset.template, parts.search?.value ?? '');
        }
        // Enter in the search field picks the first matching store view, not the website above it.
        setActive(parts, term ? shown.find(item => item.dataset.svType === 'view') ?? shown[0] : shown[0]);
        place(parts);
    }

    /* ---------- Picking ---------- */

    // A required switcher submitted without a pick: marked invalid, with its message shown and announced (role=alert).
    function invalid(parts, on) {
        if (on) parts.trigger.setAttribute('aria-invalid', 'true');
        else parts.trigger.removeAttribute('aria-invalid');
        if (parts.error) parts.error.textContent = on ? parts.error.dataset.message ?? '' : '';
    }

    // Returns whether a link option may follow its href.
    function choose(parts, item) {
        const link = item.matches('a[href]');
        close(parts, !link);
        if (item.getAttribute('aria-selected') === 'true') {
            if (link) parts.trigger.focus({ preventScroll: true });
            return false;
        }
        const option = parts.select ? optionFor(parts, item) : null;
        const value = option?.value ?? item.dataset.svValue ?? '';
        const label = (item.querySelector('[data-sv-title]')?.dataset.svText
            ?? item.querySelector('[data-sv-title]')?.textContent ?? '').trim();
        const allowed = parts.root.dispatchEvent(new CustomEvent('hyva-admin:scope-select', {
            bubbles: true,
            cancelable: true,
            detail: { value, type: item.dataset.svType, label },
        }));
        if (!allowed) {
            if (link) parts.trigger.focus({ preventScroll: true });
            return false;
        }
        if (parts.select) {
            if (parts.select.disabled || !option) return false;
            option.selected = true;
            parts.select.dispatchEvent(new Event('change', { bubbles: true }));
            setTimeout(() => sync(parts), 0);
            return false;
        }
        if (parts.field) {
            if (parts.field.disabled) return false;
            parts.field.value = value;
            invalid(parts, false);
            sync(parts);
            parts.field.dispatchEvent(new Event('change', { bubbles: true }));
            if (parts.root.hasAttribute('data-sv-submit')) parts.field.form?.requestSubmit();
            return false;
        }
        return link;
    }

    // Type-ahead when there is no search field: the next store view whose name starts with what was typed.
    function typeAhead(parts, key) {
        const now = Date.now();
        typed = now - typedAt > 700 ? key : typed + key;
        typedAt = now;
        const shown = visible(parts);
        const from = Math.max(0, shown.indexOf(parts.active) + (typed.length === 1 ? 1 : 0));
        const ordered = [...shown.slice(from), ...shown.slice(0, from)];
        const title = item => (item.querySelector('[data-sv-title]')?.textContent ?? '').trim().toLowerCase();
        const hit = ordered.find(item => title(item).startsWith(typed.toLowerCase()));
        if (hit) setActive(parts, hit);
    }

    /* ---------- Events ---------- */

    document.addEventListener('click', event => {
        const target = event.target instanceof Element ? event.target : null;
        const item = target?.closest(ITEM);
        const root = item?.closest(ROOT);
        if (!item || !root) return;
        const parts = partsOf(root);
        if (!parts) return;
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.button === 1) return;
        if (!choose(parts, item)) event.preventDefault();
    }, true); // Before the page's own link handlers, such as the grid's in-place refresh.

    document.addEventListener('keydown', event => {
        const target = event.target instanceof Element ? event.target : null;
        const root = target?.closest(ROOT);
        if (!root) return;
        const parts = partsOf(root);
        if (!parts) return;

        if (target === parts.trigger) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (isOpen(parts)) {
                    setActive(parts, event.key === 'ArrowUp' ? visible(parts).at(-1) : parts.active ?? visible(parts)[0]);
                } else {
                    parts.edge = event.key === 'ArrowUp' ? 'last' : null;
                    open(parts);
                }
            }
            return;
        }
        if (!parts.menu.contains(target)) return;

        const shown = visible(parts);
        const index = shown.indexOf(parts.active);
        const inSearch = target === parts.search;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            setActive(parts, shown[(index + step + shown.length) % shown.length]);
        } else if ((event.key === 'Home' || event.key === 'End') && !inSearch) {
            event.preventDefault();
            setActive(parts, event.key === 'Home' ? shown[0] : shown.at(-1));
        } else if (event.key === 'Enter' || (event.key === ' ' && !inSearch)) {
            event.preventDefault();
            parts.active?.click();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            close(parts);
        } else if (event.key === 'Tab') {
            close(parts, false);
        } else if (!inSearch && event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
            typeAhead(parts, event.key);
        }
    });

    // Searching is not an edit: the page's forms never see the search field's input or change events.
    document.addEventListener('input', event => {
        const search = event.target instanceof Element ? event.target.closest('input[data-sv-search]') : null;
        const parts = search && partsOf(search.closest(ROOT));
        if (!parts) return;
        event.stopPropagation();
        filter(parts);
    }, true);
    document.addEventListener('change', event => {
        if (event.target instanceof Element && event.target.matches('input[data-sv-search]')) event.stopPropagation();
    }, true);

    document.addEventListener('mousemove', event => {
        const item = event.target instanceof Element ? event.target.closest(ITEM) : null;
        const parts = item && state.get(item.closest(ROOT));
        if (parts && item !== parts.active) setActive(parts, item, false);
    });

    // Toggle doesn't bubble; a capturing listener sees every menu. Light dismiss (a click outside, or Escape handled
    // by the browser) returns focus to the trigger only when it was in the menu.
    document.addEventListener('toggle', event => {
        const menu = event.target instanceof Element && event.target.matches('[data-sv-menu]') ? event.target : null;
        const parts = menu && partsOf(menu.closest(ROOT));
        if (!parts) return;
        track(menu, event.newState === 'open');
        if (event.newState === 'open') {
            opened(parts);
        } else {
            close(parts, parts.menu.contains(document.activeElement));
        }
    }, true);

    // A required scope field keeps its form from submitting until a scope is picked, like a required select.
    document.addEventListener('submit', event => {
        const field = event.target instanceof HTMLFormElement
            ? [...event.target.querySelectorAll('[data-sv-field][data-sv-required]')].find(input => input.value === '')
            : null;
        const parts = field && partsOf(field.closest(ROOT));
        if (!parts) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        invalid(parts, true);
        open(parts);
    }, true);

    function reposition() {
        for (const menu of openMenus) {
            // A menu removed while open (a grid refresh) closes without a toggle event.
            const parts = menu.isConnected ? state.get(menu.closest(ROOT)) : null;
            if (parts) place(parts);
            else track(menu, false);
        }
    }

    function onScroll(event) {
        if (event.target instanceof Element && event.target.closest('[data-sv-menu]')) return;
        reposition();
    }

    function track(menu, open) {
        const before = openMenus.size;
        if (open) openMenus.add(menu);
        else openMenus.delete(menu);
        if (!before && openMenus.size) {
            window.addEventListener('resize', reposition);
            document.addEventListener('scroll', onScroll, true);
        } else if (before && !openMenus.size) {
            window.removeEventListener('resize', reposition);
            document.removeEventListener('scroll', onScroll, true);
        }
    }

    // Switchers on the page at load follow their select or field from the start (disabled while a page saves). A
    // menu its trigger opened before this script ran gets what its toggle event would have done.
    const init = () => document.querySelectorAll(ROOT).forEach(root => {
        const parts = partsOf(root);
        if (!parts || !isOpen(parts)) return;
        track(parts.menu, true);
        opened(parts);
    });
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
