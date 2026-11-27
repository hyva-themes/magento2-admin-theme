/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

export function bindVariablePicker(trigger, dialog, { available, insert, focus, cancel }) {
    const title = dialog.querySelector('[data-variable-title]');
    const close = dialog.querySelector('[data-variable-close]');
    const query = dialog.querySelector('[data-variable-search]');
    const results = dialog.querySelector('[data-variable-results]');
    const status = dialog.querySelector('[data-variable-status]');
    const template = dialog.querySelector('[data-variable-option]');
    let request;
    let timer;
    let selected;
    let busy = false;

    function message(text, error = false) {
        status.textContent = text;
        status.hidden = !text;
        status.toggleAttribute('data-error', error);
    }

    async function load() {
        if (!dialog.open || busy) return;
        request?.abort();
        const current = new AbortController();
        request = current;
        const url = new URL(dialog.dataset.url, location.href);
        if (query.value.trim()) url.searchParams.set('search', query.value.trim());
        results.replaceChildren();
        message(dialog.dataset.loading);
        try {
            const response = await fetch(url, {
                mode: 'same-origin', redirect: 'error',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                signal: AbortSignal.any([current.signal, AbortSignal.timeout(15000)]),
            });
            const data = response.ok ? await response.json() : null;
            if (request !== current || current.signal.aborted || !dialog.open) return;
            if (!Array.isArray(data?.items) || data.errorMessage) throw new Error();
            const choices = document.createDocumentFragment();
            for (const { code, variable_name: name, variable_type: type } of data.items) {
                if (typeof name !== 'string' || typeof code !== 'string' || !/^[a-zA-Z0-9_./:-]+$/.test(code)) continue;
                const directive = type === 'default' ? `{{config path="${code}"}}`
                    : type === 'custom' ? `{{customVar code=${code}}}` : '';
                if (!directive) continue;
                const item = template.content.firstElementChild.cloneNode(true);
                item.querySelector('span').textContent = name;
                item.querySelector('code').textContent = code;
                const button = item.querySelector('button');
                if (selected === type + ':' + code) button.setAttribute('aria-current', 'true');
                button.addEventListener('click', async () => {
                    if (!dialog.open || busy) return;
                    busy = close.disabled = true;
                    try {
                        if (await insert(directive, name)) dialog.close('insert');
                        else message(dialog.dataset.insertError, true);
                    } catch {
                        message(dialog.dataset.insertError, true);
                    } finally {
                        busy = close.disabled = false;
                    }
                });
                choices.append(item);
            }
            results.append(choices);
            message(results.children.length ? '' : dialog.dataset.empty);
        } catch {
            if (request === current && !current.signal.aborted && dialog.open) message(dialog.dataset.loadError, true);
        }
    }

    function open(current = '') {
        if (dialog.open || !available()) return false;
        selected = current;
        title.textContent = selected ? dialog.dataset.editTitle : dialog.dataset.insertTitle;
        trigger?.focus();
        query.value = '';
        dialog.returnValue = '';
        dialog.showModal();
        load();
        return true;
    }

    trigger?.addEventListener('mousedown', event => event.preventDefault());
    trigger?.addEventListener('click', () => open());
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => {
        if (busy) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        request?.abort();
        clearTimeout(timer);
        if (dialog.returnValue === 'insert') focus();
        else if (cancel) cancel();
        else trigger?.focus();
    });
    query.addEventListener('input', () => {
        request?.abort();
        clearTimeout(timer);
        timer = setTimeout(load, 180);
    });
    query.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        clearTimeout(timer);
        load();
    });
    return open;
}
