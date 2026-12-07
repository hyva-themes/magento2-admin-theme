/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// Import Template dialog on Content > Templates (Mage-OS Page Builder Template Import/Export).
(() => {
    'use strict';

    const reset = dialog => {
        const form = dialog.querySelector('[data-pagebuilder-import-form]');
        const status = dialog.querySelector('[data-pagebuilder-import-status]');
        const submit = dialog.querySelector('[data-pagebuilder-import-submit]');
        const cancel = dialog.querySelector('footer [data-pagebuilder-import-close]');
        form?.reset();
        status?.removeAttribute('data-error');
        if (status) status.textContent = '';
        if (submit) {
            submit.disabled = false;
            submit.hidden = false;
        }
        if (cancel?.dataset.cancel) cancel.textContent = cancel.dataset.cancel;
        dialog.querySelectorAll('input[type="file"]').forEach(input => { input.disabled = false; });
    };

    document.addEventListener('click', event => {
        const opener = event.target.closest('[data-pagebuilder-import-open]');
        if (opener) {
            const dialog = document.getElementById(opener.getAttribute('aria-controls'));
            if (!dialog?.showModal || dialog.open) return;
            reset(dialog);
            dialog.showModal();
            return;
        }
        event.target.closest('[data-pagebuilder-import-close]')?.closest('dialog')?.close();
    });

    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches?.('[data-pagebuilder-import-form]')) return;
        event.preventDefault();
        const dialog = form.closest('dialog');
        const status = dialog.querySelector('[data-pagebuilder-import-status]');
        const submit = dialog.querySelector('[data-pagebuilder-import-submit]');
        const url = new URL(form.action, location.href);
        if (form.hasAttribute('aria-busy') || url.origin !== location.origin) return;

        form.setAttribute('aria-busy', 'true');
        submit.disabled = true;
        status.removeAttribute('data-error');
        status.textContent = dialog.dataset.uploading;
        try {
            const response = await fetch(url, {
                method: 'POST', body: new FormData(form), mode: 'same-origin', cache: 'no-store', redirect: 'error',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const result = await response.json().catch(() => null);
            // The import action answers with Magento's upload result, or success: false and the error.
            if (!response.ok || !result || result.success === false || !result.file) {
                throw new Error(typeof result?.error === 'string' ? result.error : '');
            }
            dialog.dataset.imported = '';
            status.textContent = result.external_urls
                ? `${dialog.dataset.success} ${dialog.dataset.external} ${result.external_urls}`
                : dialog.dataset.success;
            submit.hidden = true;
            form.querySelectorAll('input[type="file"]').forEach(input => { input.disabled = true; });
            const cancel = dialog.querySelector('footer [data-pagebuilder-import-close]');
            if (cancel) {
                cancel.dataset.cancel = cancel.textContent;
                cancel.textContent = cancel.dataset.done;
                cancel.focus();
            }
        } catch (error) {
            status.setAttribute('data-error', '');
            status.textContent = error.message || dialog.dataset.error;
            submit.disabled = false;
        } finally {
            form.removeAttribute('aria-busy');
        }
    });

    document.addEventListener('close', event => {
        const dialog = event.target;
        if (!dialog.matches?.('[data-pagebuilder-import]') || dialog.open) return;
        if ('imported' in dialog.dataset) {
            // The grid lists the new template after a reload, as Magento's own import does.
            location.reload();
            return;
        }
        document.querySelector(`[data-pagebuilder-import-open][aria-controls="${CSS.escape(dialog.id)}"]`)
            ?.focus({ preventScroll: true });
    }, true);
})();
