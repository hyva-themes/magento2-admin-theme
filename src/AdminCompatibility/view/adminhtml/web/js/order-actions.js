/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// The order page's actions in a dialog (order/action-dialog.phtml), so the order stays in view:
//
// - Invoice, Ship and Create credit memo ([data-order-dialog]) load Magento's new-document page with the
//   X-Hyva-Admin-Dialog header, which prints its form in the dialog's shape (order/create-dialog.phtml), and
//   sales-document-draft.js drives it as on the full page. The form posts to Magento's save controller with the same
//   fields. Magento answers with the order (saved) or the form again with its messages (not saved). Where the form
//   holds what the dialog cannot carry ([data-sales-dialog-fallback]), the full page opens instead.
// - Hold, Release hold, Cancel order, Send order email and the payment's actions ([data-order-confirm]) ask first in
//   the dialog (order/action-confirmations.phtml), then send the request Magento's button sends.
//
// Once the order changed, order-view.js puts the order Magento answered with in place (hyva:admin-order:replace) and a
// toast says what happened; the focus goes back to the action, or to what took its place.
(() => {
    'use strict';

    const order = document.querySelector('[data-order-detail]');
    const dialog = order?.querySelector('[data-order-action-dialog]');
    if (!order || !dialog) return;

    const DIALOG_HEADER = 'X-Hyva-Admin-Dialog';
    const loadingTemplate = dialog.querySelector('[data-order-dialog-loading]');
    loadingTemplate.remove();
    let trigger = null;
    let busy = false;
    let request = null;

    const parse = html => new DOMParser().parseFromString(html, 'text/html');
    const sameOrigin = url => new URL(url, location.href).origin === location.origin;

    // Magento's messages on a page it answered with: errors and warnings, and what went well.
    function messages(page) {
        const all = [...page.querySelectorAll('.ha-page-messages .message, #messages .message')];
        const text = node => node.textContent.replace(/\s+/g, ' ').trim();
        return {
            errors: all.filter(node => node.matches('.message-error, .error, .message-warning, .warning')).map(text).filter(Boolean),
            success: all.filter(node => node.matches('.message-success, .success')).map(text).filter(Boolean),
        };
    }

    function setBusy(value) {
        busy = value;
        dialog.toggleAttribute('aria-busy', value);
        for (const button of dialog.querySelectorAll('footer button')) {
            if (value) button.setAttribute('aria-disabled', 'true');
            else button.removeAttribute('aria-disabled');
        }
    }

    function showError(text, selector = '[data-order-dialog-error], [data-draft-error]') {
        const error = dialog.querySelector(selector);
        if (!error) return;
        error.textContent = text;
        error.hidden = false;
        error.focus({ preventScroll: false });
    }

    function fill(nodes, labelledBy) {
        dialog.replaceChildren(...nodes);
        dialog.setAttribute('aria-labelledby', labelledBy);
    }

    function open(button, className) {
        trigger = button;
        dialog.className = `${dialog.dataset.baseClass ??= dialog.className.replace(dialog.dataset.formClass, '').trim()} ${className}`;
        // An "⋯" menu item: the menu closes, and the focus later goes back to the "⋯".
        const menu = button.closest('[popover]');
        if (menu?.matches(':popover-open')) {
            menu.hidePopover();
            trigger = menu.previousElementSibling ?? button;
        }
        if (!dialog.open) dialog.showModal();
    }

    function focusFirst() {
        const target = dialog.querySelector('[autofocus]')
            ?? dialog.querySelector('form input:not([type="hidden"]):not([disabled]), form select, form textarea')
            ?? dialog.querySelector('[data-order-dialog-close]');
        target?.focus();
    }

    // The action, or what took its place after the header was refreshed, or the header's heading.
    function returnFocus() {
        let target = trigger;
        if (!target?.isConnected || !target.checkVisibility()) {
            const key = trigger?.dataset.orderConfirm;
            const type = trigger?.dataset.orderDialog;
            target = (key && order.querySelector(`[data-order-confirm="${CSS.escape(key)}"]`))
                || (type && order.querySelector(`[data-order-dialog="${CSS.escape(type)}"]`))
                || null;
            if (target && !target.checkVisibility()) target = target.closest('[popover]')?.previousElementSibling ?? null;
            target ??= order.querySelector('[data-order-toolbar] h1');
            if (target && target.tabIndex < 0 && !target.matches('a, button')) target.tabIndex = -1;
        }
        trigger = null;
        target?.focus({ preventScroll: true });
    }

    dialog.addEventListener('cancel', event => {
        if (busy) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        request?.abort();
        request = null;
        setBusy(false);
        dialog.replaceChildren();
        returnFocus();
    });
    dialog.addEventListener('click', event => {
        if (event.target.closest('[data-order-dialog-close]') && !busy) dialog.close();
    });
    // A control that turns disabled under the focus (Update totals, once the totals are current) drops it to the
    // page: it stays in the dialog, on the message about what happened, or on the title.
    dialog.addEventListener('focusout', event => {
        if (event.relatedTarget) return;
        requestAnimationFrame(() => {
            if (!dialog.open || dialog.contains(document.activeElement)) return;
            const message = [...dialog.querySelectorAll('[data-draft-error], [data-order-dialog-error], [data-draft-status]')]
                .find(node => !node.hidden && node.textContent.trim());
            const target = message ?? dialog.querySelector(`#${CSS.escape(dialog.getAttribute('aria-labelledby') ?? '')}`);
            if (!target) return;
            if (!target.matches('a, button, input, select, textarea, [tabindex]')) target.tabIndex = -1;
            target.focus({ preventScroll: true });
        });
    });

    // After a change: the order Magento answered with goes in place, and a toast says what happened.
    function done(page, success) {
        const detail = { document: page, replaced: false };
        order.dispatchEvent(new CustomEvent('hyva:admin-order:replace', { detail }));
        setBusy(false);
        dialog.close();
        const text = success.join(' ') || dialog.dataset.done;
        if (!detail.replaced) {
            // Not this order's page after all: show the order as it is now.
            location.assign(order.dataset.orderUrl || location.href);
            return;
        }
        window.hyvaAdminToasts?.show(text);
    }

    async function send(url, init) {
        request = new AbortController();
        const response = await fetch(url, {
            credentials: 'same-origin',
            redirect: 'follow',
            cache: 'no-store',
            signal: AbortSignal.any([request.signal, AbortSignal.timeout(60000)]),
            ...init,
        });
        if (!response.ok || !sameOrigin(response.url)) throw new Error();
        return parse(await response.text());
    }

    const isOrderPage = page => page.querySelector('[data-order-detail]')?.dataset.orderId === order.dataset.orderId;

    // Invoice, Ship, Create credit memo: Magento's form in the dialog.
    function place(page, url) {
        const content = page.querySelector('[data-sales-dialog]');
        if (!content || content.hasAttribute('data-sales-dialog-fallback')) return false;
        // The dialog form has no script of its own (a form whose blocks run one opens the full page instead).
        content.querySelectorAll('script, iframe, object, embed').forEach(node => node.remove());
        fill([...document.adoptNode(content).childNodes], content.dataset.salesDialogTitle);
        const form = dialog.querySelector('form[data-sales-draft]');
        form.dataset.dialogUrl = url;
        window.hyvaAdminSalesDraft?.bind(form);
        // "Invoice $985.00" follows the totals once they are updated.
        const amount = form.querySelector('[data-order-dialog-amount-label]');
        const totals = form.querySelector('[data-draft-totals-list]');
        if (amount && totals) {
            new MutationObserver(() => {
                const rows = totals.querySelectorAll(':scope > [data-strong] [data-total-value]');
                const value = rows[rows.length - 1]?.textContent.trim();
                if (value) amount.textContent = amount.dataset.orderDialogAmountLabel.replace('%1', value);
            }).observe(totals, { childList: true });
        }
        const { errors } = messages(page);
        if (errors.length) showError(errors.join(' '), '[data-draft-error]');
        else focusFirst();
        return true;
    }

    async function openDocument(button) {
        const url = new URL(button.href, location.href);
        open(button, dialog.dataset.formClass);
        const loading = loadingTemplate.content.cloneNode(true);
        loading.querySelector('[data-order-dialog-loading-title]').textContent = button.textContent.replace(/\s+/g, ' ').trim();
        const full = loading.querySelector('[data-order-dialog-full]');
        full.href = url.href;
        fill([loading], 'hyva-order-dialog-loading-title');
        dialog.querySelector('[data-order-dialog-close]')?.focus();
        try {
            const page = await send(url, { headers: { [DIALOG_HEADER]: '1' } });
            if (!dialog.open) return;
            if (page.querySelector('[data-sales-dialog-fallback]')) {
                location.assign(url.href);
                return;
            }
            if (place(page, url.href)) return;
            // Magento sent the order back: it refused the document, and says why.
            const { errors } = messages(page);
            if (!errors.length) {
                location.assign(url.href);
                return;
            }
            showError(errors.join(' '));
            dialog.querySelector('[data-order-dialog-full]').hidden = false;
        } catch (error) {
            if (error?.name === 'AbortError' && !dialog.open) return;
            showError(dialog.dataset.loadError);
            dialog.querySelector('[data-order-dialog-full]').hidden = false;
        }
    }

    dialog.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches('form[data-sales-draft]') || event.defaultPrevented) return;
        event.preventDefault();
        if (busy) return;
        const data = new FormData(form, event.submitter);
        setBusy(true);
        let page;
        try {
            page = await send(form.action, {
                method: 'POST',
                body: new URLSearchParams(data),
                headers: { [DIALOG_HEADER]: '1' },
            });
        } catch {
            setBusy(false);
            showError(dialog.dataset.saveError, '[data-draft-error]');
            form.dispatchEvent(new CustomEvent('hyva:admin-sales-draft:reset'));
            return;
        }
        const { errors, success } = messages(page);
        if (isOrderPage(page) && !page.querySelector('[data-sales-dialog]')) {
            if (errors.length) {
                // Magento refused and went back to the order: it says why; the order is refreshed anyway.
                order.dispatchEvent(new CustomEvent('hyva:admin-order:replace', { detail: { document: page, replaced: false } }));
                setBusy(false);
                showError(errors.join(' '), '[data-draft-error]');
                form.dispatchEvent(new CustomEvent('hyva:admin-sales-draft:reset'));
                return;
            }
            done(page, success);
            return;
        }
        setBusy(false);
        // Not saved: Magento shows the form again, with what was entered and why.
        if (!place(page, form.dataset.dialogUrl)) {
            showError(errors.join(' ') || dialog.dataset.saveError, '[data-draft-error]');
            form.dispatchEvent(new CustomEvent('hyva:admin-sales-draft:reset'));
        }
    });

    // "3 to ship" and "One shipment · 3 items" follow the quantities.
    dialog.addEventListener('input', event => {
        const form = event.target.closest('form[data-sales-draft]');
        if (!form || !event.target.matches('[data-draft-qty]')) return;
        let count = 0;
        for (const field of form.querySelectorAll('[data-draft-qty]')) {
            if (field.type === 'checkbox' ? field.checked : field.validity.valid) count += Number(field.value) || 0;
        }
        count = Math.round(count * 10000) / 10000;
        const heading = dialog.querySelector('[data-order-dialog-count]');
        if (heading && form.dataset.countLabel) heading.textContent = form.dataset.countLabel.replace('%1', count);
        const summary = dialog.querySelector('[data-order-dialog-summary]');
        if (summary) summary.textContent = count === 1 ? summary.dataset.labelOne : summary.dataset.label.replace('%1', count);
    });

    // Hold, Release hold, Cancel order, Send order email, the payment's actions: ask, then send.
    function openConfirmation(button) {
        const key = button.dataset.orderConfirm;
        const template = order.querySelector(`template[data-order-confirm-template="${CSS.escape(key)}"]`);
        if (!template || !sameOrigin(template.dataset.url)) return false;
        open(button, dialog.dataset.confirmClass);
        const content = template.content.cloneNode(true);
        content.querySelector('[data-order-confirm-submit]').dataset.orderConfirmKey = key;
        fill([content], template.dataset.titleId);
        dialog.dataset.confirmUrl = template.dataset.url;
        dialog.dataset.confirmMethod = template.dataset.method;
        focusFirst();
        return true;
    }

    dialog.addEventListener('click', async event => {
        const submit = event.target.closest('[data-order-confirm-submit]');
        if (!submit || busy) return;
        const url = dialog.dataset.confirmUrl;
        const post = dialog.dataset.confirmMethod === 'post';
        setBusy(true);
        submit.dataset.label ??= submit.textContent;
        let page;
        try {
            page = await send(url, post
                ? { method: 'POST', body: new URLSearchParams({ form_key: window.hyvaAdminUtils.formKey() }) }
                : {});
        } catch {
            setBusy(false);
            showError(dialog.dataset.saveError);
            return;
        }
        const { errors, success } = messages(page);
        if (!isOrderPage(page)) {
            setBusy(false);
            showError(errors.join(' ') || dialog.dataset.saveError);
            return;
        }
        if (errors.length) {
            order.dispatchEvent(new CustomEvent('hyva:admin-order:replace', { detail: { document: page, replaced: false } }));
            setBusy(false);
            showError(errors.join(' '));
            return;
        }
        done(page, success);
    });

    order.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const confirm = event.target.closest('[data-order-confirm]');
        if (confirm && !dialog.contains(confirm)) {
            if (openConfirmation(confirm)) event.preventDefault();
            return;
        }
        const link = event.target.closest('a[data-order-dialog][href]');
        if (!link || dialog.contains(link) || !sameOrigin(link.href) || !window.hyvaAdminSalesDraft) return;
        event.preventDefault();
        openDocument(link);
    });
})();
