/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

export function createMediaFolderBrowser(root, roots, loadChildren, signal) {
    const parent = root.querySelector('[data-media-folder-parent]');
    const heading = root.querySelector('[data-media-folder-path]');
    const status = root.querySelector('[data-media-folder-status]');
    const children = root.querySelector('[data-media-folder-children]');
    const template = root.querySelector('[data-media-folder-option]');
    const retry = root.querySelector('[data-media-folder-retry]');
    let request;
    let trail = [];

    async function browse(next, focus) {
        request?.abort();
        const controller = new AbortController();
        request = controller;
        trail = next;
        const path = trail.at(-1) ?? '';
        parent.hidden = !path;
        retry.hidden = true;
        heading.textContent = path || heading.dataset.rootLabel;
        root.dispatchEvent(new Event('change', { bubbles: true }));
        if (focus) heading.focus();
        children.replaceChildren();
        status.removeAttribute('data-error');
        status.textContent = status.dataset.loading;
        try {
            const nodes = path ? await loadChildren(path, controller.signal) : roots;
            if (controller.signal.aborted) return;
            children.replaceChildren(...nodes.map(({ path: child, text }) => {
                const entry = template.content.cloneNode(true);
                const button = entry.querySelector('button');
                button.querySelector('span').textContent = text;
                button.addEventListener('click', () => browse([...trail, child], true));
                return entry;
            }));
            status.textContent = nodes.length ? '' : status.dataset.empty;
        } catch {
            if (controller.signal.aborted) return;
            status.setAttribute('data-error', '');
            status.textContent = status.dataset.errorMessage;
            retry.hidden = false;
        }
    }

    parent.addEventListener('click', () => browse(trail.slice(0, -1), true), { signal });
    retry.addEventListener('click', () => browse(trail, true), { signal });
    return {
        get path() {
            return trail.at(-1) ?? '';
        },
        open(path) {
            const start = roots.find(folder => path === folder.path || path?.startsWith(folder.path + '/'))?.path;
            const parents = start && path.slice(start.length + 1).split('/').filter(Boolean);
            const folders = start ? [start] : [];
            for (const part of parents || []) folders.push(folders.at(-1) + '/' + part);
            return browse(folders, false);
        },
        cancel() {
            request?.abort();
        },
    };
}
