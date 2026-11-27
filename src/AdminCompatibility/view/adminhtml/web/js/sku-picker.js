/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

export function openConditionPicker(dialog, { url, options, values, apply, close, fallback, single = false }) {
    const endpoint = options ? null : new URL(url, location.href);
    if ((endpoint && endpoint.origin !== location.origin) || dialog.open) return false;

    const query = dialog.querySelector('[data-sku-query]');
    const results = dialog.querySelector('[data-sku-results]');
    const status = dialog.querySelector('[data-sku-status]');
    const more = dialog.querySelector('[data-sku-more]');
    const submit = dialog.querySelector('[data-sku-use]');
    const selected = new Set(values);
    const pageSize = 20;
    const events = new AbortController();
    let request;
    let term = '';
    let page = 1;
    query.value = dialog.returnValue = '';
    submit.disabled = single && !selected.size;
    results.replaceChildren();

    async function search(reset = false) {
        request?.abort();
        const controller = request = new AbortController();
        if (reset) {
            term = query.value.trim();
            page = 1;
            results.replaceChildren();
        }
        if (single && endpoint && !term) {
            results.removeAttribute('aria-busy');
            more.hidden = true;
            status.textContent = dialog.dataset.start;
            status.hidden = false;
            return;
        }
        results.setAttribute('aria-busy', 'true');
        more.hidden = true;
        status.hidden = true;
        try {
            let data;
            if (endpoint) {
                const url = new URL(endpoint);
                url.searchParams.set('searchKey', term);
                url.searchParams.set('page', String(page));
                url.searchParams.set('limit', String(pageSize));
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    mode: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal,
                });
                if (controller.signal.aborted) return;
                if (response.status === 422 && fallback) {
                    dialog.close('legacy');
                    return;
                }
                if (!response.ok) throw new Error();
                data = await response.json();
            } else {
                const needle = term.toLocaleLowerCase();
                const matches = options.filter(({ label, path, value }) =>
                    !needle || [label, path, value].some(text => text?.toLocaleLowerCase().includes(needle)));
                data = { options: matches.slice((page - 1) * pageSize, page * pageSize), total: matches.length };
            }
            if (controller.signal.aborted) return;
            if (!data.options) throw new Error();
            for (const { label, path, value: id } of Object.values(data.options)) {
                const value = single ? (/^[1-9][0-9]{0,9}$/.test(id) ? String(id) : '') : path;
                if (typeof label !== 'string' || typeof value !== 'string' || !value) continue;
                const item = dialog.querySelector('[data-sku-item]').content.firstElementChild.cloneNode(true);
                const check = item.querySelector('input');
                item.querySelector('span').textContent = path ? label + ' · ' + path : label;
                check.checked = selected.has(value);
                check.addEventListener('change', () => {
                    if (check.checked) {
                        if (single) selected.clear();
                        selected.add(value);
                    } else selected.delete(value);
                    if (single) submit.disabled = !selected.size;
                });
                results.append(item);
            }
            status.textContent = dialog.dataset.empty;
            status.hidden = results.childElementCount > 0;
            more.hidden = page * pageSize >= Number(data.total ?? 0);
            page++;
        } catch {
            if (controller.signal.aborted) return;
            status.textContent = dialog.dataset.error;
            status.hidden = false;
        } finally {
            if (!controller.signal.aborted) results.removeAttribute('aria-busy');
        }
    }

    const listener = { signal: events.signal };
    dialog.querySelector('[data-sku-close]').addEventListener('click', () => dialog.close(), listener);
    dialog.querySelector('[data-sku-search]').addEventListener('click', () => search(true), listener);
    more.addEventListener('click', () => search(), listener);
    query.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        search(true);
    }, listener);
    submit.addEventListener('click', async () => {
        submit.disabled = true;
        let applied = false;
        try {
            applied = await apply([...selected], events.signal);
        } catch {
            applied = false;
        } finally {
            if (!events.signal.aborted) submit.disabled = false;
        }
        if (events.signal.aborted) return;
        if (applied) dialog.close('apply');
        else {
            status.textContent = dialog.dataset.applyError;
            status.hidden = false;
        }
    }, listener);
    dialog.addEventListener('close', () => {
        request?.abort();
        events.abort();
        if (single && !dialog.open) results.replaceChildren();
        if (dialog.returnValue === 'legacy') fallback?.();
        else close?.(dialog.returnValue === 'apply');
    }, { once: true });
    dialog.showModal();
    search(true);
    return true;
}

export { openConditionPicker as openSkuPicker };
