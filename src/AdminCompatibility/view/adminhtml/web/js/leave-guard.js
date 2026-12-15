/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * One question before leaving a form with unsaved changes, for every native editor:
 * - a page has unsaved changes while its save bar ([data-editor-toolbar], kept current by editor-savebar.js or the
 *   editor's own script) or another element that opts in ([data-leave-guard]) carries data-dirty, or while
 *   Configuration's framed section ([data-config-frame]) carries data-config-dirty;
 * - a plain click on a link that takes this tab to another page of the admin (also Enter on a link and a script's
 *   link.click(): Quick Search, the Tree, grid rows) opens "Leave with unsaved changes?" (ui/leave-dialog.phtml),
 *   and so does a script through window.hyvaAdminLeaveGuard.ask() (a store view switch). Stay, Escape or × keeps
 *   the page and puts focus back. Discard goes, and the next page says "Changes discarded". Save, offered when one
 *   shown Save saves everything unsaved (the dirty elements are one editor's; their data-leave-save names it or says
 *   "none", otherwise the first shown [data-admin-save] that is not disabled or busy; it posts the dirty form), clicks
 *   it, so the editor's own checks run; the page that comes back goes on to the link only when that save held: a
 *   normal page load, soon after, from the page that saved, with no error message and no unsaved changes. Its
 *   success message goes along as a toast;
 * - links that open elsewhere (a new tab, a modifier key, a download, another site, a fragment of this page) and
 *   reload, back and closing the tab keep the browser's own leave prompt;
 * - the page leaves without asking when a form is submitted, on Discard ([data-discard-changes]), after a link's own
 *   confirmation ([data-admin-confirm]), and when a script has already asked or saved the changes elsewhere: it fires
 *   hyva:admin-editor:leave on the document first (a script submitting with form.submit(), Go to Login).
 */
(() => {
    'use strict';

    const DIRTY = '[data-editor-toolbar][data-dirty], [data-leave-guard][data-dirty], [data-config-frame][data-config-dirty]';
    const ERRORS = '.ha-notices .message-error, .messages .message-error';
    const SUCCESS = '.ha-page-messages .message-success, .messages .message-success';
    const KEYS = { pending: 'hyva-admin:leave-pending', toast: 'hyva-admin:leave-toast' };
    const dialog = document.querySelector('dialog[data-leave-dialog]');
    const note = dialog && document.getElementById(dialog.getAttribute('aria-describedby') ?? '');
    const saveChoice = dialog?.querySelector('[data-leave-save-choice]');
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
    const fill = (text, value) => window.hyvaAdminUtils?.fill?.(text, value) ?? String(text).replaceAll('%1', () => value);
    const setText = (element, text) => {
        if (window.hyvaAdminUtils?.setText) window.hyvaAdminUtils.setText(element, text);
        else if (element.textContent !== text) element.textContent = text;
    };
    const here = () => location.href.split('#')[0];
    const dirtyMarker = () => document.querySelector(DIRTY);

    // Long enough for the page to start leaving; a submission that turns into a download keeps the page guarded.
    let leavingUntil = 0;
    const leave = () => { leavingUntil = Date.now() + 3000; };
    const go = url => {
        leave();
        location.assign(url);
    };

    /* After Save in the dialog: the first submission that really goes notes where to go once it has held. */
    let armed = null;
    const disarm = () => { armed = null; };
    const departing = () => {
        if (!armed) return;
        if (Date.now() < armed.until) session.put(KEYS.pending, { to: armed.to, from: here(), at: Date.now() });
        armed = null;
    };
    // The editor refused the save, or the person went back to work (a confirmation the save opens may be answered).
    window.addEventListener('invalid', disarm, true);
    for (const type of ['pointerdown', 'keydown']) {
        window.addEventListener(type, event => {
            if (armed && event.isTrusted && !document.querySelector('dialog:modal')) disarm();
        }, true);
    }

    document.addEventListener('hyva:admin-editor:leave', () => {
        leave();
        departing();
    });
    // Edits waiting in a draft are kept by edit-recovery.js before the login page opens.
    document.addEventListener('hyva:admin-session:before-login', leave);

    // Last in line, so a submission an editor holds back (to validate first) does not count until it really goes.
    window.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        // Attributes, not properties: a field named "method" or "target" would shadow them.
        const read = name => event.submitter?.getAttribute('form' + name) || event.target.getAttribute(name) || '';
        const target = read('target').toLowerCase();
        if (read('method').toLowerCase() !== 'dialog' && (target === '' || target === '_self')) {
            leave();
            departing();
        }
    });

    /*
     * The page's Save, when clicking it saves everything unsaved: the dirty elements belong to one editor (each sits
     * in the outermost one), none says data-leave-save="none" and they name at most one Save; without a name, the
     * first shown [data-admin-save]. That control is shown (a Save in a hidden tab could not show its errors), usable,
     * and posts the form a dirty element is or sits in.
     */
    function saveControl() {
        const markers = [...document.querySelectorAll(DIRTY)];
        if (!markers.length || markers.filter(marker => !markers.some(other => other !== marker && other.contains(marker))).length > 1) {
            return null;
        }
        const names = new Set(markers.map(marker => marker.getAttribute('data-leave-save') ?? '').filter(name => name !== ''));
        if (names.has('none') || names.size > 1) return null;
        const [named = ''] = names;
        let control = null;
        try {
            control = named !== '' ? document.querySelector(named)
                : [...document.querySelectorAll('[data-admin-save]')].find(button => button.getClientRects().length);
        } catch {
            return null;
        }
        if (!control || !control.getClientRects().length || control.disabled || control.getAttribute('aria-disabled') === 'true'
            || control.closest('[aria-busy="true"]')) return null;
        const owner = control.form ?? null;
        return markers.every(marker => {
            const form = marker instanceof HTMLFormElement ? marker : marker.closest('form');
            return !form || !owner || form === owner;
        }) ? control : null;
    }

    let request = null;
    /** Ask before going to `url`: the dialog opens even if nothing is dirty, so call it when dirty() is true. */
    function ask(url, { from = document.activeElement, toast = '' } = {}) {
        if (!dialog) return false;
        let to;
        try {
            to = new URL(url, location.href);
        } catch {
            return false;
        }
        if (dialog.open) return true;
        const marker = dirtyMarker();
        const save = saveControl();
        const subject = marker?.getAttribute('data-leave-subject')?.trim() ?? '';
        const text = dialog.dataset[(save ? 'text' : 'textUnsaveable') + (subject ? 'Subject' : '')] ?? '';
        if (note) setText(note, fill(text, subject));
        if (saveChoice && saveChoice.hidden !== !save) saveChoice.hidden = !save;
        request = { to: to.href, from, toast: String(toast || '') };
        // A popover the link sat in (Configuration's Tree over the page) can step aside first.
        document.dispatchEvent(new CustomEvent('hyva:admin-leave:ask', { detail: { url: to.href } }));
        dialog.returnValue = '';
        dialog.showModal();
        return true;
    }

    dialog?.addEventListener('close', () => {
        const current = request;
        request = null;
        if (!current) return;
        const choice = dialog.returnValue;
        if (choice === 'discard') {
            session.put(KEYS.toast, { text: current.toast || dialog.dataset.discarded });
            go(current.to);
            return;
        }
        const save = choice === 'save' ? saveControl() : null;
        if (save) {
            armed = { to: current.to, until: Date.now() + 30000 };
            save.click();
            return;
        }
        if (current.from instanceof HTMLElement && current.from.isConnected) current.from.focus({ preventScroll: true });
    });

    // On window, so every link's own handler has run first and a link it took over (defaultPrevented) is left alone.
    window.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
            || !(event.target instanceof Element)) return;
        const link = event.target.closest('a[href]');
        if (!link) return;
        if (link.hasAttribute('data-discard-changes') || link.hasAttribute('data-admin-confirm')) {
            leave();
            return;
        }
        const target = (link.getAttribute('target') ?? '').toLowerCase();
        if (!dialog || !dirtyMarker() || link.hasAttribute('download') || (target !== '' && target !== '_self')) return;
        let url;
        try {
            url = new URL(link.getAttribute('href'), document.baseURI);
        } catch {
            return;
        }
        if (!/^https?:$/.test(url.protocol) || url.origin !== location.origin
            || (url.href.includes('#') && url.href.split('#')[0] === here())) return;
        event.preventDefault();
        ask(url.href, { from: link });
    });

    window.addEventListener('beforeunload', event => {
        if (Date.now() < leavingUntil) {
            leavingUntil = 0;
            return;
        }
        if (!dirtyMarker()) return;
        event.preventDefault();
        event.returnValue = '';
    });
    window.addEventListener('pageshow', event => {
        leavingUntil = 0;
        // Back from the back/forward cache: the save that was waited for has gone.
        if (event.persisted) disarm();
    });

    window.hyvaAdminLeaveGuard = Object.freeze({ dirty: () => !!dirtyMarker(), ask });

    /* What happened before this page loaded. */
    const toast = session.take(KEYS.toast);
    const pending = session.take(KEYS.pending);
    // Read now: toasts.js turns the page's success message into a toast of its own.
    const saved = document.querySelector(SUCCESS)?.textContent.replace(/\s+/g, ' ').trim() ?? '';
    const resume = () => {
        if (!pending || typeof pending.to !== 'string' || typeof pending.from !== 'string'
            || !(Date.now() - pending.at < 120000)) return;
        let to;
        let from;
        try {
            to = new URL(pending.to, location.href);
            from = new URL(pending.from, location.href);
        } catch {
            return;
        }
        const timing = performance.getEntriesByType?.('navigation')?.[0];
        if (to.origin !== location.origin || from.origin !== location.origin || (timing && timing.type !== 'navigate')) return;
        if (document.referrer) {
            const referrer = new URL(document.referrer);
            if (referrer.origin !== from.origin || referrer.pathname !== from.pathname) return;
        }
        // Once every editor script has run (deferred scripts run before DOMContentLoaded): a refused save comes back
        // with its error and as a recovered draft.
        const goOn = () => {
            if (document.querySelector(ERRORS) || dirtyMarker()) return;
            session.put(KEYS.toast, { text: saved || dialog?.dataset.saved || '' });
            go(to.href);
        };
        if (document.readyState === 'complete' || timing?.domContentLoadedEventStart > 0) goOn();
        else document.addEventListener('DOMContentLoaded', goOn, { once: true });
    };
    resume();

    if (typeof toast?.text === 'string' && toast.text !== '') {
        const show = () => window.hyvaAdminToasts?.show(toast.text);
        if (window.hyvaAdminToasts) show();
        else window.addEventListener('load', show, { once: true });
    }
})();
