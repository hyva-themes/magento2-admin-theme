/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/* The gallery context menu: right-click, Shift+F10 or the ContextMenu key on an image or folder, or its "more"
   button (always shown on touch screens). Right-clicking an image outside the selection selects it alone first;
   inside a selection of several the menu acts on the whole selection.
   It is a context menu of menus.js (window.hyvaAdminMenus.openAt): a press outside, Escape, Tab or a resize closes it. */

const cardSelector = '[data-gallery-card]';
const folderSelector = 'a[data-gallery-folder-link]:not([data-gallery-folder-link=""])';
const dialogActions = new Set(['upload', 'create', 'rename-folder', 'move-assets', 'move-folder', 'delete-assets', 'delete-folder']);
const menus = new WeakMap();
const shared = () => window.hyvaAdminMenus;
const opened = () => shared().current();
const hide = restoreFocus => shared().close(restoreFocus);

function targetOf(element) {
    const card = element.closest(cardSelector);
    if (card) return { kind: 'asset', card, focus: card.querySelector('[data-gallery-details]') };
    const tile = element.closest('[data-gallery-folder-tile]');
    const link = tile?.querySelector(folderSelector) ?? element.closest(folderSelector);
    return link ? { kind: 'folder', link, focus: link } : null;
}

function show(gallery, element, x, y, button = null) {
    const api = menus.get(gallery);
    const target = api && targetOf(element);
    const menu = gallery.querySelector('[data-gallery-context-menu]');
    if (!target || !menu?.showPopover) return false;
    hide();
    let kind = target.kind;
    let ids = [];
    let folder = '';
    if (kind === 'asset') {
        const id = target.focus.dataset.galleryDetails;
        if (api.selection.size > 1 && api.selection.has(id)) {
            kind = 'selection';
            ids = [...api.selection.keys()];
        } else {
            if (api.selectable && !api.selection.has(id)) api.selectOnly(id);
            ids = [id];
        }
    } else {
        folder = target.link.dataset.galleryFolderLink;
    }
    const protectedFolder = kind === 'folder' && api.roots.includes(folder);
    const type = (target.focus.dataset.galleryAssetType ?? '').toLowerCase();
    let visible = 0;
    for (const entry of menu.querySelectorAll('[data-gallery-menu-for]')) {
        const action = entry.dataset.galleryMenuAction;
        // Types match whatever case the gallery reports (PNG, image/png…).
        const types = entry.dataset.galleryMenuTypes?.toLowerCase().split(/\s+/).filter(Boolean);
        entry.hidden = !entry.dataset.galleryMenuFor.split(' ').includes(kind)
            || (dialogActions.has(action) && !api.can(action, kind))
            || Boolean(types?.length && !types.includes(type));
        // What a top-level folder does not allow stays listed, disabled, saying why.
        const reason = protectedFolder ? entry.dataset.galleryMenuRootReason : undefined;
        if (reason) {
            entry.setAttribute('aria-disabled', 'true');
            entry.title = reason;
        } else if (entry.dataset.galleryMenuRootReason) {
            entry.removeAttribute('aria-disabled');
            entry.removeAttribute('title');
        }
        if (!entry.hidden && action) visible++;
        if (kind === 'selection' && action === 'delete-assets') {
            entry.textContent = menu.dataset.selectionDelete.replace('%1', ids.length);
        } else if (kind === 'selection' && action === 'move-assets') {
            entry.textContent = menu.dataset.selectionMove.replace('%1', ids.length);
        } else if (entry.dataset.galleryMenuLabel) {
            entry.textContent = entry.dataset.galleryMenuLabel;
        }
        if (action && !entry.dataset.galleryMenuLabel) entry.dataset.galleryMenuLabel = entry.textContent.trim();
    }
    // Drop separators with nothing after them.
    for (const separator of menu.querySelectorAll('hr')) {
        let next = separator.nextElementSibling;
        while (next && next.hidden) next = next.nextElementSibling;
        if (!next || next.tagName === 'HR') separator.hidden = true;
    }
    if (!visible) return false;

    shared().openAt(menu, x, y, { gallery, kind, ids, folder, trigger: target.focus, button, target });
    return true;
}

async function copy(menu, text) {
    try {
        await navigator.clipboard.writeText(text);
        window.hyvaAdminToasts?.show(menu.dataset.copied);
    } catch {
        window.hyvaAdminToasts?.show(menu.dataset.copyFailed);
    }
}

function run(entry) {
    const { menu, gallery, kind, ids, folder, trigger, target } = opened();
    const action = entry.dataset.galleryMenuAction;
    const api = menus.get(gallery);
    if (entry.getAttribute('aria-disabled') === 'true') return;
    hide(true);
    if (action === 'details') target.focus.click();
    else if (action === 'open-folder') api.openFolder(target.link);
    else if (action === 'copy-url') copy(menu, new URL(target.focus.dataset.galleryAssetUrl, location.href).href);
    else if (action === 'copy-path') copy(menu, target.focus.dataset.galleryAssetPath);
    else if (action === 'copy-folder-path') copy(menu, folder);
    else if (dialogActions.has(action)) api.run(action, { ids, folder, trigger });
    else {
        gallery.dispatchEvent(new CustomEvent('hyva:media-gallery:menu-action', {
            bubbles: true, detail: { action, id: ids[0], ids, folder, trigger },
        }));
    }
}

/**
 * @param {HTMLElement} gallery
 * @param {{selection: Map, selectable: boolean, selectOnly: Function, roots: string[], can: Function, run: Function,
 *          openFolder: Function}} api
 */
export function bindGalleryMenu(gallery, api) {
    menus.set(gallery, api);
    const menu = gallery.querySelector('[data-gallery-context-menu]');
    if (menu && opened()?.menu !== menu) menu.hidden = true;
    gallery.querySelectorAll('[data-gallery-menu-trigger]').forEach(button => { button.hidden = false; });
}

document.addEventListener('contextmenu', event => {
    const gallery = event.target instanceof Element ? event.target.closest('[data-media-gallery]') : null;
    if (!gallery || !menus.has(gallery) || event.shiftKey && event.button === 2) return;
    const target = targetOf(event.target);
    if (!target) return;
    const anchor = target.focus.getBoundingClientRect();
    const keyboard = event.button !== 2 || (!event.clientX && !event.clientY);
    if (show(gallery, event.target, keyboard ? anchor.left + 12 : event.clientX, keyboard ? anchor.bottom - 8 : event.clientY)) {
        event.preventDefault();
    }
});

document.addEventListener('click', event => {
    const button = event.target instanceof Element ? event.target.closest('button') : null;
    if (!button) return;
    if (button.matches('[data-gallery-menu-trigger]')) {
        event.preventDefault();
        const gallery = button.closest('[data-media-gallery]');
        if (opened()?.button === button) {
            hide(true);
            return;
        }
        const { left, bottom } = button.getBoundingClientRect();
        show(gallery, button, left, bottom + 4, button);
    } else if (opened()?.menu.contains(button) && button.matches('[data-gallery-menu-action]')) {
        run(button);
    }
});

document.addEventListener('keydown', event => {
    if ((event.key === 'F10' && event.shiftKey) || event.key === 'ContextMenu') {
        const gallery = event.target instanceof Element ? event.target.closest('[data-media-gallery]') : null;
        if (!gallery || !menus.has(gallery) || !targetOf(event.target)) return;
        const anchor = (targetOf(event.target).focus).getBoundingClientRect();
        if (show(gallery, event.target, anchor.left + 12, anchor.bottom - 8)) event.preventDefault();
    }
});
