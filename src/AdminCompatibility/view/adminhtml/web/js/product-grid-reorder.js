/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const animations = new WeakMap();

    function findTarget(grid, items, source, x, y) {
        const candidates = new Set(items);
        const cardAt = hit => {
            while (hit && hit.parentElement !== grid) hit = hit.parentElement;
            return hit !== source && candidates.has(hit) ? hit : null;
        };
        const hit = document.elementFromPoint(x, y);
        if (hit !== grid) return cardAt(hit);

        const { columnGap, rowGap, direction } = getComputedStyle(grid);
        const last = items.at(-1);
        if (last && last !== source) {
            const bounds = last.getBoundingClientRect();
            const pastLast = direction === 'rtl' ? x < bounds.left : x > bounds.right;
            if (pastLast && y >= bounds.top && y < bounds.bottom) return last;
        }

        const dx = (parseFloat(columnGap) || 0) / 2 + 1;
        const dy = (parseFloat(rowGap) || 0) / 2 + 1;
        const offsets = [
            [-dx, 0], [dx, 0], [0, -dy], [0, dy],
            [-dx, -dy], [dx, -dy], [-dx, dy], [dx, dy],
        ];
        for (const [offsetX, offsetY] of offsets) {
            const target = cardAt(document.elementFromPoint(x + offsetX, y + offsetY));
            if (target) return target;
        }
        return null;
    }

    function scroll(scroller, grid, toolbar, x, y) {
        const { left, right } = grid.getBoundingClientRect();
        const { top, bottom } = scroller.getBoundingClientRect();
        if (x < left || x > right || y < top || y > bottom) return false;

        const visibleTop = Math.max(top, toolbar?.getBoundingClientRect().bottom ?? top);
        const inset = Math.min(56, (bottom - visibleTop) / 2);
        if (inset <= 0) return false;

        const speed = y < visibleTop + inset ? Math.max(-14, (y - visibleTop - inset) / 4)
            : Math.min(14, Math.max(0, (y - bottom + inset) / 4));
        if (!speed) return false;

        const before = scroller.scrollTop;
        scroller.scrollTop += speed;
        return scroller.scrollTop !== before;
    }

    function animateMove(cards, move) {
        const before = matchMedia('(prefers-reduced-motion: reduce)').matches ? [] : cards
            .map(card => [card, card.getBoundingClientRect()]);
        move();

        for (const [card] of before) animations.get(card)?.cancel();
        for (const [card, previous] of before) {
            const current = card.getBoundingClientRect();
            const x = previous.x - current.x;
            const y = previous.y - current.y;
            if (x || y) animations.set(card, card.animate(
                [{ translate: x + 'px ' + y + 'px' }, { translate: '0 0' }],
                { duration: 140, easing: 'ease-out' }
            ));
        }
    }

    window.hyvaAdminProductGridReorder = { findTarget, scroll, animateMove };
})();
