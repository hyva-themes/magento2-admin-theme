/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const order = document.querySelector('[data-order-detail]');
    if (!order) return;

    const { get, post } = window.hyvaAdminUtils;

    const toolbarSelector = '[data-order-toolbar]';
    const sidebarSelector = '[data-order-history-sidebar]';
    const timelineSelector = '[data-order-timeline]';
    const commentSelector = '[data-order-comment]';
    const actionSelector = '[data-order-action], [data-order-gift-form]';
    let saving = false;

    // The Details column sticks under the slim bar beside the items. Taller than the pane, it sticks only once its
    // end is in view, so all of it can be read: its top is pulled up by what does not fit.
    const pane = order.closest('.ha-main');
    let sizes = null;
    function bindSide(side) {
        sizes?.disconnect();
        if (!side || !pane) return;
        const place = () => {
            const top = Math.min(120, pane.clientHeight - side.offsetHeight - 16);
            side.style.setProperty('--ha-order-side-top', top + 'px');
        };
        sizes = new ResizeObserver(place);
        sizes.observe(side);
        sizes.observe(pane);
    }
    bindSide(order.querySelector('[data-order-side]'));

    function parse(html) {
        const markup = document.createElement('template');
        markup.innerHTML = html;
        return markup.content;
    }

    for (const form of order.querySelectorAll('[data-order-gift-form]')) {
        const message = form.querySelector('[data-order-gift-message]');
        if (!message) continue;
        const names = form.querySelectorAll('[data-order-gift-address]');
        const updateRequired = () => {
            const required = message.value.trim() !== '';
            names.forEach(input => { input.required = required; });
        };
        message.addEventListener('input', updateRequired);
        updateRequired();
    }

    order.addEventListener('submit', event => {
        if (!event.target.matches(actionSelector)) return;
        const button = event.target.querySelector('button[type="submit"]');
        if (button.disabled) event.preventDefault();
        button.disabled = true;
    });
    addEventListener('pageshow', () => {
        for (const form of order.querySelectorAll(actionSelector)) {
            form.querySelector('button[type="submit"]').disabled = false;
        }
    });

    function bindHistory(sidebar) {
        const timeline = sidebar?.querySelector(timelineSelector);
        if (!timeline) return;
        const status = timeline.querySelector('[data-order-timeline-status]');
        const content = timeline.querySelector('[data-order-timeline-content]');
        const retry = timeline.querySelector('[data-order-timeline-retry]');

        async function loadTimeline() {
            if (!timeline.open || content.firstElementChild || content.hasAttribute('aria-busy')) return;
            content.setAttribute('aria-busy', 'true');
            status.textContent = timeline.dataset.timelineLoading;
            retry.hidden = true;
            try {
                const url = new URL(timeline.dataset.timelineUrl, location.href);
                const result = parse(await get(url, null, { as: 'text', timeout: 15000 })).firstElementChild;
                if (result?.dataset.orderHistoryResult !== order.dataset.orderId) throw new Error();
                content.replaceChildren(result);
                status.textContent = '';
            } catch {
                status.textContent = timeline.dataset.timelineError;
                retry.hidden = false;
            } finally {
                content.removeAttribute('aria-busy');
            }
        }

        timeline.addEventListener('toggle', loadTimeline);
        retry.addEventListener('click', () => {
            timeline.querySelector('summary').focus({ preventScroll: true });
            loadTimeline();
        });
        loadTimeline();
    }

    async function refreshOrder(url, toolbar, sidebar) {
        const updated = parse(await get(url, null, { as: 'text', ajax: false, timeout: 15000 })).querySelector('[data-order-detail]');
        const newToolbar = updated?.querySelector(toolbarSelector);
        const newSidebar = updated?.querySelector(sidebarSelector);
        if (updated?.dataset.orderId !== order.dataset.orderId || !newToolbar || !newSidebar
            || [newToolbar, newSidebar].some(region => region.querySelector('script, iframe, object, embed'))) {
            throw new Error();
        }

        const newTimeline = newSidebar.querySelector(timelineSelector);
        if (newTimeline) newTimeline.open = sidebar.querySelector(timelineSelector)?.open === true;
        // The activity is the Comments history tab's panel (order-tabs.js), or part of Information where the order has
        // no such tab: replace the panel that holds it, or the activity alone.
        const panels = order.querySelector('[data-order-panels]');
        const comments = updated.querySelector('[data-order-panels] > [data-order-panel="comments"]');
        const previousComments = panels?.querySelector(':scope > [data-order-panel="comments"]');
        const regions = [[toolbar, newToolbar]];
        if (comments?.contains(newSidebar) && previousComments?.contains(sidebar)) {
            if (comments.querySelector('script, iframe, object, embed')) throw new Error();
            regions.push([previousComments, comments]);
        } else {
            regions.push([sidebar, newSidebar]);
        }
        // The slim bar's copy of the tabs carries the counts too.
        const slimTabs = order.querySelector('[data-order-slim-tabs]');
        const newSlimTabs = updated.querySelector('[data-order-slim-tabs]');
        if (slimTabs && newSlimTabs) regions.push([slimTabs, newSlimTabs]);
        for (const [previous, next] of regions) {
            previous.dispatchEvent(new CustomEvent('hyva:admin-picker:unmounting', { bubbles: true }));
            previous.replaceWith(next);
            next.dispatchEvent(new CustomEvent('hyva:admin-picker:mounted', { bubbles: true }));
        }
        newToolbar.dispatchEvent(new CustomEvent('hyva:admin-order:toolbar-updated', { bubbles: true }));
        bindHistory(newSidebar);
        return newSidebar;
    }

    // After an action changed the order (order-actions.js sends the order page Magento answered with): the header,
    // the slim bar's tabs and every panel come from that page, so the status, the totals, the items' quantities and
    // the documents' counts are current. The tab on show stays on show; a tab's content loads again. Sets
    // detail.replaced, or leaves it false when the page is not this order's (the caller then reloads).
    order.addEventListener('hyva:admin-order:replace', event => {
        const updated = event.detail?.document?.querySelector?.('[data-order-detail]');
        const toolbar = order.querySelector(toolbarSelector);
        const newToolbar = updated?.querySelector(toolbarSelector);
        const panels = order.querySelector('[data-order-panels]');
        if (!updated || updated.dataset.orderId !== order.dataset.orderId || !toolbar || !newToolbar || !panels) return;
        const regions = [[toolbar, newToolbar]];
        const slimTabs = order.querySelector('[data-order-slim-tabs]');
        const newSlimTabs = updated.querySelector('[data-order-slim-tabs]');
        if (slimTabs && newSlimTabs) regions.push([slimTabs, newSlimTabs]);
        const shown = panels.querySelector(':scope > [data-order-panel]:not([hidden])')?.dataset.orderPanel;
        const previous = new Map([...panels.querySelectorAll(':scope > [data-order-panel]')].map(panel => [panel.dataset.orderPanel, panel]));
        const next = [...updated.querySelectorAll('[data-order-panels] > [data-order-panel]')];
        if (next.length !== previous.size || next.some(panel => !previous.has(panel.dataset.orderPanel))) return;
        for (const panel of next) regions.push([previous.get(panel.dataset.orderPanel), panel]);
        if (regions.some(([, region]) => region.querySelector('script, iframe, object, embed'))) return;
        const timeline = order.querySelector(timelineSelector)?.open === true;
        for (const [before, after] of regions) {
            before.dispatchEvent(new CustomEvent('hyva:admin-picker:unmounting', { bubbles: true }));
            before.replaceWith(after);
            after.dispatchEvent(new CustomEvent('hyva:admin-picker:mounted', { bubbles: true }));
        }
        const newTimeline = order.querySelector(timelineSelector);
        if (newTimeline) newTimeline.open = timeline;
        newToolbar.dispatchEvent(new CustomEvent('hyva:admin-order:toolbar-updated', { bubbles: true }));
        bindHistory(order.querySelector(sidebarSelector));
        bindSide(order.querySelector('[data-order-side]'));
        // The tab on show loads its content again (order-tabs.js loads a panel from its retry button).
        const current = panels.querySelector(`:scope > [data-order-panel="${CSS.escape(shown ?? '')}"]`);
        if (current && !current.hidden) current.querySelector('[data-order-tab-retry]')?.click();
        event.detail.replaced = true;
    });

    // The slim bar is slim-header.js's; after a refresh it copies the new header's status badge.
    order.addEventListener('hyva:admin-order:toolbar-updated', () => {
        const badge = order.querySelector(`${toolbarSelector} [data-order-status]`);
        order.querySelector('[data-order-slim-status]')?.replaceChildren(...(badge ? [badge.cloneNode(true)] : []));
        order.dispatchEvent(new CustomEvent('hyva:admin-slim-header:refresh'));
    });

    // Copy buttons (the order number, the customer's email) copy their value and say so in their name.
    order.addEventListener('click', async event => {
        const button = event.target.closest('[data-order-copy]');
        if (!button) return;
        try {
            await navigator.clipboard.writeText(button.dataset.orderCopy);
        } catch {
            return;
        }
        const label = button.dataset.label ??= button.getAttribute('aria-label');
        button.setAttribute('aria-label', button.dataset.copiedLabel);
        button.dataset.copied = '';
        const status = order.querySelector('[data-order-copy-status]');
        if (status) {
            status.textContent = '';
            requestAnimationFrame(() => { status.textContent = button.dataset.copiedLabel; });
        }
        clearTimeout(button.copyTimer);
        button.copyTimer = setTimeout(() => {
            button.setAttribute('aria-label', label);
            delete button.dataset.copied;
        }, 2000);
    });

    bindHistory(order.querySelector(sidebarSelector));
    order.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches(commentSelector)) return;
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        if (saving || button.disabled) return;
        const toolbar = order.querySelector(toolbarSelector);
        const sidebar = form.closest(sidebarSelector);
        if (!toolbar || !sidebar) return;
        const status = sidebar.querySelector('[data-order-history-status]');
        const error = form.querySelector('[data-order-comment-error]');
        const reload = form.querySelector('[data-order-comment-reload]');
        const comment = form.elements.namedItem('history[comment]');
        const data = new FormData(form);
        data.set(comment.name, comment.value.trim());

        function showError(message) {
            status.textContent = '';
            error.textContent = message;
            error.hidden = false;
        }

        function restoreFocus(target) {
            const active = document.activeElement;
            if (!active || active === document.body || form.contains(active)) {
                target?.focus({ preventScroll: true });
            }
        }

        if (!data.get(comment.name) && data.get('history[status]') === form.dataset.currentStatus) {
            showError(form.dataset.invalid);
            comment.focus();
            return;
        }

        saving = button.disabled = form.inert = toolbar.inert = true;
        status.textContent = form.dataset.saving;
        error.hidden = true;
        let saved = false;
        try {
            const response = await post(form.action, new URLSearchParams(data), { as: 'response' });
            if (!response.ok) throw new Error();
            if (response.headers.get('Content-Type')?.includes('application/json')) {
                const result = await response.json();
                if (!result.error || typeof result.message !== 'string') throw new Error();
                button.disabled = false;
                showError(result.message);
                return;
            }
            if (!parse(await response.text()).querySelector('#order_history_block')) throw new Error();
            saved = true;
            const updated = await refreshOrder(form.dataset.returnUrl, toolbar, sidebar);
            updated.querySelector('[data-order-history-status]').textContent = form.dataset.saved;
            const focused = updated.querySelector('textarea[name="history[comment]"]') ?? updated.querySelector('#hyva-order-history');
            restoreFocus(focused);
        } catch {
            showError(saved ? form.dataset.refreshError : form.dataset.error);
            if (reload) reload.hidden = false;
        } finally {
            saving = form.inert = toolbar.inert = false;
            if (!error.hidden) restoreFocus(error);
        }
    });
})();
