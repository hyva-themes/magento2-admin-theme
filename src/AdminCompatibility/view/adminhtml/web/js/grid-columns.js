/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const layouts = new Map();
    const observers = new WeakMap();
    const desktop = window.matchMedia('(min-width: 64rem)');
    const gridSelector = '[data-admin-grid]';

    function applyStockLevels(root, thresholds = {}) {
        const { stockLow, stockHigh } = document.documentElement.dataset;
        const low = Number(thresholds.low ?? stockLow ?? 5);
        const high = Number(thresholds.high ?? stockHigh ?? 100);
        if (!Number.isFinite(low) || !Number.isFinite(high) || low > high) return;

        // Low is at or below the low level; Plenty is at or above the high level (Appearance → Stock levels).
        root.querySelectorAll('[data-grid-stock-qty]').forEach(pill => {
            const quantity = Number(pill.dataset.gridStockQty);
            pill.dataset.gridStockLevel = quantity <= low ? 'low' : quantity >= high ? 'high' : 'between';
        });
    }

    function applyOrder(parent, order, attribute) {
        const items = Array.from(parent.querySelectorAll(':scope > [' + attribute + ']'));
        if (!items.length || order.every((key, index) => items[index]?.getAttribute(attribute) === key)) return;

        const byKey = new Map(items.map(item => [item.getAttribute(attribute), item]));
        const ordered = order.map(key => byKey.get(key)).filter(Boolean);
        parent.append(...ordered);
    }

    function init(grid) {
        applyStockLevels(grid);
        const table = grid.querySelector('[data-grid-table]');
        const head = table?.tHead?.rows[0];
        const columns = table?.querySelector('colgroup');
        const viewport = grid.querySelector('[data-grid-viewport]');
        if (!head || !columns || !viewport || observers.has(table)) return;

        const headers = Array.from(head.querySelectorAll('[data-grid-header]'));
        const byKey = new Map(headers.map(header => [header.dataset.gridHeader, header]));
        const tracks = new Map(Array.from(columns.children, column => [column.dataset.gridCol, column]));
        const first = headers.filter(header => header.dataset.gridPin === 'start').map(header => header.dataset.gridHeader);
        const last = headers.filter(header => header.dataset.gridPin === 'end').map(header => header.dataset.gridHeader);
        const movable = new Set(headers.filter(header => !header.dataset.gridPin).map(header => header.dataset.gridHeader));
        const id = grid.dataset.gridId || table.id;
        const view = grid.dataset.gridViewIndex;
        const previousLayout = layouts.get(id);
        const layout = previousLayout && previousLayout.view === view
            ? previousLayout
            : { view, order: [], widths: new Map(), moved: false };
        layouts.set(id, layout);
        layout.order = layout.moved ? [...new Set([...layout.order, ...movable])] : [...movable];
        let dragging;
        let dropTarget;
        let resize;

        function visibleOrder() {
            return layout.order.filter(key => movable.has(key));
        }

        function renderOrder() {
            const order = [...first, ...visibleOrder(), ...last];
            applyOrder(columns, order, 'data-grid-col');
            applyOrder(head, order, 'data-grid-header');
            for (const row of table.tBodies[0]?.rows ?? []) applyOrder(row, order, 'data-grid-cell');
        }

        function maxWidth(header) {
            return header.dataset.gridPin ? Math.max(112, Math.min(560, viewport.clientWidth - 300)) : 560;
        }

        function minWidth(header) {
            return tracks.get(header.dataset.gridHeader).dataset.gridSize === 'identifier' ? 80 : 112;
        }

        function applyWidth(header, width) {
            const track = tracks.get(header.dataset.gridHeader);
            const value = Math.min(maxWidth(header), width) + 'px';
            if (track.style.getPropertyValue('--ha-grid-column-width') !== value) {
                track.style.setProperty('--ha-grid-column-width', value);
            }
        }

        function resizeColumn(header, width) {
            const bounded = Math.round(Math.max(minWidth(header), Math.min(maxWidth(header), width)));
            layout.widths.set(header.dataset.gridHeader, bounded);
            applyWidth(header, bounded);
        }

        // Which edges have columns scrolled out of view, so the pinned columns can show that content runs under them.
        function edges() {
            const hidden = viewport.scrollWidth - viewport.clientWidth;
            const scrolled = Math.abs(viewport.scrollLeft);
            const value = [scrolled > 1 ? 'start' : '', scrolled < hidden - 1 ? 'end' : ''].join(' ').trim();
            if (viewport.dataset.gridOverflow !== value) viewport.dataset.gridOverflow = value;
        }

        function measure() {
            edges();
            if (!desktop.matches) return;

            for (const [key, width] of layout.widths) {
                if (byKey.has(key)) applyWidth(byKey.get(key), width);
            }
            for (const header of headers) {
                const handle = header.querySelector('[data-grid-column-resize]');
                handle?.setAttribute('aria-valuenow', String(Math.round(header.getBoundingClientRect().width)));
                handle?.setAttribute('aria-valuemin', String(minWidth(header)));
                handle?.setAttribute('aria-valuemax', String(maxWidth(header)));
            }
            let offset = 0;
            for (const key of last.slice().reverse()) {
                const header = byKey.get(key);
                if (last.length > 1) {
                    const inset = offset + 'px';
                    header.style.setProperty('--ha-grid-sticky-end', inset);
                    table.querySelectorAll('[data-grid-cell="' + CSS.escape(key) + '"]').forEach(cell => {
                        cell.style.setProperty('--ha-grid-sticky-end', inset);
                    });
                }
                offset += header.getBoundingClientRect().width;
            }
        }

        function moveColumn(from, target) {
            const position = layout.order.indexOf(from);
            const to = layout.order.indexOf(target);
            if (position < 0 || to < 0 || position === to) return;

            layout.moved = true;
            layout.order.splice(position, 1);
            layout.order.splice(to, 0, from);
            renderOrder();
            byKey.get(from).querySelector('[data-grid-column-move]').focus({ preventScroll: true });
        }

        function direction() {
            return getComputedStyle(table).direction === 'rtl' ? -1 : 1;
        }

        function resizeDirection(header) {
            return header.dataset.gridPin === 'end' ? -1 : 1;
        }

        function markDrop(header) {
            dropTarget?.removeAttribute('data-grid-column-drop');
            dropTarget = header;
            dropTarget?.setAttribute('data-grid-column-drop', '');
        }

        head.addEventListener('keydown', event => {
            if (!['ArrowRight', 'ArrowLeft'].includes(event.key)) return;
            const header = event.target.closest('[data-grid-header]');
            if (!header) return;
            const step = (event.key === 'ArrowRight' ? 1 : -1) * direction();

            if (event.target.matches('[data-grid-column-resize]')) {
                event.preventDefault();
                resizeColumn(header, header.getBoundingClientRect().width + step * resizeDirection(header) * (event.shiftKey ? 48 : 16));
            } else if (event.target.matches('[data-grid-column-move]')) {
                event.preventDefault();
                const key = header.dataset.gridHeader;
                const order = visibleOrder();
                moveColumn(key, order[order.indexOf(key) + step]);
            }
        });

        head.addEventListener('pointerdown', event => {
            const handle = event.target.closest('[data-grid-column-resize]');
            if (!handle || !event.isPrimary || event.button !== 0) return;

            const header = handle.closest('[data-grid-header]');
            event.preventDefault();
            handle.focus({ preventScroll: true });
            handle.setPointerCapture(event.pointerId);
            resize = {
                header,
                x: event.clientX,
                width: header.getBoundingClientRect().width,
                sign: direction() * resizeDirection(header),
            };
        });

        head.addEventListener('pointermove', event => {
            if (resize && event.isPrimary) {
                resizeColumn(resize.header, resize.width + (event.clientX - resize.x) * resize.sign);
            }
        });
        head.addEventListener('lostpointercapture', () => { resize = null; });

        head.addEventListener('dragstart', event => {
            const handle = event.target.closest('[data-grid-column-move]');
            if (!handle) return;
            dragging = handle.closest('[data-grid-header]').dataset.gridHeader;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', dragging);
        });
        head.addEventListener('dragover', event => {
            if (!dragging) return;
            const header = event.target.closest('[data-grid-header]');
            const valid = header && !header.hasAttribute('data-grid-pin') && header.dataset.gridHeader !== dragging;
            markDrop(valid ? header : null);
            if (valid) {
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
            }
        });
        head.addEventListener('drop', event => {
            if (!dragging || !dropTarget) return;
            event.preventDefault();
            moveColumn(dragging, dropTarget.dataset.gridHeader);
            markDrop(null);
        });
        head.addEventListener('dragend', () => {
            dragging = null;
            markDrop(null);
        });

        renderOrder();
        table.dataset.gridColumnsReady = '';
        viewport.addEventListener('scroll', edges, { passive: true });
        const observer = new ResizeObserver(measure);
        observer.observe(viewport);
        headers.forEach(header => observer.observe(header));
        observers.set(table, observer);
        measure();
    }

    document.querySelectorAll(gridSelector).forEach(init);
    document.addEventListener('hyva:admin-grid:updated', event => {
        const previous = event.detail?.previous?.querySelector('[data-grid-table]');
        observers.get(previous)?.disconnect();
        if (event.target.matches(gridSelector)) init(event.target);
    });
    document.addEventListener('hyva:admin-grid:reset-columns', event => layouts.delete(event.target.dataset.gridId));
    // The Columns dialog's order, kept for the refreshed grid like a drag would be.
    document.addEventListener('hyva:admin-grid:column-order', event => {
        const grid = event.target;
        const id = grid.dataset.gridId || grid.querySelector('[data-grid-table]')?.id;
        if (!id || !Array.isArray(event.detail?.order)) return;
        const layout = layouts.get(id) ?? { view: grid.dataset.gridViewIndex, order: [], widths: new Map(), moved: false };
        layout.order = [...new Set([...event.detail.order, ...layout.order])];
        layout.moved = true;
        layouts.set(id, layout);
    });
    document.addEventListener('hyva:stock-thresholds', event => applyStockLevels(document, event.detail));
})();
