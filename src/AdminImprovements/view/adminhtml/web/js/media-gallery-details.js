/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const rootSelector = '[data-media-gallery]';
    const dialogSelector = '[data-gallery-details-dialog]';
    const scriptUrl = document.currentScript.src;
    let opening = false;

    function importOwnOrigin(value) {
        const url = new URL(value, scriptUrl);
        return url.origin === new URL(scriptUrl).origin
            ? import(url.href)
            : Promise.reject(new Error('Refusing a module from another origin.'));
    }

    document.addEventListener('click', async event => {
        const trigger = event.target.closest('[data-gallery-details]');
        const gallery = trigger?.closest(rootSelector);
        const dialog = gallery?.querySelector(dialogSelector);
        const id = trigger?.dataset.galleryDetails;
        if (opening || !dialog || dialog.open || gallery.getAttribute('aria-busy') === 'true' || !/^[1-9]\d*$/.test(id)) return;
        event.preventDefault();
        opening = true;
        try {
            const { openMediaAssetDetails } = await importOwnOrigin(gallery.dataset.galleryDetailsModule);
            if (trigger.isConnected && !dialog.open && gallery.getAttribute('aria-busy') !== 'true') {
                openMediaAssetDetails(dialog, gallery, trigger, id);
            }
        } catch {
            if (!trigger.isConnected || dialog.open) return;
            const error = dialog.querySelector('[data-details-error]');
            const lifecycle = new AbortController();
            dialog.querySelector('[data-details-content]').hidden = true;
            dialog.querySelector('[data-details-status]').hidden = true;
            const footer = dialog.querySelector('[data-details-footer]');
            if (footer) footer.hidden = true;
            error.textContent = dialog.dataset.readError;
            error.hidden = false;
            dialog.querySelector('[data-details-close]').addEventListener('click', () => dialog.close(), { signal: lifecycle.signal });
            dialog.addEventListener('close', () => {
                lifecycle.abort();
                if (trigger.isConnected) trigger.focus({ preventScroll: true });
            }, { once: true });
            dialog.showModal();
        } finally {
            opening = false;
        }
    });
})();
