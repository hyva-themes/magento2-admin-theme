/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const activity = document.querySelector('[data-admin-account-activity]');
    const trigger = activity?.querySelector('[data-account-logout]');
    const dialog = activity?.querySelector('[data-account-logout-dialog]');
    if (!trigger || typeof dialog?.showModal !== 'function') return;

    const cancel = dialog.querySelector('[data-account-logout-cancel]');
    trigger.hidden = false;
    trigger.addEventListener('click', () => dialog.showModal());
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => trigger.focus({ preventScroll: true }));
})();
