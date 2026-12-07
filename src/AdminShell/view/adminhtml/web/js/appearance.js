/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Appearance: the admin's own settings, applied to <html> as data attributes before the page paints. Runs in the
 * head. The dialog (appearance.phtml) is bound once the page is parsed.
 *
 * The settings are one document, the `appearance` user setting (user-settings.js): saved to the admin's account
 * and kept in this browser's localStorage, so a page paints from the local copy without waiting for the server.
 * Custom palettes are part of it, one `palettes:<workspace>` entry per workspace. Names this page doesn't define
 * (a module that is off for now) are kept as they are.
 *
 * Settings are defined by name: a `switch` (true or false), a `choice` (one of `values`) or a `range` (a number).
 * A setting with an `attribute` is reflected as data-<attribute> on <html>: present while a switch is on (with the
 * value `on`, if given), the value of a choice unless it is the default. Modules declare their own settings with
 * Setting blocks in layout XML (printed as JSON in the head, so they apply before the first paint) or call
 * hyvaAdminAppearance.define() from a script; read them with get(name) and listen for hyva-admin-appearance-change.
 */
(() => {
    const root = document.documentElement;
    const scope = document.querySelector('meta[name="hyva-admin-appearance-scope"]')?.content;
    const storageKey = scope ? `hyva-admin:appearance:${scope}` : null;
    // The account's copy when an admin is signed in; this browser's own otherwise.
    const userSettings = window.hyvaAdminUserSettings?.has?.('appearance') ? window.hyvaAdminUserSettings : null;
    const workspace = document.querySelector('meta[name="hyva-admin-appearance-workspace"]')?.content;
    const paletteKey = workspace ? `palettes:${workspace}` : 'palettes';
    if (workspace) root.dataset.appearanceWorkspace = workspace;
    const colourMode = window.matchMedia('(prefers-color-scheme: dark)');
    const systemReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const defaultStock = { low: 5, high: 100 };
    // Each edition starts on its own palette; a person's choice replaces it (Custom is the accent colour).
    const palettes = ['cosmos', 'plum', 'pine', 'blossom', 'graphite', 'magento', 'adobe'];
    const colours = {
        accent: ['--color-accent', '--color-accent-ink', '--color-action', '--color-action-highlight'],
        navigation: [
            '--color-navigation', '--color-navigation-text', '--color-navigation-muted',
            '--color-navigation-accent', '--color-navigation-hover', '--color-navigation-selected',
            '--color-frame-ink',
        ],
        canvas: ['--color-canvas', '--color-canvas-ink'],
        surface: ['--color-surface', '--color-ink', '--color-muted', '--color-line'],
        stockLow: ['--color-stock-low'],
        stockBetween: ['--color-stock-between'],
        stockHigh: ['--color-stock-high'],
    };
    // Surroundings used to be three steps; they are now a slider whose middle is the palette's own frame.
    const legacySurroundings = { light: 0, soft: 50, deep: 100 };
    const settings = new Map();
    const isColour = value => typeof value === 'string' && /^#[a-f0-9]{6}$/i.test(value);
    const validStock = stock => Number.isFinite(stock?.low) && Number.isFinite(stock?.high)
        && stock.low >= 0 && stock.low < stock.high;

    // Stored beside the settings or used by the dialog's own controls (Setting::RESERVED_NAMES keeps the same list).
    const reserved = new Set(['palette', 'palettes', 'stock', 'accent', 'accentHex', 'canvas', 'surface', 'stockLow',
        'stockBetween', 'stockHigh', 'low', 'high']);

    // A declaration that can't work is dropped with a warning; the page and the other settings carry on.
    function define(name, definition) {
        const problem = typeof name !== 'string' || !/^[a-zA-Z][a-zA-Z0-9]*$/.test(name) ? 'the name must be letters and digits'
            : reserved.has(name) ? 'the name is reserved; prefix it with your module'
            : settings.has(name) ? 'a setting with this name is already defined'
            : definition?.type !== undefined && !['switch', 'choice', 'range'].includes(definition.type) ? 'unknown type'
            : definition?.type === 'choice' && !(Array.isArray(definition.values) && definition.values.length > 1)
                ? 'a choice needs at least two values' : '';
        if (problem) {
            console.warn(`Appearance setting "${String(name)}" left out: ${problem}.`);
            return false;
        }
        const type = definition?.type ?? 'switch';
        const values = type === 'choice' ? definition.values.map(String) : [];
        const fallback = { switch: false, choice: values[0], range: definition?.min ?? 0 }[type];
        const setting = {
            type,
            values,
            min: Number(definition?.min ?? 0),
            max: Number(definition?.max ?? 100),
            attribute: typeof definition?.attribute === 'string' && /^[a-z][a-z0-9-]*$/.test(definition.attribute)
                ? definition.attribute : null,
            on: typeof definition?.on === 'string' ? definition.on : '',
        };
        setting.default = isValid(setting, definition?.default) ? definition.default : fallback;
        settings.set(name, setting);

        return true;
    }

    function isValid(setting, value) {
        if (setting.type === 'switch') return typeof value === 'boolean';
        if (setting.type === 'choice') return setting.values.includes(value);

        return typeof value === 'number' && Number.isFinite(value) && value >= setting.min && value <= setting.max;
    }

    define('scheme', { type: 'choice', values: ['system', 'light', 'dark'], default: 'system' });
    // Flex (pages in a panel beside the menu) is the default; Tree unfolds pages inside the menu.
    define('navigation', { type: 'choice', values: ['flex', 'tree'], default: 'flex' });
    define('surroundings', { type: 'range', min: 0, max: 100, default: 50 });
    define('density', { type: 'choice', values: ['comfortable', 'compact'], default: 'comfortable', attribute: 'density' });
    define('motion', { type: 'choice', values: ['system', 'full', 'reduced'], default: 'system', attribute: 'motion' });
    define('contrast', { type: 'switch', default: false, attribute: 'contrast', on: 'more' });
    define('switchIcons', { type: 'switch', default: false, attribute: 'switch-icons' });
    define('underlineLinks', { type: 'switch', default: false, attribute: 'underline-links' });
    define('composer', { type: 'switch', default: true });
    define('composerPosition', { type: 'choice', values: ['centre', 'corner'], default: 'centre' });
    define('composerTucked', { type: 'switch', default: false });
    define('compatibilityStyles', { type: 'switch', default: true });
    try {
        const declared = JSON.parse(document.getElementById('hyva-admin-appearance-settings')?.textContent || '[]');
        (Array.isArray(declared) ? declared : []).forEach(definition => define(definition?.name, definition));
    } catch {
        // A broken declaration leaves the built-in settings working.
    }

    function readSavedPreferences() {
        if (userSettings) return userSettings.get('appearance');
        try {
            const saved = storageKey ? JSON.parse(window.localStorage.getItem(storageKey)) : null;
            return saved && typeof saved === 'object' ? saved : null;
        } catch {
            return null;
        }
    }

    function readValue(name, saved) {
        const setting = settings.get(name);
        let value = saved?.[name];
        if (name === 'surroundings' && Object.hasOwn(legacySurroundings, value)) value = legacySurroundings[value];
        // Flex navigation used to be called Adaptive.
        if (name === 'navigation' && value === 'adaptive') value = 'flex';

        return isValid(setting, value) ? value : setting.default;
    }

    function readPreferences() {
        const saved = readSavedPreferences();
        return {
            values: Object.fromEntries([...settings.keys()].map(name => [name, readValue(name, saved)])),
            palettes: saved?.[paletteKey] && typeof saved[paletteKey] === 'object' ? saved[paletteKey] : {},
            stock: validStock(saved?.stock) ? saved.stock : defaultStock,
            palette: palettes.includes(saved?.palette) ? saved.palette : null,
        };
    }

    let preferences = readPreferences();

    function activeScheme() {
        const scheme = preferences.values.scheme;
        return scheme === 'system' ? (colourMode.matches ? 'dark' : 'light') : scheme;
    }

    function luminance(colour) {
        const [red, green, blue] = colour.slice(1).match(/../g).map(component => {
            const channel = parseInt(component, 16) / 255;
            return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
        });

        return red * 0.2126 + green * 0.7152 + blue * 0.0722;
    }

    function contrast(first, second) {
        const [light, dark] = [luminance(first), luminance(second)].sort((a, b) => b - a);
        return (light + 0.05) / (dark + 0.05);
    }

    function readableInk(colour) {
        return contrast(colour, '#000000') >= contrast(colour, '#ffffff') ? '#000000' : '#ffffff';
    }

    // A custom accent brings its own tints; links and the current item use the accent itself.
    const accentScale = {
        '--color-accent-strong': colour => colour,
        '--color-accent-subtle': colour => `color-mix(in oklab, ${colour} 10%, var(--color-surface))`,
        '--color-accent-muted': colour => `color-mix(in oklab, ${colour} 20%, var(--color-surface))`,
        '--color-accent-line': colour => `color-mix(in oklab, ${colour} 40%, var(--color-surface))`,
    };

    function applyColour(name, colour) {
        const [background, ...dependentTokens] = colours[name];
        const extra = name === 'accent' ? Object.keys(accentScale) : [];
        if (!isColour(colour)) {
            [...colours[name], ...extra].forEach(token => root.style.removeProperty(token));
            return;
        }

        const ink = readableInk(colour);
        root.style.setProperty(background, colour);
        dependentTokens.forEach(token => root.style.setProperty(token, token === '--color-action' ? colour : ink));
        if (name === 'accent') {
            const shade = ink === '#ffffff' ? '#000000' : '#ffffff';
            root.style.setProperty('--color-action-highlight', `color-mix(in srgb, ${colour} 84%, ${shade})`);
            Object.entries(accentScale).forEach(([token, value]) => root.style.setProperty(token, value(colour)));
        }
        if (name === 'navigation') {
            const shade = ink === '#ffffff' ? '#000000' : '#ffffff';
            root.style.setProperty('--color-navigation-hover', `color-mix(in srgb, ${colour}, ${shade} 12%)`);
            root.style.setProperty('--color-navigation-selected', `color-mix(in srgb, ${colour}, ${shade} 18%)`);
        }
        if (name === 'surface') {
            root.style.setProperty('--color-line', `color-mix(in srgb, ${colour}, ${ink} 23%)`);
        }
    }

    function setAttribute(name, value) {
        if (value === null) {
            root.removeAttribute(`data-${name}`);
        } else if (root.getAttribute(`data-${name}`) !== value) {
            root.setAttribute(`data-${name}`, value);
        }
    }

    // Light mixes 0–5% of the accent into neutral grey; Deep 5–14% into white (and 0–12% into the dark frame).
    function applySurroundings(value) {
        const deep = value > 50;
        setAttribute('surroundings', value === 50 ? null : deep ? 'deep' : 'light');
        const tint = deep ? 5 + (value - 50) / 50 * 9 : value / 50 * 5;
        if (value === 50) {
            root.style.removeProperty('--surroundings-tint');
            root.style.removeProperty('--surroundings-tint-dark');
        } else {
            root.style.setProperty('--surroundings-tint', `${tint.toFixed(1)}%`);
            root.style.setProperty('--surroundings-tint-dark', `${(deep ? (value - 50) / 50 * 12 : 0).toFixed(1)}%`);
        }
    }

    function applyPreferences() {
        const { values } = preferences;
        const scheme = activeScheme();
        const palette = preferences.palettes[scheme] ?? {};
        root.dataset.appearance = scheme;
        root.dataset.navigationModel = values.navigation;
        root.toggleAttribute('data-compatibility-styles-disabled', !values.compatibilityStyles);
        setAttribute('palette', preferences.palette);
        applySurroundings(values.surroundings);
        setAttribute('composer', values.composer ? values.composerPosition : 'off');
        for (const [name, setting] of settings) {
            if (!setting.attribute) continue;
            const value = values[name];
            setAttribute(setting.attribute, setting.type === 'switch' ? (value ? setting.on : null)
                : value === setting.default ? null : String(value));
        }
        Object.keys(colours).forEach(name => applyColour(name, palette[name]));
        const { low, high } = preferences.stock;
        if (root.dataset.stockLow !== String(low) || root.dataset.stockHigh !== String(high)) {
            root.dataset.stockLow = String(low);
            root.dataset.stockHigh = String(high);
            document.dispatchEvent(new CustomEvent('hyva:stock-thresholds', { detail: { low, high } }));
        }
        window.dispatchEvent(new Event('hyva-admin-appearance-change'));
    }

    function writeSavedPreferences(saved) {
        if (userSettings) {
            // A reset that leaves nothing behind forgets the document on the account too.
            if (Object.keys(saved).length) userSettings.set('appearance', saved);
            else userSettings.delete('appearance');
            return;
        }
        try {
            if (storageKey) window.localStorage.setItem(storageKey, JSON.stringify(saved));
        } catch {
            // Apply preferences for the current page when storage is unavailable.
        }
    }

    function savePreferences(changes) {
        writeSavedPreferences({ ...readSavedPreferences(), ...changes });
        applyPreferences();
    }

    function getColour(name) {
        const value = getComputedStyle(root).getPropertyValue(colours[name][0]).trim();
        if (isColour(value)) {
            return value.toLowerCase();
        }

        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 1;
        const context = canvas.getContext('2d');
        if (!context) {
            return '#000000';
        }

        context.fillStyle = value;
        context.fillRect(0, 0, 1, 1);
        return '#' + Array.from(context.getImageData(0, 0, 1, 1).data.slice(0, 3), channel => {
            return channel.toString(16).padStart(2, '0');
        }).join('');
    }

    function set(name, value) {
        const setting = settings.get(name);
        if (!setting || !isValid(setting, value)) return false;
        preferences.values[name] = value;
        savePreferences({ [name]: value });

        return true;
    }

    function setColour(name, value) {
        if (!Object.hasOwn(colours, name) || !isColour(value)) return;
        const scheme = activeScheme();
        preferences.palettes = {
            ...preferences.palettes,
            [scheme]: { ...preferences.palettes[scheme], [name]: value.toLowerCase() },
        };
        savePreferences({ [paletteKey]: preferences.palettes });
    }

    function setPalette(value) {
        if (!palettes.includes(value)) return;
        // A named palette replaces a custom accent for the current colour mode.
        const scheme = activeScheme();
        const { accent, ...rest } = preferences.palettes[scheme] ?? {};
        preferences.palettes = { ...preferences.palettes, [scheme]: rest };
        preferences.palette = value;
        savePreferences({ palette: value, [paletteKey]: preferences.palettes });
    }

    function setStock(low, high) {
        const stock = { low, high };
        if (validStock(stock)) {
            preferences.stock = stock;
            savePreferences({ stock });
        }
    }

    // Reset forgets every saved choice, so later changes to the defaults reach this admin too.
    function reset() {
        const saved = readSavedPreferences() ?? {};
        [...settings.keys(), 'palette', 'stock', paletteKey].forEach(name => delete saved[name]);
        writeSavedPreferences(saved);
        preferences = readPreferences();
        applyPreferences();
    }

    const api = {
        define(name, definition) {
            if (!define(name, definition)) return false;
            preferences.values[name] = readValue(name, readSavedPreferences());
            applyPreferences();

            return true;
        },
        get(name) {
            return settings.has(name) ? preferences.values[name] : undefined;
        },
        set,
        defaultOf(name) {
            return settings.get(name)?.default;
        },
        get scheme() {
            return preferences.values.scheme;
        },
        get activeScheme() {
            return activeScheme();
        },
        get navigation() {
            return preferences.values.navigation;
        },
        get stock() {
            return { ...preferences.stock };
        },
        get compatibilityStyles() {
            return preferences.values.compatibilityStyles;
        },
        // The palette in use: the person's choice, else the edition's starting palette.
        get palette() {
            return preferences.palette ?? ({ enterprise: 'plum', trade: 'pine' }[root.dataset.theme] || 'cosmos');
        },
        get palettes() {
            return [...palettes];
        },
        // A custom accent for the current colour mode replaces the named palette.
        get customAccent() {
            return isColour(preferences.palettes[activeScheme()]?.accent);
        },
        get reducedMotion() {
            const motion = preferences.values.motion;
            return motion === 'reduced' || (motion === 'system' && systemReducedMotion.matches);
        },
        contrast,
        readableInk,
        getColour,
        isColour,
        setScheme: value => set('scheme', value),
        setNavigation: value => set('navigation', value),
        setCompatibilityStyles: enabled => set('compatibilityStyles', enabled),
        setColour,
        setPalette,
        setStock,
        reset,
    };
    window.hyvaAdminAppearance = api;

    window.addEventListener('storage', event => {
        if (!storageKey || event.key !== storageKey) return;
        preferences = readPreferences();
        applyPreferences();
    });
    colourMode.addEventListener('change', applyPreferences);
    applyPreferences();
})();
