/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/* Toasts (Hum Backstage): an outcome rises at the bottom of the window as a light toast with a tinted tile and
   leaves on its own after 5 seconds, shown as a countdown ring around the close button. Hover, focus or leaving
   the window pauses it. Errors and warnings stay on the page as Alerts until the problem is fixed, so only
   success messages become toasts. Up to three stack, newest in front; Clear all appears with two or more. */
(() => {
    'use strict';

    const pageMessages = document.querySelector('.ha-page-messages');
    const labels = document.getElementById('hyva-admin-toast-labels')?.dataset;
    if (!pageMessages || !labels) return;

    const duration = 5000;
    const limit = 3;
    const svg = (paths, className) => `<svg class="${className}" viewBox="0 0 24 24" fill="none" stroke="currentColor"`
        + ` stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
    const icons = {
        success: svg('<path d="M20 6 9 17l-5-5"/>', 'ha-toast-icon hm-bounce'),
        close: svg('<path d="M18 6 6 18M6 6l12 12"/>', 'ha-toast-x'),
    };

    const region = document.createElement('section');
    region.className = 'ha-toasts';
    region.setAttribute('aria-label', labels.region);
    const list = document.createElement('ol');
    list.className = 'ha-toast-list';
    const clear = document.createElement('button');
    clear.type = 'button';
    clear.className = 'ha-toast-clear';
    clear.textContent = labels.clear;
    clear.hidden = true;
    clear.addEventListener('click', () => [...list.children].forEach(toast => dismiss(toast, false)));
    region.append(clear, list);
    document.body.append(region);

    let paused = document.hidden;
    const timers = new Map();

    function tick(toast) {
        const timer = timers.get(toast);
        if (!timer) return;
        clearTimeout(timer.handle);
        if (paused || toast.matches(':hover, :focus-within')) {
            toast.dataset.paused = '';
            return;
        }
        delete toast.dataset.paused;
        timer.started = Date.now();
        timer.handle = setTimeout(() => dismiss(toast, true), timer.remaining);
    }

    function hold(toast) {
        const timer = timers.get(toast);
        if (!timer || toast.hasAttribute('data-paused')) return;
        clearTimeout(timer.handle);
        timer.remaining = Math.max(0, timer.remaining - (Date.now() - timer.started));
        toast.dataset.paused = '';
    }

    function dismiss(toast, automatic) {
        if (!toast.isConnected || toast.dataset.leaving !== undefined) return;
        clearTimeout(timers.get(toast)?.handle);
        timers.delete(toast);
        const hadFocus = toast.contains(document.activeElement);
        toast.dataset.leaving = '';
        const remove = () => {
            toast.remove();
            clear.hidden = list.children.length < 2;
            if (hadFocus && !automatic) (list.firstElementChild?.querySelector('button') ?? document.body).focus?.();
        };
        const motion = !matchMedia('(prefers-reduced-motion: reduce)').matches
            && document.documentElement.dataset.motion !== 'reduced';
        if (motion && toast.animate) {
            toast.animate([{ opacity: 1 }, { opacity: 0, transform: 'translateY(8px) scale(0.98)' }],
                { duration: 160, easing: 'cubic-bezier(0.4, 0, 1, 1)' }).onfinish = remove;
        } else {
            remove();
        }
    }

    function show(text) {
        const toast = document.createElement('li');
        toast.className = 'ha-toast';
        toast.setAttribute('role', 'status');
        toast.innerHTML = `<span class="ha-toast-tile is-success hm-appear">${icons.success}</span>`
            + '<p class="ha-toast-text"></p>'
            + '<button type="button" class="ha-toast-close">'
            + '<svg class="ha-toast-ring" viewBox="0 0 36 36" aria-hidden="true"><circle cx="18" cy="18" r="16"/></svg>'
            + `${icons.close}</button>`;
        toast.querySelector('p').textContent = text;
        const close = toast.querySelector('button');
        close.setAttribute('aria-label', labels.dismiss);
        close.addEventListener('click', () => dismiss(toast, false));
        toast.style.setProperty('--ha-toast-duration', duration + 'ms');
        toast.addEventListener('pointerenter', () => hold(toast));
        toast.addEventListener('pointerleave', () => tick(toast));
        toast.addEventListener('focusin', () => hold(toast));
        toast.addEventListener('focusout', () => setTimeout(() => tick(toast)));
        list.prepend(toast);
        while (list.children.length > limit) dismiss(list.lastElementChild, true);
        clear.hidden = list.children.length < 2;
        timers.set(toast, { remaining: duration, started: Date.now(), handle: null });
        tick(toast);
    }

    function collect() {
        for (const message of pageMessages.querySelectorAll('.message-success')) {
            const text = message.textContent.replace(/\s+/g, ' ').trim();
            const wrapper = message.parentElement?.classList.contains('messages') ? message.parentElement : null;
            message.remove();
            if (wrapper && !wrapper.querySelector('.message')) wrapper.remove();
            if (text) show(text);
        }
    }

    collect();
    new MutationObserver(collect).observe(pageMessages, { childList: true, subtree: true });

    function setPaused(value) {
        paused = value;
        for (const toast of timers.keys()) value ? hold(toast) : tick(toast);
    }
    document.addEventListener('visibilitychange', () => setPaused(document.hidden));
    window.addEventListener('blur', () => setPaused(true));
    window.addEventListener('focus', () => setPaused(false));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && region.contains(document.activeElement)) {
            dismiss(document.activeElement.closest('.ha-toast'), false);
        }
    });
})();
