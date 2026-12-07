/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/* Shared enter and leave motion for things that come and go on the page: notification rows, attention items,
   task notifications, toasts. Timing comes from the motion tokens in theme.css.

   enter(element) fades it in, rising 4px. leave(element) fades it out, sinking 4px and shrinking a little, then
   collapses its height and margins ({ collapse: false } skips this for absolutely placed things) so the rows around
   it close up instead of jumping, then removes it and resolves. Each animation is backed by a timer, so a cancelled animation or a hidden tab
   never leaves an element stuck on the page. With reduced motion (the system setting unless Appearance says Full,
   or Appearance says Reduced) nothing moves: enter does nothing and leave removes at once. Animations never fill,
   so the element always ends in its own resting state. */
(() => {
    'use strict';

    const root = document.documentElement;
    const system = window.matchMedia('(prefers-reduced-motion: reduce)');

    function reduced() {
        if (root.dataset.motion === 'reduced') return true;
        if (root.dataset.motion === 'full') return false;
        return system.matches;
    }

    function token(name, fallback) {
        const value = getComputedStyle(root).getPropertyValue(name).trim();
        if (!value) return fallback;
        const number = parseFloat(value);
        if (Number.isNaN(number)) return value;
        return value.endsWith('ms') ? number : (value.endsWith('s') ? number * 1000 : number);
    }

    const timing = () => ({
        fast: token('--duration-fast', 120),
        base: token('--duration-base', 180),
        slow: token('--duration-slow', 280),
        out: token('--ease-out', 'cubic-bezier(0.22, 1, 0.36, 1)'),
        exit: token('--ease-exit', 'cubic-bezier(0.4, 0, 1, 1)'),
    });

    // Resolves when the animation finishes, is cancelled, or its time (plus a margin) has passed.
    function settle(animation, duration) {
        return new Promise(resolve => {
            const timer = setTimeout(resolve, duration + 100);
            const done = () => {
                clearTimeout(timer);
                resolve();
            };
            animation.finished.then(done, done);
        });
    }

    function animate(element, keyframes, options) {
        if (typeof element.animate !== 'function') return Promise.resolve();
        return settle(element.animate(keyframes, options), (options.delay || 0) + options.duration);
    }

    function enter(element) {
        if (!element?.isConnected || reduced()) return Promise.resolve();
        const t = timing();
        return animate(element, [
            { opacity: 0, transform: 'translateY(4px)' },
            { opacity: 1, transform: 'none' },
        ], { duration: t.slow, easing: t.out });
    }

    async function leave(element, { collapse = true } = {}) {
        if (!element?.isConnected || element.dataset.leaving !== undefined) return;
        element.dataset.leaving = '';
        element.inert = true;
        if (!reduced()) {
            const t = timing();
            await animate(element, [
                { opacity: 1, transform: 'none' },
                { opacity: 0, transform: 'translateY(4px) scale(0.98)' },
            ], { duration: t.base, easing: t.exit, fill: 'forwards' });
            if (collapse && element.isConnected) {
                const style = getComputedStyle(element);
                const from = {
                    height: style.height,
                    marginTop: style.marginTop,
                    marginBottom: style.marginBottom,
                    paddingTop: style.paddingTop,
                    paddingBottom: style.paddingBottom,
                    borderTopWidth: style.borderTopWidth,
                    borderBottomWidth: style.borderBottomWidth,
                };
                element.style.overflow = 'hidden';
                await animate(element, [
                    { ...from, opacity: 0 },
                    {
                        height: '0px', marginTop: '0px', marginBottom: '0px', paddingTop: '0px', paddingBottom: '0px',
                        borderTopWidth: '0px', borderBottomWidth: '0px', opacity: 0,
                    },
                ], { duration: t.base, easing: t.out, fill: 'forwards' });
            }
        }
        element.remove();
    }

    window.hyvaAdminMotion = { reduced, enter, leave, settle };
})();
