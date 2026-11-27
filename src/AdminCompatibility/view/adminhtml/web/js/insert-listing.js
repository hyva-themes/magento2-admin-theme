/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    window.hyvaAdminInsertListing = (dialog, { open, renderItem, includeItem, onConfirm, pageSize = 12 }) => {
        const results = dialog.querySelector('[data-insert-listing-results]');
        const message = dialog.querySelector('[data-insert-listing-status]');
        const selection = dialog.querySelector('[data-insert-listing-selection]');
        const filters = [...dialog.querySelectorAll('[data-insert-listing-filter]')];
        const previous = dialog.querySelector('[data-insert-listing-page="previous"]');
        const next = dialog.querySelector('[data-insert-listing-page="next"]');
        const confirm = dialog.querySelector('[data-insert-listing-confirm]');
        const selected = new Map();
        const bindings = Object.entries(JSON.parse(dialog.dataset.requestBindings || '{}'));
        const bindingFields = new Set(bindings.flatMap(([, name]) => [name, name + '[]']));
        let page = 1;
        let request;
        let timeout;
        let previousBindings;

        function updateSelection() {
            confirm.disabled = selected.size === 0;
            selection.textContent = selected.size ? dialog.dataset.selected.replace('%1', String(selected.size)) : '';
        }

        function addSelection(item) {
            const identity = String(item[dialog.dataset.identity]);
            const button = renderItem(item);
            button.setAttribute('aria-pressed', String(selected.has(identity)));
            button.addEventListener('click', () => {
                if (selected.has(identity)) selected.delete(identity);
                else selected.set(identity, item);
                button.setAttribute('aria-pressed', String(selected.has(identity)));
                updateSelection();
            });
            return button;
        }

        function addRequestBindings(url) {
            if (!bindings.length) return;
            const form = open.form;
            if (!form) throw new Error('Picker has no owning form');
            const controls = [...form.elements];
            const params = new URLSearchParams();
            for (const [param, name] of bindings) {
                const fields = controls.filter(field => field.name === name || field.name === name + '[]');
                if (!fields.length || fields.some(field => !['INPUT', 'SELECT', 'TEXTAREA'].includes(field.tagName)
                    || ['password', 'file', 'button', 'submit', 'reset', 'image'].includes(field.type))) {
                    selected.clear();
                    updateSelection();
                    throw new Error('Picker field unavailable');
                }
                const multiple = fields.some(field => field.name === name + '[]');
                const values = fields.filter(field => field.name === (multiple ? name + '[]' : name)).flatMap(field => {
                    if (field instanceof HTMLSelectElement && field.multiple) {
                        return [...field.selectedOptions].map(option => option.value);
                    }
                    if (['checkbox', 'radio'].includes(field.type) && !field.checked) return [];
                    return [field.value];
                });
                if (multiple) {
                    for (const value of values.filter(value => value !== '')) params.append(param + '[]', value);
                } else {
                    const value = values.at(-1);
                    if (value !== undefined) params.set(param, value);
                }
            }
            const current = params.toString();
            if (previousBindings !== undefined && current !== previousBindings) {
                selected.clear();
                updateSelection();
                page = 1;
            }
            previousBindings = current;
            for (const [param, value] of params) url.searchParams.append(param, value);
        }

        async function load() {
            request?.abort();
            request = new AbortController();
            const { signal } = request;
            results.setAttribute('aria-busy', 'true');
            message.textContent = dialog.dataset.loading;
            previous.disabled = next.disabled = true;
            try {
                const url = new URL(dialog.dataset.url, location.href);
                if (url.origin !== location.origin) throw new Error('Unexpected listing origin');
                addRequestBindings(url);
                url.searchParams.set('namespace', dialog.dataset.namespace);
                url.searchParams.set('isAjax', 'true');
                url.searchParams.set('paging[current]', page);
                url.searchParams.set('paging[pageSize]', pageSize);
                for (const filter of filters) {
                    const value = filter.value.trim();
                    if (value !== '') url.searchParams.set('filters[' + filter.dataset.insertListingFilter + ']', value);
                }
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    cache: 'no-store', mode: 'same-origin', redirect: 'error', signal,
                });
                const data = response.ok && await response.json();
                if (signal.aborted) return;
                const pages = Math.ceil(Number(data?.totalRecords) / pageSize);
                if (!Array.isArray(data?.items) || !Number.isFinite(pages)) throw new Error('Listing unavailable');

                const items = data.items.filter(item => {
                    const identity = item?.[dialog.dataset.identity];
                    return ((typeof identity === 'string' && identity !== '') || Number.isSafeInteger(identity))
                        && includeItem(item);
                });
                results.replaceChildren(...items.map(addSelection));
                message.textContent = items.length
                    ? dialog.dataset.page.replace('%1', String(page)).replace('%2', String(pages)) : dialog.dataset.noResults;
                previous.disabled = page <= 1;
                next.disabled = page >= pages;
            } catch {
                if (!signal.aborted) {
                    results.replaceChildren();
                    message.textContent = dialog.dataset.failed;
                    previous.disabled = page <= 1;
                }
            } finally {
                if (!signal.aborted) results.removeAttribute('aria-busy');
            }
        }

        function search(delay = 0) {
            request?.abort();
            clearTimeout(timeout);
            page = 1;
            if (delay) timeout = setTimeout(load, delay);
            else load();
        }

        for (const filter of filters) {
            if (filter instanceof HTMLSelectElement) filter.addEventListener('change', () => { if (dialog.open) search(); });
            else filter.addEventListener('input', () => search(200));
            filter.addEventListener('keydown', event => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                search();
            });
        }
        if (bindingFields.size) {
            open.form?.addEventListener('change', event => {
                if (dialog.open && bindingFields.has(event.target.name)) search();
            });
        }

        open.hidden = false;
        open.addEventListener('click', () => {
            selected.clear();
            previousBindings = undefined;
            updateSelection();
            for (const filter of filters) {
                filter.value = '';
                if (filter instanceof HTMLSelectElement) filter.dispatchEvent(new Event('change'));
            }
            dialog.showModal();
            filters[0]?.focus();
            search();
        });
        dialog.querySelector('[data-insert-listing-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => {
            request?.abort();
            clearTimeout(timeout);
            results.removeAttribute('aria-busy');
            results.replaceChildren();
        });
        previous.addEventListener('click', () => { page--; load(); });
        next.addEventListener('click', () => { page++; load(); });
        confirm.addEventListener('click', () => {
            onConfirm([...selected.values()]);
            dialog.close();
        });
    };
})();
