/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The product header (its slim bar is slim-header.js's):
 * - an existing product with nothing changed has nothing to save: Save and its options look disabled and say so
 *   instead of submitting (data-product-save-needs-changes);
 * - Copy SKU, the status line's View (goes to the field and focuses it), and how many fields this store view
 *   overrides.
 */
(() => {
    'use strict';

    const editor = document.querySelector('[data-product-editor]');
    if (!editor) return;
    const form = editor.querySelector('[data-product-form]');

    // Save only once there is something to save
    if (form && editor.hasAttribute('data-product-save-needs-changes')) {
        const controls = () => editor.querySelectorAll('[data-product-save], [data-product-save-toggle]');
        const message = editor.querySelector('[data-product-save-hint]');
        const clean = () => !editor.hasAttribute('data-product-dirty') && !editor.hasAttribute('data-product-saving');
        const sync = () => {
            const disabled = !editor.hasAttribute('data-product-dirty');
            for (const control of controls()) {
                if (editor.hasAttribute('data-product-saving')) continue;
                if (disabled) control.setAttribute('aria-disabled', 'true');
                else control.removeAttribute('aria-disabled');
                if (message) control.setAttribute('aria-describedby', disabled ? message.id : 'hyva-admin-product-status');
            }
        };
        new MutationObserver(sync).observe(editor, { attributes: true, attributeFilter: ['data-product-dirty', 'data-product-saving'] });
        sync();
        // Capture: before the form's own submit handling. A submission without one of these buttons (Duplicate,
        // a script) still goes.
        form.addEventListener('submit', event => {
            if (clean() && event.submitter?.matches('[data-product-save], [data-product-save-option]:not([data-product-duplicate])')) {
                event.preventDefault();
                event.stopImmediatePropagation();
                if (message) editor.querySelector('[data-product-status]')?.replaceChildren(message.textContent.trim());
            }
        }, true);
        // Nothing to save: the options menu stays closed (a click, or the arrow keys menus.js opens it with).
        editor.querySelector('[data-product-save-options]')?.addEventListener('beforetoggle', event => {
            if (event.newState === 'open' && clean()) event.preventDefault();
        });
    }

    // Copy SKU
    editor.addEventListener('click', async event => {
        const button = event.target instanceof Element ? event.target.closest('[data-product-copy]') : null;
        if (!button) return;
        try {
            await navigator.clipboard.writeText(button.dataset.productCopy);
        } catch {
            return;
        }
        const label = button.getAttribute('aria-label');
        // data-copied is the state (the icon turns green for a moment); data-copied-label what is announced.
        const copied = button.dataset.copiedLabel || label;
        button.setAttribute('aria-label', copied);
        button.toggleAttribute('data-copied', true);
        editor.querySelector('[data-product-status]')?.replaceChildren(copied);
        setTimeout(() => {
            button.setAttribute('aria-label', label);
            button.removeAttribute('data-copied');
        }, 1600);
    });

    // The status line's View: the field it is about
    editor.addEventListener('click', event => {
        const link = event.target instanceof Element ? event.target.closest('[data-product-reveal]') : null;
        if (!link || !form) return;
        const control = form.elements.namedItem(link.dataset.productReveal);
        const field = control instanceof Element ? control.closest('[data-product-field]') : null;
        if (!field) return;
        event.preventDefault();
        // A field folded behind a card summary (Scheduled design update) shows first.
        const folded = field.closest('[data-card-summary-body][hidden]');
        if (folded) folded.previousElementSibling?.querySelector('[data-card-summary-open]')?.click();
        field.scrollIntoView({ block: 'start', behavior: window.hyvaAdminUtils.reducedMotion() ? 'instant' : 'smooth' });
        control.focus({ preventScroll: true });
    });

    // How many fields this store view overrides
    const overridden = editor.querySelector('[data-product-overridden]');
    if (overridden && form) {
        let queued = false;
        const update = () => {
            queued = false;
            const count = form.querySelectorAll('[data-product-section-fields] > [data-scope-field][data-scope-state="own"]').length;
            // The facts line draws the dot before it.
            overridden.textContent = count
                ? (count === 1 ? overridden.dataset.one : overridden.dataset.many.replace('%1', String(count)))
                : '';
            overridden.classList.toggle('hidden', count === 0);
            overridden.classList.toggle('inline-flex', count > 0);
        };
        new MutationObserver(() => {
            if (!queued) {
                queued = true;
                requestAnimationFrame(update);
            }
        }).observe(form, { subtree: true, attributes: true, attributeFilter: ['data-scope-state'] });
        update();
    }
})();
