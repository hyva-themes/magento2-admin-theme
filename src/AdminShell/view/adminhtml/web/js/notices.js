/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const panel = document.querySelector('[data-admin-notices]');
    if (!panel) return;

    const button = panel.querySelector('summary');
    const badge = panel.querySelector('[data-admin-notices-count]');
    const recent = panel.querySelector('[data-admin-notice-history]');
    const list = recent.querySelector('ul');
    const template = recent.querySelector('template');
    const globalNotices = panel.querySelector('[data-admin-global-notices]');
    const pageMessages = document.querySelector('.ha-page-messages');
    const types = ['error', 'warning', 'notice', 'success'];
    const storageKey = 'hyva-admin-notice-history';
    const scope = panel.dataset.session;
    const limit = 12;
    const seen = new WeakMap();
    let history = readHistory();
    let signedOut = false;

    const plainText = element => element.textContent.replace(/\s+/g, ' ').trim();
    const shorten = (value, length) => value.length > length ? value.slice(0, length - 1).trimEnd() + '…' : value;
    const messageKey = ({ type, text }) => `${type}:${text}`;

    function readHistory() {
        try {
            const saved = JSON.parse(sessionStorage.getItem(storageKey));
            if (saved?.scope === scope && Array.isArray(saved.messages)) {
                return saved.messages.filter(row => types.includes(row?.type) && typeof row.text === 'string').slice(0, limit);
            }
            if (saved) sessionStorage.removeItem(storageKey);
        } catch {
            // The current page's messages still work when session storage is unavailable.
        }
        return [];
    }

    function forgetHistory() {
        signedOut = true;
        try {
            sessionStorage.removeItem(storageKey);
        } catch {
            // Nothing was stored when session storage is unavailable.
        }
    }

    function render() {
        const persistent = [...panel.querySelectorAll('[data-admin-notice-preview]')]
            .map(row => row.dataset.adminNoticePreview);
        for (const section of globalNotices?.children || []) {
            if (section.matches('noscript, script, style, template, [hidden]')) continue;
            const rows = section.querySelectorAll('.message');
            for (const row of rows.length ? rows : [section]) {
                const text = plainText(row);
                if (text) persistent.push(text);
            }
        }

        list.replaceChildren(...history.map(row => {
            const item = template.content.cloneNode(true);
            const label = item.querySelector('span');
            label.dataset.type = row.type;
            label.textContent = label.dataset[row.type];
            item.querySelector('p').textContent = row.text;
            return item;
        }));
        recent.hidden = history.length === 0;

        const count = persistent.length + history.length;
        panel.hidden = count === 0;
        badge.hidden = count < 1;
        badge.textContent = count > 99 ? '99+' : count;
        button.setAttribute('aria-label', panel.dataset.countLabel.replace('%count%', count));
        // The card in the menu previews the first message; the panel beside it lists them all.
        const preview = panel.querySelector('[data-admin-notices-preview]');
        if (preview) preview.textContent = shorten(persistent[0] || history[0]?.text || '', 80);
        else button.dataset.adminTooltip = shorten(persistent[0] || history[0]?.text || '', 160);
    }

    function capturePageMessages() {
        if (!pageMessages) return;
        const additions = [];
        for (const element of pageMessages.querySelectorAll('.message')) {
            const type = types.find(type => element.classList.contains(`message-${type}`));
            const text = shorten(plainText(element), 1000);
            if (!type || !text) continue;

            const message = { type, text };
            const key = messageKey(message);
            if (seen.get(element) === key) continue;
            seen.set(element, key);
            additions.push(message);
        }
        if (!additions.length) return;

        const keys = new Set();
        history = [...additions, ...history].filter(message => {
            const key = messageKey(message);
            if (keys.has(key)) return false;
            keys.add(key);
            return true;
        }).slice(0, limit);
        if (!signedOut) {
            try {
                sessionStorage.setItem(storageKey, JSON.stringify({ scope, messages: history }));
            } catch {
                // Keep the messages available for this page.
            }
        }
        render();
    }

    render();
    capturePageMessages();
    if (pageMessages) {
        new MutationObserver(capturePageMessages).observe(pageMessages, { childList: true, characterData: true, subtree: true });
    }
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        history = readHistory();
        render();
    });

    document.addEventListener('click', event => {
        if (panel.open && !panel.contains(event.target)) panel.open = false;
    });
    document.addEventListener('click', event => {
        const link = event.target.closest?.('a[href]');
        if (link?.origin === location.origin && /\/auth\/logout(?:\/|$)/.test(link.pathname)) forgetHistory();
    }, true);
    document.addEventListener('hyva:admin-session:ended', forgetHistory);
    panel.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !panel.open) return;
        event.stopPropagation();
        panel.open = false;
        button.focus();
    });

    /* Actions on Needs attention items (see Hyva\AdminShell\Model\Attention): links are plain links; Post
       buttons send the form key and read an ActionResult ({ok, message, resolved, refresh}); event buttons hand
       over to the module that listens for them. */
    const urgentBadge = panel.querySelector('[data-attention-urgent]');
    const itemList = panel.querySelector('[data-attention-list]');
    const toast = message => window.hyvaAdminToasts?.show(message);

    function updateUrgent() {
        const urgent = panel.querySelectorAll('[data-attention-item][data-urgent="1"]').length;
        if (urgentBadge) {
            urgentBadge.hidden = urgent === 0;
            urgentBadge.textContent = panel.dataset.urgentLabel.replace('%count%', urgent);
        }
        // The card is red while anything urgent is left, amber otherwise.
        const [on, off] = urgent ? [button.dataset.toneUrgent, button.dataset.toneCalm]
            : [button.dataset.toneCalm, button.dataset.toneUrgent];
        if (on && off) {
            button.classList.remove(...off.split(' '));
            button.classList.add(...on.split(' '));
        }
    }

    // A refresh replaces the whole list, so it waits until no action is running; otherwise it could bring back
    // an item another action just resolved, or swap a busy button for a fresh one that can be pressed again.
    let refreshPending = false;
    const busy = () => itemList.querySelector('[aria-busy="true"]') !== null;

    // The item fades out and its row closes up before the counts change.
    async function removeItem(item) {
        if (item.dataset.leaving !== undefined) return;
        const rows = [...panel.querySelectorAll('[data-attention-item]:not([data-leaving])')];
        const next = rows[rows.indexOf(item) + 1] || rows[rows.indexOf(item) - 1];
        const hadFocus = item.contains(document.activeElement);
        const list = item.parentElement;
        if (window.hyvaAdminMotion) await window.hyvaAdminMotion.leave(item);
        else item.remove();
        if (list && !list.children.length) list.remove();
        updateUrgent();
        render();
        if (panel.hidden) panel.open = false;
        if (!hadFocus) return;
        const target = next?.querySelector('a[href], button:not([hidden])') || (panel.hidden ? null : button);
        target?.focus();
    }

    // Descriptions taller than three lines get Show more; measured while the panel is open, as it has no size before.
    function measure() {
        for (const text of panel.querySelectorAll('[data-attention-text]')) {
            const more = text.nextElementSibling;
            if (!more?.hasAttribute('data-attention-more')) continue;
            more.hidden = !text.hasAttribute('data-expanded') && text.scrollHeight <= text.clientHeight + 1;
        }
    }

    // Opened from the keyboard, focus moves to the first item's action, as in the design. A mouse or touch open
    // leaves focus on the button, so no row is tinted and no control lights up until the person picks one.
    let openedByKeyboard = false;
    button.addEventListener('click', event => { openedByKeyboard = event.detail === 0; });
    panel.addEventListener('toggle', () => {
        if (!panel.open) return;
        const moveFocus = openedByKeyboard;
        openedByKeyboard = false;
        requestAnimationFrame(() => {
            measure();
            if (!moveFocus) return;
            const first = panel.querySelector('[data-attention-item] :is(a[href], button:not([hidden]))');
            first?.focus({ preventScroll: true });
        });
    });

    async function refresh() {
        if (busy()) {
            refreshPending = true;
            return;
        }
        refreshPending = false;
        try {
            const response = await fetch(panel.dataset.attentionRefresh, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                redirect: 'error',
            });
            const data = await response.json();
            if (!response.ok || typeof data.html !== 'string') return;
            const hadFocus = itemList.contains(document.activeElement);
            itemList.innerHTML = data.html;
            updateUrgent();
            render();
            if (panel.hidden) panel.open = false;
            measure();
            if (hadFocus) (itemList.querySelector('a[href], button:not([hidden])') || (panel.hidden ? null : button))?.focus();
        } catch {
            // The panel keeps what it shows; the next page load brings it up to date.
        }
    }

    function setBusy(control, busy) {
        if (busy) {
            control.setAttribute('aria-busy', 'true');
            control.setAttribute('aria-disabled', 'true');
        } else {
            control.removeAttribute('aria-busy');
            control.removeAttribute('aria-disabled');
        }
    }

    async function send(url, fields) {
        const body = new URLSearchParams({ form_key: panel.dataset.formKey, ...fields });
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body,
            redirect: 'error',
        });
        let data = null;
        try {
            data = await response.json();
        } catch {
            // Not an ActionResult, such as an error page: treat it as a failure below.
        }
        if (!data || typeof data.ok !== 'boolean') return { ok: false, message: '', resolved: false, refresh: false };
        return data;
    }

    async function run(control, item, url, fields) {
        if (control.getAttribute('aria-busy') === 'true') return;
        const error = item.querySelector('[data-attention-error]');
        if (error) error.textContent = '';
        setBusy(control, true);
        let result;
        try {
            result = await send(url, fields);
        } catch {
            result = { ok: false, message: '', resolved: false, refresh: false };
        }
        setBusy(control, false);

        if (result.ok) toast(result.message || panel.dataset.attentionDone);
        else if (error) error.textContent = result.message || panel.dataset.attentionFailed;
        if (result.ok && result.resolved && item.isConnected && !result.refresh) removeItem(item);
        if (result.refresh || (refreshPending && !busy())) await refresh();
    }

    panel.addEventListener('click', event => {
        const more = event.target.closest?.('[data-attention-more]');
        if (more && panel.contains(more)) {
            const text = more.previousElementSibling;
            const expanded = !text.hasAttribute('data-expanded');
            text.toggleAttribute('data-expanded', expanded);
            more.setAttribute('aria-expanded', String(expanded));
            more.textContent = expanded ? panel.dataset.showLess : panel.dataset.showMore;
            return;
        }
        const control = event.target.closest?.('[data-attention-post], [data-attention-event], [data-attention-dismiss]');
        const item = control?.closest('[data-attention-item]');
        if (!item || !panel.contains(item)) return;
        event.preventDefault();
        if (control.getAttribute('aria-busy') === 'true') return;
        const ids = { item: item.dataset.attentionItem, action: control.dataset.attentionAction || '' };

        if (control.hasAttribute('data-attention-dismiss')) {
            run(control, item, panel.dataset.attentionDismiss, { item: ids.item });
            return;
        }

        if (control.dataset.attentionPost) {
            if (control.dataset.attentionConfirm && !window.confirm(control.dataset.attentionConfirm)) return;
            let params = {};
            try {
                params = JSON.parse(control.dataset.attentionParams || '{}');
            } catch {
                // Params come from the server; malformed ones are dropped rather than sent.
            }
            run(control, item, control.dataset.attentionPost, { ...params, ...ids });
            return;
        }

        let payload = {};
        try {
            payload = JSON.parse(control.dataset.attentionPayload || '{}');
        } catch {
            // As above.
        }
        control.dispatchEvent(new CustomEvent(control.dataset.attentionEvent, {
            bubbles: true,
            detail: {
                ...ids,
                payload,
                button: control,
                close: () => {
                    panel.open = false;
                },
                resolve: message => {
                    if (message) toast(message);
                    // After this click has finished, so the panel's outside-click check still finds the button.
                    setTimeout(() => {
                        if (item.isConnected) removeItem(item);
                    });
                },
            },
        }));
    });
})();
