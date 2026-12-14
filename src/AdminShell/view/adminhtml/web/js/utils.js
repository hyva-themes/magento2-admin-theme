/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/**
 * Small helpers every admin script can use, as window.hyvaAdminUtils (docs/scripts.md). The shell loads this file
 * in the head, before the page's own scripts, so a deferred script can use it at once.
 *
 *     const { json, formKey, post, announce, place, element, fill } = window.hyvaAdminUtils;
 *     const config = json(root, 'pickerLabels', {});          // data-picker-labels, or {} with a console warning
 *     const result = await post(url, { id: 4 });              // form key added, JSON back, Error with its message
 *     const html = await get(url, null, { as: 'text' });       // same origin, no redirects, 30 s timeout
 *     announce(fill(labels.added, name));                     // one polite live region for the page
 *     place(panel, button, { gap: 4, align: 'end' });         // below the button, or above when there is no room
 */
(() => {
    'use strict';

    const warned = new WeakSet();

    /**
     * The value of a data attribute (a dataset key such as "pickerLabels", or a full attribute name such as
     * "data-picker-labels") as JSON. A missing attribute gives the fallback; unreadable JSON gives the fallback and a
     * console warning that names the element, once per element.
     */
    function json(element, name, fallback = null) {
        if (!element) return fallback;
        const raw = name.startsWith('data-') || name.includes('-') ? element.getAttribute(name) : element.dataset[name];
        if (raw === undefined || raw === null || raw === '') return fallback;
        try {
            return JSON.parse(raw);
        } catch (error) {
            if (!warned.has(element)) {
                warned.add(element);
                console.warn(`[Hyvä Admin] Unreadable JSON in ${name} of`, element, error);
            }
            return fallback;
        }
    }

    /** JSON text (a response body, stored text) as a value, or the fallback when it is empty or unreadable. */
    function parse(text, fallback = null, source = 'JSON') {
        if (typeof text !== 'string' || text.trim() === '') return fallback;
        try {
            return JSON.parse(text);
        } catch (error) {
            console.warn(`[Hyvä Admin] Unreadable ${source}`, error);
            return fallback;
        }
    }

    /**
     * The form key: the given form's (or the form of the given control, or the form around the given element), else the page's (window.FORM_KEY), else
     * the first form_key input on the page.
     */
    function formKey(context = null) {
        const form = context instanceof HTMLFormElement ? context : context?.form ?? context?.closest?.('form');
        const own = form?.elements?.namedItem?.('form_key');
        return own?.value || window.FORM_KEY || document.querySelector('input[name="form_key"]')?.value || '';
    }

    /** An object's entries (undefined and null left out) appended to URLSearchParams or FormData. */
    function append(target, data) {
        if (data instanceof FormData || data instanceof URLSearchParams) {
            for (const [key, value] of data) target.append(key, value);
        } else {
            for (const [key, value] of Object.entries(data ?? {})) {
                if (value !== undefined && value !== null) target.append(key, String(value));
            }
        }
        return target;
    }

    function failure(message, response, body) {
        const error = new Error(String(message));
        error.response = response;
        error.body = body;
        return error;
    }

    /**
     * Every admin request goes through here, by the same rules: the admin's own origin only (another origin throws
     * before anything is sent), no redirects followed (a redirect, such as to the login page, rejects), same-origin
     * credentials, a timeout, and Magento's AJAX header. `as` says what the promise resolves with:
     * 'json' (default) the parsed body, rejecting when the response is not OK or the body has `error: true`;
     * 'text' the body text, rejecting when the response is not OK; 'response' the Response itself.
     */
    async function request(url, options = {}) {
        const { method = 'GET', body, signal, timeout = 30000, as = 'json', ajax = true, keepalive = false } = options;
        const target = new URL(url, location.href);
        if (target.origin !== location.origin) throw new Error(`[Hyvä Admin] Refused a request to ${target.origin}`);
        const signals = [signal, timeout > 0 ? AbortSignal.timeout(timeout) : null].filter(Boolean);
        const response = await fetch(target, {
            method,
            body,
            keepalive,
            mode: 'same-origin',
            credentials: 'same-origin',
            redirect: 'error',
            cache: options.cache ?? (method === 'GET' ? 'no-store' : 'default'),
            signal: signals.length > 1 ? AbortSignal.any(signals) : signals[0],
            headers: {
                ...(ajax ? { 'X-Requested-With': 'XMLHttpRequest' } : {}),
                ...(as === 'json' ? { Accept: 'application/json' } : {}),
                ...(options.headers ?? {}),
            },
        });
        if (as === 'response') return response;
        const text = await response.text();
        if (as === 'text') {
            if (!response.ok) throw failure(response.statusText || response.status, response, text);
            return text;
        }
        const parsed = parse(text, null, 'response from ' + target.pathname);
        if (!response.ok || parsed?.error === true) {
            throw failure(parsed?.message || response.statusText || response.status, response, parsed);
        }
        return parsed;
    }

    /**
     * POST to an admin URL as Magento's AJAX controllers expect (form key, isAjax, X-Requested-With) and read the
     * response as JSON (see request() for the rules and the `as` option). Resolves with the parsed body (null for an
     * empty one); rejects with an Error whose message is the response's `message` (or the HTTP status) and whose
     * `response` and `body` hold what came back.
     *
     * @param {string|URL} url
     * @param {Object|URLSearchParams|FormData} data
     * @param {{ form?: Element, signal?: AbortSignal, timeout?: number, headers?: Object, as?: string,
     *           ajax?: boolean, keepalive?: boolean }} options
     */
    function post(url, data = {}, options = {}) {
        const body = data instanceof FormData || data instanceof URLSearchParams ? data : append(new URLSearchParams(), data);
        if (!body.has('form_key')) body.append('form_key', formKey(options.form));
        if (options.ajax !== false && !body.has('isAjax')) body.append('isAjax', 'true');
        return request(url, { ...options, method: 'POST', body });
    }

    /**
     * GET an admin URL by the same rules, with `params` (an object or URLSearchParams) added to its query. Not cached.
     *
     * @param {string|URL} url
     * @param {Object|URLSearchParams|null} params
     * @param {{ signal?: AbortSignal, timeout?: number, headers?: Object, as?: string, ajax?: boolean }} options
     */
    function get(url, params = null, options = {}) {
        const target = new URL(url, location.href);
        if (params) append(target.searchParams, params);
        return request(target, { ...options, method: 'GET', body: undefined });
    }

    let region = null;

    /**
     * Read a message to screen reader users through one visually hidden live region for the page. Polite by default;
     * `assertive: true` interrupts. Announcing the same text twice reads it twice.
     */
    function announce(message, { assertive = false } = {}) {
        if (!region?.isConnected) {
            region = document.createElement('div');
            region.className = 'sr-only';
            region.dataset.hyvaAdminAnnouncer = '';
            document.body.append(region);
        }
        region.setAttribute('aria-live', assertive ? 'assertive' : 'polite');
        region.textContent = '';
        // A new text node in a later frame, so the same message is announced again.
        requestAnimationFrame(() => { region.textContent = String(message ?? ''); });
    }

    /**
     * Place a fixed-position panel (a popover or menu) beside its anchor, inside the viewport: below it, or above it
     * when it does not fit below. `align: 'start'` lines the panel up with the anchor's start edge (left, or right in
     * a right-to-left page), `'end'` with its end edge. `fallback` decides where a panel that fits neither below nor
     * above goes: 'below' keeps it below (clamped to the viewport), 'top' pins it to the top margin.
     *
     * @param {HTMLElement} panel
     * @param {Element|DOMRect} anchor
     * @param {{ gap?: number, margin?: number, align?: 'start'|'end', rtl?: boolean, fallback?: 'below'|'top' }} options
     */
    function place(panel, anchor, options = {}) {
        const { gap = 6, margin = 8, align = 'start', fallback = 'below' } = options;
        const rect = anchor instanceof Element ? anchor.getBoundingClientRect() : anchor;
        const rtl = options.rtl ?? (anchor instanceof Element && getComputedStyle(anchor).direction === 'rtl');
        const width = panel.offsetWidth;
        const height = panel.offsetHeight;
        const start = (align === 'end') !== rtl ? rect.right - width : rect.left;
        const below = rect.bottom + gap;
        const above = rect.top - height - gap;
        const clamp = (value, max) => Math.max(margin, Math.min(value, max));
        let top;
        if (fallback === 'top') {
            top = below + height <= innerHeight - margin ? below : Math.max(margin, above);
        } else {
            top = below + height <= innerHeight - margin || above < margin ? clamp(below, innerHeight - height - margin) : above;
        }
        panel.style.left = clamp(start, innerWidth - width - margin) + 'px';
        panel.style.top = top + 'px';
    }

    /**
     * Call `update` while the page scrolls (any scroller) or resizes, at most once a frame. Returns the function that
     * stops it: call it when the panel closes.
     */
    function follow(update) {
        const listener = throttle(update);
        addEventListener('scroll', listener, { capture: true, passive: true });
        addEventListener('resize', listener, { passive: true });
        return () => {
            removeEventListener('scroll', listener, { capture: true });
            removeEventListener('resize', listener);
        };
    }

    /** `fn` once `wait` ms have passed without another call. */
    function debounce(fn, wait = 200) {
        let timer = 0;
        return function (...args) {
            clearTimeout(timer);
            timer = setTimeout(() => fn.apply(this, args), wait);
        };
    }

    /** `fn` at most once per `wait` ms, or once per animation frame without `wait`. */
    function throttle(fn, wait = 0) {
        let pending = false;
        return function (...args) {
            if (pending) return;
            pending = true;
            const run = () => {
                pending = false;
                fn.apply(this, args);
            };
            wait ? setTimeout(run, wait) : requestAnimationFrame(run);
        };
    }

    /** A new element with a class attribute and text (both optional; text is set when it is not undefined, null or ''). */
    function element(tag, className = '', text = undefined) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null && text !== '') node.textContent = text;
        return node;
    }

    /** A new element whose classes are a named style (window.hyvaAdminStyles; the page must print the name). */
    function styled(tag, style, text = undefined) {
        return element(tag, window.hyvaAdminStyles?.get(style) ?? '', text);
    }

    /** Show `message` in a status line (an element under a control or form): red for an error, muted otherwise. */
    /**
     * Put `value` in `element` as its only text, rewriting its text node in place when it has one. Setting
     * textContent replaces the node, and inserting or removing a node makes the browser recheck every :has() rule
     * on the element's ancestors up to the root (tens of milliseconds on a long form), where a text change does not.
     */
    function setText(element, value) {
        const text = String(value ?? '');
        const node = element.firstChild;
        if (node && node.nodeType === Node.TEXT_NODE && !node.nextSibling) {
            if (node.data !== text) node.data = text;
        } else if (element.textContent !== text) {
            element.textContent = text;
        }
    }

    function setStatus(element, message, error = false) {
        setText(element, message);
        element.classList.toggle('text-danger', error);
        element.classList.toggle('text-muted', !error);
    }

    /**
     * The tree keys (WAI-ARIA tree view) on `item`, a treeitem: Up and Down to the visible items before and after,
     * Home and End to the first and last, Right opens a closed item or moves into an open one, Left closes an open item
     * or moves to its parent; Left and Right swap in a right-to-left tree. `tree` tells the tree's shape: items() (the
     * visible items in order), isOpen(item) (true, false, or null for an item without children), setOpen(item, open),
     * firstChild(item), parent(item) and focus(item). Returns true when it handled the key.
     */
    function treeKey(event, item, tree) {
        if (event.altKey || event.ctrlKey || event.metaKey) return false;
        const rtl = getComputedStyle(item).direction === 'rtl';
        const key = rtl && event.key === 'ArrowLeft' ? 'ArrowRight' : rtl && event.key === 'ArrowRight' ? 'ArrowLeft' : event.key;
        const items = tree.items();
        const index = items.indexOf(item);
        const open = tree.isOpen(item);
        let target = null;
        switch (key) {
            case 'ArrowDown': target = items[index + 1]; break;
            case 'ArrowUp': target = index > 0 ? items[index - 1] : null; break;
            case 'Home': target = items[0]; break;
            case 'End': target = items.at(-1); break;
            case 'ArrowRight':
                if (open === false) tree.setOpen(item, true);
                else if (open) target = tree.firstChild(item);
                break;
            case 'ArrowLeft':
                if (open) tree.setOpen(item, false);
                else target = tree.parent(item);
                break;
            default:
                return false;
        }
        event.preventDefault();
        if (target) tree.focus(target);
        return true;
    }

    /** A translated text with its %1, %2… placeholders filled in, every occurrence (a value's "$" stays as it is). */
    function fill(text, ...values) {
        return values.reduce((result, value, index) => result.replaceAll('%' + (index + 1), () => String(value)), String(text));
    }

    /**
     * A web address (http or https, without a user name or password) as a URL, resolved against the page; null for
     * anything else. Use it before an address from data becomes an image source or a link.
     */
    function webUrl(value, base = location.href) {
        if (typeof value !== 'string' && !(value instanceof URL)) return null;
        try {
            const url = new URL(value, base);
            return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password ? url : null;
        } catch {
            return null;
        }
    }

    const scripts = new Map();

    /**
     * Load a classic script once, on demand, from a URL the page gave (a data attribute printed by PHP, so merging
     * and minifying never change it). Resolves once it ran; with `isReady`, resolves at once when that is already
     * true and rejects when the script ran without making it true. A failure rejects, and the next call tries again.
     *
     * @param {string|URL} src
     * @param {(() => boolean)|null} isReady
     */
    function loadScript(src, isReady = null) {
        if (isReady?.()) return Promise.resolve();
        const url = new URL(src, document.baseURI).href;
        if (!scripts.has(url)) {
            scripts.set(url, new Promise((resolve, reject) => {
                const script = document.createElement('script');
                // Scripts asked for together download at once and run in the order they were asked for.
                script.async = false;
                script.src = url;
                script.addEventListener('load', () => resolve(), { once: true });
                script.addEventListener('error', () => {
                    script.remove();
                    reject(new Error(`[Hyvä Admin] Could not load ${url}`));
                }, { once: true });
                document.head.append(script);
            }));
        }
        return scripts.get(url).then(() => {
            if (isReady && !isReady()) throw new Error(`[Hyvä Admin] ${url} loaded but did not start`);
        }).catch(error => {
            scripts.delete(url);
            throw error;
        });
    }

    /**
     * Import an ES module from the same origin as `base` (the importing script's own URL: import.meta.url, or
     * document.currentScript.src read while a classic script runs). A module from another origin is refused.
     *
     * @param {string|URL} path
     * @param {string|URL} base
     */
    function importModule(path, base) {
        const url = new URL(path, base);
        return url.origin === new URL(base, location.href).origin
            ? import(url.href)
            : Promise.reject(new Error(`[Hyvä Admin] Refused a module from ${url.origin}`));
    }

    /**
     * Whether motion is reduced as the admin chose it in Appearance: Reduced, Full, or (the default) the system
     * setting. Scripts check this before they animate or scroll smoothly.
     */
    function reducedMotion() {
        const choice = document.documentElement.dataset.motion;
        return choice === 'reduced' || (choice !== 'full' && matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    /** A number in the page's locale (the html lang), with Intl.NumberFormat options. */
    function formatNumber(value, options = {}) {
        return new Intl.NumberFormat(document.documentElement.lang || undefined, options).format(value);
    }

    /** A file size in the page's locale: "512 bytes", "640 kB", "2.4 MB" (binary multiples, as Magento limits are). */
    function formatSize(bytes) {
        const units = ['byte', 'kilobyte', 'megabyte', 'gigabyte'];
        let value = Number(bytes) || 0;
        let unit = 0;
        while (value >= 1024 && unit < units.length - 1) {
            value /= 1024;
            unit++;
        }
        return formatNumber(value, {
            style: 'unit', unit: units[unit], unitDisplay: unit ? 'short' : 'long', maximumFractionDigits: unit < 2 ? 0 : 1,
        });
    }

    // Page transitions between admin pages (@view-transition in the shell's CSS). This file is the one script every
    // shell page runs in its head, early enough for pagereveal. The admin's Reduced motion skips them (the system
    // setting already turns them off in CSS).
    for (const type of ['pageswap', 'pagereveal']) {
        addEventListener(type, ({ viewTransition: transition }) => {
            if (transition && reducedMotion()) transition.skipTransition();
        });
    }

    // A skipped (AbortError) or aborted (InvalidStateError) transition is normal, but the browser rejects its
    // promises. When the new page is slow to render (a render-blocking file arrives late), Chrome skips the transition
    // before pagereveal and hands the page no ViewTransition, so no script can attach a catch to that rejection: it
    // is settled here, with the ones of the transitions the page does see (this file loads first in the head, ahead of
    // the files the browser waits for, for that reason: utils-script.phtml). Every other rejection stays unhandled.
    addEventListener('unhandledrejection', event => {
        const { reason } = event;
        if (reason instanceof DOMException && ['AbortError', 'InvalidStateError'].includes(reason.name)
            && /transition/i.test(reason.message)) {
            event.preventDefault();
        }
    });

    /*
     * Popovers never paint before they are placed (docs/scripts.md#popover-placement). showPopover() (or a
     * popovertarget click) shows a panel at once, but its toggle event, where scripts used to place it, comes in a
     * later task: the browser could paint the panel in between, at its last or default spot (a fixed `inset-auto`
     * panel sits at the top-left corner), while its open animation already ran on the compositor. So from
     * beforetoggle every popover a script places is see-through (opacity 0; focus still works) until it is placed:
     *  - a panel with a placer (placeOnOpen) is placed in the next animation frame, which comes before the first paint,
     *    and again whenever its size changes while open (content that arrives later), before that paint too;
     *  - a panel whose placer comes with an on-demand script (awaitPlacer) waits for it;
     *  - any other panel a script places (one with a left or top of its own, or without any inset) shows once it
     *    moved, or in the first frame after its toggle event, by when its own toggle listeners have placed it.
     * Panels the stylesheet places (dialogs, drawers, toasts) are left alone.
     */
    const placers = [];
    const ownPlacers = new WeakMap();
    const awaited = new Set();
    const concealed = new Map();
    const popoverOpen = panel => {
        try {
            return panel.matches(':popover-open');
        } catch {
            return false;
        }
    };
    const placerFor = panel => ownPlacers.get(panel) ?? placers.find(([selector]) => panel.matches(selector))?.[1];
    const isAwaited = panel => [...awaited].some(selector => panel.matches(selector));
    const spot = panel => panel.style.left + ' ' + panel.style.top;

    function reveal(panel) {
        const state = concealed.get(panel);
        if (!state) return;
        concealed.delete(panel);
        clearTimeout(state.timer);
        if (state.opacity) panel.style.setProperty('opacity', state.opacity, state.priority);
        else panel.style.removeProperty('opacity');
    }

    function runPlacer(panel, placer) {
        try {
            placer(panel);
        } catch (error) {
            console.error(error);
        }
    }

    // The safety net: a panel shows within a second whatever happens (a placer that failed to load or threw, or a
    // tab in the background, where animation frames wait). It is placed first when its placer is there.
    function release(panel) {
        const placer = concealed.has(panel) && popoverOpen(panel) ? placerFor(panel) : null;
        if (placer) runPlacer(panel, placer);
        reveal(panel);
    }

    function settle(panel) {
        const state = concealed.get(panel);
        if (!state) return;
        if (!popoverOpen(panel)) {
            reveal(panel);
            return;
        }
        const placer = placerFor(panel);
        if (placer) {
            runPlacer(panel, placer);
            reveal(panel);
        } else if (!isAwaited(panel) && (state.toggled || spot(panel) !== state.spot)) {
            reveal(panel);
        }
    }

    const sizes = typeof ResizeObserver === 'function' ? new ResizeObserver(entries => {
        for (const { target } of entries) {
            if (concealed.has(target)) settle(target);
            else if (popoverOpen(target)) {
                const placer = placerFor(target);
                if (placer) runPlacer(target, placer);
            }
        }
    }) : null;

    function placedByScript(panel) {
        if (placerFor(panel) || isAwaited(panel) || panel.style.left || panel.style.top) return true;
        const style = getComputedStyle(panel);
        return style.position === 'fixed' && ['top', 'right', 'bottom', 'left'].every(side => style[side] === 'auto');
    }

    document.addEventListener('beforetoggle', event => {
        const panel = event.target;
        if (!(panel instanceof HTMLElement) || !panel.hasAttribute('popover')) return;
        if (event.newState !== 'open') {
            sizes?.unobserve(panel);
            reveal(panel);
            return;
        }
        if (concealed.has(panel) || !placedByScript(panel)) return;
        concealed.set(panel, {
            spot: spot(panel),
            toggled: false,
            opacity: panel.style.getPropertyValue('opacity'),
            priority: panel.style.getPropertyPriority('opacity'),
            timer: setTimeout(() => release(panel), 1000),
        });
        panel.style.setProperty('opacity', '0', 'important');
        requestAnimationFrame(() => settle(panel));
        sizes?.observe(panel);
    }, true);

    // This file runs first, so this listener runs before every other toggle listener on the document or the panel.
    document.addEventListener('toggle', event => {
        const state = concealed.get(event.target);
        if (!state || event.newState !== 'open') return;
        state.toggled = true;
        requestAnimationFrame(() => settle(event.target));
    }, true);

    /**
     * Place a popover (an element, or every popover matching a selector) with `place(panel)` before it first paints
     * and whenever its size changes while open. `place` reads the panel's size and sets its left and top, as place()
     * above does. A popover open when its placer arrives is placed at once.
     *
     * @param {string|HTMLElement} target
     * @param {(panel: HTMLElement) => void} placer
     */
    function placeOnOpen(target, placer) {
        if (typeof target === 'string') {
            placers.unshift([target, placer]);
            awaited.delete(target);
        } else {
            ownPlacers.set(target, placer);
        }
        for (const panel of concealed.keys()) {
            if (placerFor(panel) === placer) settle(panel);
        }
        // One that showed without it (its script came late) moves to its spot now.
        const open = typeof target === 'string' ? document.querySelectorAll(target) : [target];
        for (const panel of open) {
            if (!concealed.has(panel) && popoverOpen(panel) && placerFor(panel) === placer) runPlacer(panel, placer);
        }
    }

    /** Popovers matching `selector` stay see-through, once opened, until a script gives them a placer. */
    function awaitPlacer(selector) {
        if (!placers.some(([target]) => target === selector)) awaited.add(selector);
    }

    window.hyvaAdminUtils = Object.freeze({
        json, parse, formKey, post, get, announce, place, follow, debounce, throttle, element, styled, fill, formatNumber,
        formatSize, webUrl, loadScript, importModule, reducedMotion, setText, setStatus, treeKey, placeOnOpen, awaitPlacer,
    });
})();
