/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/**
 * The admin theme's named styles for scripts that build markup (docs/theme-styles.md):
 *
 *     element.className = hyvaAdminStyles.get('control.input');
 *     button.className = hyvaAdminStyles.button('small', 'quiet', true);
 *     const classes = hyvaAdminStyles.from(root, 'data-picker-classes'); // a component's own JSON map
 *
 * The values come from <template id="hyva-admin-style-classes" data-styles="{…}">, which the shell prints with the
 * names listed in its layout (block hyva.admin.style.classes, argument "names"). A name the page did not print returns
 * the fallback and warns once in the console.
 */
(() => {
    'use strict';

    let map = null;
    const warned = new Set();

    function read() {
        if (map) return map;
        map = {};
        const source = document.getElementById('hyva-admin-style-classes');
        try {
            const parsed = JSON.parse(source?.dataset.styles || '{}');
            if (parsed && typeof parsed === 'object') map = parsed;
        } catch (error) {
            console.warn('[Hyvä Admin] Unreadable style classes', error);
        }
        return map;
    }

    function get(name, fallback = '') {
        const classes = read();
        if (Object.prototype.hasOwnProperty.call(classes, name)) return classes[name];
        if (!warned.has(name)) {
            warned.add(name);
            console.warn(`[Hyvä Admin] Style "${name}" is not on this page; add it to hyva.admin.style.classes.`);
        }
        return fallback;
    }

    window.hyvaAdminStyles = Object.freeze({
        get,
        has: name => Object.prototype.hasOwnProperty.call(read(), name),
        button: (size = 'default', variant = 'secondary', icon = false, fallback = '') =>
            get(`button(${size},${variant}${icon ? ',icon' : ''})`, fallback),
        from(element, attribute = 'data-styles') {
            try {
                const parsed = JSON.parse(element?.getAttribute(attribute) || '{}');
                return parsed && typeof parsed === 'object' ? parsed : {};
            } catch {
                return {};
            }
        },
    });
})();
