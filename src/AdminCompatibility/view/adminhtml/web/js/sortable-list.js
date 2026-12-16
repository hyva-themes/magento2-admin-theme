/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/**
 * Rows the merchant reorders (Hyva\AdminCompatibility\Ui\SortableList): drag a row by its handle, or from the
 * keyboard press Space or Enter on the handle to pick the row up, move it with the arrow keys, Home and End, press
 * Space or Enter again to drop it or Escape to put it back. A polite live region says where the row is.
 *
 * Markup: a [data-sortable-list] element (the labels as JSON) whose [data-sortable-item="Name"] children each hold a
 * [data-sortable-handle] button, and optionally a [data-sortable-position] number and a [data-sortable-order] input.
 * After a move every position and order input is renumbered from 1, and the moved row's order input fires input and
 * change. A row whose handle or order input is disabled does not move. After adding or removing rows, dispatch
 * hyva:admin-sortable:mount on an ancestor of the list to number them again.
 */
(() => {
    'use strict';

    const LIST = '[data-sortable-list]';
    const HANDLE = '[data-sortable-handle]';
    const lists = new WeakMap();
    const { reducedMotion: reduced } = window.hyvaAdminUtils;

    const { fill: format, json } = window.hyvaAdminUtils;

    class SortableList {
        constructor(list) {
            this.list = list;
            this.labels = json(list, 'sortableList', {});
            this.lifted = null;
            this.drag = null;
            this.moving = false;
            this.status = document.createElement('p');
            this.status.className = 'sr-only';
            this.status.setAttribute('role', 'status');
            list.after(this.status);
            // The configuration page disables an inherited field's inputs; the handles follow its order inputs.
            new MutationObserver(() => this.syncDisabled()).observe(list, {
                subtree: true, attributes: true, attributeFilter: ['disabled'],
            });
            this.renumber();
            this.syncDisabled();
        }

        items() {
            return [...this.list.children].filter(item => item.hasAttribute('data-sortable-item'));
        }

        name(item) {
            return item.dataset.sortableItem || String(this.items().indexOf(item) + 1);
        }

        movable(item) {
            const handle = item.querySelector(HANDLE);
            const order = item.querySelector('[data-sortable-order]');
            return Boolean(handle) && !handle.disabled && !order?.disabled;
        }

        syncDisabled() {
            for (const item of this.items()) {
                const handle = item.querySelector(HANDLE);
                const order = item.querySelector('[data-sortable-order]');
                if (handle && order && handle.disabled !== order.disabled) handle.disabled = order.disabled;
            }
        }

        renumber() {
            const items = this.items();
            items.forEach((item, index) => {
                const position = String(index + 1);
                item.querySelectorAll('[data-sortable-position]').forEach(node => { node.textContent = position; });
                const order = item.querySelector('[data-sortable-order]');
                if (order) order.value = position;
                if (this.labels.handle) {
                    item.querySelector(HANDLE)?.setAttribute('aria-label',
                        format(this.labels.handle, this.name(item), position, items.length));
                }
            });
        }

        announce(label, item) {
            const items = this.items();
            this.status.textContent = format(this.labels[label] || '', this.name(item), items.indexOf(item) + 1, items.length);
        }

        changed(item, from) {
            this.renumber();
            const order = item.querySelector('[data-sortable-order]');
            for (const type of ['input', 'change']) {
                (order ?? this.list).dispatchEvent(new Event(type, { bubbles: true }));
            }
            this.list.dispatchEvent(new CustomEvent('hyva:admin-sortable:moved', {
                bubbles: true, detail: { item, from, to: this.items().indexOf(item) },
            }));
        }

        // Moves a row to an index among the rows, sliding the rows it passes; focus stays on its handle.
        place(item, index) {
            const items = this.items();
            const from = items.indexOf(item);
            if (index === from || index < 0 || index >= items.length) return false;
            const affected = items.slice(Math.min(from, index), Math.max(from, index) + 1);
            const before = reduced() ? [] : affected.map(row => [row, row.getBoundingClientRect().top]);
            const focused = item.contains(document.activeElement) ? document.activeElement : null;
            this.moving = true;
            if (index > from) items[index].after(item);
            else items[index].before(item);
            focused?.focus({ preventScroll: true });
            this.moving = false;
            for (const [row, top] of before) {
                const offset = top - row.getBoundingClientRect().top;
                if (offset) row.animate([{ translate: '0 ' + offset + 'px' }, { translate: '0 0' }], { duration: 180, easing: 'ease-out' });
            }
            item.querySelector(HANDLE)?.scrollIntoView({ block: 'nearest' });
            return true;
        }

        keydown(event, handle) {
            if (event.altKey || event.ctrlKey || event.metaKey) return;
            const item = handle.closest('[data-sortable-item]');
            const items = this.items();
            const key = event.key;
            if (key === ' ' || key === 'Enter') {
                event.preventDefault();
                if (this.lifted?.item === item) this.drop(true);
                else if (this.movable(item)) this.lift(item);
                return;
            }
            if (this.lifted?.item !== item) return;
            if (key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                this.cancelLift();
                return;
            }
            const index = items.indexOf(item);
            const target = { ArrowUp: index - 1, ArrowDown: index + 1, Home: 0, End: items.length - 1 }[key];
            if (target === undefined) return;
            event.preventDefault();
            if (this.place(item, target)) {
                this.renumber();
                this.announce('position', item);
            }
        }

        lift(item) {
            this.drop(false);
            this.lifted = { item, from: this.items().indexOf(item) };
            item.setAttribute('data-sortable-lifted', '');
            this.announce('lifted', item);
        }

        drop(announce) {
            if (!this.lifted) return;
            const { item, from } = this.lifted;
            this.lifted = null;
            item.removeAttribute('data-sortable-lifted');
            if (this.items().indexOf(item) !== from) this.changed(item, from);
            if (announce) this.announce('dropped', item);
        }

        cancelLift() {
            const { item, from } = this.lifted;
            this.place(item, from);
            this.lifted = null;
            item.removeAttribute('data-sortable-lifted');
            this.renumber();
            this.announce('cancelled', item);
        }

        // Pointer drag: the row follows the pointer and the rows it passes slide out of its way by its height; on
        // release it takes the gap. Positions are measured against the list, so a scroll during the drag is allowed.
        pointerdown(event, handle) {
            const item = handle.closest('[data-sortable-item]');
            if (!event.isPrimary || event.button !== 0 || this.drag || !this.movable(item)) return;
            this.drop(false);
            this.drag = { item, handle, id: event.pointerId, y: event.clientY, started: false };
            handle.setPointerCapture(event.pointerId);
        }

        pointermove(event) {
            const drag = this.drag;
            if (drag?.id !== event.pointerId) return;
            if (!drag.started) {
                if (Math.abs(event.clientY - drag.y) < 4) return;
                this.startDrag(drag);
            }
            drag.clientY = event.clientY;
            this.follow();
            this.autoScroll();
        }

        startDrag(drag) {
            const top = this.list.getBoundingClientRect().top;
            drag.started = true;
            drag.items = this.items();
            drag.from = drag.items.indexOf(drag.item);
            drag.to = drag.from;
            drag.listTop = top;
            drag.rects = drag.items.map(row => {
                const rect = row.getBoundingClientRect();
                return { top: rect.top - top, height: rect.height };
            });
            const next = drag.rects[drag.from + 1] ?? drag.rects[drag.from - 1];
            const own = drag.rects[drag.from];
            drag.step = next ? Math.abs(next.top - own.top) : own.height;
            const transition = reduced() ? 'none' : 'translate var(--duration-base, 180ms) var(--ease-out, ease-out)';
            for (const row of drag.items) {
                if (row !== drag.item) row.style.transition = transition;
            }
            this.list.setAttribute('data-sortable-dragging', '');
            drag.item.setAttribute('data-sortable-held', '');
            this.escape = event => {
                if (event.key !== 'Escape') return;
                event.preventDefault();
                event.stopPropagation();
                this.endDrag(false);
            };
            document.addEventListener('keydown', this.escape, true);
        }

        follow() {
            const drag = this.drag;
            const listTop = this.list.getBoundingClientRect().top;
            const offset = (drag.clientY - listTop) - (drag.y - drag.listTop);
            const own = drag.rects[drag.from];
            const centre = own.top + own.height / 2 + offset;
            let to = drag.from;
            drag.rects.forEach((rect, index) => {
                const middle = rect.top + rect.height / 2;
                if (index > drag.from && centre > middle) to = index;
                if (index < drag.from && centre < middle && to >= drag.from) to = index;
            });
            drag.items.forEach((row, index) => {
                if (row === drag.item) return;
                const shift = index > drag.from && index <= to ? -drag.step : index < drag.from && index >= to ? drag.step : 0;
                row.style.translate = shift ? '0 ' + shift + 'px' : '';
            });
            drag.item.style.translate = '0 ' + offset + 'px';
            drag.to = to;
        }

        autoScroll() {
            cancelAnimationFrame(this.frame);
            let scroller = this.list.parentElement;
            while (scroller && !(scroller.scrollHeight > scroller.clientHeight
                && /(auto|scroll)/.test(getComputedStyle(scroller).overflowY))) {
                scroller = scroller.parentElement;
            }
            scroller ??= document.scrollingElement;
            const bounds = scroller === document.scrollingElement
                ? { top: 0, bottom: window.innerHeight } : scroller.getBoundingClientRect();
            const y = this.drag.clientY;
            const speed = y < bounds.top + 48 ? -Math.min(14, (bounds.top + 48 - y) / 3)
                : y > bounds.bottom - 48 ? Math.min(14, (y - bounds.bottom + 48) / 3) : 0;
            if (!speed) return;
            const before = scroller.scrollTop;
            scroller.scrollTop += speed;
            if (scroller.scrollTop !== before) {
                this.follow();
                this.frame = requestAnimationFrame(() => this.drag?.started && this.autoScroll());
            }
        }

        pointerup(event) {
            if (this.drag?.id !== event.pointerId) return;
            if (this.drag.started) this.endDrag(true);
            else this.drag = null;
        }

        endDrag(commit) {
            const drag = this.drag;
            this.drag = null;
            cancelAnimationFrame(this.frame);
            document.removeEventListener('keydown', this.escape, true);
            if (drag.handle.hasPointerCapture(drag.id)) drag.handle.releasePointerCapture(drag.id);
            const held = drag.item.getBoundingClientRect().top;
            for (const row of drag.items) {
                row.style.transition = 'none';
                row.style.translate = '';
            }
            const moved = commit && drag.to !== drag.from;
            if (moved) {
                this.moving = true;
                if (drag.to > drag.from) drag.items[drag.to].after(drag.item);
                else drag.items[drag.to].before(drag.item);
                drag.handle.focus({ preventScroll: true });
                this.moving = false;
            }
            const offset = held - drag.item.getBoundingClientRect().top;
            if (offset && !reduced()) {
                drag.item.animate([{ translate: '0 ' + offset + 'px' }, { translate: '0 0' }], { duration: 120, easing: 'ease-out' });
            }
            requestAnimationFrame(() => drag.items.forEach(row => { row.style.transition = ''; }));
            this.list.removeAttribute('data-sortable-dragging');
            drag.item.removeAttribute('data-sortable-held');
            if (moved) {
                this.changed(drag.item, drag.from);
                this.announce('moved', drag.item);
            }
        }
    }

    const sortable = list => {
        if (!lists.has(list)) lists.set(list, new SortableList(list));
        return lists.get(list);
    };
    const target = event => {
        const handle = event.target.closest?.(HANDLE);
        const list = handle?.closest(LIST);
        return list && handle.closest('[data-sortable-item]')?.parentElement === list ? [sortable(list), handle] : [];
    };

    document.addEventListener('keydown', event => {
        const [list, handle] = target(event);
        list?.keydown(event, handle);
    });
    document.addEventListener('pointerdown', event => {
        const [list, handle] = target(event);
        list?.pointerdown(event, handle);
    });
    document.addEventListener('pointermove', event => {
        const list = event.target.closest?.(LIST);
        if (list && lists.get(list)?.drag) lists.get(list).pointermove(event);
    });
    for (const type of ['pointerup', 'pointercancel']) {
        document.addEventListener(type, event => {
            const list = event.target.closest?.(LIST);
            const instance = list && lists.get(list);
            if (!instance?.drag) return;
            if (type === 'pointercancel' && instance.drag.started) instance.endDrag(false);
            else instance.pointerup(event);
        });
    }
    // A picked-up row is dropped where it is once focus really leaves its handle.
    document.addEventListener('focusout', event => {
        const [list, handle] = target(event);
        if (!list?.lifted || list.moving || list.lifted.item !== handle.closest('[data-sortable-item]')) return;
        setTimeout(() => {
            if (list.lifted && !list.moving && !list.lifted.item.contains(document.activeElement)) list.drop(false);
        });
    });
    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll(LIST).forEach(sortable));
    // A list added after load is numbered before its first use; a known list whose rows were added or removed again.
    document.addEventListener('hyva:admin-sortable:mount', event => event.target.querySelectorAll?.(LIST).forEach(list => {
        const known = lists.get(list);
        sortable(list);
        if (!known) return;
        if (known.lifted && !known.lifted.item.isConnected) known.lifted = null;
        known.renumber();
        known.syncDisabled();
    }));
})();
