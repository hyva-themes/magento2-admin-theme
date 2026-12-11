/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Keyboard shortcuts: one registry and one keydown listener for the admin's shortcuts, and the admin's own keys.
 *
 * Shortcuts are declared in layout XML (Shortcut blocks in hyva_admin_shortcuts.xml, printed as JSON with the
 * dialog) or from a script with define(). A shortcut runs what a script registers with on(id, handler), else its
 * declared action (`click:<selector>`, `focus:<selector>`, `event:<name>`); with neither it is only listed, for keys
 * a widget handles itself. A handler that returns false hasn't handled the key, so the browser keeps it.
 *
 *   hyvaAdminShortcuts.on('global.composer', event => { ...; })       returns a function that removes the handler
 *   hyvaAdminShortcuts.define({ id, label, group, groupLabel, keys: ['Mod+E'], scope, when, dialogs, handler })
 *   hyvaAdminShortcuts.bindings(id)    the keys it has now, for this platform ([] when the admin turned it off)
 *   hyvaAdminShortcuts.text(combo)     '⌘K' on a Mac, 'Ctrl K' elsewhere; caps(), spoken() and aria() too
 *   hyvaAdminShortcuts.set(id, combo | null), reset(id), resetAll(), setSingleKeys(on), check(id, combo)
 *
 * A script that may run first queues itself: (window.hyvaAdminShortcuts ||= []).push(api => ...).
 *
 * Combinations are platform neutral (Mod is ⌘ on macOS and Ctrl elsewhere; see Model/Shortcuts/Grammar.php). Only
 * the admin's changes are stored, in the `shortcuts` user setting: { "<id>": "<combo>" | null, "@singleKeys": false }.
 *
 * Keys are left alone while the admin types in a field unless they hold Ctrl, ⌘ or Alt, during IME composition,
 * and while a dialog is open unless the shortcut says it works there (`dialogs`). Elements with
 * data-admin-shortcut="<id>" (and those matching a shortcut's `hint`) get its aria-keyshortcuts; a
 * data-admin-shortcut-keys="<id>" element shows its keys, and hides while it has none.
 *
 * The Keyboard shortcuts dialog's script (shortcuts-dialog.js) loads the first time the dialog is opened, with its
 * shortcut or a [data-admin-shortcuts-open] control; it then sets openDialog() here.
 */
(() => {
    'use strict';

    const queued = Array.isArray(window.hyvaAdminShortcuts) ? window.hyvaAdminShortcuts : [];
    const platform = navigator.userAgentData?.platform || navigator.platform || navigator.userAgent || '';
    const mac = /Mac|iPhone|iPad|iPod/i.test(platform);
    const windows = /Win/i.test(platform);
    const code = 'shortcuts';
    const SINGLE_KEYS = '@singleKeys';
    const MAX_ENTRIES = 200;
    const settings = window.hyvaAdminUserSettings?.has?.(code) ? window.hyvaAdminUserSettings : null;

    const MODIFIERS = ['Mod', 'Ctrl', 'Alt', 'Shift', 'Meta'];
    const COMBO = /^(?:Mod\+)?(?:Ctrl\+)?(?:Alt\+)?(?:Shift\+)?(?:Meta\+)?(?:[A-Z0-9]|F(?:[1-9]|1[0-9]|2[0-4])|Enter|Escape|Space|Tab|Backspace|Delete|Insert|Home|End|PageUp|PageDown|ArrowUp|ArrowDown|ArrowLeft|ArrowRight|ContextMenu|[\/\\,.;'\[\]\-=`])$/;
    const ID = /^[a-z][a-z0-9]*(?:[._-][a-z0-9]+){0,7}$/;
    const NAMED = ['Enter', 'Escape', 'Space', 'Tab', 'Backspace', 'Delete', 'Insert', 'Home', 'End', 'PageUp',
        'PageDown', 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'ContextMenu'];
    const PUNCTUATION = new Set(['/', '\\', ',', '.', ';', "'", '[', ']', '-', '=', '`']);
    const CODES = {
        Slash: '/', Backslash: '\\', Comma: ',', Period: '.', Semicolon: ';', Quote: "'", BracketLeft: '[',
        BracketRight: ']', Minus: '-', Equal: '=', Backquote: '`', Space: 'Space',
    };
    const ALIASES = { esc: 'Escape', del: 'Delete', up: 'ArrowUp', down: 'ArrowDown', left: 'ArrowLeft', right: 'ArrowRight',
        return: 'Enter', menu: 'ContextMenu', control: 'Ctrl', option: 'Alt' };
    const NOT_KEYS = new Set(['Shift', 'Control', 'Alt', 'Meta', 'AltGraph', 'CapsLock', 'OS', 'Fn', 'FnLock', 'Hyper',
        'Super', 'Symbol', 'Dead', 'Process', 'Unidentified', 'NumLock', 'ScrollLock']);

    // Kept by the browser or the system, or what moves around and operates controls: never offered.
    const RESERVED = new Set([
        'Mod+W', 'Mod+Shift+W', 'Mod+T', 'Mod+Shift+T', 'Mod+N', 'Mod+Shift+N', 'Mod+Q', 'Mod+Shift+Q', 'Mod+R',
        'Mod+Shift+R', 'Mod+L', 'Mod+C', 'Mod+V', 'Mod+X', 'Mod+A', 'Mod+Z', 'Mod+Shift+Z', 'Mod+Y', 'Mod+H', 'Mod+M',
        'Mod+0', 'Mod+1', 'Mod+2', 'Mod+3', 'Mod+4', 'Mod+5', 'Mod+6', 'Mod+7', 'Mod+8', 'Mod+9', 'Mod+=', 'Mod+-',
        'Mod+Shift+=', 'Mod+Tab', 'Mod+Shift+Tab', 'Ctrl+Tab', 'Ctrl+Shift+Tab', 'Mod+[', 'Mod+]', 'Mod+`',
        'Mod+Space', 'Ctrl+Space', 'Mod+Alt+Space', 'Mod+Shift+Delete', 'Mod+Shift+I', 'Mod+Shift+J', 'Mod+Shift+C',
        'Mod+Alt+I', 'Mod+Alt+J', 'Mod+Alt+C', 'Mod+Shift+3', 'Mod+Shift+4', 'Mod+Shift+5', 'Alt+F4', 'Alt+Tab',
        'Alt+ArrowLeft', 'Alt+ArrowRight', 'Alt+Home', 'Alt+D', 'F5', 'Mod+F5', 'Shift+F5', 'F6', 'F11', 'F12',
        'Mod+ArrowLeft', 'Mod+ArrowRight', 'Mod+ArrowUp', 'Mod+ArrowDown', 'Ctrl+ArrowLeft', 'Ctrl+ArrowRight',
        'Ctrl+ArrowUp', 'Ctrl+ArrowDown',
    ]);
    const OPERATING = new Set(['Tab', 'Escape', 'Enter', 'Space', 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight',
        'Home', 'End', 'PageUp', 'PageDown', 'Backspace', 'Delete']);
    // Browser shortcuts an admin may give away on admin pages, once they're told.
    const BROWSER = new Set(['Mod+F', 'Mod+G', 'Mod+Shift+G', 'Mod+P', 'Mod+D', 'Mod+S', 'Mod+O', 'Mod+U', 'Mod+E',
        'Mod+B', 'Mod+I', 'Mod+K', 'Mod+J', 'Mod+Shift+B', 'Mod+Shift+O', 'Mod+Shift+A', 'Mod+Shift+Delete', 'F1', 'F3',
        'F7', 'Alt+F', 'Alt+E']);

    const shortcuts = new Map();
    const groups = new Map();
    const handlers = new Map();
    let byCombo = new Map();
    let overrides = {};
    let singleKeys = true;
    let held = null;
    let version = 0;
    let labels = {};

    const isObject = value => value !== null && typeof value === 'object' && !Array.isArray(value);

    /* ---------- Combinations ---------- */

    // A loosely written combination ('shift+mod+k', 'Control+Esc') in its stored form, or null.
    function normalise(combo) {
        if (typeof combo !== 'string' || combo.trim() === '' || combo.length > 64) return null;
        const parts = combo.trim().split('+');
        let key = parts.pop().trim();
        const pressed = new Set();
        for (const part of parts) {
            const word = part.trim().toLowerCase();
            const name = ALIASES[word] ?? MODIFIERS.find(modifier => modifier.toLowerCase() === word);
            if (!MODIFIERS.includes(name) || pressed.has(name)) return null;
            pressed.add(name);
        }
        const lower = key.toLowerCase();
        if (key.length === 1) key = key.toUpperCase();
        else if (ALIASES[lower] && !MODIFIERS.includes(ALIASES[lower])) key = ALIASES[lower];
        else if (/^f[1-9][0-9]?$/.test(lower)) key = 'F' + lower.slice(1);
        else key = NAMED.find(name => name.toLowerCase() === lower) ?? key;
        const result = [...MODIFIERS.filter(name => pressed.has(name)), key].join('+');

        return COMBO.test(result) ? result : null;
    }

    const split = combo => {
        const parts = combo.split('+');
        const key = parts.pop();
        return { modifiers: new Set(parts), key };
    };

    // The combination this platform sees: Ctrl is Mod off a Mac, and Meta is Mod on one.
    function resolve(combo) {
        const { modifiers, key } = split(combo);
        if (!mac && modifiers.delete('Ctrl')) modifiers.add('Mod');
        if (mac && modifiers.delete('Meta')) modifiers.add('Mod');

        return [...MODIFIERS.filter(name => modifiers.has(name)), key].join('+');
    }

    const hasCommand = combo => /(^|\+)(Mod|Ctrl|Alt|Meta)\+/.test(combo);
    // A letter, digit or punctuation key, with or without Shift: what WCAG 2.1.4 lets an admin turn off.
    const isSingleKey = combo => !hasCommand(combo) && /^(?:Shift\+)?(?:[A-Z0-9]|[\/\\,.;'\[\]\-=`])$/.test(combo);

    function keyOf(event) {
        const { key = '', code: physical = '' } = event;
        if (!key || NOT_KEYS.has(key)) return null;
        if (key === '?') return { name: '/', shift: true };
        if (/^[a-z]$/i.test(key)) return { name: key.toUpperCase() };
        // A symbol the layout types (Shift included, as for / on a German keyboard) is that symbol.
        if (PUNCTUATION.has(key) && !event.altKey) return { name: key, shift: false };
        // Alt on a Mac and non-Latin layouts type other letters: fall back to the key's place.
        if (/^Key[A-Z]$/.test(physical)) return { name: physical.slice(3) };
        if (/^(?:Digit|Numpad)[0-9]$/.test(physical)) return { name: physical.slice(-1) };
        if (/^[0-9]$/.test(key)) return { name: key };
        if (key === ' ') return { name: 'Space' };
        if (/^F(?:[1-9]|1[0-9]|2[0-4])$/.test(key)) return { name: key };
        if (NAMED.includes(key)) return { name: key };
        if (CODES[physical]) return { name: CODES[physical] };
        return null;
    }

    // The pressed keys as a stored combination for this platform, or null for a key that can't be one.
    function comboFromEvent(event) {
        const key = keyOf(event);
        if (!key) return null;
        const altGraph = event.getModifierState?.('AltGraph') === true;
        const on = {
            Mod: mac ? event.metaKey : event.ctrlKey && !altGraph,
            Ctrl: mac && event.ctrlKey,
            Alt: event.altKey && !altGraph,
            Shift: key.shift ?? event.shiftKey,
            Meta: !mac && event.metaKey,
        };

        return [...MODIFIERS.filter(name => on[name]), key.name].join('+');
    }

    /* ---------- How a combination reads ---------- */

    const MAC_MODIFIERS = { Ctrl: '⌃', Alt: '⌥', Shift: '⇧', Mod: '⌘', Meta: '⌘' };
    const MAC_ORDER = ['Ctrl', 'Alt', 'Shift', 'Mod', 'Meta'];
    const KEY_CAPS = {
        ArrowUp: '↑', ArrowDown: '↓', ArrowLeft: '←', ArrowRight: '→', Enter: '↵', Escape: 'Esc',
        Backspace: mac ? '⌫' : 'Backspace', Delete: mac ? '⌦' : 'Delete', Tab: mac ? '⇥' : 'Tab', PageUp: 'Page Up',
        PageDown: 'Page Down', ContextMenu: 'Menu', Space: 'Space', Insert: 'Insert', Home: 'Home', End: 'End',
    };
    const SPOKEN_KEYS = {
        ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'left', ArrowRight: 'right', Enter: 'enter', Escape: 'escape',
        Backspace: 'backspace', Delete: 'delete', Tab: 'tab', PageUp: 'pageUp', PageDown: 'pageDown', Space: 'space',
        Home: 'home', End: 'end', Insert: 'insert', ContextMenu: 'menu', '/': 'slash', '?': 'questionMark',
        '.': 'period', ',': 'comma', '-': 'minus', '=': 'equals',
    };
    const label = (name, fallback) => labels[name] || fallback;

    // Each key cap of a combination, in this platform's order and symbols.
    function caps(combo) {
        combo = resolve(combo);
        if (combo === 'Shift+/') return ['?'];
        const { modifiers, key } = split(combo);
        const names = mac ? MAC_ORDER.filter(name => modifiers.has(name)).map(name => MAC_MODIFIERS[name])
            : MODIFIERS.filter(name => modifiers.has(name)).map(name => (
                name === 'Mod' || name === 'Ctrl' ? 'Ctrl' : name === 'Meta' ? (windows ? 'Win' : 'Super') : name));

        return [...names, KEY_CAPS[key] ?? key];
    }

    // One line: '⌘K' on a Mac, 'Ctrl K' elsewhere.
    function text(combo) {
        return caps(combo).join(mac ? '' : ' ');
    }

    // For screen readers: 'Command K', 'Ctrl Shift slash'.
    function spoken(combo) {
        combo = resolve(combo);
        if (combo === 'Shift+/') return label('questionMark', '?');
        const { modifiers, key } = split(combo);
        const words = {
            Mod: mac ? label('command', 'Command') : label('ctrl', 'Ctrl'), Ctrl: label('control', 'Control'),
            Alt: mac ? label('option', 'Option') : label('alt', 'Alt'), Shift: label('shift', 'Shift'),
            Meta: windows ? label('windows', 'Windows') : label('super', 'Super'),
        };
        const order = mac ? MAC_ORDER : MODIFIERS;

        return [...order.filter(name => modifiers.has(name)).map(name => words[name]),
            SPOKEN_KEYS[key] ? label(SPOKEN_KEYS[key], key) : key].join(' ');
    }

    // aria-keyshortcuts: 'Meta+K' on a Mac, 'Control+K' elsewhere.
    function aria(combo) {
        combo = resolve(combo);
        if (combo === 'Shift+/') return 'Shift+?';
        const { modifiers, key } = split(combo);
        const names = { Mod: mac ? 'Meta' : 'Control', Ctrl: 'Control', Alt: 'Alt', Shift: 'Shift', Meta: 'Meta' };

        return [...MODIFIERS.filter(name => modifiers.has(name)).map(name => names[name]), key].join('+');
    }

    /* ---------- Registry ---------- */

    function define(definition, quiet = false) {
        if (!isObject(definition) || typeof definition.id !== 'string' || !ID.test(definition.id)
            || definition.id.length > 64) {
            console.warn('Keyboard shortcut left out: its id must be lowercase words joined by dots, dashes or underscores.');
            return false;
        }
        const id = definition.id;
        if (shortcuts.has(id)) {
            console.warn(`Keyboard shortcut "${id}" is already defined.`);
            return false;
        }
        const rawKeys = typeof definition.keys === 'string' ? definition.keys.split(/\s+/) : definition.keys ?? [];
        const keys = [...new Set((Array.isArray(rawKeys) ? rawKeys : []).filter(Boolean).map(normalise))];
        if (keys.includes(null) || typeof definition.label !== 'string' || !definition.label.trim()) {
            console.warn(`Keyboard shortcut "${id}" left out: it needs a label and valid keys.`);
            return false;
        }
        const group = typeof definition.group === 'string' && definition.group ? definition.group : 'global';
        if (!groups.has(group)) groups.set(group, String(definition.groupLabel || group));
        shortcuts.set(id, {
            id,
            label: definition.label.trim(),
            description: typeof definition.description === 'string' ? definition.description : '',
            group,
            keys,
            rebindable: definition.rebindable !== false,
            scope: definition.scope === 'page' ? 'page' : 'global',
            when: typeof definition.when === 'string' ? definition.when : '',
            action: typeof definition.action === 'string' ? definition.action : '',
            hint: typeof definition.hint === 'string' ? definition.hint : '',
            dialogs: definition.dialogs === true,
        });
        if (typeof definition.handler === 'function') on(id, definition.handler);
        if (!quiet) changed('define');

        return true;
    }

    function on(id, handler) {
        if (typeof handler !== 'function') return () => {};
        if (!handlers.has(id)) handlers.set(id, []);
        handlers.get(id).push(handler);

        return () => {
            const list = handlers.get(id) ?? [];
            if (list.includes(handler)) list.splice(list.indexOf(handler), 1);
        };
    }

    const defaults = id => (shortcuts.get(id)?.keys ?? []).map(resolve);
    const isOverridden = id => Boolean(shortcuts.get(id)?.rebindable) && Object.hasOwn(overrides, id);

    // The keys a shortcut has, for this platform: the admin's own or the defaults.
    function bindings(id) {
        if (!shortcuts.has(id)) return [];
        if (isOverridden(id)) return overrides[id] ? [resolve(overrides[id])] : [];

        return [...new Set(defaults(id))];
    }

    // The keys that work right now: single-key shortcuts drop out while they're turned off.
    function activeBindings(id) {
        return bindings(id).filter(combo => singleKeys || !isSingleKey(combo));
    }

    function rebuild() {
        const map = new Map();
        // Shortcuts of the page go first, so one that only applies here wins over a global one on the same keys.
        const ordered = [...shortcuts.values()].sort((first, second) => (first.scope === 'page' ? 0 : 1) - (second.scope === 'page' ? 0 : 1));
        for (const shortcut of ordered) {
            for (const combo of activeBindings(shortcut.id)) {
                if (!map.has(combo)) map.set(combo, []);
                map.get(combo).push(shortcut.id);
            }
        }
        byCombo = map;
    }

    /* ---------- Keys shown on the page ---------- */

    function selectAll(root, selector) {
        try {
            return [...root.querySelectorAll(selector)];
        } catch {
            return [];
        }
    }

    function syncHints(root = document) {
        for (const shortcut of shortcuts.values()) {
            const combos = activeBindings(shortcut.id);
            const value = combos.map(aria).join(' ');
            const id = CSS.escape(shortcut.id);
            const marked = selectAll(root, `[data-admin-shortcut="${id}"]`);
            const targets = new Set([...marked, ...(shortcut.hint ? selectAll(root, shortcut.hint) : [])]);
            targets.forEach(element => {
                if (value) element.setAttribute('aria-keyshortcuts', value);
                else element.removeAttribute('aria-keyshortcuts');
            });
            // A tooltip says the keys after what the control does.
            marked.filter(element => element.hasAttribute('data-admin-tooltip')).forEach(element => {
                element.dataset.adminShortcutTooltip ??= element.dataset.adminTooltip || element.getAttribute('aria-label') || '';
                const base = element.dataset.adminShortcutTooltip;
                element.dataset.adminTooltip = base && combos.length ? `${base} (${text(combos[0])})` : base;
            });
            selectAll(root, `[data-admin-shortcut-keys="${id}"]`).forEach(element => {
                element.textContent = combos.length ? text(combos[0]) : '';
                element.hidden = !combos.length;
            });
        }
    }

    function changed(source) {
        version++;
        rebuild();
        syncHints();
        window.dispatchEvent(new CustomEvent('hyva-admin-shortcuts-change', { detail: { source } }));
    }

    /* ---------- The admin's changes ---------- */

    function read(value) {
        overrides = {};
        singleKeys = true;
        if (!isObject(value)) return;
        Object.entries(value).slice(0, MAX_ENTRIES).forEach(([id, combo]) => {
            if (id === SINGLE_KEYS) singleKeys = combo !== false;
            else if (ID.test(id) && (combo === null || (typeof combo === 'string' && COMBO.test(combo)))) overrides[id] = combo;
        });
    }

    function write(nextOverrides, nextSingleKeys) {
        const value = { ...nextOverrides };
        if (!nextSingleKeys) value[SINGLE_KEYS] = false;
        read(value);
        if (settings) {
            if (Object.keys(value).length) settings.set(code, value);
            else settings.delete(code);
        }
        changed('local');
    }

    /*
     * Changes several shortcuts at once (a swap): id => combo, null to turn it off, or undefined for its default.
     * Shortcuts that can't be rebound are skipped; returns whether anything was saved.
     */
    function update(changes) {
        const next = { ...overrides };
        let any = false;
        for (const [id, combo] of Object.entries(changes)) {
            const shortcut = shortcuts.get(id);
            if (!shortcut?.rebindable) continue;
            if (combo === undefined) {
                delete next[id];
            } else if (combo === null) {
                if (shortcut.keys.length) next[id] = null;
                else delete next[id];
            } else {
                const value = normalise(combo);
                if (!value) continue;
                // Back to its only default: nothing to keep.
                const back = shortcut.keys.length === 1 && resolve(shortcut.keys[0]) === resolve(value);
                if (back) delete next[id];
                else next[id] = value;
            }
            any = true;
        }
        if (any) write(next, singleKeys);

        return any;
    }

    // What choosing these keys for a shortcut would mean: a problem that rules it out, or what to ask first.
    function check(id, combo) {
        const value = normalise(combo);
        if (!value) return { combo: null, problem: 'invalid', conflicts: [], shared: [], warning: null };
        const resolved = resolve(value);
        const { key } = split(resolved);
        let problem = null;
        if (!hasCommand(resolved) && OPERATING.has(key)) problem = 'operating';
        else if (RESERVED.has(resolved)) problem = 'reserved';
        const conflicts = [];
        const shared = [];
        for (const other of shortcuts.values()) {
            if (other.id !== id && bindings(other.id).includes(resolved)) (other.rebindable ? conflicts : shared).push(other.id);
        }
        const declared = [...shortcuts.values()].some(shortcut => shortcut.keys.map(resolve).includes(resolved));
        let warning = null;
        if (isSingleKey(resolved) && shortcuts.get(id)?.scope !== 'page') warning = 'single';
        else if (BROWSER.has(resolved) && !declared) warning = 'browser';

        return { combo: value, problem, conflicts, shared, warning };
    }

    /* ---------- Dispatching ---------- */

    function isTyping(target) {
        if (!(target instanceof Element)) return false;
        if (target.isContentEditable || target.closest('[contenteditable=""], [contenteditable="true"]')) return true;
        if (target instanceof HTMLTextAreaElement || target instanceof HTMLSelectElement) return true;

        return target instanceof HTMLInputElement
            && !['checkbox', 'radio', 'button', 'submit', 'reset', 'range', 'color', 'file', 'image'].includes(target.type);
    }

    const shown = element => element.getClientRects().length > 0 && !element.closest('[hidden], [inert]');
    const usable = element => shown(element) && !element.disabled && element.getAttribute('aria-disabled') !== 'true';

    function perform(shortcut, event) {
        const list = handlers.get(shortcut.id) ?? [];
        // The most recently registered handler goes first; one that returns false passes the key on.
        for (const handler of [...list].reverse()) {
            try {
                if (handler(event, shortcut) !== false) return true;
            } catch (error) {
                console.error(error);
                return true;
            }
        }
        if (list.length) return false;
        const [, type, target] = /^(click|focus|event):([\s\S]+)$/.exec(shortcut.action) ?? [];
        if (type === 'event') {
            return !document.dispatchEvent(new CustomEvent(target, { cancelable: true, detail: { id: shortcut.id, event } }));
        }
        const element = type ? selectAll(document, target).find(usable) : null;
        if (!element) return false;
        if (type === 'click') {
            element.click();
        } else {
            element.focus();
            if (typeof element.select === 'function' && isTyping(element)) element.select();
        }

        return true;
    }

    document.addEventListener('keydown', event => {
        if (event.isComposing || event.keyCode === 229 || event.defaultPrevented) return;
        const combo = comboFromEvent(event);
        const ids = combo ? byCombo.get(combo) : null;
        if (!ids) return;
        // Holding the keys down repeats nothing, and keeps the browser's own shortcut away too.
        if (event.repeat) {
            if (held === combo) event.preventDefault();
            return;
        }
        if (isTyping(event.target) && !hasCommand(combo) && !/^F\d+$/.test(split(combo).key)) return;
        const dialogOpen = Boolean(document.querySelector('dialog[open]'));
        for (const id of ids) {
            const shortcut = shortcuts.get(id);
            if (!shortcut || (!handlers.get(id)?.length && !shortcut.action)) continue;
            if (dialogOpen && !shortcut.dialogs) continue;
            if (shortcut.when && !selectAll(document, shortcut.when).some(shown)) continue;
            if (perform(shortcut, event)) {
                event.preventDefault();
                held = combo;
                return;
            }
        }
    });
    document.addEventListener('keyup', () => { held = null; });
    window.addEventListener('blur', () => { held = null; });

    /* ---------- Start ---------- */

    let registry = null;
    try {
        registry = JSON.parse(document.getElementById('hyva-admin-shortcuts-registry')?.textContent || 'null');
    } catch {
        // Scripts can still define their own shortcuts.
    }
    if (isObject(registry)) {
        labels = isObject(registry.labels) ? registry.labels : {};
        (Array.isArray(registry.groups) ? registry.groups : []).forEach(group => {
            if (isObject(group) && typeof group.id === 'string') groups.set(group.id, String(group.label ?? group.id));
        });
        (Array.isArray(registry.shortcuts) ? registry.shortcuts : []).forEach(definition => define(definition, true));
    }
    read(settings?.get(code));
    settings?.onChange(code, value => {
        read(value);
        changed('settings');
    });

    const api = {
        mac,
        define,
        on,
        get: id => (shortcuts.has(id) ? { ...shortcuts.get(id), keys: [...shortcuts.get(id).keys] } : null),
        list: () => [...shortcuts.keys()].map(id => api.get(id)),
        groups: () => [...groups].map(([id, name]) => ({ id, label: name })),
        bindings,
        activeBindings,
        defaults,
        isOverridden,
        set: (id, combo) => update({ [id]: combo }),
        reset: id => update({ [id]: undefined }),
        resetAll: () => write({}, true),
        update,
        check,
        get singleKeys() {
            return singleKeys;
        },
        setSingleKeys: value => write(overrides, Boolean(value)),
        get version() {
            return version;
        },
        isSingleKey: combo => isSingleKey(resolve(combo)),
        normalise,
        resolve,
        comboFromEvent,
        caps,
        text,
        spoken,
        aria,
        label,
        syncHints,
        // Queued callbacks and late ones alike get the API.
        push(callback) {
            try {
                callback(api);
            } catch (error) {
                console.error(error);
            }
        },
    };
    window.hyvaAdminShortcuts = api;

    /* ---------- The Keyboard shortcuts dialog, loaded the first time it opens ---------- */

    const dialog = document.querySelector('[data-shortcuts-dialog]');
    let dialogScript = null;

    function showError(text) {
        const host = document.querySelector('.ha-page-messages');
        if (!host) return;
        const message = document.createElement('div');
        message.className = 'message message-error error';
        message.setAttribute('role', 'alert');
        message.append(document.createElement('div'));
        message.firstChild.textContent = text;
        host.prepend(message);
    }

    // shortcuts-dialog.js sets api.openDialog when it runs; its URL comes from the page, never from this script's.
    function loadDialog() {
        if (typeof api.openDialog === 'function') return Promise.resolve();
        dialogScript ??= new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = dialog.dataset.shortcutsScript || '';
            script.addEventListener('load', () => (typeof api.openDialog === 'function' ? resolve() : reject(new Error('The keyboard shortcuts dialog did not start.'))), { once: true });
            script.addEventListener('error', () => {
                script.remove();
                reject(new Error(`The keyboard shortcuts dialog could not be loaded from ${script.src}.`));
            }, { once: true });
            document.head.append(script);
        }).catch(error => {
            // The next try loads it again.
            dialogScript = null;
            throw error;
        });

        return dialogScript;
    }

    function openDialog() {
        if (dialogScript && typeof api.openDialog !== 'function') return;
        loadDialog().then(() => api.openDialog(), error => {
            console.error(error);
            showError(label('dialogFailed', 'The keyboard shortcuts couldn’t be opened. Reload the page and try again.'));
        });
    }

    if (dialog) {
        on('global.shortcuts', () => {
            if (document.querySelector('dialog[open]')) return false;
            openDialog();
            return true;
        });
        document.addEventListener('click', event => {
            if (!event.target.closest?.('[data-admin-shortcuts-open]')) return;
            event.preventDefault();
            openDialog();
        });
    }

    rebuild();
    syncHints();
    queued.forEach(callback => typeof callback === 'function' && api.push(callback));
})();
