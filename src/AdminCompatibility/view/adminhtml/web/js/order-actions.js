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
// - Hold, Release hold and Send order email ([data-order-act]) send Magento's request at once, as the Order view
//   design has them; Hold's toast offers Undo, which sends Release hold. Magento's refusal shows in the dialog.
// - Cancel order and the payment's actions ([data-order-confirm]) ask first in the dialog
//   (order/action-confirmations.phtml), then send the request Magento's button sends.
//
// Once the order changed, order-view.js puts the order Magento answered with in place (hyva:admin-order:replace) and a
// toast says what happened, in the design's words only where Magento's answer shows it (the new document, the new
// state), else in Magento's own message; the focus goes back to the action, or to what took its place.
(() => {
    'use strict';

    const order = document.querySelector('[data-order-detail]');
    const dialog = order?.querySelector('[data-order-action-dialog]');
    if (!order || !dialog) return;

    const DIALOG_HEADER = 'X-Hyva-Admin-Dialog';
    const loadingTemplate = dialog.querySelector('[data-order-dialog-loading]');
    loadingTemplate.remove();
    let trigger = null;
    let triggerMenu = '';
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
        triggerMenu = button.closest('[popover]')?.id ?? '';
        dialog.className = `${dialog.dataset.baseClass ??= dialog.className.replace(dialog.dataset.formClass, '').trim()} ${className}`;
        // An "⋯" menu item: the menu closes, and the focus later goes back to the "⋯".
        const menu = button.closest('[popover]');
        if (menu?.matches(':popover-open')) {
            menu.hidePopover();
            trigger = menuButton(button) ?? menu.previousElementSibling ?? button;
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
    // An action in the "⋯" menu: the menu's button.
    const menuButton = node => {
        const menu = node?.closest('[popover]');
        return menu?.id ? order.querySelector(`[popovertarget="${CSS.escape(menu.id)}"]`) : null;
    };

    function focusAfter(previous, menuId) {
        let target = previous;
        if (!target?.isConnected || !target.checkVisibility()) {
            const key = previous?.dataset.orderConfirm;
            const type = previous?.dataset.orderDialog;
            const act = previous?.dataset.orderAct;
            target = (key && order.querySelector(`[data-order-confirm="${CSS.escape(key)}"]`))
                || (type && order.querySelector(`[data-order-dialog="${CSS.escape(type)}"]`))
                || (act && order.querySelector(`[data-order-act="${CSS.escape(act)}"]`))
                || null;
            if (target && !target.checkVisibility()) target = menuButton(target);
            // Hold became Release hold: the menu that held it.
            if (!target?.checkVisibility() && menuId) target = order.querySelector(`[popovertarget="${CSS.escape(menuId)}"]`);
            if (!target?.checkVisibility()) target = order.querySelector('[data-order-toolbar] h1');
            if (target && target.tabIndex < 0 && !target.matches('a, button')) target.tabIndex = -1;
        }
        target?.focus({ preventScroll: true });
    }

    function returnFocus() {
        const previous = trigger;
        trigger = null;
        focusAfter(previous, triggerMenu);
        triggerMenu = '';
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

    // The documents the order lists (order/tab-documents.phtml), by kind and number.
    const documents = root => [...root.querySelectorAll('[data-order-document]')];
    const documentKey = node => `${node.dataset.orderDocument}:${node.dataset.number}`;
    const format = (text, value) => (text ?? '').replace('%1', value);

    // The new document Magento's answer lists that this page did not, or null.
    function created(page, kind) {
        const known = new Set(documents(order).map(documentKey));
        return documents(page).find(node => node.dataset.orderDocument === kind && !known.has(documentKey(node))) ?? null;
    }

    // What the toast says after a form was saved: the design's words where the answer shows the new document.
    function documentToast(page, form, data, success) {
        const fallback = { title: success.join(' ') || dialog.dataset.done };
        if (!success.length || !form) return fallback;
        const type = form.dataset.salesDraft;
        if (type === 'shipment') {
            const shipment = created(page, 'shipment');
            if (!shipment) return fallback;
            const emailed = data.get('shipment[send_email]') === '1';
            return {
                title: format(form.dataset.doneTitle, shipment.dataset.number),
                text: !emailed ? form.dataset.doneSilent
                    : Number(shipment.dataset.tracks) > 0 ? form.dataset.doneTracked : form.dataset.doneEmailed,
            };
        }
        if (type === 'invoice') {
            const invoice = created(page, 'invoice');
            if (!invoice) return fallback;
            const canShip = !!page.querySelector('[data-order-toolbar] [data-order-dialog="shipment"]');
            return {
                title: format(form.dataset.doneTitle, invoice.dataset.detail),
                text: invoice.dataset.state === 'warning' ? form.dataset.doneWaits
                    : invoice.dataset.state === 'success' && canShip ? form.dataset.doneNext : '',
            };
        }
        return fallback;
    }

    // After a change: the order Magento answered with goes in place, and a toast says what happened.
    function done(page, toast) {
        const detail = { document: page, replaced: false };
        order.dispatchEvent(new CustomEvent('hyva:admin-order:replace', { detail }));
        setBusy(false);
        dialog.close();
        if (!detail.replaced) {
            // Not this order's page after all: show the order as it is now.
            location.assign(order.dataset.orderUrl || location.href);
            return;
        }
        window.hyvaAdminToasts?.show(toast);
    }

    async function send(url, init, controller = null) {
        if (!controller) controller = request = new AbortController();
        const response = await fetch(url, {
            credentials: 'same-origin',
            redirect: 'follow',
            cache: 'no-store',
            signal: AbortSignal.any([controller.signal, AbortSignal.timeout(60000)]),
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
            done(page, documentToast(page, form, data, success));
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
        dialog.dataset.confirmKey = key;
        dialog.dataset.confirmDone = template.dataset.doneTitle ?? '';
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
        // Cancel order: the design's words once Magento's answer no longer offers it.
        const key = dialog.dataset.confirmKey;
        const gone = !page.querySelector(`[data-order-toolbar] [data-order-confirm="${CSS.escape(key)}"]`);
        done(page, dialog.dataset.confirmDone && success.length && gone
            ? { title: dialog.dataset.confirmDone }
            : { title: success.join(' ') || dialog.dataset.done });
    });

    // Hold, Release hold, Send order email: Magento's request at once, then a toast with what Magento did.
    const acting = new WeakSet();
    async function act(button) {
        const url = button.dataset.url;
        if (!url || !sameOrigin(url) || acting.has(button)) return;
        acting.add(button);
        const menuId = button.closest('[popover]')?.id ?? '';
        const menu = button.closest('[popover]');
        if (menu?.matches(':popover-open')) menu.hidePopover();
        button.setAttribute('aria-disabled', 'true');
        button.setAttribute('aria-busy', 'true');
        const kind = button.dataset.orderAct;
        const failed = text => {
            button.removeAttribute('aria-disabled');
            button.removeAttribute('aria-busy');
            acting.delete(button);
            refused(button, text, menuId);
        };
        let page;
        try {
            page = await send(url, {
                method: 'POST',
                body: new URLSearchParams({ form_key: window.hyvaAdminUtils.formKey() }),
            }, new AbortController());
        } catch {
            failed(dialog.dataset.saveError);
            return;
        }
        const { errors, success } = messages(page);
        if (!isOrderPage(page)) {
            failed(errors.join(' ') || dialog.dataset.saveError);
            return;
        }
        const detail = { document: page, replaced: false };
        order.dispatchEvent(new CustomEvent('hyva:admin-order:replace', { detail }));
        if (errors.length) {
            failed(errors.join(' '));
            return;
        }
        if (!detail.replaced) {
            location.assign(order.dataset.orderUrl || location.href);
            return;
        }
        acting.delete(button);
        const release = order.querySelector('[data-order-toolbar] [data-order-act="unhold"]');
        // Magento's answer shows the change: the order on hold offers Release hold, a released one no longer does.
        const changed = kind === 'hold' ? !!release : kind === 'unhold' ? !release : success.length > 0;
        const toast = changed
            ? { title: button.dataset.doneTitle, text: button.dataset.doneText ?? '' }
            : { title: success.join(' ') || dialog.dataset.done };
        if (changed && kind === 'hold' && button.dataset.undoLabel) {
            toast.action = { label: button.dataset.undoLabel, run: () => {
                const now = order.querySelector('[data-order-toolbar] [data-order-act="unhold"]');
                if (now) act(now);
            } };
        }
        window.hyvaAdminToasts?.show(toast);
        focusAfter(button, menuId);
    }

    // Magento refused (or could not be reached): its words in the dialog, with Close.
    function refused(button, text, menuId) {
        open(button, dialog.dataset.confirmClass);
        triggerMenu = menuId;
        const content = loadingTemplate.content.cloneNode(true);
        content.querySelector('[data-order-dialog-loading-title]').textContent = button.textContent.replace(/[\s…]+/g, ' ').trim();
        content.querySelector('[aria-busy]')?.removeAttribute('aria-busy');
        content.querySelector('[role="status"]')?.remove();
        content.querySelector('[data-order-dialog-loading-bars]')?.remove();
        const close = content.querySelector('footer [data-order-dialog-close]');
        close.textContent = dialog.dataset.closeLabel;
        fill([content], 'hyva-order-dialog-loading-title');
        showError(text);
    }

    order.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const now = event.target.closest('[data-order-act]');
        if (now && !dialog.contains(now)) {
            event.preventDefault();
            act(now);
            return;
        }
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
