/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The namespace the configurable product scripts share: window.hyvaAdminConfigurable. It is internal to them and may
 * change; other modules talk to the variants card through its events (see product-configurations.js).
 *
 * - The helpers below, used by the Variants table and by the variation wizard alike.
 * - `table` and `wizard`: the parts of each, by name. A part is a function that receives the widget's context object
 *   (its elements, its `state` and the functions the other parts added) and adds its own functions to it. The part
 *   files load first; product-configurations.js and product-configurable-generation.js build the context for each
 *   widget and run every registered part on it, in load order.
 *
 * Load order (hyva_admin_product_configurations.xml): this file, the table parts, the table, the wizard parts, the
 * wizard.
 */
(() => {
    'use strict';

    const { parse, webUrl } = window.hyvaAdminUtils;

    /** A number in the admin's locale with up to four decimals; '' for an empty or unreadable value. */
    function number(value, locale, options = {}) {
        const parsed = Number(value);
        if (value === '' || value == null || !Number.isFinite(parsed)) return '';
        try {
            return new Intl.NumberFormat(locale || undefined, { maximumFractionDigits: 4, ...options }).format(parsed);
        } catch {
            return String(parsed);
        }
    }

    /** A plain number for an input: Magento's "100.000000" becomes "100". */
    function plain(value) {
        const parsed = Number(value);
        return value === '' || value == null || !Number.isFinite(parsed) ? '' : String(parsed);
    }

    /** A variation's option values ({ color: "12" }) from its configurable_attribute JSON; {} when unreadable. */
    function values(text) {
        const parsed = parse(text, {}, 'configurable values');
        return parsed && typeof parsed === 'object' ? parsed : {};
    }

    /** Magento's variation key: the value IDs, sorted as text, joined with "-". */
    function key(optionValues) {
        return Object.values(optionValues).map(String).sort().join('-');
    }

    /** "1 variant" or "3 variants" (labels.one, labels.many with %1), or labels.none for nothing. */
    function count(total, labels) {
        if (!total && labels.none !== undefined) return labels.none;
        return total === 1 ? labels.one : labels.many.replace('%1', total);
    }

    /** Shows a thumbnail when the address is a web address; a failed address keeps the placeholder. */
    function image(element, address) {
        if (typeof address !== 'string') return;
        const url = webUrl(address);
        element.hidden = !url;
        if (url) element.src = url.href;
    }

    /** Replaces the option columns (cells with `attribute`) before `anchor` with one cell per option. */
    function columns(anchor, template, options, attribute) {
        anchor.parentElement.querySelectorAll('[' + attribute + ']').forEach(cell => cell.remove());
        for (const { code, label } of options) {
            const cell = template.cloneNode(true);
            cell.setAttribute(attribute, code);
            cell.textContent = label;
            anchor.before(cell);
        }
    }

    /**
     * Keeps a dialog's own input and change events from reaching the product form (which would mark it changed) and
     * Enter in a field `selector` from submitting it. `onEnter` runs instead, when given.
     */
    function isolate(dialog, selector = 'input', onEnter = null) {
        dialog.addEventListener('input', event => event.stopPropagation());
        dialog.addEventListener('change', event => event.stopPropagation());
        dialog.addEventListener('keydown', event => {
            if (event.key !== 'Enter' || !event.target.matches(selector)) return;
            event.preventDefault();
            onEnter?.();
        });
    }

    window.hyvaAdminConfigurable = {
        number, plain, values, key, count, image, columns, isolate,
        table: {},
        wizard: {},
    };
})();
