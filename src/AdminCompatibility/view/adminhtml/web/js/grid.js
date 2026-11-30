/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const requestHeader = 'X-Hyva-Admin-Grid';
    const searchDelay = 500;
    const wideGrid = window.matchMedia('(min-width: 64rem)');
    const minimumGridHeight = 352;

    // On wide screens the table stretches to the bottom of the page, above the pager and footer, and scrolls
    // inside that space; it never gets shorter than a usable minimum.
    function fitViewport(grid) {
        if (!grid.hasAttribute('data-grid-fill') || typeof ResizeObserver === 'undefined') return;
        const viewport = grid.querySelector(viewportSelector);
        const card = grid.querySelector('[data-grid-card]');
        const main = grid.closest('.ha-main');
        const content = grid.closest('.ha-main-content');
        if (!viewport || !card || !main || !content) return;
        const footer = main.querySelector(':scope > .ha-footer');
        let frame;

        const fit = () => {
            frame = undefined;
            if (!grid.isConnected) return;
            if (!wideGrid.matches) {
                viewport.style.removeProperty('height');
                return;
            }
            const viewportBox = viewport.getBoundingClientRect();
            const cardBox = card.getBoundingClientRect();
            const mainBox = main.getBoundingClientRect();
            const top = viewportBox.top - mainBox.top + main.scrollTop;
            const afterInCard = cardBox.bottom - viewportBox.bottom;
            const afterCard = grid.getBoundingClientRect().bottom - cardBox.bottom;
            const footerSpace = footer ? footer.offsetHeight + parseFloat(getComputedStyle(footer).marginTop) : 0;
            const contentPadding = parseFloat(getComputedStyle(content).paddingBottom);
            const height = Math.max(minimumGridHeight,
                Math.floor(main.clientHeight - top - afterInCard - afterCard - contentPadding - footerSpace));
            if (Math.abs(viewport.offsetHeight - height) > 1) viewport.style.height = height + 'px';
        };

        const scheduleFit = () => { frame ??= requestAnimationFrame(fit); };
        const observer = new ResizeObserver(scheduleFit);
        observer.observe(main);
        for (const part of card.querySelectorAll('[data-grid-toolbar], [data-grid-massaction], [data-grid-status-tabs]')) {
            observer.observe(part);
        }
        wideGrid.addEventListener('change', scheduleFit);
        fit();

        return () => {
            observer.disconnect();
            wideGrid.removeEventListener('change', scheduleFit);
            if (frame !== undefined) cancelAnimationFrame(frame);
        };
    }

    // The refreshed grid replaces the search box, so keep anything typed while the request was running
    // and leave the caret at the end of the text.
    document.addEventListener('hyva:admin-grid:updated', event => {
        const before = event.detail?.previous?.querySelector('[data-grid-search]');
        const after = event.target.querySelector('[data-grid-search]');
        if (!before || !after) return;
        const typedSince = before.value !== after.value && before.value.trim() !== after.value.trim();
        if (before.value !== after.value) after.value = before.value;
        requestAnimationFrame(() => {
            if (document.activeElement === after) after.setSelectionRange(after.value.length, after.value.length);
            if (typedSince) after.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });
    const viewportSelector = '[data-grid-viewport]';

    function enhance(grid) {
        const table = grid.querySelector('[data-grid-table]');
        if (table) {
            table.dataset.gridReady = '';
            table.querySelectorAll('[data-grid-row-toggle]').forEach(button => {
                button.hidden = false;
            });
        }

        for (const form of grid.querySelectorAll('form[data-grid-request][data-grid-auto-submit]')) {
            const submit = form.querySelector('button[type="submit"]');
            if (submit) submit.hidden = true;
        }

        // Search updates the grid 500ms after the last keystroke; Enter still submits straight away.
        const search = grid.querySelector('[data-grid-search]');
        if (search) {
            let timer;
            let submitted = search.value.trim();
            search.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(() => {
                    if (!search.isConnected || search.value.trim() === submitted) return;
                    submitted = search.value.trim();
                    search.form.requestSubmit();
                }, searchDelay);
            });
            search.form.addEventListener('submit', () => clearTimeout(timer));
        }

        const input = grid.querySelector('[data-grid-filter-search-input]');
        if (!input) return;
        const fields = [...grid.querySelectorAll('[data-grid-filter-field]')];
        const empty = grid.querySelector('[data-grid-filter-empty]');
        input.closest('[data-grid-filter-search]').hidden = false;
        input.addEventListener('input', () => {
            const term = input.value.trim().toLocaleLowerCase();
            let visible = 0;
            for (const field of fields) {
                field.hidden = !field.dataset.gridFilterField.toLocaleLowerCase().includes(term);
                visible += Number(!field.hidden);
            }
            empty.hidden = visible > 0;
        });
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
    }

    function getFragment(html, id) {
        const template = document.createElement('template');
        template.innerHTML = html.trim();
        const fragment = template.content.firstElementChild;
        if (template.content.childNodes.length !== 1
            || !fragment?.matches('[data-admin-grid]') || fragment.dataset.gridId !== id
            || fragment.querySelector('script, iframe, object, embed')
        ) {
            throw new Error('Unexpected grid response');
        }
        return fragment;
    }

    function restoreFocus(previous, next, focused) {
        if (!previous.contains(focused)) return;
        const pagePosition = focused.closest('[data-grid-pagination]')?.dataset.gridPagination;
        const context = pagePosition ? next.querySelector('[data-grid-pagination="' + pagePosition + '"]') : next;
        const label = focused.getAttribute('aria-label') || focused.textContent.trim();
        const selector = ':is(a, button, input, select, summary)';
        const isVisible = control => !control.disabled && control.getClientRects().length > 0;
        const byAttribute = (attribute, value) => value
            ? Array.from(context?.querySelectorAll(`${selector}[${attribute}="${CSS.escape(value)}"]`) ?? []).find(isVisible)
            : undefined;
        const replacement = byAttribute('id', focused.id)
            ?? byAttribute('data-grid-focus-key', focused.dataset.gridFocusKey)
            ?? byAttribute('name', focused.name)
            ?? (label && Array.from(context?.querySelectorAll(selector) ?? []).find(control =>
                (control.getAttribute('aria-label') || control.textContent.trim()) === label && isVisible(control)));
        (replacement || context?.querySelector('input[type="number"]') || next).focus({ preventScroll: true });
    }

    function bind(initialGrid) {
        initialGrid.setAttribute('data-grid-bound', '');
        let grid = initialGrid;
        enhance(grid);
        let stopFitting = fitViewport(grid);

        if (!grid.dataset.gridEndpoint || !grid.dataset.gridId) return;
        let request;
        let pageJumpTimer;
        let requestedPageInput;
        const endpoint = new URL(grid.dataset.gridEndpoint, location.href);
        const customerSection = grid.closest('[data-customer-section]');
        const refreshError = customerSection?.closest('[data-customer-editor]')?.dataset.customerSectionError;
        const originalPage = grid.closest('.ha-shell')?.querySelector('.ha-footer [data-admin-original-page]');
        const announcements = document.createElement('div');
        announcements.className = 'sr-only';
        announcements.setAttribute('role', 'status');
        grid.after(announcements);
        if (!customerSection) {
            const initialUrl = grid.querySelector('[data-grid-sort-notice]') ? grid.dataset.gridStateUrl + location.hash : undefined;
            history.replaceState({ ...history.state, hyvaAdminGridState: grid.dataset.gridStateUrl }, '', initialUrl);
        }

        function isGridUrl(url) {
            return url.origin === location.origin
                && url.pathname.replace(/\/+$/, '') === endpoint.pathname.replace(/\/+$/, '');
        }

        async function refresh(url, { followHistory = false, reload = false, replace = false, applyFilters = false, pageInput = null } = {}) {
            const allowed = grid.dispatchEvent(new CustomEvent('hyva:admin-grid:before-refresh', {
                bubbles: true,
                cancelable: true,
                detail: { href: url.href, followHistory },
            }));
            if (!allowed) {
                if (followHistory) {
                    const state = grid.dataset.gridStateUrl;
                    history.pushState({ ...history.state, hyvaAdminGridState: state }, '', state);
                }
                return;
            }
            clearTimeout(pageJumpTimer);
            request?.abort();
            const active = new AbortController();
            request = active;
            requestedPageInput = pageInput;
            grid.setAttribute('aria-busy', 'true');
            if (customerSection) {
                announcements.className = 'sr-only';
                announcements.textContent = '';
            }
            try {
                const response = await fetch(url, {
                    headers: { [requestHeader]: 'fragment' },
                    cache: 'no-store',
                    mode: 'same-origin',
                    redirect: 'error',
                    signal: active.signal,
                });
                if (!response.ok || response.headers.get(requestHeader) !== 'fragment') {
                    throw new Error('Grid fragment unavailable');
                }
                const fragment = getFragment(await response.text(), grid.dataset.gridId);
                if (active.signal.aborted) return;

                const previous = grid;
                const focused = document.activeElement;
                const scrolledAcross = previous.querySelector(viewportSelector)?.scrollLeft ?? 0;
                const panel = fragment.querySelector('[data-grid-filter-panel]');
                if (panel && !applyFilters) {
                    panel.open = previous.querySelector('[data-grid-filter-panel]')?.open ?? false;
                }

                const sortNotice = fragment.querySelector('[data-grid-sort-notice]');
                const destination = sortNotice ? fragment.dataset.gridStateUrl : url.href;
                if (!customerSection) {
                    const state = { ...history.state, hyvaAdminGridState: fragment.dataset.gridStateUrl };
                    if (replace || (sortNotice && (followHistory || reload))) history.replaceState(state, '', destination);
                    else if (!followHistory && !reload && destination !== location.href) history.pushState(state, '', destination);
                    else history.replaceState(state, '');
                }
                grid = fragment;
                stopFitting?.();
                previous.replaceWith(grid);
                enhance(grid);
                stopFitting = fitViewport(grid);
                if (!customerSection && originalPage && grid.dataset.gridOriginalUrl) originalPage.href = grid.dataset.gridOriginalUrl;
                grid.dispatchEvent(new CustomEvent('hyva:admin-grid:updated', {
                    bubbles: true,
                    detail: { href: destination, previous, replace },
                }));
                const viewport = grid.querySelector(viewportSelector);
                if (viewport) viewport.scrollLeft = scrolledAcross;
                announcements.textContent = [sortNotice?.textContent.trim(), grid.dataset.gridSummary].filter(Boolean).join(' ');
                restoreFocus(previous, grid, focused);
            } catch {
                if (active.signal.aborted) return;
                if (customerSection) {
                    announcements.className = 'text-sm text-danger';
                    announcements.textContent = refreshError;
                } else if (!replace) {
                    if (followHistory) location.reload();
                    else location.assign(url);
                }
            } finally {
                if (request === active) {
                    request = null;
                    requestedPageInput = null;
                    grid.removeAttribute('aria-busy');
                }
            }
        }

        document.addEventListener('submit', event => {
            const form = event.target;
            if (event.defaultPrevented || !form.matches('form[data-grid-request]') || !grid.contains(form)
                || form.method !== 'get' || form.target && form.target !== '_self'
            ) return;
            const url = new URL(form.action);
            if (!isGridUrl(url)) return;

            url.search = new URLSearchParams(new FormData(form, event.submitter));
            event.preventDefault();
            refresh(url, {
                applyFilters: event.submitter?.hasAttribute('data-grid-apply'),
                pageInput: form.querySelector('[data-grid-page-number]')
            });
        });

        function jumpToPage(input) {
            if (grid.contains(input) && input.validity.valid && input.value !== input.defaultValue
                && (requestedPageInput !== input || request?.signal.aborted)) {
                input.form.requestSubmit();
            }
        }

        document.addEventListener('input', event => {
            const input = event.target;
            if (!input.matches('[data-grid-page-number]') || !grid.contains(input)) return;
            if (requestedPageInput === input) request?.abort();
            clearTimeout(pageJumpTimer);
            pageJumpTimer = setTimeout(() => jumpToPage(input), 450);
        });

        document.addEventListener('change', event => {
            const input = event.target;
            if (!grid.contains(input)) return;
            if (input.matches('select') && input.form?.matches('form[data-grid-request][data-grid-auto-submit]')) {
                input.form.requestSubmit();
                return;
            }
            if (!input.matches('[data-grid-page-number]')) return;
            clearTimeout(pageJumpTimer);
            jumpToPage(input);
        });

        document.addEventListener('click', event => {
            if (!grid.contains(event.target)) return;
            const button = event.target.closest('[data-grid-row-toggle]');
            if (button) {
                const row = button.closest('[data-grid-row]');
                const expanded = row.toggleAttribute('data-grid-expanded');
                button.setAttribute('aria-expanded', String(expanded));
                return;
            }

            const link = event.target.closest('a[data-grid-request]');
            if (event.defaultPrevented || !link || link.target && link.target !== '_self'
                || link.hasAttribute('download') || event.button !== 0 || event.ctrlKey || event.metaKey
                || event.shiftKey || event.altKey
            ) return;
            const url = new URL(link.href);
            if (!isGridUrl(url)) return;

            event.preventDefault();
            refresh(url);
        });

        document.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || event.defaultPrevented || !grid.contains(event.target)) return;
            const popup = event.target.closest('details[open][data-grid-sort], details[open][data-grid-page-sizes]');
            if (!popup) return;
            popup.open = false;
            popup.querySelector('summary').focus();
        });

        if (!customerSection) {
            window.addEventListener('popstate', event => {
                const url = new URL(event.state?.hyvaAdminGridState || location.href, location.href);
                if (isGridUrl(url)) refresh(url, { followHistory: true });
            });
        }
        document.addEventListener('hyva:admin-grid:refresh', event => {
            if (event.target !== grid) return;
            const href = event.detail?.href;
            const url = new URL(href || grid.dataset.gridStateUrl, location.href);
            if (isGridUrl(url)) refresh(url, { reload: !href, replace: event.detail?.replace === true });
        });
    }

    document.querySelectorAll('[data-admin-grid]').forEach(bind);
    document.addEventListener('hyva:admin-grid:mount', event => {
        const grid = event.target.closest?.('[data-admin-grid]');
        if (!grid || grid.hasAttribute('data-grid-bound')) return;
        bind(grid);
        grid.dispatchEvent(new CustomEvent('hyva:admin-grid:updated', { bubbles: true, detail: {} }));
    });
})();
