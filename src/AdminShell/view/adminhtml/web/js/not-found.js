/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const start = () => {
        const page = document.querySelector('[data-admin-not-found]');
        if (!page) return;

        // Quick Search (Hyva_AdminImprovements) shows its sidebar trigger once it can open, so offer it only then.
        const search = page.querySelector('[data-not-found-search]');
        const trigger = document.querySelector('[data-admin-menu-find]');
        if (search && trigger && !trigger.hidden) {
            search.hidden = false;
            search.addEventListener('click', () => {
                const handled = !document.dispatchEvent(new CustomEvent('hyva-admin:quick-search-open', {
                    cancelable: true, detail: { term: '' },
                }));
                if (!handled) trigger.click();
            });
        }

        // A page opened in a fresh tab has nowhere to go back to.
        const back = page.querySelector('[data-not-found-back]');
        if (back && window.history.length > 1) {
            back.hidden = false;
            back.addEventListener('click', () => window.history.back());
        }
    };

    // Deferred scripts run in document order; waiting for DOMContentLoaded lets Quick Search set up first.
    if (document.readyState === 'complete') {
        start();
    } else {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    }
})();
