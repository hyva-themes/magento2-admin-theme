/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * One warning before leaving a form with unsaved changes, for every native editor:
 * - a page has unsaved changes while its save bar ([data-editor-toolbar], kept current by editor-savebar.js or the
 *   editor's own script) or another element that opts in ([data-leave-guard]) carries data-dirty;
 * - the browser's own leave prompt asks, so links, the menu, Quick Search, reload and closing the tab are all covered;
 * - the page leaves without asking when a form is submitted, on Discard ([data-discard-changes]), and when a script
 *   has already asked or saved the changes elsewhere: it fires hyva:admin-editor:leave on the document first (a scope
 *   switch that put its select back when refused, a script submitting with form.submit(), Go to Login).
 */
(() => {
    'use strict';

    const DIRTY = '[data-editor-toolbar][data-dirty], [data-leave-guard][data-dirty]';
    // Long enough for the page to start leaving; a submission that turns into a download keeps the page guarded.
    let leavingUntil = 0;
    const leave = () => { leavingUntil = Date.now() + 3000; };

    document.addEventListener('hyva:admin-editor:leave', leave);
    // Edits waiting in a draft are kept by edit-recovery.js before the login page opens.
    document.addEventListener('hyva:admin-session:before-login', leave);

    // Last in line, so a submission an editor holds back (to validate first) does not count until it really goes.
    window.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        // Attributes, not properties: a field named "method" or "target" would shadow them.
        const read = name => event.submitter?.getAttribute('form' + name) || event.target.getAttribute(name) || '';
        const target = read('target').toLowerCase();
        if (read('method').toLowerCase() !== 'dialog' && (target === '' || target === '_self')) leave();
    });

    document.addEventListener('click', event => {
        if (!event.defaultPrevented && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey
            && event.target instanceof Element && event.target.closest('a[href][data-discard-changes]')) {
            leave();
        }
    });

    window.addEventListener('beforeunload', event => {
        if (Date.now() < leavingUntil) {
            leavingUntil = 0;
            return;
        }
        if (!document.querySelector(DIRTY)) return;
        event.preventDefault();
        event.returnValue = '';
    });
    window.addEventListener('pageshow', () => { leavingUntil = 0; });
})();
