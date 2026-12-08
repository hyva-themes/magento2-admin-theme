/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const frame = document.querySelector('[data-config-frame]');
    const save = document.querySelector('[data-config-frame-save]');
    const toolbar = document.querySelector('.ha-config-toolbar');
    if (!frame || !save) {
        return;
    }

    let nativeSave;
    let saveObserver;
    let sizeObserver;
    let viewportFrame = 0;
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
        markLightIslands(embedded, styles.colorScheme.includes('dark'));
    }

    // In a dark palette, find extension blocks that paint their own light background.
    function markLightIslands(embedded, dark) {
        embedded.querySelectorAll('[data-config-frame-light]').forEach(el => delete el.dataset.configFrameLight);
        const form = embedded.getElementById('config-edit-form');
        if (!dark || !form) return;
        const view = embedded.defaultView;
        form.querySelectorAll('*').forEach(el => {
            if (el.closest('[data-config-frame-light]') || el.matches('input, select, textarea, option, button, img, svg *')) return;
            const channels = view.getComputedStyle(el).backgroundColor.match(/[\d.]+/g)?.map(Number);
            if (!channels || (channels.length > 3 && channels[3] < .5)) return;
            const [r, g, b] = channels.map(value => value / 255);
            if (.2126 * r + .7152 * g + .0722 * b > .6) {
                el.dataset.configFrameLight = '';
            }
        });
    }

    // Grow the frame to its document so the page scrolls once, instead of a capped frame scrolling inside it.
    function fitFrame() {
        const embedded = frame.contentDocument;
        const wrapper = embedded?.querySelector('.page-wrapper');
        if (!wrapper || !embedded.body.classList.contains('ha-config-frame-document')) {
            frame.style.removeProperty('block-size');
            delete embedded?.body?.dataset.configFrameFitted;
            return;
        }
        const height = Math.ceil(wrapper.getBoundingClientRect().bottom + embedded.defaultView.scrollY);
        if (height > 0) {
            frame.style.blockSize = height + 'px';
            embedded.body.dataset.configFrameFitted = '';
        }
        syncViewport();
    }

    // Magento's modals and loading masks are fixed to the frame; keep them on the part of it the user can see.
    function syncViewport() {
        viewportFrame = 0;
        const root = frame.contentDocument?.documentElement;
        if (!root) return;
        const rect = frame.getBoundingClientRect();
        // The section toolbar sticks over the top of the frame while the page scrolls.
        const visibleTop = Math.max(0, toolbar?.getBoundingClientRect().bottom ?? 0);
        const top = Math.max(0, visibleTop - rect.top);
        const height = Math.max(0, Math.min(rect.bottom, window.innerHeight) - Math.max(rect.top, visibleTop));
        root.style.setProperty('--ha-frame-view-top', top + 'px');
        root.style.setProperty('--ha-frame-view-height', height + 'px');
    }

    function scheduleViewport() {
        viewportFrame ||= window.requestAnimationFrame(syncViewport);
    }

    function observeFrame() {
        saveObserver?.disconnect();
        sizeObserver?.disconnect();
        sizeObserver = null;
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
        // RequireJS widgets in the frame can still be drawing their blocks after the load event.
        window.setTimeout(syncAppearance, 1500);
        const view = document.defaultView;
        if (view?.ResizeObserver) {
            sizeObserver = new view.ResizeObserver(fitFrame);
            sizeObserver.observe(document.body);
            const wrapper = document.querySelector('.page-wrapper');
            if (wrapper) sizeObserver.observe(wrapper);
        }
        fitFrame();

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
    // The shell scrolls an inner pane, so listen in the capture phase for every scroll on the page.
    document.addEventListener('scroll', scheduleViewport, { capture: true, passive: true });
    window.addEventListener('resize', scheduleViewport, { passive: true });
    if (frame.contentDocument?.readyState === 'complete') {
        observeFrame();
    }
})();
