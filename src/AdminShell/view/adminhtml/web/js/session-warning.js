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
    const loginLink = login.querySelector('a');
    const viewDraft = login.querySelector('[data-session-view-draft]');
    let expires = Number(dialog.dataset.expires) * 1000;
    let dismissed = false;
    let expired = false;
    let viewingDraft = false;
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
        if (viewingDraft) return;
        updateDeadline();
        const remaining = expires - Date.now();

        if (expired || remaining <= 0) {
            expired = true;
            title.textContent = expiredTitle;
            message.textContent = document.querySelector('[data-recovery-ready]') ? dialog.dataset.recoveryMessage : expiredMessage;
            status.hidden = loginLink.target !== '_blank';
            form.hidden = true;
            login.hidden = false;
            show();
            loginLink.focus();
            document.dispatchEvent(new CustomEvent('hyva:admin-session:ended'));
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

    loginLink.addEventListener('click', async event => {
        if (event.currentTarget.target === '_blank' || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const work = [];
        document.dispatchEvent(new CustomEvent('hyva:admin-session:before-login', {
            detail: {waitUntil: promise => work.push(promise)},
        }));
        if (!work.length) return;
        event.preventDefault();
        const url = event.currentTarget.href;
        try {
            await Promise.all(work);
            window.location.assign(url);
        } catch {
            loginLink.target = '_blank';
            loginLink.rel = 'noopener';
            if (viewDraft) viewDraft.hidden = false;
            status.textContent = dialog.dataset.recoveryError;
            status.hidden = false;
        }
    });
    function returnToDraft() {
        viewingDraft = true;
        dialog.close();
    }
    viewDraft?.addEventListener('click', returnToDraft);
    close.addEventListener('click', dismiss);
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        if (!expired) dismiss();
        else if (loginLink.target === '_blank') returnToDraft();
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
