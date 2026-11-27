/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const dashboard = document.querySelector('[data-admin-dashboard]');
    dashboard?.addEventListener('change', event => {
        if (event.defaultPrevented || !event.target.matches('select[data-dashboard-nav]')) return;
        const destination = new URL(event.target.value, location.href);
        if (destination.origin !== location.origin || destination.href === location.href) return;
        const navigation = new CustomEvent('hyva:admin-dashboard:navigate', {
            cancelable: true,
            detail: { control: event.target, destination },
        });
        if (dashboard.dispatchEvent(navigation)) {
            location.assign(destination.href);
        }
    });

    const usage = dashboard?.querySelector('[data-dashboard-usage]');
    const release = dashboard?.querySelector('[data-dashboard-release]');
    const restoreFocus = () => dashboard?.querySelector('[data-dashboard-title]')?.focus();

    function bindNotice(dialog, allowCancel) {
        const form = dialog.querySelector('form');
        const buttons = form.querySelectorAll('button');
        const error = dialog.querySelector('[data-dashboard-notice-error]');
        dialog.addEventListener('cancel', event => {
            if (!allowCancel || form.hasAttribute('aria-busy')) event.preventDefault();
        });
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const button = event.submitter;
            if (!button || button.closest('[hidden]') || form.hasAttribute('aria-busy')) return;
            form.setAttribute('aria-busy', 'true');
            buttons.forEach(control => { control.disabled = true; });
            error.hidden = true;
            try {
                const response = await fetch(button.hasAttribute('formaction') ? button.formAction : form.action, {
                    method: 'POST',
                    body: new URLSearchParams(new FormData(form)),
                    credentials: 'same-origin',
                    mode: 'same-origin',
                    redirect: 'error',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
                });
                if (!response.ok || (await response.json()).success !== true) throw new Error();
                dialog.close();
            } catch {
                error.hidden = false;
                error.focus();
            } finally {
                form.removeAttribute('aria-busy');
                buttons.forEach(control => { control.disabled = false; });
            }
        });
    }

    if (usage) {
        bindNotice(usage, false);
        usage.addEventListener('close', restoreFocus);
    }
    if (!release) {
        usage?.showModal();
        return;
    }
    bindNotice(release, true);
    const pages = [...release.querySelectorAll('[data-release-page]')];
    let current = 0;

    function showPage(index) {
        if (!pages[index]) return;
        pages[current].hidden = true;
        current = index;
        pages[current].hidden = false;
        const title = pages[current].querySelector('h2');
        release.setAttribute('aria-labelledby', title.id);
        release.querySelector('[data-dashboard-notice-error]').hidden = true;
        title.focus();
    }

    release.addEventListener('click', event => {
        if (event.target.closest('[data-release-close]')) release.close();
        const step = event.target.closest('[data-release-step]');
        if (step) showPage(current + Number(step.dataset.releaseStep));
    });
    release.addEventListener('close', () => {
        if (usage) usage.showModal();
        else restoreFocus();
    });
    release.showModal();
    showPage(current);
})();
