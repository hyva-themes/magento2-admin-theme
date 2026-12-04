/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const header = 'X-Hyva-Admin-Bulk-Notifications';
    const panelSelector = '[data-bulk-notifications]';

    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-bulk-dismiss]')) return;
        const panel = form.closest(panelSelector);
        if (!panel) return;

        event.preventDefault();
        if (panel.getAttribute('aria-busy') === 'true') return;
        const status = panel.querySelector('[data-bulk-notification-status]');
        const buttons = [...panel.querySelectorAll('[data-bulk-dismiss] button')];
        const index = buttons.indexOf(event.submitter);
        status.textContent = '';
        panel.setAttribute('aria-busy', 'true');
        buttons.forEach(button => { button.disabled = true; });

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new URLSearchParams(new FormData(form)),
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                redirect: 'error',
            });
            if (!response.ok || (await response.json()).error !== 0) throw new Error('Dismiss failed');
        } catch {
            status.className = 'mb-3 text-sm text-danger';
            status.textContent = panel.dataset.error;
            panel.removeAttribute('aria-busy');
            buttons.forEach(button => { button.disabled = false; });
            event.submitter?.focus();
            return;
        }

        // The dismissed rows (or the whole card, when nothing is left) fade out and close up while the fresh list
        // loads, so the swap that follows changes nothing on screen.
        const rows = [...panel.querySelectorAll('li')];
        const own = form.closest('li');
        const dismissed = own ? [own] : rows.filter(row => row.querySelector('[data-bulk-dismiss]'));
        const leaving = dismissed.length === rows.length ? [panel.querySelector('section')] : dismissed;
        const motion = window.hyvaAdminMotion;
        const departures = Promise.all(leaving.filter(Boolean).map(element => motion?.leave(element)));

        try {
            const response = await fetch(location.href, { headers: { [header]: 'fragment' }, redirect: 'error' });
            if (!response.ok || response.headers.get(header) !== 'fragment') throw new Error('Refresh failed');
            const template = document.createElement('template');
            template.innerHTML = await response.text();
            const updated = template.content.querySelector(panelSelector);
            if (!updated) throw new Error('Missing tasks');
            await departures;
            panel.replaceWith(updated);
            const nextStatus = updated.querySelector('[data-bulk-notification-status]');
            nextStatus.textContent = panel.dataset.success;
            const remaining = updated.querySelectorAll('[data-bulk-dismiss] button');
            (remaining[Math.min(index, remaining.length - 1)] || updated.querySelector('a') || nextStatus).focus();
        } catch {
            location.reload();
        }
    });
})();
