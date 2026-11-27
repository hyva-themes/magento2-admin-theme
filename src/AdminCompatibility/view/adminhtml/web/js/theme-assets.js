/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const browser = document.querySelector('[data-theme-assets]');
    if (!browser) return;

    const css = document.getElementById('hyva-theme-css');
    const formKey = css.form.elements.namedItem('form_key').value;
    const confirm = document.getElementById('hyva-theme-asset-confirm');
    const title = browser.querySelector('[data-asset-title]');
    const status = browser.querySelector('[data-asset-status]');
    const breadcrumbs = browser.querySelector('[data-asset-breadcrumbs]');
    const folders = browser.querySelector('[data-asset-folders]');
    const files = browser.querySelector('[data-asset-files]');
    const empty = browser.querySelector('[data-asset-empty]');
    const folderTemplate = browser.querySelector('[data-asset-folder-template]');
    const fileTemplate = browser.querySelector('[data-asset-file-template]');
    const newFolder = browser.querySelector('[data-asset-new-folder]');
    const upload = browser.querySelector('[data-asset-upload]');
    const uploadFiles = upload.elements.namedItem('file');
    const removeFile = browser.querySelector('[data-asset-delete-file]');
    const removeFolder = browser.querySelector('[data-asset-delete-folder]');
    const insert = browser.querySelector('[data-asset-insert]');
    const refresh = browser.querySelector('[data-asset-refresh]');
    let active;

    function localUrl(value) {
        const url = new URL(value, window.location.href);
        if (url.origin !== window.location.origin) throw new Error();
        return url;
    }

    async function request(context, action, args = {}, body) {
        const url = localUrl(context.routes[action]);
        url.searchParams.set('node', context.node);
        url.searchParams.set('isAjax', '1');
        for (const [key, value] of Object.entries(args)) {
            url.searchParams.set(key, value);
        }
        if (body) body.set('form_key', formKey);
        const response = await fetch(url, {
            method: body ? 'POST' : 'GET', body, redirect: 'error',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        const text = await response.text();
        if (response.ok && action === 'onInsert' && text.startsWith('../')) return text;
        if (response.ok && !text.trim() && (action === 'deleteFiles' || action === 'deleteFolder')) return;
        let result;
        try {
            result = JSON.parse(text);
        } catch {
            throw new Error();
        }
        if (!response.ok || result.error || result.ajaxExpired) {
            throw new Error(result.message || (typeof result.error === 'string' ? result.error : ''));
        }
        return result;
    }

    function show(message) {
        status.textContent = message;
        status.hidden = !message;
    }

    function updateActions(context) {
        const unavailable = context.busy || !context.items;
        newFolder.querySelector('button').disabled = unavailable;
        upload.querySelector('button').disabled = unavailable;
        removeFolder.disabled = unavailable || context.node === 'root';
        removeFile.disabled = insert.disabled = unavailable || !context.selected;
        refresh.disabled = context.busy;
        browser.setAttribute('aria-busy', String(context.busy));
    }

    async function run(context, action) {
        if (!context || context !== active || context.busy) return;
        context.busy = true;
        updateActions(context);
        show(browser.dataset.loading);
        try {
            await action();
        } catch (error) {
            if (context === active) show(error.message || browser.dataset.failed);
        } finally {
            context.busy = false;
            if (context === active) updateActions(context);
        }
    }

    function render(context) {
        const data = context.items;
        const current = data.breadcrumbs.at(-1);
        breadcrumbs.replaceChildren(...data.breadcrumbs.map(item => {
            const entry = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'rounded-control px-2 py-1 text-sm hover:bg-control-hover';
            button.dataset.assetNode = item.node;
            button.textContent = item.name;
            if (item.node === current.node) button.setAttribute('aria-current', 'location');
            entry.append(button);
            return entry;
        }));
        folders.replaceChildren(...data.folders.map(item => {
            const row = folderTemplate.content.firstElementChild.cloneNode(true);
            row.querySelector('[data-asset-folder]').dataset.assetNode = item.node;
            row.querySelector('[data-asset-name]').textContent = item.name;
            return row;
        }));
        files.replaceChildren(...data.files.map(item => {
            const row = fileTemplate.content.firstElementChild.cloneNode(true);
            row.querySelector('[data-asset-select]').value = item.id;
            row.querySelector('[data-asset-name]').textContent = item.name;
            if (item.preview) {
                const image = row.querySelector('[data-asset-preview]');
                image.src = localUrl(item.preview).href;
                image.hidden = false;
            }
            return row;
        }));
        uploadFiles.accept = data.accept;
        empty.hidden = !!(data.folders.length || data.files.length);
    }

    async function load(context, message = '') {
        const data = await request(context, 'contents');
        if (!Array.isArray(data.breadcrumbs) || !data.breadcrumbs.length
            || !Array.isArray(data.folders) || !Array.isArray(data.files) || typeof data.accept !== 'string'
        ) {
            throw new Error();
        }
        if (context !== active) return;
        context.items = data;
        context.selected = null;
        render(context);
        show(message);
    }

    function navigate(context, node) {
        if (!node || node === context?.node) return;
        run(context, async () => {
            const previous = context.node;
            context.node = node;
            try {
                await load(context);
            } catch (error) {
                context.node = previous;
                throw error;
            }
        });
    }

    function confirmDeletion(message) {
        confirm.querySelector('[data-asset-confirm-message]').textContent = message;
        confirm.returnValue = '';
        confirm.showModal();
        return new Promise(resolve => {
            confirm.addEventListener('close', () => resolve(confirm.returnValue === 'delete'), { once: true });
        });
    }

    document.querySelectorAll('[data-theme-asset-browser]').forEach(button => {
        button.addEventListener('click', () => {
            const config = JSON.parse(button.dataset.themeAssetBrowser);
            const context = {
                node: 'root', routes: config.routes, selected: null, items: null,
                start: css.selectionStart, end: css.selectionEnd, busy: false,
            };
            active = context;
            title.textContent = config.label;
            breadcrumbs.replaceChildren();
            folders.replaceChildren();
            files.replaceChildren();
            newFolder.reset();
            upload.reset();
            empty.hidden = true;
            browser.showModal();
            run(context, () => load(context));
        });
    });
    browser.querySelector('[data-asset-close]').addEventListener('click', () => browser.close());
    browser.addEventListener('close', () => { active = null; });
    browser.addEventListener('click', event => {
        const destination = event.target.closest('[data-asset-node]');
        if (destination && active) navigate(active, destination.dataset.assetNode);
    });
    files.addEventListener('change', event => {
        if (!active || !event.target.matches('[data-asset-select]')) return;
        active.selected = event.target.value;
        updateActions(active);
    });
    refresh.addEventListener('click', () => {
        const context = active;
        run(context, () => load(context));
    });
    newFolder.addEventListener('submit', event => {
        event.preventDefault();
        const context = active;
        if (!context?.items) return;
        run(context, async () => {
            await request(context, 'newFolder', {}, new FormData(newFolder));
            if (context === active) newFolder.reset();
            await load(context, browser.dataset.saved);
        });
    });
    upload.addEventListener('submit', event => {
        event.preventDefault();
        const context = active;
        if (!context?.items) return;
        const selected = [...uploadFiles.files];
        run(context, async () => {
            try {
                for (const file of selected) {
                    if (context !== active) return;
                    const data = new FormData();
                    data.set('file', file);
                    await request(context, 'upload', {}, data);
                }
            } catch (error) {
                if (context === active) await load(context);
                throw error;
            } finally {
                if (context === active) upload.reset();
            }
            await load(context, browser.dataset.saved);
        });
    });
    insert.addEventListener('click', () => {
        const context = active;
        if (!context?.selected) return;
        run(context, async () => {
            const value = await request(context, 'onInsert', { filename: context.selected });
            if (context !== active) return;
            browser.close();
            css.setRangeText(value, context.start, context.end, 'end');
            css.dispatchEvent(new Event('input', { bubbles: true }));
            css.focus();
        });
    });
    removeFile.addEventListener('click', async () => {
        const context = active;
        if (!context?.selected || !await confirmDeletion(browser.dataset.deleteFile)) return;
        run(context, async () => {
            const body = new FormData();
            body.set('files', JSON.stringify([context.selected]));
            await request(context, 'deleteFiles', {}, body);
            await load(context, browser.dataset.saved);
        });
    });
    removeFolder.addEventListener('click', async () => {
        const context = active;
        if (!context?.items || context.node === 'root' || !await confirmDeletion(browser.dataset.deleteFolder)) return;
        run(context, async () => {
            await request(context, 'deleteFolder', {}, new FormData());
            context.node = context.items.breadcrumbs.at(-2).node;
            await load(context, browser.dataset.saved);
        });
    });
})();
