/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const root = document.documentElement;
    const scope = document.querySelector('meta[name="hyva-admin-appearance-scope"]')?.content;
    const storageKey = scope ? `hyva-admin:appearance:${scope}` : null;
    const workspace = document.querySelector('meta[name="hyva-admin-appearance-workspace"]')?.content;
    const paletteKey = workspace ? `palettes:${workspace}` : 'palettes';
    if (workspace) root.dataset.appearanceWorkspace = workspace;
    const colourMode = window.matchMedia('(prefers-color-scheme: dark)');
    const defaultStock = { low: 5, high: 100 };
    const defaults = {
        scheme: 'system', navigation: 'tree', palettes: {}, stock: defaultStock, compatibilityStyles: true,
        palette: null, surroundings: 'soft', density: 'comfortable', motion: 'system',
        contrast: false, switchIcons: false, underlineLinks: false,
        composer: true, composerPosition: 'centre', composerTucked: false,
    };
    const schemes = ['system', 'light', 'dark'];
    const navigationModels = ['tree', 'adaptive'];
    // Each edition starts on its own palette; a person's choice replaces it (Custom is the accent colour below).
    const palettes = ['cosmos', 'plum', 'pine', 'blossom', 'graphite'];
    const choices = {
        surroundings: ['light', 'soft', 'deep'],
        density: ['comfortable', 'compact'],
        motion: ['system', 'full', 'reduced'],
        composerPosition: ['centre', 'corner'],
    };
    const switches = ['contrast', 'switchIcons', 'underlineLinks', 'composer', 'composerTucked'];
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
    const isColour = value => typeof value === 'string' && /^#[a-f0-9]{6}$/i.test(value);
    const validStock = stock => Number.isFinite(stock?.low) && Number.isFinite(stock?.high)
        && stock.low >= 0 && stock.low < stock.high;

    function readSavedPreferences() {
        try {
            return storageKey ? JSON.parse(window.localStorage.getItem(storageKey)) : null;
        } catch {
            return null;
        }
    }

    function readPreferences() {
        const saved = readSavedPreferences();
        return {
            scheme: schemes.includes(saved?.scheme) ? saved.scheme : defaults.scheme,
            navigation: navigationModels.includes(saved?.navigation) ? saved.navigation : defaults.navigation,
            palettes: saved?.[paletteKey] ?? {},
            stock: validStock(saved?.stock) ? saved.stock : defaultStock,
            compatibilityStyles: saved?.compatibilityStyles !== false,
            palette: palettes.includes(saved?.palette) ? saved.palette : defaults.palette,
            ...Object.fromEntries(Object.entries(choices).map(([name, values]) => [
                name, values.includes(saved?.[name]) ? saved[name] : defaults[name],
            ])),
            ...Object.fromEntries(switches.map(name => [name, typeof saved?.[name] === 'boolean' ? saved[name] : defaults[name]])),
        };
    }

    let preferences = readPreferences();

    function activeScheme() {
        return preferences.scheme === 'system' ? (colourMode.matches ? 'dark' : 'light') : preferences.scheme;
    }

    function readableInk(colour) {
        const [red, green, blue] = colour.slice(1).match(/../g).map(component => {
            const channel = parseInt(component, 16) / 255;
            return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
        });
        const luminance = red * 0.2126 + green * 0.7152 + blue * 0.0722;
        const blackContrast = (luminance + 0.05) / 0.05;
        const whiteContrast = 1.05 / (luminance + 0.05);

        return blackContrast >= whiteContrast ? '#000000' : '#ffffff';
    }

    function applyColour(name, colour) {
        const [background, ...dependentTokens] = colours[name];
        if (!isColour(colour)) {
            colours[name].forEach(token => root.style.removeProperty(token));
            return;
        }

        const ink = readableInk(colour);
        root.style.setProperty(background, colour);
        dependentTokens.forEach(token => root.style.setProperty(token, token === '--color-action' ? colour : ink));
        if (name === 'accent') {
            const shade = ink === '#ffffff' ? '#000000' : '#ffffff';
            root.style.setProperty('--color-action-highlight', `color-mix(in srgb, ${colour} 84%, ${shade})`);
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

    function applyPreferences() {
        const scheme = activeScheme();
        const palette = preferences.palettes[scheme] ?? {};
        root.dataset.appearance = scheme;
        root.dataset.navigationModel = preferences.navigation;
        root.toggleAttribute('data-compatibility-styles-disabled', !preferences.compatibilityStyles);
        setAttribute('palette', preferences.palette);
        setAttribute('surroundings', preferences.surroundings === defaults.surroundings ? null : preferences.surroundings);
        setAttribute('density', preferences.density === defaults.density ? null : preferences.density);
        setAttribute('motion', preferences.motion === defaults.motion ? null : preferences.motion);
        setAttribute('contrast', preferences.contrast ? 'more' : null);
        setAttribute('switch-icons', preferences.switchIcons ? '' : null);
        setAttribute('underline-links', preferences.underlineLinks ? '' : null);
        setAttribute('composer', preferences.composer ? preferences.composerPosition : 'off');
        Object.keys(colours).forEach(name => applyColour(name, palette[name]));
        const { low, high } = preferences.stock;
        if (root.dataset.stockLow !== String(low) || root.dataset.stockHigh !== String(high)) {
            root.dataset.stockLow = String(low);
            root.dataset.stockHigh = String(high);
            document.dispatchEvent(new CustomEvent('hyva:stock-thresholds', { detail: { low, high } }));
        }
        window.dispatchEvent(new Event('hyva-admin-appearance-change'));
    }

    function setAttribute(name, value) {
        if (value === null) {
            root.removeAttribute(`data-${name}`);
        } else if (root.getAttribute(`data-${name}`) !== value) {
            root.setAttribute(`data-${name}`, value);
        }
    }

    function savePreferences(changes) {
        try {
            if (storageKey) {
                window.localStorage.setItem(storageKey, JSON.stringify({ ...readSavedPreferences(), ...changes }));
            }
        } catch {
            // Apply preferences for the current page when storage is unavailable.
        }
        applyPreferences();
    }

    function getColour(name) {
        const value = getComputedStyle(root).getPropertyValue(colours[name][0]).trim();
        if (isColour(value)) {
            return value;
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

    window.hyvaAdminAppearance = {
        get scheme() {
            return preferences.scheme;
        },
        get navigation() {
            return preferences.navigation;
        },
        get stock() {
            return { ...preferences.stock };
        },
        get compatibilityStyles() {
            return preferences.compatibilityStyles;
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
        get(name) {
            return Object.hasOwn(choices, name) || switches.includes(name) ? preferences[name] : undefined;
        },
        set(name, value) {
            const valid = Object.hasOwn(choices, name) ? choices[name].includes(value)
                : switches.includes(name) && typeof value === 'boolean';
            if (valid) {
                preferences[name] = value;
                savePreferences({ [name]: value });
            }
        },
        setPalette(value) {
            if (palettes.includes(value)) {
                // A named palette replaces a custom accent for the current colour mode.
                const scheme = activeScheme();
                const { accent, ...rest } = preferences.palettes[scheme] ?? {};
                preferences.palettes = { ...preferences.palettes, [scheme]: rest };
                preferences.palette = value;
                savePreferences({ palette: value, [paletteKey]: preferences.palettes });
            }
        },
        getColour,
        setScheme(value) {
            if (schemes.includes(value)) {
                preferences.scheme = value;
                savePreferences({ scheme: value });
            }
        },
        setNavigation(value) {
            if (navigationModels.includes(value)) {
                preferences.navigation = value;
                savePreferences({ navigation: value });
            }
        },
        setColour(name, value) {
            if (Object.hasOwn(colours, name) && isColour(value)) {
                const scheme = activeScheme();
                preferences.palettes = {
                    ...preferences.palettes,
                    [scheme]: { ...preferences.palettes[scheme], [name]: value },
                };
                savePreferences({ [paletteKey]: preferences.palettes });
            }
        },
        setStock(low, high) {
            const stock = { low, high };
            if (validStock(stock)) {
                preferences.stock = stock;
                savePreferences({ stock });
            }
        },
        setCompatibilityStyles(enabled) {
            if (typeof enabled === 'boolean') {
                preferences.compatibilityStyles = enabled;
                savePreferences({ compatibilityStyles: enabled });
            }
        },
        reset() {
            preferences = { ...defaults };
            const { palettes: _, stock: __, ...rest } = defaults;
            savePreferences({ ...rest, [paletteKey]: defaults.palettes, stock: defaultStock });
        },
    };

    window.addEventListener('storage', event => {
        if (!storageKey || event.key !== storageKey) return;
        preferences = readPreferences();
        applyPreferences();
    });
    colourMode.addEventListener('change', applyPreferences);
    applyPreferences();
})();
