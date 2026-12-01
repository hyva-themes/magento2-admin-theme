/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/* Toasts (Hum Backstage): an outcome rises at the bottom of the window as a light toast with a tinted tile and
   leaves on its own after 5 seconds, shown as a countdown ring around the close button. Hover, focus or leaving
   the window pauses it. Errors and warnings stay on the page as Alerts until the problem is fixed, so only
   success messages become toasts. Up to three stack, newest in front with the others tucked behind (10px up and
   5% smaller each); hovering or focusing the stack fans it out and pauses every countdown, and Clear all appears.
   Drag a toast sideways past 80px, or flick it, to dismiss it. */
(() => {
    'use strict';

    const pageMessages = document.querySelector('.ha-page-messages');
    const labels = document.getElementById('hyva-admin-toast-labels')?.dataset;
    if (!labels) return;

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
    let expanded = false;
    const timers = new Map();
    const gap = 8;

    // Toasts sit absolutely at the bottom of the list; their offsets come from here, so the stack can fan out
    // and tuck back with a transform instead of jumping between layouts.
    // Rise 12px above the composer (or its pill) and line up with it, wherever the shell puts it;
    // without a composer, 16px from the bottom of the window.
    function place() {
        const composer = document.querySelector('[data-admin-composer]:not([hidden])');
        const anchor = composer && [...composer.children].find(child => !child.hidden);
        if (!anchor) {
            ['left', 'width', 'padding-bottom'].forEach(name => region.style.removeProperty(name));
            return;
        }
        const area = composer.getBoundingClientRect();
        const top = anchor.getBoundingClientRect().top;
        region.style.setProperty('left', area.left + 'px');
        region.style.setProperty('width', area.width + 'px');
        region.style.setProperty('padding-bottom', Math.max(16, window.innerHeight - top + 12) + 'px');
    }

    function layout() {
        place();
        const toasts = [...list.children].filter(toast => toast.dataset.leaving === undefined);
        let offset = 0;
        toasts.forEach((toast, index) => {
            const y = expanded ? -offset : -10 * index;
            const scale = expanded ? 1 : 1 - 0.05 * index;
            toast.style.setProperty('--ha-toast-y', y + 'px');
            toast.style.setProperty('--ha-toast-scale', String(scale));
            toast.style.setProperty('z-index', String(limit + 1 - index));
            toast.toggleAttribute('data-tucked', !expanded && index > 0);
            offset += toast.offsetHeight + gap;
        });
        const front = toasts[0]?.offsetHeight ?? 0;
        list.style.setProperty('height', (expanded ? Math.max(0, offset - gap) : front + 10 * Math.max(0, toasts.length - 1)) + 'px');
        clear.hidden = !expanded || toasts.length < 2;
    }

    function setExpanded(value) {
        if (expanded === value) return;
        expanded = value;
        region.toggleAttribute('data-expanded', value);
        layout();
        for (const toast of timers.keys()) value ? hold(toast) : tick(toast);
    }

    list.addEventListener('pointerenter', () => setExpanded(true));
    region.addEventListener('pointerleave', event => {
        if (!region.contains(document.activeElement) && !swiping) setExpanded(false);
    });
    region.addEventListener('focusin', () => setExpanded(true));
    region.addEventListener('focusout', event => {
        if (!region.contains(event.relatedTarget) && !region.matches(':hover')) setExpanded(false);
    });

    function tick(toast) {
        const timer = timers.get(toast);
        if (!timer) return;
        clearTimeout(timer.handle);
        if (paused || expanded) {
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
        toast.onLeave?.();
        const hadFocus = toast.contains(document.activeElement);
        toast.dataset.leaving = '';
        const remove = () => {
            toast.remove();
            if (!list.children.length) setExpanded(false);
            layout();
            if (hadFocus && !automatic) (list.firstElementChild?.querySelector('button') ?? document.body).focus?.();
        };
        const motion = !matchMedia('(prefers-reduced-motion: reduce)').matches
            && document.documentElement.dataset.motion !== 'reduced';
        const swipe = Number(toast.dataset.swipe || 0);
        if (swipe) toast.style.setProperty('--ha-toast-x', '0px');
        if (motion && toast.animate && swipe) {
            toast.animate([{ translate: swipe + 'px 0', opacity: 1 }, { translate: Math.sign(swipe) * 420 + 'px 0', opacity: 0 }],
                { duration: 180, easing: 'cubic-bezier(0.4, 0, 1, 1)', fill: 'forwards' }).onfinish = remove;
        } else if (motion && toast.animate) {
            toast.animate([{ opacity: 1 }, { opacity: 0, translate: '0 8px', scale: '0.95' }],
                { duration: 180, easing: 'cubic-bezier(0.4, 0, 1, 1)', fill: 'forwards' }).onfinish = remove;
        } else {
            remove();
        }
    }

    function add(toast, time) {
        toast.style.setProperty('--ha-toast-duration', time + 'ms');
        list.prepend(toast);
        const live = () => [...list.children].filter(item => item.dataset.leaving === undefined);
        while (live().length > limit) dismiss(live().at(-1), true);
        layout();
        timers.set(toast, { remaining: time, started: Date.now(), handle: null });
        tick(toast);
        return toast;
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
        return add(toast, duration);
    }

    /* Change toast: for a change that can be reversed. A heading (the tile, the field as eyebrow, the outcome as
       title), Before and Now on the scope line, and a footer like a Dialog's: Undo on the left, Keep change on the
       right as a countdown button that fills over 8 seconds and then keeps the change. No close button. */
    const changeDuration = 8000;
    function change(options) {
        const toast = document.createElement('li');
        toast.className = 'ha-toast is-change';
        toast.setAttribute('role', 'status');
        const head = document.createElement('div');
        head.className = 'ha-toast-head';
        const tile = document.createElement('span');
        tile.className = 'ha-toast-tile hm-appear';
        if (options.icon instanceof Node) tile.append(options.icon);
        const heading = document.createElement('div');
        heading.className = 'ha-toast-heading';
        if (options.eyebrow) {
            const eyebrow = document.createElement('span');
            eyebrow.className = 'ha-toast-eyebrow';
            eyebrow.textContent = options.eyebrow;
            heading.append(eyebrow);
        }
        const title = document.createElement('p');
        title.className = 'ha-toast-title';
        title.textContent = options.title ?? '';
        heading.append(title);
        head.append(tile, heading);

        const details = document.createElement('dl');
        details.className = 'ha-toast-details';
        for (const stop of [options.before, options.now].filter(Boolean)) {
            const term = document.createElement('dt');
            term.textContent = stop.label;
            const value = document.createElement('dd');
            const scope = document.createElement('span');
            scope.className = 'ha-toast-scope' + (stop === options.before ? '' : ' is-now');
            if (stop.icon instanceof Node) scope.append(stop.icon);
            const text = document.createElement('span');
            text.className = 'ha-toast-stop-text';
            const main = document.createElement(stop === options.before ? 's' : 'span');
            main.textContent = stop.value ?? '';
            const from = document.createElement('small');
            from.textContent = stop.scope ?? '';
            text.append(main, from);
            value.append(scope, text);
            details.append(term, value);
        }

        const foot = document.createElement('div');
        foot.className = 'ha-toast-foot';
        const undo = document.createElement('button');
        undo.type = 'button';
        undo.className = 'ha-toast-undo';
        undo.textContent = options.undoLabel ?? '';
        const keep = document.createElement('button');
        keep.type = 'button';
        keep.className = 'ha-countdown';
        // The label is drawn twice, brand on the tint and white on the fill, clipped together as the fill grows.
        const label = options.keepLabel ?? '';
        keep.innerHTML = '<span class="ha-countdown-label"></span><span class="ha-countdown-fill" aria-hidden="true">'
            + '<span class="ha-countdown-label"></span></span>';
        keep.querySelectorAll('.ha-countdown-label').forEach(span => { span.textContent = label; });
        foot.append(undo, keep);
        toast.append(head, details, foot);

        let settled = false;
        const settle = kept => {
            if (settled) return;
            settled = true;
            if (kept) options.keep?.();
            else options.undo?.();
        };
        undo.addEventListener('click', () => {
            settle(false);
            dismiss(toast, false);
        });
        keep.addEventListener('click', () => {
            settle(true);
            dismiss(toast, false);
        });
        toast.onLeave = () => settle(true);
        return add(toast, changeDuration);
    }

    window.hyvaAdminToasts = { show, change };

    // Swipe to dismiss: the toast follows the pointer sideways and lifts while held; past 80px or a flick it
    // slides off, anything less springs back. A drag never counts as a click on its buttons.
    let swiping = null;
    list.addEventListener('pointerdown', event => {
        const toast = event.target.closest('.ha-toast');
        if (!toast || event.button !== 0 || event.target.closest('button')) return;
        swiping = { toast, x: event.clientX, time: event.timeStamp, dx: 0, velocity: 0 };
        toast.setPointerCapture(event.pointerId);
        toast.dataset.held = '';
    });
    list.addEventListener('pointermove', event => {
        if (!swiping) return;
        const dx = event.clientX - swiping.x;
        const elapsed = Math.max(1, event.timeStamp - swiping.time);
        swiping.velocity = (dx - swiping.dx) / elapsed;
        swiping.dx = dx;
        swiping.time = event.timeStamp;
        swiping.toast.style.setProperty('--ha-toast-x', dx + 'px');
    });
    const endSwipe = () => {
        if (!swiping) return;
        const { toast, dx, velocity } = swiping;
        swiping = null;
        delete toast.dataset.held;
        if (Math.abs(dx) > 80 || Math.abs(velocity) > 0.6) {
            toast.dataset.swipe = String(dx);
            dismiss(toast, false);
        } else {
            toast.style.setProperty('--ha-toast-x', '0px');
        }
    };
    list.addEventListener('pointerup', endSwipe);
    list.addEventListener('pointercancel', endSwipe);

    function collect() {
        for (const message of pageMessages.querySelectorAll('.message-success')) {
            const text = message.textContent.replace(/\s+/g, ' ').trim();
            const wrapper = message.parentElement?.classList.contains('messages') ? message.parentElement : null;
            message.remove();
            if (wrapper && !wrapper.querySelector('.message')) wrapper.remove();
            if (text) show(text);
        }
    }

    if (pageMessages) {
        collect();
        new MutationObserver(collect).observe(pageMessages, { childList: true, subtree: true });
    }

    function setPaused(value) {
        paused = value;
        for (const toast of timers.keys()) value ? hold(toast) : tick(toast);
    }
    window.addEventListener('resize', place);
    window.addEventListener('hyva-admin-appearance-change', () => requestAnimationFrame(place));
    document.addEventListener('click', event => {
        if (event.target.closest?.('[data-admin-composer]')) requestAnimationFrame(place);
    });
    document.addEventListener('keydown', event => {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'j') requestAnimationFrame(place);
    });
    document.addEventListener('visibilitychange', () => setPaused(document.hidden));
    window.addEventListener('blur', () => setPaused(true));
    window.addEventListener('focus', () => setPaused(false));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && region.contains(document.activeElement)) {
            dismiss(document.activeElement.closest('.ha-toast'), false);
        }
    });
})();
