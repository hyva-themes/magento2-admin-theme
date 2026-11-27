/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

const cardSelector = '[data-gallery-card]';
const boxSelector = '[data-gallery-select]';

export function bindGallerySelection(gallery, selection, update, deleteSelection) {
    const surface = gallery.querySelector('[data-gallery-selection-surface]');
    if (!surface) return;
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
        } else if (key === 'Escape' && selection.size) {
            event.preventDefault();
            selection.clear();
            anchor = -1;
            update();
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

    surface.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0 || event.pointerType !== 'mouse' || cardIndex(event.target) !== -1) return;
        const { clientX: x, clientY: y, pointerId: pointer } = event;
        const original = new Map(selection);
        const additive = event.shiftKey || event.ctrlKey || event.metaKey;
        const base = additive ? original : new Map([...original].filter(([id]) => !visibleIds.has(id)));
        drag = { x, y, pointer, base, original, matched: null };
        surface.setPointerCapture(pointer);
    });

    surface.addEventListener('pointermove', event => {
        if (event.pointerId !== drag?.pointer) return;
        const { x, y, base } = drag;
        const { clientX, clientY } = event;
        if (marquee.hidden && Math.hypot(clientX - x, clientY - y) < 6) return;
        const bounds = surface.getBoundingClientRect();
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
        }
        marquee.hidden = true;
        drag = undefined;
    }

    surface.addEventListener('pointerup', end);
    surface.addEventListener('pointercancel', event => end(event, true));
    surface.addEventListener('lostpointercapture', event => end(event, true));
    gallery.querySelector('[data-gallery-select-visible]')?.addEventListener('click', selectVisible);
}
