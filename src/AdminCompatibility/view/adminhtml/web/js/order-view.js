/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const order = document.querySelector('[data-order-detail]');
    if (!order) return;

    const toolbarSelector = '[data-order-toolbar]';
    const sidebarSelector = '[data-order-history-sidebar]';
    const timelineSelector = '[data-order-timeline]';
    const commentSelector = '[data-order-comment]';
    const actionSelector = '[data-order-action], [data-order-gift-form]';
    let saving = false;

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
        const comment = sidebar?.querySelector(commentSelector);
        if (comment) comment.hidden = false;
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
                const response = await fetch(url, {
                    cache: 'no-store', mode: 'same-origin', redirect: 'error',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    signal: AbortSignal.timeout(15000),
                });
                if (!response.ok) throw new Error();
                const result = parse(await response.text()).firstElementChild;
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
        const response = await fetch(url, {
            cache: 'no-store', mode: 'same-origin', redirect: 'error', signal: AbortSignal.timeout(15000),
        });
        if (!response.ok) throw new Error();

        const updated = parse(await response.text()).querySelector('[data-order-detail]');
        const newToolbar = updated?.querySelector(toolbarSelector);
        const newSidebar = updated?.querySelector(sidebarSelector);
        if (updated?.dataset.orderId !== order.dataset.orderId || !newToolbar || !newSidebar
            || [newToolbar, newSidebar].some(region => region.querySelector('script, iframe, object, embed'))) {
            throw new Error();
        }

        // The Comments tab's panel (order-tabs.js) lists the new note too; an order's first note brings the panel.
        const panels = order.querySelector('[data-order-panels]');
        const comments = updated.querySelector('[data-order-panels] > [data-order-panel="comments"]');
        if (panels && comments && !comments.querySelector('script, iframe, object, embed')) {
            const previous = panels.querySelector(':scope > [data-order-panel="comments"]');
            const after = comments.nextElementSibling?.dataset.orderPanel;
            if (previous) previous.replaceWith(comments);
            else panels.insertBefore(comments, after ? panels.querySelector(`:scope > [data-order-panel="${CSS.escape(after)}"]`) : null);
        }

        const newTimeline = newSidebar.querySelector(timelineSelector);
        if (newTimeline) newTimeline.open = sidebar.querySelector(timelineSelector)?.open === true;
        for (const [previous, next] of [[toolbar, newToolbar], [sidebar, newSidebar]]) {
            previous.dispatchEvent(new CustomEvent('hyva:admin-picker:unmounting', { bubbles: true }));
            previous.replaceWith(next);
            next.dispatchEvent(new CustomEvent('hyva:admin-picker:mounted', { bubbles: true }));
        }
        newToolbar.dispatchEvent(new CustomEvent('hyva:admin-order:toolbar-updated', { bubbles: true }));
        bindHistory(newSidebar);
        return newSidebar;
    }

    // Slim bar: once the header has scrolled away it slides in (data-product-slim, as on the product page) and the
    // header's actions move into it, and back when the header returns; never while one of their menus is open.
    const pane = order.closest('.ha-main');
    const slimSlot = order.querySelector('[data-order-actions-slot="slim"]');
    if (pane && slimSlot) {
        let slim = false;
        let watcher = null;
        const place = () => {
            const actions = order.querySelector(`${toolbarSelector} [data-order-actions], [data-order-actions-slot="slim"] [data-order-actions]`);
            const target = slim ? slimSlot : order.querySelector('[data-order-actions-slot="header"]');
            if (!actions || !target || actions.parentElement === target
                || actions.querySelector(':popover-open, dialog[open], details[open]')) return;
            const focused = actions.contains(document.activeElement) ? document.activeElement : null;
            target.append(actions);
            focused?.focus({ preventScroll: true });
        };
        const watch = () => {
            watcher?.disconnect();
            const header = order.querySelector(toolbarSelector);
            if (!header) return;
            watcher = new IntersectionObserver(([entry]) => {
                slim = !entry.isIntersecting && entry.boundingClientRect.top < (entry.rootBounds?.top ?? 0) + 1;
                order.toggleAttribute('data-product-slim', slim);
                place();
            }, { root: pane, threshold: 0 });
            watcher.observe(header);
        };
        const bleed = () => {
            const offset = order.getBoundingClientRect().left - pane.getBoundingClientRect().left;
            order.style.setProperty('--ha-product-bleed', Math.max(0, Math.round(offset)) + 'px');
        };
        // A move held back by an open menu or dialog happens once it closes.
        order.addEventListener('toggle', () => setTimeout(place, 0), true);
        order.addEventListener('close', () => setTimeout(place, 0), true);
        // A refreshed header brings its own actions: the ones still in the slim bar go.
        order.addEventListener('hyva:admin-order:toolbar-updated', () => {
            slimSlot.replaceChildren();
            const title = order.querySelector(`${toolbarSelector} h1`);
            order.querySelector('[data-order-slim-status]')?.replaceChildren(
                ...[...(title?.parentElement.children ?? [])].filter(node => node !== title).map(node => node.cloneNode(true))
            );
            watch();
            place();
        });
        new ResizeObserver(bleed).observe(pane);
        bleed();
        watch();
    }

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
            const response = await fetch(form.action, {
                method: 'POST', body: new URLSearchParams(data), mode: 'same-origin', redirect: 'error',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: AbortSignal.timeout(30000),
            });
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
