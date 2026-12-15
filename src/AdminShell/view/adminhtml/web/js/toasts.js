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
        success: svg('<path d="M20 6 9 17l-5-5"/>', 'size-4.5 hm-bounce'),
        close: svg('<path d="M18 6 6 18M6 6l12 12"/>', 'size-3.5'),
    };
    // ha-toast stays as the hook for closest() and for the stack rules in feedback.css.
    const toastClass = 'ha-toast absolute inset-x-0 bottom-0 flex min-h-14 touch-pan-y rounded-panel bg-surface text-body'
        + ' text-ink select-none shadow-(--shadow-float) data-held:shadow-(--shadow-lifted)';
    const tileClass = 'grid size-9 flex-none place-items-center rounded-tile';
    const scopeClass = 'grid size-6 flex-none place-items-center rounded-full';

    const region = document.createElement('section');
    region.className = 'pointer-events-none fixed inset-x-0 bottom-0 z-(--z-toast) grid justify-items-center gap-2 px-4'
        + ' pb-[max(1rem,env(safe-area-inset-bottom))] in-data-[composer=corner]:justify-items-end';
    region.setAttribute('aria-label', labels.region);
    const list = document.createElement('ol');
    // The list's height follows the stack, so whatever sits above it (Clear all) moves with the toasts.
    list.className = 'pointer-events-auto relative m-0 w-[min(26rem,100%)] list-none p-0'
        + ' motion-safe:transition-[height] motion-safe:duration-(--duration-slow) motion-safe:ease-(--ease-spring-soft)';
    const clear = document.createElement('button');
    clear.type = 'button';
    clear.className = 'pointer-events-auto order-first cursor-pointer rounded-pill bg-surface px-3 py-1 text-caption'
        + ' font-medium text-secondary shadow-(--shadow-float) hover:text-ink';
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
        const composer = document.querySelector('[data-admin-composer]');
        const anchor = composer?.checkVisibility() && [...composer.children].find(child => !child.hidden);
        if (!anchor) {
            ['left', 'width', 'padding-bottom'].forEach(name => region.style.removeProperty(name));
            return;
        }
        const area = composer.getBoundingClientRect();
        // The bar or pill ends at the bottom of its zero-height anchor. Its own box would be read mid rise-in
        // (translated and scaled), and the region would then move again once the animation ends.
        const top = area.bottom - anchor.offsetHeight;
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
        toast.inert = true;
        // The others close up while this one goes; it is placed absolutely, so it leaves nothing to collapse.
        layout();
        let removed = false;
        const remove = () => {
            if (removed) return;
            removed = true;
            toast.remove();
            if (!list.children.length) setExpanded(false);
            layout();
            if (hadFocus && !automatic) (list.firstElementChild?.querySelector('button') ?? document.body).focus?.();
        };
        const motion = !window.hyvaAdminUtils.reducedMotion();
        const swipe = Number(toast.dataset.swipe || 0);
        if (swipe) toast.style.setProperty('--ha-toast-x', '0px');
        if (!motion || typeof toast.animate !== 'function') {
            remove();
            return;
        }
        const animation = swipe
            ? toast.animate([{ translate: swipe + 'px 0', opacity: 1 }, { translate: Math.sign(swipe) * 420 + 'px 0', opacity: 0 }],
                { duration: 180, easing: 'cubic-bezier(0.4, 0, 1, 1)', fill: 'forwards' })
            : toast.animate([{ opacity: 1 }, { opacity: 0, translate: '0 8px', scale: '0.95' }],
                { duration: 180, easing: 'cubic-bezier(0.4, 0, 1, 1)', fill: 'forwards' });
        // A cancelled animation or a background tab must not leave the toast behind.
        animation.finished.then(remove, remove);
        setTimeout(remove, 400);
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

    /* A success toast: show('Saved'), or show({ title, text, action: { label, run } }) for a title with a second line
       and one action (Undo), which runs and dismisses the toast. */
    function show(message) {
        const options = message !== null && typeof message === 'object' ? message : { title: message };
        const toast = document.createElement('li');
        toast.className = `${toastClass} items-center gap-3 py-2.5 ps-2.5 pe-2`;
        toast.setAttribute('role', 'status');
        toast.innerHTML = `<span class="${tileClass} bg-success-subtle text-success hm-appear">${icons.success}</span>`
            + '<div class="grid min-w-0 grow justify-items-start gap-0.5"><p class="m-0 max-w-full wrap-anywhere"></p></div>'
            + '<button type="button" class="relative grid size-9 flex-none cursor-pointer place-items-center rounded-full'
            + ' text-muted hover:bg-control-hover hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-1'
            + ' focus-visible:outline-focus">'
            + '<svg class="ha-toast-ring absolute inset-0 size-full -rotate-90" viewBox="0 0 36 36" aria-hidden="true">'
            + '<circle cx="18" cy="18" r="16"/></svg>'
            + `${icons.close}</button>`;
        const body = toast.querySelector('div');
        const title = body.querySelector('p');
        title.textContent = String(options.title ?? options.message ?? '');
        if (options.text) {
            title.classList.add('font-medium');
            const text = document.createElement('p');
            text.className = 'm-0 max-w-full text-small text-secondary wrap-anywhere';
            text.textContent = options.text;
            body.append(text);
        }
        if (options.action?.label) {
            const action = document.createElement('button');
            action.type = 'button';
            action.className = 'mt-1 -ms-2 min-h-(--size-control-sm) cursor-pointer rounded-control-sm px-2 text-small'
                + ' font-[560] text-accent-strong hover:bg-control-hover focus-visible:outline-2 focus-visible:outline-focus';
            action.textContent = options.action.label;
            action.addEventListener('click', () => {
                dismiss(toast, false);
                options.action.run?.();
            });
            body.append(action);
        }
        const close = toast.querySelector(':scope > button');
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
        toast.className = `${toastClass} flex-col items-stretch gap-0 overflow-hidden p-0`;
        toast.setAttribute('role', 'status');
        const head = document.createElement('div');
        head.className = 'flex items-center gap-3 px-3 pt-3 pb-2.5';
        const tile = document.createElement('span');
        tile.className = `${tileClass} bg-accent-subtle text-accent-strong hm-appear`;
        if (options.icon instanceof Node) tile.append(options.icon);
        const heading = document.createElement('div');
        heading.className = 'grid min-w-0';
        if (options.eyebrow) {
            const eyebrow = document.createElement('span');
            eyebrow.className = 'truncate text-caption text-muted';
            eyebrow.textContent = options.eyebrow;
            heading.append(eyebrow);
        }
        const title = document.createElement('p');
        title.className = 'm-0 font-semibold text-ink';
        title.textContent = options.title ?? '';
        heading.append(title);
        head.append(tile, heading);

        const details = document.createElement('dl');
        details.className = 'm-0 grid grid-cols-[auto_1fr] items-center gap-x-3 gap-y-2 border-t border-line px-3 py-2.5';
        for (const stop of [options.before, options.now].filter(Boolean)) {
            const term = document.createElement('dt');
            term.className = 'text-caption font-medium text-muted';
            term.textContent = stop.label;
            const value = document.createElement('dd');
            value.className = 'm-0 flex min-w-0 items-center gap-2';
            const scope = document.createElement('span');
            scope.className = stop === options.before
                ? `${scopeClass} bg-muted-surface text-muted`
                : `${scopeClass} bg-action text-accent-ink`;
            if (stop.icon instanceof Node) scope.append(stop.icon);
            const text = document.createElement('span');
            text.className = 'grid min-w-0 text-small leading-5';
            const main = document.createElement(stop === options.before ? 's' : 'span');
            main.className = 'truncate text-ink';
            main.textContent = stop.value ?? '';
            const from = document.createElement('small');
            from.className = 'truncate text-caption text-muted';
            from.textContent = stop.scope ?? '';
            text.append(main, from);
            value.append(scope, text);
            details.append(term, value);
        }

        const foot = document.createElement('div');
        foot.className = 'flex items-center justify-between gap-2 border-t border-line bg-subtle px-3 py-2.5';
        const undo = document.createElement('button');
        undo.type = 'button';
        undo.className = 'min-h-(--size-control-sm) cursor-pointer rounded-control-sm px-2.5 text-small font-[560] text-ink'
            + ' hover:bg-control-hover focus-visible:outline-2 focus-visible:outline-focus';
        undo.textContent = options.undoLabel ?? '';
        const keep = document.createElement('button');
        keep.type = 'button';
        keep.className = 'relative grid min-h-(--size-control-sm) cursor-pointer place-items-center overflow-hidden'
            + ' rounded-control-sm bg-accent-muted px-3 text-small font-[560] text-accent-strong focus-visible:outline-2'
            + ' focus-visible:outline-offset-2 focus-visible:outline-focus';
        // The label is drawn twice, brand on the tint and white on the fill, clipped together as the fill grows.
        const label = options.keepLabel ?? '';
        keep.innerHTML = '<span class="ha-countdown-label"></span><span class="ha-countdown-fill absolute inset-0 grid'
            + ' place-items-center bg-action text-accent-ink" aria-hidden="true"><span class="ha-countdown-label"></span></span>';
        keep.querySelectorAll('.ha-countdown-label').forEach(span => { span.textContent = label; });
        foot.append(undo, keep);
        // Without Before and Now (a change with no values to show, such as a cleared list) there is no details band.
        toast.append(head, ...(details.children.length ? [details] : []), foot);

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
    // The empty region already sits where its first toast will show, so that toast never moves it (a layout shift).
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', place, { once: true });
    else place();
    window.addEventListener('hyva-admin-appearance-change', () => requestAnimationFrame(place));
    document.addEventListener('click', event => {
        if (event.target.closest?.('[data-admin-composer]')) requestAnimationFrame(place);
    });
    window.addEventListener('hyva-admin-composer-change', () => requestAnimationFrame(place));
    document.addEventListener('visibilitychange', () => setPaused(document.hidden));
    window.addEventListener('blur', () => setPaused(true));
    window.addEventListener('focus', () => setPaused(false));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && region.contains(document.activeElement)) {
            dismiss(document.activeElement.closest('.ha-toast'), false);
        }
    });
})();
