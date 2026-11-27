/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const dialog = document.querySelector('[data-admin-session-warning]');
    if (typeof dialog?.showModal !== 'function') return;

    const { cookie, scope, countdown, expiredTitle, expiredMessage, extensionError } = dialog.dataset;
    const form = dialog.querySelector('[data-session-extend]');
    const submit = form.querySelector('[type="submit"]');
    const close = dialog.querySelector('[data-session-close]');
    const title = dialog.querySelector('[data-session-title]');
    const warningTitle = title.textContent;
    const message = dialog.querySelector('[data-session-countdown]');
    const status = dialog.querySelector('[data-session-status]');
    const login = dialog.querySelector('[data-session-expired]');
    let expires = Number(dialog.dataset.expires) * 1000;
    let dismissed = false;
    let expired = false;
    let timer;
    let opener;

    function updateDeadline() {
        const cookieValue = document.cookie.split('; ').find(value => value.startsWith(cookie + '='))?.slice(cookie.length + 1);
        const marker = cookieValue?.match(/^([a-f0-9]{64})\.(\d{1,12})$/);
        if (!marker) return;
        if (marker[1] !== scope) {
            expired = true;
            return;
        }
        const next = Number(marker[2]) * 1000;
        if (next > expires) {
            expires = next;
            dismissed = false;
        }
    }

    function show() {
        if (dialog.open) return;
        opener = document.activeElement;
        dialog.showModal();
    }

    function schedule() {
        clearTimeout(timer);
        updateDeadline();
        const remaining = expires - Date.now();

        if (expired || remaining <= 0) {
            expired = true;
            title.textContent = expiredTitle;
            message.textContent = expiredMessage;
            status.hidden = true;
            form.hidden = true;
            login.hidden = false;
            show();
            login.querySelector('a').focus();
            return;
        }

        if (remaining > 60000) {
            if (dialog.open) dialog.close();
            timer = setTimeout(schedule, Math.min(remaining - 60000, 2147483647));
        } else {
            if (!dismissed) {
                message.textContent = countdown.replace('%1', Math.ceil(remaining / 1000));
                show();
            }
            timer = setTimeout(schedule, Math.min(remaining, 1000));
        }
    }

    function dismiss() {
        dismissed = true;
        status.hidden = true;
        dialog.close();
    }

    close.addEventListener('click', dismiss);
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        if (!expired) dismiss();
    });
    dialog.addEventListener('close', () => opener?.focus({ preventScroll: true }));
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) schedule();
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled) return;
        updateDeadline();
        if (expired || expires <= Date.now()) {
            schedule();
            return;
        }
        submit.disabled = true;
        status.hidden = true;
        try {
            const url = new URL(form.action, location.href);
            url.searchParams.set('isAjax', '1');
            const response = await fetch(url, {
                method: 'POST', body: new FormData(form), credentials: 'same-origin', mode: 'same-origin', redirect: 'manual',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: AbortSignal.timeout(15000),
            });
            const data = await response.json().catch(() => null);
            if (data?.ajaxExpired || response.type === 'opaqueredirect' || response.status === 401 || response.status === 403) {
                expired = true;
            } else if (response.ok && data?.success === true) {
                expires = Math.max(expires, Date.now() + Number(dialog.dataset.lifetime) * 1000);
                dismissed = false;
                expired = false;
                title.textContent = warningTitle;
                form.hidden = false;
                login.hidden = true;
                dialog.close();
            } else {
                throw new Error(typeof data?.message === 'string' ? data.message : extensionError);
            }
            schedule();
        } catch (error) {
            status.textContent = error instanceof TypeError ? extensionError : error.message;
            status.hidden = false;
        } finally {
            submit.disabled = false;
        }
    });

    schedule();
})();
