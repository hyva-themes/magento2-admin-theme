/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Scripts a page loads once it has something for them (docs/scripts.md#loaded-on-demand). Each
 * [data-on-demand-scripts] element (Hyva_AdminCompatibility::on-demand-scripts.phtml, from layout XML) lists
 * { "selector": ["script URL", …] }: as soon as an element matching the selector is on the page, now or later (an
 * element added, or one whose hidden attribute changed), its scripts load once, in order, with
 * window.hyvaAdminUtils.loadScript. A script the page already has a <script src> for is left to that tag. The
 * scripts enhance what is already there and watch for more themselves, as they do when the layout loads them.
 */
(() => {
    'use strict';

    const pending = new Map();
    for (const source of document.querySelectorAll('[data-on-demand-scripts]')) {
        for (const [selector, scripts] of Object.entries(window.hyvaAdminUtils.json(source, 'onDemandScripts', {}))) {
            if (Array.isArray(scripts)) pending.set(selector, [...(pending.get(selector) ?? []), ...scripts]);
        }
    }

    // They download at once and run in the order listed (loadScript keeps the order).
    const tagged = src => [...document.scripts].some(script => script.src === new URL(src, document.baseURI).href);
    const load = scripts => Promise.all(scripts.filter(src => !tagged(src)).map(src => window.hyvaAdminUtils.loadScript(src)));

    function check() {
        for (const [selector, scripts] of pending) {
            if (!document.querySelector(selector)) continue;
            pending.delete(selector);
            load(scripts).catch(error => console.error(error));
        }
        if (!pending.size) observer.disconnect();
    }

    let queued = 0;
    const observer = new MutationObserver(() => {
        if (!queued) queued = requestAnimationFrame(() => { queued = 0; check(); });
    });
    if (pending.size) {
        observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden'] });
        check();
    }
})();
