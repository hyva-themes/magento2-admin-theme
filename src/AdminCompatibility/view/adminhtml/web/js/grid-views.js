/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/* The views row above a grid (grid/views-row.phtml). Each view's menu opens from the chevron on the current tab, a
   right-click on any tab, Shift+F10 or the Menu key on a focused tab, and from the "…" button (which adds New view
   and the hidden views). Changes post to the views endpoint; the grid then reloads its fragment so the row, the
   tiles and the list are drawn again by the server.
   Like the media gallery menus, the menus are manual popovers this script dismisses itself (outside press, Escape,
   Tab, scroll, resize), kept [hidden] while closed. */
(() => {
    'use strict';

    let openMenu;

    const rootOf = element => element instanceof Element ? element.closest('[data-grid-views]') : null;
    const gridOf = root => root.closest('[data-admin-grid]');
    const { json } = window.hyvaAdminUtils;
    const activeOf = root => json(root, 'active', {});
    const items = menu => [...menu.querySelectorAll('[role="menuitem"]')].filter(item => !item.hidden);

    function hide(restoreFocus = false) {
        if (!openMenu) return;
        const { menu, trigger, button } = openMenu;
        openMenu = undefined;
        if (menu.matches(':popover-open')) menu.hidePopover();
        menu.hidden = true;
        button?.setAttribute('aria-expanded', 'false');
        if (restoreFocus && trigger?.isConnected) trigger.focus({ preventScroll: true });
    }

    function show(menu, { root, view = null, trigger, button = null, x, y }) {
        if (!menu?.showPopover) return false;
        hide();
        openMenu = { menu, root, view, trigger, button };
        button?.setAttribute('aria-expanded', 'true');
        menu.popover = 'manual';
        menu.hidden = false;
        menu.showPopover();
        const { width, height } = menu.getBoundingClientRect();
        menu.style.left = `${Math.max(8, Math.min(x, innerWidth - width - 8))}px`;
        menu.style.top = `${Math.max(8, Math.min(y, innerHeight - height - 8))}px`;
        items(menu).find(item => item.getAttribute('aria-disabled') !== 'true')?.focus({ preventScroll: true });
        return true;
    }

    /** Shows the entries a view offers: allowed ones, and unavailable ones disabled with the reason as their title. */
    function showViewMenu(root, view, options, more = false) {
        const menu = root.querySelector('[data-grid-view-menu]');
        if (!menu) return false;
        const title = menu.querySelector('[data-grid-view-menu-title]');
        title.textContent = view.kind === 'personal' ? menu.dataset.personal.replace('%1', view.label)
            : view.kind === 'all' ? view.label : menu.dataset.builtin.replace('%1', view.label);
        for (const entry of menu.querySelectorAll('[data-grid-view-menu-hidden], [data-grid-view-menu-new-separator]')) {
            entry.hidden = !more;
        }
        for (const entry of menu.querySelectorAll('[data-grid-view-action]:not([data-grid-view-ref])')) {
            const action = entry.dataset.gridViewAction;
            if (action === 'new') {
                entry.hidden = !more;
                continue;
            }
            const allowed = view.actions[action];
            let reason = typeof allowed === 'string' ? allowed : '';
            entry.hidden = allowed === undefined;
            const label = entry.querySelector('[data-grid-view-action-label]');
            if (action === 'default') {
                label.textContent = view.default ? entry.dataset.currentLabel : entry.dataset.label;
                if (view.default) reason = entry.dataset.reason;
            } else if (action === 'delete') {
                label.textContent = view.kind === 'shared' ? entry.dataset.sharedLabel : entry.dataset.label;
            }
            if (reason) {
                entry.setAttribute('aria-disabled', 'true');
                entry.title = reason;
            } else {
                entry.removeAttribute('aria-disabled');
                entry.removeAttribute('title');
            }
        }
        // Separators only between visible entries.
        for (const separator of menu.querySelectorAll('hr:not([data-grid-view-menu-hidden])')) {
            let next = separator.nextElementSibling;
            while (next && next.hidden) next = next.nextElementSibling;
            separator.hidden = !next || next.tagName === 'HR' || (next.tagName === 'P' && !more);
        }
        return show(menu, { root, view, ...options });
    }

    function tabMenu(link, x, y) {
        const root = rootOf(link);
        const view = json(link, 'gridView');
        return root && view ? showViewMenu(root, view, { trigger: link, x, y }) : false;
    }

    function status(root, message) {
        const dialog = [...root.querySelectorAll('dialog')].find(candidate => candidate.open);
        const target = dialog?.querySelector('[data-grid-view-error]') ?? root.querySelector('[data-grid-views-status]');
        if (target) target.textContent = message;
    }

    async function post(root, action, params) {
        const endpoint = new URL(root.dataset.endpoint, location.href);
        if (endpoint.origin !== location.origin) throw new Error(root.dataset.error);
        const body = new URLSearchParams({ form_key: root.dataset.formKey, namespace: root.dataset.namespace, action });
        for (const [key, value] of Object.entries(params)) {
            if (value !== undefined && value !== null && value !== '') body.set(key, value);
        }
        let result;
        try {
            const response = await fetch(endpoint, { method: 'POST', credentials: 'same-origin', redirect: 'error', body });
            result = await response.json();
        } catch {
            throw new Error(root.dataset.error);
        }
        if (!result?.ok) throw new Error(result?.message || root.dataset.error);
        return result;
    }

    /** After a change, shows the view it leads to, or the grid as it was when the change didn't touch it. */
    function reload(root, action, view, result) {
        const grid = gridOf(root);
        const active = activeOf(root);
        const isActive = view.ref === active.ref;
        const viewUrl = ref => {
            const url = new URL(grid.dataset.gridEndpoint, location.href);
            url.searchParams.set('grid_view', ref);
            return url.href;
        };
        let href = grid.dataset.gridStateUrl;
        if (action === 'create' || action === 'duplicate') href = viewUrl(result.ref);
        else if (action === 'delete' || action === 'hide') href = isActive ? viewUrl('all') : href;
        else if (['share', 'personal', 'reset'].includes(action) && isActive) href = viewUrl(result.ref);
        if (result.message) window.hyvaAdminToasts?.show(result.message);
        grid.dispatchEvent(new CustomEvent('hyva:admin-grid:refresh', { bubbles: true, detail: { href } }));
    }

    async function change(root, action, view, params = {}, dialog = null) {
        if (root.hasAttribute('aria-busy')) return;
        const controls = dialog ? [...dialog.querySelectorAll('button, input')].filter(control => !control.disabled) : [];
        root.setAttribute('aria-busy', 'true');
        controls.forEach(control => { control.disabled = true; });
        status(root, '');
        try {
            const result = await post(root, action, { ref: view?.ref, ...params });
            dialog?.close();
            reload(root, action, view ?? activeOf(root), result);
        } catch (error) {
            status(root, error.message);
        } finally {
            root.removeAttribute('aria-busy');
            controls.forEach(control => { control.disabled = false; });
        }
    }

    function nameDialog(root, mode, view, trigger) {
        const dialog = root.querySelector('[data-grid-view-dialog]');
        const form = dialog.querySelector('form');
        dialog.querySelector('[data-grid-view-dialog-title]').textContent = dialog.dataset[mode === 'new' ? 'newTitle' : 'renameTitle'];
        form.elements.label.value = mode === 'new' ? (view.kind === 'all' ? dialog.dataset.newName : view.label) : view.label;
        const share = dialog.querySelector('[data-grid-view-share]');
        if (share) {
            share.hidden = mode !== 'new';
            share.querySelector('input').checked = false;
        }
        dialog.querySelector('[data-grid-view-error]').textContent = '';
        dialog.gridViewRequest = { mode, view, trigger };
        dialog.showModal();
        form.elements.label.select();
    }

    function confirmDelete(root, view, trigger) {
        const dialog = root.querySelector('[data-grid-view-confirm]');
        dialog.querySelector('[data-grid-view-confirm-title]').textContent = dialog.dataset.title.replace('%1', view.label);
        dialog.querySelector('[data-grid-view-confirm-message]').textContent = dialog.dataset[view.kind === 'shared' ? 'shared' : 'personal'];
        dialog.querySelector('[data-grid-view-error]').textContent = '';
        dialog.gridViewRequest = { view, trigger };
        dialog.showModal();
    }

    function run(entry) {
        if (entry.getAttribute('aria-disabled') === 'true') return;
        const { root, trigger } = openMenu;
        const action = entry.dataset.gridViewAction;
        const view = entry.dataset.gridViewRef
            ? { ref: entry.dataset.gridViewRef, label: entry.dataset.gridViewLabel }
            : openMenu.view ?? activeOf(root);
        hide(true);
        if (action === 'new') nameDialog(root, 'new', activeOf(root), trigger);
        else if (action === 'rename') nameDialog(root, 'rename', view, trigger);
        else if (action === 'delete') confirmDelete(root, view, trigger);
        else if (action === 'update') change(root, 'update', view, { snapshot: root.dataset.currentSnapshot });
        else change(root, action, view);
    }

    document.addEventListener('contextmenu', event => {
        const link = event.target instanceof Element ? event.target.closest('[data-grid-views] a[data-grid-view]') : null;
        if (!link || event.shiftKey && event.button === 2) return;
        const anchor = link.getBoundingClientRect();
        const keyboard = event.button !== 2 || (!event.clientX && !event.clientY);
        if (tabMenu(link, keyboard ? anchor.left + 8 : event.clientX, keyboard ? anchor.bottom + 4 : event.clientY)) {
            event.preventDefault();
        }
    });

    document.addEventListener('click', event => {
        const target = event.target instanceof Element ? event.target : null;
        const root = rootOf(target);
        const button = target?.closest('button');
        if (!root || !button) return;
        if (openMenu?.menu.contains(button) && button.matches('[data-grid-view-action]')) {
            run(button);
            return;
        }
        const toggle = button.matches('[data-grid-view-menu-trigger], [data-grid-view-more], [data-grid-view-save-trigger]');
        if (toggle) {
            event.preventDefault();
            if (openMenu?.button === button) {
                hide(true);
                return;
            }
            const { left, bottom } = button.getBoundingClientRect();
            const options = { root, trigger: button, button, x: left, y: bottom + 4 };
            if (button.matches('[data-grid-view-save-trigger]')) show(root.querySelector('[data-grid-view-save-menu]'), options);
            else showViewMenu(root, activeOf(root), options, button.matches('[data-grid-view-more]'));
            return;
        }
        const save = button.closest('[data-grid-view-save]');
        if (save) {
            if (save.dataset.gridViewSave === 'update') {
                change(root, 'update', activeOf(root), { snapshot: root.dataset.currentSnapshot });
            } else {
                nameDialog(root, 'new', activeOf(root), save);
            }
            return;
        }
        const dialog = button.closest('dialog');
        if (dialog && button.matches('[data-grid-view-dialog-cancel]')) dialog.close();
    });

    document.addEventListener('submit', event => {
        const form = event.target;
        const root = rootOf(form);
        if (!root || !form.matches('[data-grid-view-form], [data-grid-view-confirm-form]')) return;
        event.preventDefault();
        const dialog = form.closest('dialog');
        const { mode, view } = dialog.gridViewRequest ?? {};
        if (form.matches('[data-grid-view-confirm-form]')) {
            change(root, 'delete', view, {}, dialog);
            return;
        }
        const input = form.elements.label;
        const label = input.value.trim().replace(/\s+/g, ' ');
        if (!label) {
            input.value = '';
            input.reportValidity();
            return;
        }
        if (mode === 'rename') {
            change(root, 'rename', view, { label }, dialog);
        } else {
            change(root, 'create', null, {
                label,
                snapshot: root.dataset.currentSnapshot,
                share: form.elements.share?.checked ? '1' : '',
            }, dialog);
        }
    });

    // Focus goes back to what opened the dialog, unless the grid has been redrawn meanwhile.
    document.addEventListener('close', event => {
        const dialog = event.target;
        if (!(dialog instanceof HTMLDialogElement) || !rootOf(dialog) || !dialog.gridViewRequest) return;
        const { trigger } = dialog.gridViewRequest;
        dialog.gridViewRequest = null;
        if (trigger?.isConnected && !document.querySelector('[data-admin-grid][aria-busy="true"]')) {
            trigger.focus({ preventScroll: true });
        }
    }, true);

    document.addEventListener('pointerdown', event => {
        if (!openMenu || openMenu.menu.contains(event.target) || openMenu.button?.contains(event.target)) return;
        hide();
    }, true);
    addEventListener('resize', () => hide());
    document.addEventListener('scroll', event => {
        if (openMenu && !openMenu.menu.contains(event.target)) hide();
    }, true);

    document.addEventListener('keydown', event => {
        if ((event.key === 'F10' && event.shiftKey) || event.key === 'ContextMenu') {
            const link = event.target instanceof Element ? event.target.closest('[data-grid-views] a[data-grid-view]') : null;
            if (!link) return;
            const anchor = link.getBoundingClientRect();
            if (tabMenu(link, anchor.left + 8, anchor.bottom + 4)) event.preventDefault();
            return;
        }
        if (!openMenu?.menu.contains(event.target)) return;
        const options = items(openMenu.menu);
        const current = options.indexOf(document.activeElement);
        const position = {
            ArrowDown: (current + 1) % options.length,
            ArrowUp: (current + options.length - 1) % options.length,
            Home: 0,
            End: options.length - 1,
        }[event.key];
        if (event.key === 'Escape' || event.key === 'Tab') {
            event.preventDefault();
            hide(true);
        } else if (position !== undefined) {
            event.preventDefault();
            options[position]?.focus();
        }
    });

    /** Fades the edge where more tabs are scrolled out of sight, and brings the current tab into view. */
    function init(grid) {
        const tabs = grid?.querySelector?.('[data-grid-views-tabs]');
        if (!tabs) return;
        const update = () => {
            const start = tabs.scrollLeft > 1;
            const end = tabs.scrollLeft + tabs.clientWidth < tabs.scrollWidth - 1;
            tabs.dataset.overflow = start && end ? 'both' : start ? 'start' : end ? 'end' : '';
        };
        const current = tabs.querySelector('[aria-current="page"]');
        if (current) {
            const offset = current.offsetLeft - tabs.offsetLeft;
            if (offset + current.offsetWidth > tabs.scrollLeft + tabs.clientWidth || offset < tabs.scrollLeft) {
                tabs.scrollLeft = offset - 16;
            }
        }
        update();
        tabs.addEventListener('scroll', update, { passive: true });
        new ResizeObserver(update).observe(tabs);
    }

    document.querySelectorAll('[data-admin-grid]').forEach(init);
    document.addEventListener('hyva:admin-grid:updated', event => {
        if (openMenu && !openMenu.menu.isConnected) openMenu = undefined;
        init(event.target);
    });
})();
