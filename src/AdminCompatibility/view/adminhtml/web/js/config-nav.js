/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Configuration's page chrome (config/editor.phtml; design: Quick wins N5). The page prints its final shape and
 * module.css lays it out; this file adds:
 * - the Tree panel: a tab opens and closes its sections (ui-tree.js gives the keys); the current section's groups
 *   fold under it while "On this page" has no room (the fold list is hidden while the index shows, so the Tree's keys
 *   skip it); over the page (below 760px) a section link closes the panel as the page leaves;
 * - Recently viewed: the sections opened last, kept in this browser per admin account (localStorage, under
 *   hyva-admin:config-recent:<account>), only their ids: names and links come from the Tree on the page. Clear history
 *   can be undone from its toast;
 * - Save stays aria-disabled (still focusable) until something changes, then follows the editor's data-dirty;
 * - "On this page": each entry's unsaved dot (its group holds a changed field: data-config-changed, or a field whose
 *   value differs from the one printed) and its On/Off state, kept in step with the field;
 * - leaving with unsaved changes by a link, the Tree, a search result, Recently viewed or the scope asks in a dialog:
 *   Save (the form's own submit, as Save; the page then goes on only once Magento has taken the save, that is when
 *   the section comes back without errors and without a recovered draft), Discard (go without saving) or Stay.
 *   Closing the tab keeps the browser's own prompt (leave-guard.js);
 * - toasts for what happened before the page loaded: Changes discarded, the scope switched to.
 */
(() => {
    'use strict';

    const root = document.querySelector('.ha-config[data-config-page]');
    if (!root) return;

    const nav = root.querySelector('[data-config-nav]');
    const form = document.getElementById('config-edit-form');
    const frame = root.querySelector('[data-config-frame]');
    const save = root.querySelector('[data-config-save]');
    const dialog = root.querySelector('[data-config-leave]');
    const labels = JSON.parse(root.dataset.configLabels || '{}');
    const section = root.dataset.configPage;
    const fill = (text, ...values) => window.hyvaAdminUtils?.fill?.(text, ...values)
        ?? values.reduce((result, value, index) => result.replaceAll('%' + (index + 1), value), text);
    const session = {
        take(key) {
            try {
                const value = JSON.parse(sessionStorage.getItem(key) || 'null');
                sessionStorage.removeItem(key);
                return value;
            } catch {
                return null;
            }
        },
        put(key, value) {
            try {
                sessionStorage.setItem(key, JSON.stringify(value));
            } catch {
                // Private mode: the toast or the follow-up is skipped, nothing else.
            }
        },
    };
    const KEYS = { leave: 'hyva-admin:config-leave', toast: 'hyva-admin:config-toast' };
    const toast = text => text && window.hyvaAdminToasts?.show(text);
    const isDirty = () => root.hasAttribute('data-dirty') || !!frame?.hasAttribute('data-config-dirty');

    /* The Tree's tabs: the name and the twisty both open and close the tab's sections. */
    nav?.addEventListener('click', event => {
        const control = event.target.closest('[data-config-tab-toggle], [data-config-tab-name], [data-config-fold-toggle]');
        if (!control) return;
        const toggle = control.matches('[data-config-tab-name]')
            ? control.closest('[data-ui-tree-row]').querySelector('[data-config-tab-toggle]')
            : control;
        const list = document.getElementById(toggle.getAttribute('aria-controls'));
        if (!list) return;
        const open = toggle.getAttribute('aria-expanded') !== 'true';
        toggle.setAttribute('aria-expanded', String(open));
        list.hidden = !open;
    });

    /* The fold under the current section: there while "On this page" is not (same width as module.css). */
    const fold = nav?.querySelector('[data-config-fold]');
    const foldToggle = nav?.querySelector('[data-config-fold-toggle]');
    const wide = window.hyvaAdminPageQuery?.('73.5rem');
    let foldOpen = true;
    function syncFold() {
        if (!fold || !foldToggle || !wide) return;
        if (wide.matches) {
            foldOpen = foldToggle.getAttribute('aria-expanded') === 'true' || foldOpen;
            fold.hidden = true;
            foldToggle.setAttribute('aria-expanded', 'false');
            foldToggle.tabIndex = -1;
        } else {
            fold.hidden = !foldOpen;
            foldToggle.setAttribute('aria-expanded', String(foldOpen));
        }
    }
    foldToggle?.addEventListener('click', () => {
        foldOpen = foldToggle.getAttribute('aria-expanded') === 'true';
    });
    wide?.addEventListener('change', syncFold);
    syncFold();

    /* Over the page, the panel steps aside once one of its links takes the page somewhere. */
    nav?.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (link && link.hash && link.pathname === location.pathname && link.search === location.search
            && nav.matches(':popover-open')) {
            nav.hidePopover();
        }
    });

    /* Recently viewed. */
    const recentMenu = root.querySelector('[data-config-recent]');
    const recentKey = (() => {
        const scope = document.querySelector('meta[name="hyva-admin-appearance-scope"]')?.content;
        return scope ? 'hyva-admin:config-recent:' + scope : null;
    })();
    const readRecent = () => {
        try {
            const ids = JSON.parse(localStorage.getItem(recentKey) || '[]');
            return Array.isArray(ids) ? ids.filter(id => typeof id === 'string' && /^[\w-]+$/.test(id)).slice(0, 8) : [];
        } catch {
            return [];
        }
    };
    const writeRecent = ids => {
        try {
            if (ids.length) localStorage.setItem(recentKey, JSON.stringify(ids.slice(0, 8)));
            else localStorage.removeItem(recentKey);
        } catch {
            // Storage refused: the menu just has nothing to show.
        }
    };
    if (recentKey && section && nav?.querySelector(`[data-config-section="${CSS.escape(section)}"]`)) {
        writeRecent([section, ...readRecent().filter(id => id !== section)]);
    }

    function buildRecent() {
        const items = recentMenu.querySelector('[data-config-recent-items]');
        const rows = [];
        for (const id of readRecent()) {
            if (id === section || rows.length >= 6) continue;
            const link = nav.querySelector(`[data-config-section="${CSS.escape(id)}"]`);
            if (!link) continue;
            const row = recentMenu.querySelector('template[data-config-recent-item]').content.firstElementChild.cloneNode(true);
            row.href = link.href;
            row.querySelector('[data-config-recent-name]').textContent = link.textContent.trim();
            row.querySelector('[data-config-recent-tab]').textContent = link.closest('[data-config-tab]')
                ?.querySelector('[data-config-tab-name]')?.textContent.trim() ?? '';
            rows.push(row);
        }
        if (rows.length) {
            rows.push(recentMenu.querySelector('template[data-config-recent-clear]').content.cloneNode(true));
        } else {
            rows.push(recentMenu.querySelector('template[data-config-recent-empty]').content.cloneNode(true));
        }
        items.replaceChildren(...rows);
    }
    recentMenu?.addEventListener('beforetoggle', event => {
        if (event.newState === 'open') buildRecent();
    });
    recentMenu?.addEventListener('click', event => {
        if (!event.target.closest('[data-config-recent-clear-button]')) return;
        const before = readRecent();
        writeRecent(section ? [section] : []);
        recentMenu.hidePopover();
        // Over the page the panel would cover the toast and its Undo: it steps aside.
        if (nav.matches(':popover-open')) {
            nav.hidePopover();
            root.querySelector('.ha-config-nav-open')?.focus();
        } else {
            root.querySelector('[data-config-recent-trigger]')?.focus();
        }
        const icon = root.querySelector('[data-config-recent-trigger] svg')?.cloneNode(true);
        window.hyvaAdminToasts?.change({
            icon,
            eyebrow: labels.recent,
            title: labels.cleared,
            undoLabel: labels.undo,
            keepLabel: labels.done,
            undo: () => writeRecent(before),
        });
    });

    /* Save: disabled until there is something to save. */
    function syncSave() {
        if (!save) return;
        const dirty = root.hasAttribute('data-dirty');
        if (dirty) save.removeAttribute('aria-disabled');
        else save.setAttribute('aria-disabled', 'true');
    }
    save?.addEventListener('click', event => {
        if (save.getAttribute('aria-disabled') === 'true') event.preventDefault();
    });
    new MutationObserver(() => {
        syncSave();
        syncMarks();
    }).observe(root, { attributes: true, attributeFilter: ['data-dirty'] });
    syncSave();

    /* "On this page" and the fold: unsaved dots and On/Off states. */
    const entries = [...root.querySelectorAll('[data-config-index-link], [data-config-index-sub], [data-config-fold-sub]')].map(link => ({
        link,
        group: document.getElementById(decodeURIComponent(link.hash.slice(1))),
    })).filter(entry => entry.group);
    const initial = new WeakMap();
    const valueOf = control => control.type === 'checkbox' || control.type === 'radio'
        ? String(control.checked)
        : control.multiple ? [...control.selectedOptions].map(option => option.value).join('\u0000') : control.value;
    form?.querySelectorAll('input, select, textarea').forEach(control => initial.set(control, valueOf(control)));
    const changed = group => !!group.querySelector('[data-config-changed]')
        || [...group.querySelectorAll('input, select, textarea')].some(control => initial.has(control)
            && control.type !== 'search' && initial.get(control) !== valueOf(control));

    let marksFrame = 0;
    function syncMarks() {
        marksFrame = 0;
        const dirty = root.hasAttribute('data-dirty');
        const groups = new Map();
        for (const { link, group } of entries) {
            if (!groups.has(group)) groups.set(group, dirty && changed(group));
            link.toggleAttribute('data-dirty', groups.get(group));
        }
        for (const state of root.querySelectorAll('[data-config-switch-state]')) {
            const control = document.getElementById(state.dataset.configSwitchState);
            if (!control) continue;
            const on = control.type === 'checkbox' ? control.checked : control.value === '1';
            if (state.dataset.on !== String(on)) {
                state.dataset.on = String(on);
                state.textContent = on ? state.dataset.labelOn : state.dataset.labelOff;
            }
        }
    }
    const scheduleMarks = () => { marksFrame ||= requestAnimationFrame(syncMarks); };
    form?.addEventListener('change', scheduleMarks);
    form?.addEventListener('input', scheduleMarks);
    root.addEventListener('hyva-admin-config-changed', scheduleMarks);
    root.addEventListener('hyva-admin-config-field-state', scheduleMarks);
    // A recovered draft starts with its changes.
    if (root.hasAttribute('data-dirty')) scheduleMarks();

    /* Leaving with unsaved changes. */
    let destination = null;
    let returnFocus = null;
    const leaveTo = url => {
        document.dispatchEvent(new Event('hyva:admin-editor:leave'));
        location.assign(url);
    };
    let pendingScopeToast = '';
    function ask(url, from) {
        if (!dialog) return;
        destination = url;
        returnFocus = from ?? document.activeElement;
        if (nav?.matches(':popover-open')) nav.hidePopover();
        dialog.returnValue = '';
        dialog.showModal();
    }
    dialog?.addEventListener('close', () => {
        const to = destination;
        destination = null;
        const choice = dialog.returnValue;
        if (!to || choice === 'stay' || choice === '') {
            pendingScopeToast = '';
            returnFocus?.isConnected && returnFocus.focus({ preventScroll: true });
            return;
        }
        if (choice === 'discard') {
            session.put(KEYS.toast, { text: pendingScopeToast || labels.discarded });
            leaveTo(to);
            return;
        }
        if (choice === 'save' && save && form) {
            // Saved through the form as Save does; the page that comes back goes on to `to` once the save held.
            let submitted = false;
            const mark = event => { submitted = !event.defaultPrevented; };
            window.addEventListener('submit', mark, { once: true });
            session.put(KEYS.leave, { to, section, at: Date.now() });
            save.removeAttribute('aria-disabled');
            save.click();
            window.removeEventListener('submit', mark);
            if (!submitted) {
                session.take(KEYS.leave);
                syncSave();
            }
        }
    });

    const sameDocument = url => url.origin === location.origin && url.pathname === location.pathname
        && url.search === location.search;
    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
            || !isDirty() || !(event.target instanceof Element)) return;
        const link = event.target.closest('a[href]');
        if (!link || link.closest('[data-config-frame]') || link.hasAttribute('data-discard-changes') || link.hasAttribute('download')
            || (link.target && link.target !== '_self')) return;
        const url = new URL(link.href, location.href);
        if (url.origin !== location.origin || !/^https?:$/.test(url.protocol) || (sameDocument(url) && url.hash)) return;
        event.preventDefault();
        ask(url.href, link);
    });

    // The scope: the switcher asks before it changes the page's select.
    const scopeSelect = root.querySelector('[data-config-scope-select]');
    root.addEventListener('hyva-admin:scope-select', event => {
        if (!scopeSelect || !scopeSelect.closest('.ha-config-scope')?.contains(event.target)) return;
        const value = event.detail?.value;
        if (!value) return;
        const isDefault = scopeSelect.options[0]?.value === value && !scopeSelect.options[0].parentElement.matches('optgroup');
        const text = fill(isDefault ? labels.scopeDefault : labels.scopeOther, event.detail.label || '');
        if (isDirty()) {
            event.preventDefault();
            pendingScopeToast = text;
            ask(value, root.querySelector('.ha-config-scope [data-sv-trigger]'));
            return;
        }
        pendingScopeToast = text;
    });
    scopeSelect?.addEventListener('change', () => {
        session.put(KEYS.toast, { text: pendingScopeToast });
        leaveTo(scopeSelect.value);
    });
    // The header's Discard: the section again as saved, then its toast.
    root.querySelector('[data-config-discard]')?.addEventListener('click', event => {
        if (event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            session.put(KEYS.toast, { text: labels.discarded });
        }
    });

    /* What happened before this page loaded. */
    const pending = session.take(KEYS.leave);
    if (pending && pending.section === section && Date.now() - pending.at < 120000 && typeof pending.to === 'string') {
        const failed = root.hasAttribute('data-dirty') || document.querySelector('.ha-notices .message-error, .messages .message-error');
        const url = new URL(pending.to, location.href);
        if (!failed && url.origin === location.origin) {
            leaveTo(url.href);
            return;
        }
    }
    const note = session.take(KEYS.toast);
    if (note?.text) {
        const showNote = () => toast(note.text);
        if (window.hyvaAdminToasts) showNote();
        else window.addEventListener('load', showNote, { once: true });
    }
})();
