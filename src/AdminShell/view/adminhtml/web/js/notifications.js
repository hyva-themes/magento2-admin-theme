/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const panel = document.querySelector('[data-admin-notifications]');
    const critical = document.querySelector('[data-admin-critical-notification]');
    if (critical && typeof critical.showModal === 'function') {
        let previousFocus;
        function showCritical() {
            const open = document.querySelector('dialog[open]');
            if (open) {
                open.addEventListener('close', () => queueMicrotask(showCritical), { once: true });
                return;
            }
            previousFocus = document.activeElement;
            critical.showModal();
        }
        critical.addEventListener('close', () => {
            const target = previousFocus !== document.body && previousFocus?.isConnected
                ? previousFocus : panel?.querySelector('summary');
            target?.focus({ preventScroll: true });
        });
        if (document.readyState === 'complete') showCritical();
        else document.addEventListener('DOMContentLoaded', showCritical, { once: true });
    }
    if (!panel) return;

    const button = panel.querySelector('summary');
    const status = panel.querySelector('[data-notification-status]');
    const inbox = panel.querySelector('[data-notification-inbox]');
    const markButtons = () => [...panel.querySelectorAll('[data-notification-mark] button')];

    document.addEventListener('click', event => {
        if (panel.open && !panel.contains(event.target)) panel.open = false;
    });

    panel.addEventListener('keydown', event => {
        if (event.key === 'Escape' && panel.open) {
            event.stopPropagation();
            panel.open = false;
            button.focus();
        }
    });

    panel.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches('[data-notification-mark]')) return;
        event.preventDefault();
        if (panel.getAttribute('aria-busy') === 'true') return;

        const buttons = markButtons();
        const previous = form.querySelector('button');
        const index = buttons.indexOf(previous);
        status.textContent = '';
        status.className = 'sr-only';
        buttons.forEach(mark => { mark.disabled = true; });
        panel.setAttribute('aria-busy', 'true');

        let next = previous;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams(new FormData(form)),
                redirect: 'error',
            });
            if (!response.ok || (await response.json()).success !== true) throw new Error('Mark as read failed');

            const row = form.closest('[data-notification-row]');
            if (window.hyvaAdminMotion) await window.hyvaAdminMotion.leave(row);
            else row.remove();
            updateCount();
            const remaining = markButtons();
            next = remaining[Math.min(index, remaining.length - 1)] || inbox;
            status.textContent = panel.dataset.success;
        } catch {
            status.className = 'border-t border-line px-4 py-3 text-sm text-danger';
            status.textContent = panel.dataset.error;
        } finally {
            panel.removeAttribute('aria-busy');
            markButtons().forEach(mark => { mark.disabled = false; });
            if (panel.open && (document.activeElement === document.body || panel.contains(document.activeElement))) {
                next.focus();
            }
        }
    });

    function updateCount() {
        const count = Math.max(0, Number(panel.dataset.unread) - 1);
        const max = Number(panel.dataset.countMax);
        panel.dataset.unread = count;
        const badge = panel.querySelector('[data-notification-badge]');
        badge.textContent = count > max ? max + '+' : count;
        badge.hidden = count === 0;
        button.setAttribute('aria-label', count ? panel.dataset.unreadLabel.replace('%count%', count) : panel.dataset.label);
        panel.querySelector('[data-notification-count]').textContent = panel.dataset.countLabel.replace('%count%', count);

        const empty = panel.querySelector('[data-notification-empty]');
        empty.hidden = !!panel.querySelector('[data-notification-row]');
        if (!empty.hidden && count) empty.textContent = empty.dataset.remaining;
    }
})();
