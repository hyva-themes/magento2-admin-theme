/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const frame = document.querySelector('[data-config-frame]');
    const save = document.querySelector('[data-config-frame-save]');
    if (!frame || !save) {
        return;
    }

    let nativeSave;
    let saveObserver;
    const palette = {
        canvas: '--color-canvas',
        surface: '--color-surface',
        ink: '--color-canvas-ink',
        control: '--color-ink',
        line: '--color-line',
        accent: '--color-accent',
    };

    function syncAppearance() {
        const embedded = frame.contentDocument;
        if (!embedded?.body?.classList.contains('ha-config-frame-document')) return;

        const root = embedded.documentElement;
        if (window.hyvaAdminAppearance?.compatibilityStyles === false) {
            delete embedded.body.dataset.configFramePalette;
            Object.keys(palette).forEach(name => root.style.removeProperty('--ha-frame-' + name));
            root.style.removeProperty('color-scheme');
            return;
        }

        const styles = getComputedStyle(document.documentElement);
        Object.entries(palette).forEach(([name, token]) => {
            root.style.setProperty('--ha-frame-' + name, styles.getPropertyValue(token));
        });
        root.style.colorScheme = styles.colorScheme;
        embedded.body.dataset.configFramePalette = '';
    }

    function observeFrame() {
        saveObserver?.disconnect();
        nativeSave = null;
        save.disabled = true;
        delete frame.dataset.configDirty;

        const document = frame.contentDocument;
        if (!document?.body) {
            return;
        }
        if (document.getElementById('login-form')) {
            window.location.replace(document.location.href);
            return;
        }
        if (!document.body.classList.contains('ha-config-frame-document')) {
            return;
        }
        syncAppearance();

        const form = document.getElementById('config-edit-form');
        const button = document.getElementById('save');
        if (!form || !button) {
            return;
        }

        nativeSave = button;
        const markDirty = event => {
            if (event.isTrusted) {
                frame.dataset.configDirty = '';
            }
        };
        form.addEventListener('input', markDirty);
        form.addEventListener('change', markDirty);
        const syncSave = () => {
            save.disabled = button.matches(':disabled, .disabled, [aria-disabled="true"]');
        };
        saveObserver = new MutationObserver(syncSave);
        saveObserver.observe(button, { attributes: true, attributeFilter: ['disabled', 'aria-disabled', 'class'] });
        syncSave();
        document.body.dataset.configSaveProxied = '';
    }

    save.addEventListener('click', () => {
        if (nativeSave?.isConnected && !save.disabled) {
            nativeSave.click();
        }
    });

    frame.addEventListener('load', observeFrame);
    window.addEventListener('hyva-admin-appearance-change', syncAppearance);
    if (frame.contentDocument?.readyState === 'complete') {
        observeFrame();
    }
})();
