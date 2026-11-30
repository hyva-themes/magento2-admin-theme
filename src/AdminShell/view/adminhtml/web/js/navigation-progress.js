/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const root = document.documentElement;
    // Loader line: shown from the moment a same-site page is requested until it replaces this one.
    let timer;
    const stop = () => { clearTimeout(timer); delete root.dataset.navigating; };
    const start = () => { clearTimeout(timer); root.dataset.navigating = ''; timer = setTimeout(stop, 20000); };
    const quiet = element => !!element?.closest?.('[download], [data-navigation-progress="off"]');
    if ('navigation' in window) {
        navigation.addEventListener('navigate', event => {
            if (event.hashChange || event.downloadRequest !== null || event.destination.sameDocument
                || new URL(event.destination.url).origin !== location.origin || quiet(event.sourceElement)) return;
            start();
        });
        navigation.addEventListener('navigateerror', stop);
    } else {
        const sameTab = target => !target || target.toLowerCase() === '_self';
        addEventListener('click', event => {
            const link = event.target.closest?.('a[href]');
            if (!link || link.origin !== location.origin || event.defaultPrevented || event.button || event.metaKey
                || event.ctrlKey || event.shiftKey || event.altKey || !sameTab(link.target) || quiet(link)) return;
            const fragment = link.href.includes('#') && link.pathname === location.pathname && link.search === location.search;
            if (!fragment) start();
        });
        addEventListener('submit', event => {
            const { target: form, submitter } = event;
            if (!(form instanceof HTMLFormElement) || event.defaultPrevented || quiet(form) || quiet(submitter)) return;
            const target = submitter?.getAttribute('formtarget') ?? form.target;
            const method = submitter?.getAttribute('formmethod') ?? form.method;
            if (!sameTab(target) || method.toLowerCase() === 'dialog') return;
            const action = submitter?.getAttribute('formaction') ?? form.getAttribute('action');
            try {
                if (new URL(action || location.href, document.baseURI).origin === location.origin) start();
            } catch {}
        });
    }
    // Hide it before the browser captures this page for the transition, and when a page returns from the back/forward cache.
    addEventListener('pageswap', stop);
    addEventListener('pageshow', stop);
})();
