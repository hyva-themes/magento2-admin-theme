/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Ctrl S (⌘ S on a Mac) saves a page with a primary Save ([data-admin-save]) by clicking it, so validation, the
 * saving state and double-submit protection all still apply. Where such a button is shown, the browser never opens
 * its own Save dialog; nothing happens while a modal dialog is open, the button is disabled or busy, or the page is
 * already submitting. Pages without one keep the browser's shortcut.
 */
(() => {
    'use strict';

    // Forms on their way to the server; an editor that holds a submission back to check it first does not count.
    let submitted = new WeakSet();
    window.addEventListener('submit', event => {
        if (!event.defaultPrevented) submitted.add(event.target);
    });
    window.addEventListener('pageshow', () => { submitted = new WeakSet(); });

    document.addEventListener('keydown', event => {
        if (event.isComposing || event.defaultPrevented || event.altKey || event.shiftKey
            || (!event.metaKey && !event.ctrlKey) || event.key.toLowerCase() !== 's') return;
        // The first one shown: a page may keep Save buttons for views that are hidden (such as customer sections).
        const save = [...document.querySelectorAll('[data-admin-save]')].find(button => button.getClientRects().length);
        if (!save) return;
        event.preventDefault();
        if (event.repeat || document.querySelector('dialog:modal') || (save.form && submitted.has(save.form))
            || save.disabled || save.getAttribute('aria-disabled') === 'true' || save.closest('[aria-busy="true"]')) return;

        // Fields that commit on change (and editors that sync on blur) do so before the form is read.
        const field = document.activeElement;
        if (field instanceof HTMLElement && field !== document.body) field.blur();
        save.click();
        // Still here (the save waits for a check, or validation failed without moving focus): back to the field.
        if (field instanceof HTMLElement && field.isConnected && document.activeElement === document.body) {
            field.focus({ preventScroll: true });
        }
    });
})();
