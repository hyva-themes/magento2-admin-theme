/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The Appearance dialog: its tabs, and every control in it bound to hyvaAdminAppearance (appearance.js).
 *
 * A control saves itself when it carries data-appearance-setting and is named for a setting: a checkbox for a
 * switch, radios for a choice, a range for a range. A block with data-appearance-depends="<setting>" greys out
 * (its controls disabled) while that switch is off. Modules need no script of their own for either.
 *
 * shell.js (openAppearance) loads this script the first time the dialog opens; openDialog() syncs every control
 * with the saved settings before it shows the dialog.
 */
(() => {
    const appearance = window.hyvaAdminAppearance;
    const dialog = document.querySelector('[data-appearance-dialog]');
    if (!appearance || !dialog) return;

    const tablist = dialog.querySelector('[data-appearance-tabs]');
    const tabs = [...dialog.querySelectorAll('[data-appearance-tab]')];
    const pane = dialog.querySelector('[data-appearance-pane]');
    // Below 40rem the tabs are a strip across the top of the drawer.
    const narrow = window.matchMedia('(max-width: 39.999rem)');
    const systemReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const surroundingsSnap = 5;
    const minimumContrast = 4.5;
    let probe = null;

    const panelOf = tab => document.getElementById(tab.getAttribute('aria-controls'));
    const isEditing = input => document.activeElement === input && ['text', 'number', 'search'].includes(input.type);

    // Any CSS colour (rgb(), oklab(), color-mix()) as #rrggbb, through a 1px canvas.
    function toHex(colour) {
        if (appearance.isColour(colour)) return colour.toLowerCase();
        probe ??= document.createElement('canvas').getContext('2d', { willReadFrequently: true });
        if (!probe) return '#000000';
        probe.clearRect(0, 0, 1, 1);
        probe.fillStyle = '#000';
        probe.fillStyle = colour;
        probe.fillRect(0, 0, 1, 1);

        return '#' + Array.from(probe.getImageData(0, 0, 1, 1).data.slice(0, 3),
            channel => channel.toString(16).padStart(2, '0')).join('');
    }

    /* ---------- Tabs ---------- */

    function selectTab(tab, focus = false) {
        if (!tab) return;
        tabs.forEach(other => {
            const selected = other === tab;
            other.setAttribute('aria-selected', String(selected));
            other.tabIndex = selected ? 0 : -1;
            const panel = panelOf(other);
            if (panel) panel.hidden = !selected;
        });
        if (focus) tab.focus();
        tab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        if (pane) pane.scrollTop = 0;
        // Opening Accessibility shows what each kind of motion looks like, unless motion is reduced.
        if (panelOf(tab)?.querySelector('[data-motion-preview]') && !appearance.reducedMotion) playMotion();
    }

    function orientTabs() {
        tablist?.setAttribute('aria-orientation', narrow.matches ? 'horizontal' : 'vertical');
    }

    tablist?.addEventListener('keydown', event => {
        const index = tabs.indexOf(event.target.closest('[data-appearance-tab]'));
        if (index < 0) return;
        const rtl = getComputedStyle(tablist).direction === 'rtl';
        const step = {
            ArrowDown: 1,
            ArrowUp: -1,
            ArrowRight: rtl ? -1 : 1,
            ArrowLeft: rtl ? 1 : -1,
        }[event.key];
        let next = null;
        if (step) next = tabs[(index + step + tabs.length) % tabs.length];
        if (event.key === 'Home') next = tabs[0];
        if (event.key === 'End') next = tabs[tabs.length - 1];
        if (!next) return;
        event.preventDefault();
        selectTab(next, true);
    });

    /* ---------- Reading the settings into the controls ---------- */

    function rangeText(input, value) {
        let labels = [];
        try {
            labels = JSON.parse(input.dataset.labels || '[]');
        } catch {
            // Without labels the slider reads its number.
        }
        if (value === 50 && input.dataset.defaultLabel) return input.dataset.defaultLabel;
        if (labels.length !== 3) return String(value);
        const label = value <= 25 ? labels[0] : value < 75 ? labels[1] : labels[2];

        return `${label} (${value})`;
    }

    function syncSetting(input) {
        const value = appearance.get(input.name);
        if (value === undefined) return;
        if (input.type === 'checkbox') {
            input.checked = value === true;
        } else if (input.type === 'radio') {
            input.checked = input.value === String(value);
        } else if (input.type === 'range') {
            if (document.activeElement !== input) input.value = String(value);
            input.setAttribute('aria-valuetext', rangeText(input, Number(input.value)));
            dialog.querySelectorAll(`[data-${input.name}-stop]`).forEach(stop => {
                stop.toggleAttribute('data-current', Number(stop.getAttribute(`data-${input.name}-stop`)) === value);
            });
        }
    }

    function syncDepends() {
        dialog.querySelectorAll('[data-appearance-depends]').forEach(group => {
            const off = !appearance.get(group.dataset.appearanceDepends);
            group.toggleAttribute('data-off', off);
            const controls = group.matches('input, button, select, textarea') ? [group]
                : group.querySelectorAll('input, button, select, textarea');
            controls.forEach(control => { control.disabled = off; });
        });
    }

    function syncPalette() {
        const custom = appearance.customAccent;
        let name = '';
        dialog.querySelectorAll('[data-appearance-palette]').forEach(input => {
            input.checked = custom ? input.value === 'custom' : input.value === appearance.palette;
            input.closest('label')?.toggleAttribute('data-checked', input.checked);
            if (input.checked) name = input.getAttribute('aria-label') ?? '';
        });
        const label = dialog.querySelector('[data-palette-name]');
        if (label) label.textContent = name;
        const panel = dialog.querySelector('[data-appearance-custom]');
        if (panel) panel.hidden = !custom;
        const hex = dialog.querySelector('[data-appearance-hex]');
        if (hex && !isEditing(hex)) hex.value = appearance.getColour('accent').slice(1).toUpperCase();
        if (custom) checkContrast();
    }

    // How a button and a link in the custom accent read on the page around them.
    function checkContrast() {
        const panel = dialog.querySelector('[data-appearance-custom]');
        const labels = panel?.querySelector('[data-contrast-labels]');
        if (!labels) return;
        // From the values, not the rendered sample, which may still be fading to the new colour.
        const accent = appearance.getColour('accent');
        const surface = toHex(getComputedStyle(panel).backgroundColor);
        const ratios = {
            button: appearance.contrast(accent, appearance.readableInk(accent)),
            link: appearance.contrast(accent, surface),
        };
        Object.entries(ratios).forEach(([kind, ratio]) => {
            const pass = ratio >= minimumContrast;
            const badge = labels.querySelector(`[data-contrast-badge="${kind}"]`);
            if (badge) {
                badge.dataset.level = pass ? 'pass' : 'fail';
                badge.textContent = pass ? labels.dataset.pass : labels.dataset.fail;
            }
            const value = labels.querySelector(`[data-contrast-ratio="${kind}"]`);
            if (value) value.textContent = `${(Math.floor(ratio * 10) / 10).toFixed(1)}:1`;
        });
        const dark = appearance.activeScheme === 'dark';
        const where = panel.querySelector('[data-contrast-surface]');
        if (where) where.textContent = dark ? where.dataset.dark : where.dataset.light;
        const note = panel.querySelector('[data-contrast-note]');
        if (note) {
            const pass = ratios.button >= minimumContrast && ratios.link >= minimumContrast;
            note.dataset.level = pass ? 'pass' : 'fail';
            note.textContent = pass ? note.dataset.pass : dark ? note.dataset.failDark : note.dataset.failLight;
        }
    }

    function validateStock() {
        const [low, high] = dialog.querySelectorAll('[data-stock-threshold]');
        const error = dialog.querySelector('[data-stock-error]');
        if (!low || !high) return null;
        const invalidOrder = Number.isFinite(low.valueAsNumber) && Number.isFinite(high.valueAsNumber)
            && low.valueAsNumber >= high.valueAsNumber;
        high.setCustomValidity(invalidOrder ? error?.dataset.message ?? '' : '');
        high.toggleAttribute('aria-invalid', invalidOrder);
        if (error) {
            error.textContent = invalidOrder ? error.dataset.message : '';
            error.hidden = !invalidOrder;
        }

        return low.validity.valid && high.validity.valid ? { low: low.valueAsNumber, high: high.valueAsNumber } : null;
    }

    function sync() {
        dialog.querySelectorAll('input[data-appearance-setting]').forEach(syncSetting);
        dialog.querySelectorAll('input[data-appearance-colour]').forEach(input => {
            if (document.activeElement !== input) input.value = appearance.getColour(input.name);
        });
        dialog.querySelectorAll('[data-stock-threshold]').forEach(input => {
            if (!isEditing(input)) input.value = String(appearance.stock[input.name]);
        });
        dialog.querySelectorAll('[data-motion-system-label]').forEach(label => {
            label.textContent = systemReducedMotion.matches ? label.dataset.reduced : label.dataset.full;
        });
        syncDepends();
        syncPalette();
        validateStock();
    }

    /* ---------- Saving what changes ---------- */

    function snapSurroundings(input) {
        let value = Number(input.value);
        if (Math.abs(value - 50) <= surroundingsSnap) value = 50;
        input.value = String(value);

        return value;
    }

    dialog.addEventListener('input', event => {
        const input = event.target;
        if (input.matches('input[type="range"][data-appearance-setting]')) {
            const value = input.name === 'surroundings' ? snapSurroundings(input) : Number(input.value);
            appearance.set(input.name, value);
            syncSetting(input);
        } else if (input.matches('input[data-appearance-colour]')) {
            appearance.setColour(input.name, input.value);
        } else if (input.matches('[data-appearance-hex]')) {
            const hex = input.value.trim().replace(/^#/, '');
            if (/^[0-9a-f]{6}$/i.test(hex)) appearance.setColour('accent', `#${hex}`);
        } else if (input.matches('[data-stock-threshold]')) {
            validateStock();
        }
    });

    dialog.addEventListener('change', event => {
        const input = event.target;
        if (input.matches('input[type="checkbox"][data-appearance-setting]')) {
            appearance.set(input.name, input.checked);
        } else if (input.matches('input[type="radio"][data-appearance-setting]') && input.checked) {
            appearance.set(input.name, input.value);
        } else if (input.matches('[data-appearance-palette]') && input.checked) {
            // Custom starts from the colour in use, so nothing jumps until a new one is picked.
            if (input.value === 'custom') appearance.setColour('accent', appearance.getColour('accent'));
            else appearance.setPalette(input.value);
        } else if (input.matches('[data-appearance-hex]')) {
            input.value = appearance.getColour('accent').slice(1).toUpperCase();
        } else if (input.matches('[data-stock-threshold]')) {
            const stock = validateStock();
            if (stock) appearance.setStock(stock.low, stock.high);
        }
    });

    /* ---------- Buttons ---------- */

    function askReset(asking) {
        const confirm = dialog.querySelector('[data-appearance-reset-confirm]');
        const actions = dialog.querySelector('[data-appearance-actions]');
        if (!confirm || !actions) return;
        confirm.hidden = !asking;
        actions.hidden = asking;
        dialog.querySelector(asking ? '[data-appearance-reset-cancel]' : '[data-appearance-reset]')?.focus();
    }

    let motionTimer = 0;
    function playMotion(previews = dialog.querySelectorAll('[data-motion-preview]')) {
        window.clearTimeout(motionTimer);
        previews.forEach(preview => {
            preview.classList.remove('is-playing');
            void preview.offsetWidth;
            preview.classList.add('is-playing');
        });
        motionTimer = window.setTimeout(() => {
            previews.forEach(preview => preview.classList.remove('is-playing'));
        }, 1300);
    }

    dialog.addEventListener('click', event => {
        const target = event.target.closest('button');
        if (!target) return;
        if (target.matches('[data-appearance-tab]')) {
            selectTab(target);
        } else if (target.matches('[data-surroundings-stop]')) {
            appearance.set('surroundings', Number(target.dataset.surroundingsStop));
        } else if (target.matches('[data-appearance-reset]')) {
            askReset(true);
        } else if (target.matches('[data-appearance-reset-cancel]')) {
            askReset(false);
        } else if (target.matches('[data-appearance-reset-apply]')) {
            appearance.reset();
            askReset(false);
            if (target.dataset.done) window.hyvaAdminToasts?.show(target.dataset.done);
        } else if (target.matches('[data-motion-play]')) {
            playMotion();
        }
    });

    // Pointing at a motion card plays its preview, when motion is allowed.
    dialog.addEventListener('pointerenter', event => {
        const preview = event.target.closest?.('label')?.querySelector('[data-motion-preview]');
        if (preview && event.target.matches('label') && !appearance.reducedMotion) playMotion([preview]);
    }, true);

    dialog.addEventListener('close', () => askReset(false));

    window.addEventListener('hyva-admin-appearance-change', () => {
        if (dialog.open) sync();
    });
    systemReducedMotion.addEventListener('change', () => dialog.open && sync());
    narrow.addEventListener('change', orientTabs);
    orientTabs();

    appearance.syncDialog = sync;
    appearance.openDialog = () => {
        askReset(false);
        sync();
        dialog.showModal();
        // Start on the open tab, not the close button, so the arrow keys move between tabs straight away.
        const selected = tabs.find(tab => tab.getAttribute('aria-selected') === 'true');
        selected?.focus();
        selected?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    };
})();
