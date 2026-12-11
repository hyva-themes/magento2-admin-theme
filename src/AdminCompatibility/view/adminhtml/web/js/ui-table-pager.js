/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// Pages a table whose rows are all on the page (templates/ui/table-pager.phtml): the rows of [data-pager-rows] in the
// closest [data-pager-scope] that are not [hidden] are counted and shown a page at a time; rows on other pages carry
// data-off-page. Rows added, removed or hidden later are picked up on their own.
(() => {
    function bind(pager) {
        const scope = pager.closest('[data-pager-scope]');
        const body = scope?.querySelector('[data-pager-rows]');
        if (!body || pager.hasAttribute('data-pager-bound')) return;
        pager.setAttribute('data-pager-bound', '');
        const count = pager.querySelector('[data-pager-count]');
        const size = pager.querySelector('[data-pager-size]');
        const status = pager.querySelector('[data-pager-status]');
        const previous = pager.querySelector('[data-pager-previous]');
        const next = pager.querySelector('[data-pager-next]');
        let page = 1;

        function update() {
            const rows = [...body.children].filter(row => !row.hidden);
            const perPage = Number(size.value) || rows.length || 1;
            const pages = Math.max(1, Math.ceil(rows.length / perPage));
            page = Math.min(Math.max(page, 1), pages);
            const start = (page - 1) * perPage;
            for (const row of body.children) {
                const index = rows.indexOf(row);
                row.toggleAttribute('data-off-page', index >= 0 && (index < start || index >= start + perPage));
            }
            const text = rows.length === 1 ? pager.dataset.one : pager.dataset.many.replace('%1', rows.length);
            if (count.textContent !== text) count.textContent = text;
            status.textContent = pager.dataset.of.replace('%1', page).replace('%2', pages);
            previous.disabled = page <= 1;
            next.disabled = page >= pages;
        }

        function go(step) {
            const focused = document.activeElement;
            page += step;
            update();
            if (focused?.disabled) (step < 0 ? next : previous).focus({ preventScroll: true });
        }

        previous.addEventListener('click', () => go(-1));
        next.addEventListener('click', () => go(1));
        // The page size is a view setting: it never marks the form as changed and is never posted.
        size.addEventListener('change', event => {
            event.stopPropagation();
            page = 1;
            update();
        });
        size.addEventListener('input', event => event.stopPropagation());
        new MutationObserver(records => {
            if (records.some(record => record.type === 'childList' || record.target.parentElement === body)) update();
        }).observe(body, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden'] });
        update();
    }

    document.querySelectorAll('[data-pager]').forEach(bind);
    document.addEventListener('hyva:admin-table:mounted', event => event.target.querySelectorAll?.('[data-pager]').forEach(bind));
})();
