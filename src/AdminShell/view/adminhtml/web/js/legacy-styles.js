/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Puts the style elements the original page adds into the `magento-runtime` cascade layer.
 *
 * Scripts of the original page (React apps bundled with a CSS reset, for one) add `<style>` elements to the head at
 * run time. Unlayered rules win over every layer, so an element rule such as `aside { display: block }` would reshape
 * Hyvä's sidebar. In the `magento-runtime` layer they still win over Hyvä's styles on the page's own content, as in
 * Magento, while compatibility-shell.css rolls them back on the chrome. Each element gets a leading
 * `@layer magento-runtime{` text node; the block is left open so the rules a library appends later stay inside it
 * (the end of a stylesheet closes it). Elements filled only through the CSS object model, or that use `@import` or
 * `@namespace` (not allowed inside a block), are left as they are.
 */
(() => {
    'use strict';

    const prefix = '@layer magento-runtime{\n';
    const unsupported = /@(?:import|namespace)\b/i;
    const layered = new WeakMap();

    const own = element => element.getAttributeNames().some(name => name.startsWith('data-hyva-admin'));

    const layer = style => {
        const marker = layered.get(style);
        if (marker && style.firstChild === marker) return;
        if (marker) marker.remove();
        const css = style.textContent;
        if (!css.trim() || unsupported.test(css)) return;
        const node = document.createTextNode(prefix);
        layered.set(style, node);
        style.insertBefore(node, style.firstChild);
    };

    // Text set or added later (a library filling an empty element, or replacing its text) is layered again.
    const watched = new MutationObserver(records => records.forEach(record => layer(record.target)));
    const adopted = new WeakSet();

    const adopt = node => {
        if (!(node instanceof HTMLStyleElement) || adopted.has(node) || own(node)) return;
        adopted.add(node);
        layer(node);
        watched.observe(node, { childList: true });
    };

    // The first `@layer` rule that names a layer fixes its order, so the element that declares the order of all
    // layers (rendered by Plugin\LayerCompatibilityStyles) stays ahead of the ones prepended to the head.
    const order = document.head.querySelector('style[data-hyva-admin-legacy-styles]');
    const lead = () => {
        if (order && document.head.firstElementChild !== order) document.head.prepend(order);
    };

    lead();
    document.head.querySelectorAll('style').forEach(adopt);
    new MutationObserver(records => {
        records.forEach(record => record.addedNodes.forEach(adopt));
        lead();
    }).observe(document.head, { childList: true });
})();
