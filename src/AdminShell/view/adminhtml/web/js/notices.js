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
})();
