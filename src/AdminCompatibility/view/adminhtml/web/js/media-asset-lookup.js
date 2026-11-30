/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const lookupSelector = '[data-gallery-lookup]';
    const pageSize = 24;
    const mounted = new WeakSet();

    function bindLookup(field) {
        if (mounted.has(field)) return;
        mounted.add(field);

        const search = field.querySelector('[data-lookup-search]');
        const input = search.querySelector('input');
        const select = field.querySelector('select');
        const status = field.querySelector('[data-lookup-status]');
        const more = field.querySelector('[data-lookup-more]');
        const encoded = field.querySelector('[data-lookup-value]');
        const endpoint = new URL(field.dataset.searchUrl, location.href);
        if (endpoint.origin !== location.origin) return;

        let page = 1;
        let debounce;
        let request;
        search.hidden = false;

        function retainSelection() {
            select.replaceChildren(...select.selectedOptions);
            if (!select.options.length) {
                const placeholder = new Option(field.dataset.placeholder, '');
                placeholder.disabled = true;
                select.add(placeholder);
            }
        }

        async function load(term) {
            if (!term) return;

            const controller = new AbortController();
            request = controller;
            status.textContent = field.dataset.loading;
            more.hidden = true;
            const url = new URL(endpoint);
            url.searchParams.set('searchKey', term);
            url.searchParams.set('page', String(page));
            url.searchParams.set('limit', String(pageSize));

            try {
                const response = await fetch(url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    mode: 'same-origin',
                    redirect: 'error',
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error('Lookup failed');
                const data = await response.json();
                if (data.success === false || (data.options && typeof data.options !== 'object')) {
                    throw new Error('Invalid lookup response');
                }
                if (!field.isConnected || controller.signal.aborted) return;

                const options = Object.values(data.options ?? []);
                if (options.length && select.options[0]?.disabled) select.remove(0);
                const values = new Set([...select.options].map(option => option.value));
                for (const { value, label } of options) {
                    if (/^[1-9][0-9]*$/.test(value) && typeof label === 'string' && !values.has(String(value))) {
                        select.add(new Option(label, String(value)));
                        values.add(String(value));
                    }
                }
                more.hidden = page * pageSize >= Number(data.total ?? 0);
                page++;
                status.textContent = options.length ? '' : field.dataset.noResults;
            } catch (error) {
                if (!controller.signal.aborted) status.textContent = field.dataset.error;
            }
        }

        input.addEventListener('input', () => {
            clearTimeout(debounce);
            request?.abort();
            page = 1;
            retainSelection();
            status.textContent = '';
            more.hidden = true;
            debounce = setTimeout(() => load(input.value.trim()), 250);
        });
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
        more.addEventListener('click', () => load(input.value.trim()));
        if (encoded) {
            select.addEventListener('change', () => {
                const values = [...select.selectedOptions].map(option => option.value);
                encoded.value = values.length ? '[' + values.join(',') + ']' : '';
            });
        }
    }

    document.querySelectorAll(lookupSelector).forEach(bindLookup);
    document.addEventListener('hyva:admin-grid:updated', event => {
        event.target.querySelectorAll(lookupSelector).forEach(bindLookup);
    });
})();
