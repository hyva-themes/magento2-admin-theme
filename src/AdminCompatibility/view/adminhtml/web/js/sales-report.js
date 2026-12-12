/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const { get } = window.hyvaAdminUtils;
    const report = document.querySelector('[data-admin-sales-report]');
    if (!report) return;

    const header = 'X-Hyva-Admin-Report';
    const action = report.dataset.reportAction;
    const status = report.querySelector('[data-report-status]');
    const feedback = report.querySelector('[data-report-errors]');
    const original = document.querySelector('[data-admin-original-page]');
    let filters = report.querySelector('[data-report-filter]');
    let results = report.querySelector('[data-report-results]');
    let request;

    function prepareFilters(form) {
        for (const field of form.querySelectorAll('[data-report-depends-on]')) {
            const choice = document.getElementById(field.dataset.reportDependsOn);
            if (!choice) continue;
            const sync = () => { field.hidden = choice.value !== '1'; };
            choice.addEventListener('change', sync);
            sync();
        }
        const from = form.elements.namedItem('report[from]');
        const to = form.elements.namedItem('report[to]');
        const error = form.querySelector('[data-report-range-error]');
        if (!from || !to || !error) return;

        function syncRange() {
            from.max = to.value;
            to.min = from.value;
            const invalid = from.validity.rangeOverflow || to.validity.rangeUnderflow;
            for (const date of [from, to]) {
                if (invalid) {
                    date.setAttribute('aria-invalid', 'true');
                    date.setAttribute('aria-describedby', error.id);
                } else {
                    date.removeAttribute('aria-invalid');
                    date.removeAttribute('aria-describedby');
                }
            }
            error.hidden = !invalid;
        }
        from.addEventListener('input', syncRange);
        to.addEventListener('input', syncRange);
        syncRange();
    }
    prepareFilters(filters);
    history.replaceState({ ...history.state, hyvaAdminReport: action }, '');

    function parse(html) {
        const template = document.createElement('template');
        template.innerHTML = html.trim();
        const fragment = template.content.firstElementChild;
        if (template.content.childNodes.length !== 1 || !fragment?.matches('[data-admin-sales-report]')
            || fragment.dataset.reportAction !== action || fragment.querySelector('script, iframe, object, embed')
        ) {
            throw new Error('Unexpected report fragment');
        }
        return fragment;
    }

    function updateFilters(next) {
        const focusId = filters.contains(document.activeElement) ? document.activeElement.id : '';
        filters.dispatchEvent(new Event('hyva:admin-picker:unmounting', { bubbles: true }));
        filters.replaceWith(next);
        filters = next;
        filters.dispatchEvent(new Event('hyva:admin-picker:mounted', { bubbles: true }));
        prepareFilters(filters);
        if (focusId) document.getElementById(focusId)?.focus({ preventScroll: true });
    }

    async function load(url, followHistory = false) {
        request?.abort();
        const active = new AbortController();
        request = active;
        results.setAttribute('aria-busy', 'true');
        status.textContent = report.dataset.reportLoading;
        try {
            const response = await get(url, null, {
                headers: { [header]: 'fragment' }, signal: active.signal, as: 'response', ajax: false, timeout: 0,
            });
            if (!response.ok || response.headers.get(header) !== 'fragment') throw new Error('Report fragment unavailable');
            const fragment = parse(await response.text());
            if (active.signal.aborted) return;
            const nextResults = fragment.querySelector('[data-report-results]');
            const nextFilters = fragment.querySelector('[data-report-filter]');
            const nextFeedback = fragment.querySelector('[data-report-errors]');
            const originalUrl = new URL(fragment.dataset.reportOriginal);
            if (!nextResults || !nextFilters || originalUrl.origin !== location.origin) {
                throw new Error('Report fragment incomplete');
            }
            const failed = Boolean(nextFeedback?.childElementCount);
            if (feedback) {
                feedback.hidden = !failed;
                feedback.replaceChildren(...(nextFeedback?.children ?? []));
            }
            if (failed && feedback && !followHistory) {
                status.textContent = '';
                return;
            }

            if (!followHistory && url.href !== location.href) {
                history.pushState({ ...history.state, hyvaAdminReport: action }, '', url);
            }
            if (followHistory) updateFilters(nextFilters);
            results.replaceWith(nextResults);
            results = nextResults;
            if (original) original.href = originalUrl;
            status.textContent = failed ? '' : report.dataset.reportUpdated;
        } catch {
            if (!active.signal.aborted) {
                if (followHistory) location.reload();
                else location.assign(url);
            }
        } finally {
            if (request === active) {
                request = null;
                results.removeAttribute('aria-busy');
            }
        }
    }

    report.addEventListener('submit', event => {
        if (event.defaultPrevented || event.target !== filters || filters.method !== 'get') return;
        const url = new URL(filters.action);
        if (url.origin !== location.origin) return;
        url.search = new URLSearchParams(new FormData(filters));
        event.preventDefault();
        load(url);
    });
    window.addEventListener('popstate', event => {
        if (event.state?.hyvaAdminReport === action) load(new URL(location.href), true);
    });

    document.addEventListener('click', event => {
        const link = event.target.closest('a[data-post]');
        const refresh = report.querySelector('[data-report-refresh]');
        if (!link || !refresh) return;
        try {
            const post = JSON.parse(link.dataset.post);
            if (post.action !== refresh.action || post.data?.code !== refresh.elements.code.value) return;
            event.preventDefault();
            refresh.requestSubmit();
        } catch {
            // Magento still owns other notice links.
        }
    });
})();
