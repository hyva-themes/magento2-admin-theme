/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

const cardSelector = '[data-gallery-card]';
const boxSelector = '[data-gallery-select]';
const gallerySelector = '[data-media-gallery]';
const workspaceSelector = '#hyva-admin-main';
const interactiveSelector = 'a, button, input, select, textarea, label, summary, dialog, [contenteditable], '
    + '[role="button"], [role="dialog"], [draggable="true"], ' + cardSelector;
const textEntrySelector = 'input:not([type="checkbox"], [type="radio"], [type="button"], [type="submit"]), textarea, select, '
    + '[contenteditable]:not([contenteditable="false"])';
const startSelection = new WeakMap();
const clearSelection = new WeakMap();

function galleryFor(target) {
    return target.closest(gallerySelector) ?? target.closest(workspaceSelector)?.querySelector(gallerySelector)
        ?? document.querySelector(gallerySelector);
}

function hasOpenLayer() {
    try {
        return Boolean(document.querySelector('dialog[open], [popover]:popover-open'));
    } catch {
        return Boolean(document.querySelector('dialog[open]'));
    }
}

document.addEventListener('pointerdown', event => {
    if (!(event.target instanceof Element)) return;
    const gallery = event.target.closest(gallerySelector)
        ?? event.target.closest(workspaceSelector)?.querySelector(gallerySelector);
    startSelection.get(gallery)?.(event);
});

// Esc clears the selection from anywhere on the page, unless a dialog or menu has it or the person is typing.
document.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || event.defaultPrevented || event.isComposing || hasOpenLayer()) return;
    const target = event.target instanceof Element ? event.target : document.body;
    if (target.closest(textEntrySelector)) return;
    const gallery = galleryFor(target);
    if (gallery && clearSelection.get(gallery)?.()) event.preventDefault();
});

export function bindGallerySelection(gallery, selection, update, deleteSelection) {
    const surface = gallery.querySelector('[data-gallery-selection-surface]');
    const library = gallery.querySelector('[data-gallery-library-view]');
    if (!surface || !library) return;
    const workspace = gallery.closest(workspaceSelector) ?? gallery;
    const footer = workspace.querySelector(':scope > footer');
    const marquee = gallery.querySelector('[data-gallery-marquee]');
    const cards = [...surface.querySelectorAll(cardSelector)];
    const boxes = cards.map(card => card.querySelector(boxSelector));
    const visibleIds = new Set(boxes.map(box => box.value));
    const select = (box, active = true) => {
        if (active) selection.set(box.value, box.dataset.galleryPath);
        else selection.delete(box.value);
    };
    const cardIndex = target => cards.indexOf(target.closest(cardSelector));
    let anchor = -1;
    let extendCheckbox = false;
    let drag;
    let marqueeEnded = 0;

    function clearAll() {
        if (!selection.size) return false;
        selection.clear();
        anchor = -1;
        update();
        return true;
    }
    clearSelection.set(gallery, clearAll);

    function selectRange(from, to, active = true) {
        boxes.slice(Math.min(from, to), Math.max(from, to) + 1).forEach(box => select(box, active));
    }

    function selectVisible() {
        boxes.forEach(box => select(box));
        update();
    }

    surface.addEventListener('click', event => {
        const index = cardIndex(event.target);
        if (index === -1) return;
        const box = boxes[index];
        if (event.target === box) {
            extendCheckbox = event.shiftKey;
            return;
        }
        if (!event.target.closest('[data-gallery-details]')) return;
        if (event.shiftKey || event.ctrlKey || event.metaKey) {
            event.preventDefault();
            event.stopPropagation();
            if (event.shiftKey && anchor !== -1) selectRange(anchor, index);
            else {
                select(box, !selection.has(box.value));
                anchor = index;
            }
            update();
        } else {
            anchor = index;
        }
    });

    surface.addEventListener('change', event => {
        if (!event.target.matches(boxSelector)) return;
        const index = boxes.indexOf(event.target);
        if (extendCheckbox && anchor !== -1) selectRange(anchor, index, event.target.checked);
        else {
            select(event.target, event.target.checked);
            anchor = index;
        }
        extendCheckbox = false;
        update();
    });

    surface.addEventListener('keydown', event => {
        const index = cardIndex(event.target);
        if (index === -1) return;
        const { key, ctrlKey, metaKey, shiftKey } = event;
        if ((ctrlKey || metaKey) && key.toLowerCase() === 'a') {
            event.preventDefault();
            selectVisible();
        } else if (key === 'Delete' && selection.size && deleteSelection) {
            event.preventDefault();
            deleteSelection(event.target);
        } else if (key === ' ' && event.target.matches('[data-gallery-details]')) {
            event.preventDefault();
            const box = boxes[index];
            select(box, !selection.has(box.value));
            anchor = index;
            update();
        } else if (key.startsWith('Arrow')) {
            const columns = cards.filter(card => card.offsetTop === cards[0].offsetTop).length;
            const direction = getComputedStyle(surface).direction === 'rtl' ? -1 : 1;
            const step = { ArrowRight: direction, ArrowLeft: -direction, ArrowDown: columns, ArrowUp: -columns }[key];
            if (!step) return;
            event.preventDefault();
            const next = Math.min(cards.length - 1, Math.max(0, index + step));
            if (shiftKey) {
                if (anchor === -1) anchor = index;
                selectRange(anchor, next);
                update();
            } else {
                anchor = next;
            }
            cards[next].querySelector('[data-gallery-details]').focus();
        }
    });

    function selectionBounds() {
        const { left, right, top, bottom } = workspace.getBoundingClientRect();
        return {
            left,
            right,
            top: Math.max(top, library.getBoundingClientRect().top),
            bottom: Math.min(bottom, footer?.getBoundingClientRect().top ?? bottom),
        };
    }

    startSelection.set(gallery, event => {
        const target = event.target;
        if (event.defaultPrevented || !event.isPrimary || event.button !== 0 || event.pointerType !== 'mouse'
            || target.closest(interactiveSelector) || (!library.contains(target) && !target.contains(gallery))
            || !library.getClientRects().length) return;
        const { clientX: x, clientY: y, pointerId: pointer } = event;
        const bounds = selectionBounds();
        if (x < bounds.left || x >= bounds.right || y < bounds.top || y >= bounds.bottom) return;

        event.preventDefault();
        const original = new Map(selection);
        const additive = event.shiftKey || event.ctrlKey || event.metaKey;
        const base = additive ? original : new Map([...original].filter(([id]) => !visibleIds.has(id)));
        drag = { x, y, pointer, base, original, additive, matched: null };
        gallery.setPointerCapture(pointer);
    });

    gallery.addEventListener('pointermove', event => {
        if (event.pointerId !== drag?.pointer) return;
        const { x, y, base } = drag;
        const { clientX, clientY } = event;
        if (marquee.hidden && Math.hypot(clientX - x, clientY - y) < 6) return;
        const bounds = selectionBounds();
        const left = Math.max(bounds.left, Math.min(x, clientX));
        const right = Math.min(bounds.right, Math.max(x, clientX));
        const top = Math.max(bounds.top, Math.min(y, clientY));
        const bottom = Math.min(bounds.bottom, Math.max(y, clientY));
        marquee.hidden = false;
        marquee.style.left = left + 'px';
        marquee.style.top = top + 'px';
        marquee.style.width = Math.max(0, right - left) + 'px';
        marquee.style.height = Math.max(0, bottom - top) + 'px';
        const matches = cards.flatMap((card, index) => {
            const rect = card.getBoundingClientRect();
            return rect.right > left && rect.left < right && rect.bottom > top && rect.top < bottom ? [boxes[index]] : [];
        });
        const matched = matches.map(box => box.value).join(',');
        if (matched === drag.matched) return;
        drag.matched = matched;
        selection.clear();
        for (const [id, path] of base) selection.set(id, path);
        matches.forEach(box => select(box));
        update(true);
    });

    function end(event, canceled = false) {
        if (event.pointerId !== drag?.pointer) return;
        if (!marquee.hidden) {
            if (canceled) {
                selection.clear();
                for (const [id, path] of drag.original) selection.set(id, path);
            }
            update();
            marqueeEnded = event.timeStamp;
        } else if (!canceled && !drag.additive) {
            // A plain click on empty space (no marquee was drawn) clears the selection.
            clearAll();
        }
        marquee.hidden = true;
        drag = undefined;
    }

    // Touch and pen taps never start a marquee; a tap on empty space clears the selection the same way.
    gallery.addEventListener('click', event => {
        if (!(event.target instanceof Element) || !event.pointerType || event.pointerType === 'mouse'
            || event.timeStamp - marqueeEnded < 400 || event.target.closest(interactiveSelector)
            || !library.contains(event.target)) return;
        clearAll();
    });

    gallery.addEventListener('pointerup', end);
    gallery.addEventListener('pointercancel', event => end(event, true));
    gallery.addEventListener('lostpointercapture', event => end(event, true));
    gallery.querySelector('[data-gallery-select-visible]')?.addEventListener('click', selectVisible);
}
