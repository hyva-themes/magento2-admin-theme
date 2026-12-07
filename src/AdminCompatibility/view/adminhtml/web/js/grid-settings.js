/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    function refresh(grid, dialog, trigger, url, resetColumns = false) {
        dialog.close();
        trigger.focus({ preventScroll: true });
        if (resetColumns) grid.dispatchEvent(new CustomEvent('hyva:admin-grid:reset-columns', { bubbles: true }));
        grid.dispatchEvent(new CustomEvent('hyva:admin-grid:refresh', {
            bubbles: true,
            detail: { href: url.href },
        }));
    }

    function initColumns(grid, dialog, trigger) {
        const form = dialog.querySelector('[data-grid-columns-form]');
        const choices = [...dialog.querySelectorAll('[data-grid-column-choice]')];
        const options = new Map(choices.map(choice => [choice.querySelector('input').value, choice]));
        const search = dialog.querySelector('[data-grid-column-search]');
        const list = dialog.querySelector('[data-grid-column-order]');
        const template = dialog.querySelector('[data-grid-column-row-template]');
        const total = dialog.querySelector('[data-grid-column-total]');
        const count = dialog.querySelector('[data-grid-column-count]');
        const announce = dialog.querySelector('[data-grid-column-announce]');
        const label = key => options.get(key).querySelector('[data-grid-column-label]').textContent.trim();
        const say = (message, key, position) => {
            if (!announce) return;
            announce.textContent = message.replace('%1', label(key)).replace('%2', String(position))
                .replace('%3', String(order.length));
        };
        // The draft order of the table's columns; it only reaches the grid on Apply.
        let order = [];

        function render(focusKey = null) {
            const rows = new Map([...list.children].map(row => [row.dataset.key, row]));
            list.replaceChildren(...order.map(key => {
                let row = rows.get(key);
                if (!row) {
                    row = template.content.firstElementChild.cloneNode(true);
                    row.dataset.key = key;
                    row.querySelector('[data-grid-column-row-label]').textContent = label(key);
                    const remove = row.querySelector('[data-grid-column-remove]');
                    remove.setAttribute('aria-label', remove.dataset.label.replace('%1', label(key)));
                }
                return row;
            }));
            for (const [key, choice] of options) choice.querySelector('input').checked = order.includes(key);
            total.textContent = total.dataset.message.replace('%1', String(order.length)).replace('%2', String(options.size));
            count.textContent = String(order.length);
            if (focusKey) list.querySelector(`[data-key="${CSS.escape(focusKey)}"]`)?.focus();
        }

        function open() {
            const headers = [...grid.querySelectorAll('[data-grid-header]')].map(header => header.dataset.gridHeader);
            const rank = key => (headers.indexOf(key) + 1) || headers.length + 1;
            order = [...options.keys()].filter(key => options.get(key).querySelector('input').defaultChecked)
                .sort((a, b) => rank(a) - rank(b));
            list.replaceChildren();
            render();
        }

        function move(key, by) {
            const index = order.indexOf(key);
            const target = index + by;
            if (index < 0 || target < 0 || target >= order.length) return;
            order.splice(target, 0, ...order.splice(index, 1));
            render(key);
            say(announce.dataset.message, key, target + 1);
        }

        function remove(key) {
            const index = order.indexOf(key);
            if (index < 0) return;
            order.splice(index, 1);
            render(order[Math.min(index, order.length - 1)] ?? null);
            if (!order.length) search?.focus();
            say(announce.dataset.removed, key, index + 1);
        }

        trigger.addEventListener('click', open);
        search?.addEventListener('input', () => {
            const term = search.value.trim().toLocaleLowerCase();
            for (const choice of choices) {
                choice.hidden = !choice.textContent.trim().toLocaleLowerCase().includes(term);
            }
            const empty = dialog.querySelector('[data-grid-column-empty]');
            empty.hidden = choices.some(choice => !choice.hidden);
            empty.textContent = empty.hidden ? '' : empty.dataset.message.replace('%1', search.value.trim());
        });
        dialog.querySelector('[data-grid-column-list]').addEventListener('change', event => {
            const key = event.target.value;
            if (event.target.checked && !order.includes(key)) {
                order.push(key);
                render();
                say(announce.dataset.added, key, order.length);
            } else if (!event.target.checked) {
                remove(key);
                event.target.focus();
            }
        });
        list.addEventListener('click', event => {
            const button = event.target.closest('[data-grid-column-remove]');
            if (button) remove(button.closest('[data-grid-column-row]').dataset.key);
        });
        list.addEventListener('keydown', event => {
            const row = event.target.closest('[data-grid-column-row]');
            if (!row) return;
            const key = row.dataset.key;
            if (event.altKey && ['ArrowUp', 'ArrowDown'].includes(event.key)) {
                event.preventDefault();
                move(key, event.key === 'ArrowUp' ? -1 : 1);
            } else if (['ArrowUp', 'ArrowDown'].includes(event.key)) {
                event.preventDefault();
                (event.key === 'ArrowUp' ? row.previousElementSibling : row.nextElementSibling)?.focus();
            } else if (event.key === 'Delete' || event.key === 'Backspace') {
                event.preventDefault();
                remove(key);
            }
        });

        // Drag by the grip: the row follows the pointer and the others make room as it crosses their middles.
        list.addEventListener('pointerdown', event => {
            const grip = event.target.closest('[data-grid-column-grip]');
            if (!grip || event.button !== 0) return;
            const row = grip.closest('[data-grid-column-row]');
            event.preventDefault();
            grip.setPointerCapture(event.pointerId);
            row.focus({ preventScroll: true });
            row.toggleAttribute('data-dragging', true);
            const startY = event.clientY;
            const startTop = row.offsetTop;
            const drag = moveEvent => {
                const top = startTop + moveEvent.clientY - startY;
                const centre = top + row.offsetHeight / 2;
                const before = [...list.children].find(other => other !== row
                    && centre < other.offsetTop + other.offsetHeight / 2) ?? null;
                if (before !== row.nextElementSibling) list.insertBefore(row, before);
                row.style.translate = `0 ${top - row.offsetTop}px`;
            };
            const drop = () => {
                grip.removeEventListener('pointermove', drag);
                grip.removeEventListener('pointerup', drop);
                grip.removeEventListener('pointercancel', drop);
                row.removeAttribute('data-dragging');
                row.style.translate = '';
                order = [...list.children].map(child => child.dataset.key);
                say(announce.dataset.message, row.dataset.key, order.indexOf(row.dataset.key) + 1);
            };
            grip.addEventListener('pointermove', drag);
            grip.addEventListener('pointerup', drop);
            grip.addEventListener('pointercancel', drop);
        });

        dialog.addEventListener('close', () => {
            form.reset();
            search?.dispatchEvent(new Event('input'));
        });

        function apply(reset) {
            if (grid.getAttribute('aria-busy') === 'true') return;
            const url = new URL(grid.dataset.gridStateUrl);
            if (reset) {
                url.searchParams.delete(dialog.dataset.columnParam);
            } else {
                const visible = [dialog.querySelector('[data-grid-column-primary]').value, ...order];
                url.searchParams.set(dialog.dataset.columnParam, visible.join(',') || '-');
                grid.dispatchEvent(new CustomEvent('hyva:admin-grid:column-order', { bubbles: true, detail: { order: visible } }));
            }
            refresh(grid, dialog, trigger, url, reset);
        }

        dialog.querySelector('[data-grid-settings-cancel]')?.addEventListener('click', () => dialog.close());
        dialog.querySelector('[data-grid-reset-column-choice]').addEventListener('click', () => apply(true));
        dialog.addEventListener('submit', event => {
            event.preventDefault();
            apply(false);
        });
    }

    function init(grid) {
        for (const dialog of grid.querySelectorAll('[data-grid-settings]')) {
            const trigger = grid.querySelector('[data-grid-open-settings="' + dialog.dataset.gridSettings + '"]');
            if (!trigger) continue;
            trigger.hidden = false;
            trigger.addEventListener('click', () => {
                if (grid.getAttribute('aria-busy') !== 'true') dialog.showModal();
            });
            dialog.querySelector('[data-grid-settings-close]').addEventListener('click', () => dialog.close());
            // The opener sits in the settings menu, which has closed by now: return focus to the menu's button.
            // (Focus can linger in the dialog while it fades out.)
            dialog.addEventListener('close', () => {
                const focused = document.activeElement;
                if (trigger.checkVisibility() || (focused && focused !== document.body && !dialog.contains(focused)
                    && focused.checkVisibility())) return;
                (grid.isConnected ? grid : document).querySelector('[data-grid-actions-trigger]')?.focus({ preventScroll: true });
            });
            if (dialog.dataset.gridSettings === 'columns') initColumns(grid, dialog, trigger);
        }
    }

    document.querySelectorAll('[data-admin-grid]').forEach(init);
    document.addEventListener('hyva:admin-grid:updated', event => init(event.target));
})();
