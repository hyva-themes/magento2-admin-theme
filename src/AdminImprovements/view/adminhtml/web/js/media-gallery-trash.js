/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

export function openMediaTrash(gallery, trigger) {
    const dialog = gallery.querySelector('[data-media-trash]');
    if (!dialog || dialog.open) return;
    const labels = dialog.dataset;
    const list = dialog.querySelector('[data-trash-items]');
    const status = dialog.querySelector('[data-trash-status]');
    const template = dialog.querySelector('template[data-trash-item]');
    const paging = dialog.querySelector('[data-trash-paging]');
    const previous = dialog.querySelector('[data-trash-previous]');
    const next = dialog.querySelector('[data-trash-next]');
    const close = dialog.querySelector('[data-trash-close]');
    const lifecycle = new AbortController();
    const listener = { signal: lifecycle.signal };
    const date = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });
    let page = 1;
    let busy = false;
    let changed = false;

    function showMessage(message = '', error = false) {
        status.textContent = message;
        status.toggleAttribute('data-error', error);
    }

    async function request(endpoint, body = null) {
        const url = new URL(endpoint, location.href);
        url.searchParams.set('isAjax', '1');
        if (!body) url.searchParams.set('page', page);
        const response = await fetch(url, {
            method: body ? 'POST' : 'GET',
            body,
            mode: 'same-origin',
            redirect: 'error',
            cache: 'no-store',
            signal: AbortSignal.any([lifecycle.signal, AbortSignal.timeout(15000)]),
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await response.json();
        if (!response.ok || data?.success !== true) throw new Error(data?.message || labels.error);
        return data;
    }

    async function load() {
        let data = await request(labels.listUrl);
        if (!data.items.length && page > 1) {
            page--;
            data = await request(labels.listUrl);
        }

        list.replaceChildren(...data.items.map(item => {
            const node = template.content.firstElementChild.cloneNode(true);
            const title = item.title || item.path.split('/').at(-1);
            node.querySelector('[data-trash-title]').textContent = title;
            node.querySelector('[data-trash-path]').textContent = item.path;
            const timestamp = new Date(item.trashed_at.replace(' ', 'T') + 'Z');
            const time = node.querySelector('time');
            if (!Number.isNaN(timestamp.getTime())) {
                time.dateTime = timestamp.toISOString();
                time.textContent = date.format(timestamp);
            }
            const button = node.querySelector('[data-trash-restore]');
            button.value = item.trash_id;
            button.setAttribute('aria-label', labels.restoreLabel.replace('%1', () => title));
            return node;
        }));
        previous.disabled = page === 1;
        next.disabled = !data.hasMore;
        paging.hidden = !data.hasMore && page === 1;
        return data.items.length > 0;
    }

    async function update(restoreId = null) {
        if (busy) return;
        busy = true;
        dialog.setAttribute('aria-busy', 'true');
        showMessage(labels.loading);
        try {
            if (restoreId) {
                await request(labels.restoreUrl, new URLSearchParams({ form_key: labels.formKey, restore_id: restoreId }));
                changed = true;
            }
            const hasItems = await load();
            if (restoreId) (list.querySelector('[data-trash-restore]') ?? close).focus();
            showMessage(restoreId ? labels.restored : hasItems ? '' : labels.empty);
        } catch (error) {
            if (!lifecycle.signal.aborted) {
                showMessage(error instanceof TypeError || error instanceof SyntaxError ? labels.error : error.message, true);
            }
        } finally {
            busy = false;
            dialog.removeAttribute('aria-busy');
        }
    }

    dialog.addEventListener('click', event => {
        const target = event.target.closest('button');
        if (!target || busy) return;
        if (target === close) dialog.close();
        else if (target === previous || target === next) {
            page += target === previous ? -1 : 1;
            update();
        } else if (target.matches('[data-trash-restore]')) {
            update(target.value);
        }
    }, listener);
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); }, listener);
    dialog.addEventListener('close', () => {
        lifecycle.abort();
        trigger.focus({ preventScroll: true });
        if (changed) gallery.dispatchEvent(new CustomEvent('hyva:admin-grid:refresh', { bubbles: true }));
    }, { once: true });

    list.replaceChildren();
    paging.hidden = true;
    dialog.showModal();
    update();
}
