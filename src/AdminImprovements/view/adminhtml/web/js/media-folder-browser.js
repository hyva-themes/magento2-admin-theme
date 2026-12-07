/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/**
 * A folder tree to choose a folder from (folder-browser.phtml), shaped like the gallery's sidebar tree: branches
 * load when they are opened, and open(path) unfolds the way to a folder and chooses it. `path` is the chosen folder
 * ('' until one is chosen); a `change` event bubbles from the root whenever it changes.
 */
export function createMediaFolderBrowser(root, roots, loadChildren, signal) {
    const tree = root.querySelector('[data-media-folder-tree]');
    const heading = root.querySelector('[data-media-folder-path]');
    const status = root.querySelector('[data-media-folder-status]');
    const retry = root.querySelector('[data-media-folder-retry]');
    const template = root.querySelector('[data-media-folder-node]');
    const branchPrefix = 'ha-media-folder-branch-' + Math.random().toString(36).slice(2, 8) + '-';
    let branchId = 0;
    let loaded = new Map();
    let controller = new AbortController();
    let selected = '';
    let failed;

    function showStatus(message = '', error = false) {
        status.textContent = message;
        status.toggleAttribute('data-error', error);
        retry.hidden = !error;
    }

    function select(path) {
        selected = path;
        for (const option of tree.querySelectorAll('[data-media-folder-option]')) {
            option.setAttribute('aria-pressed', String(option.dataset.mediaFolderOption === path));
        }
        heading.textContent = path ? heading.dataset.template.replace('%1', () => path) : heading.dataset.empty;
        root.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function createNode({ path, text, children }) {
        const node = template.content.firstElementChild.cloneNode(true);
        const toggle = node.querySelector('[data-media-folder-toggle]');
        const option = node.querySelector('[data-media-folder-option]');
        const branch = node.querySelector('[data-media-folder-children]');
        option.dataset.mediaFolderOption = path;
        option.setAttribute('aria-pressed', String(path === selected));
        option.querySelector('span').textContent = text;
        if (children === false || (Array.isArray(children) && !children.length)) {
            toggle.remove();
            branch.remove();
        } else {
            branch.id = branchPrefix + ++branchId;
            toggle.setAttribute('aria-controls', branch.id);
            toggle.setAttribute('aria-label', tree.dataset.toggleLabel.replace('%1', () => text));
        }
        return node;
    }

    function nodeFor(path) {
        return [...tree.querySelectorAll('[data-media-folder-option]')]
            .find(option => option.dataset.mediaFolderOption === path)?.parentElement;
    }

    function children(path) {
        if (!loaded.has(path)) {
            const request = loadChildren(path, controller.signal);
            loaded.set(path, request);
            request.catch(() => loaded.get(path) === request && loaded.delete(path));
        }
        return loaded.get(path);
    }

    // Opens a folder's branch, loading it the first time. Resolves false when the folder has no subfolders.
    async function expand(node) {
        const toggle = node.querySelector(':scope > [data-media-folder-toggle]');
        const branch = node.querySelector(':scope > [data-media-folder-children]');
        if (!toggle || !branch) return false;
        if (!branch.childElementCount) {
            const option = node.querySelector(':scope > [data-media-folder-option]');
            toggle.setAttribute('aria-busy', 'true');
            try {
                const items = await children(option.dataset.mediaFolderOption);
                if (!node.isConnected) return false;
                if (!items.length) {
                    if (document.activeElement === toggle) option.focus();
                    toggle.remove();
                    branch.remove();
                    return false;
                }
                if (!branch.childElementCount) branch.append(...items.map(createNode));
            } finally {
                toggle.removeAttribute('aria-busy');
            }
        }
        branch.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        return true;
    }

    function collapse(node) {
        node.querySelector(':scope > [data-media-folder-children]').hidden = true;
        node.querySelector(':scope > [data-media-folder-toggle]').setAttribute('aria-expanded', 'false');
    }

    async function run(task, message = '') {
        const current = controller;
        failed = undefined;
        showStatus(message);
        try {
            await task();
            if (!current.signal.aborted && message) showStatus();
        } catch {
            if (current.signal.aborted) return;
            failed = task;
            showStatus(status.dataset.errorMessage, true);
        }
    }

    tree.addEventListener('click', event => {
        const toggle = event.target.closest('[data-media-folder-toggle]');
        if (toggle) {
            if (toggle.hasAttribute('aria-busy')) return;
            const node = toggle.parentElement;
            if (toggle.getAttribute('aria-expanded') === 'true') collapse(node);
            else run(() => expand(node));
            return;
        }
        const option = event.target.closest('[data-media-folder-option]');
        if (option) select(option.dataset.mediaFolderOption);
    }, { signal });
    retry.addEventListener('click', () => failed && run(failed), { signal });

    return {
        get path() {
            return selected;
        },
        // Shows the top-level folders again, unfolds the way to `path` and chooses it.
        open(path) {
            controller.abort();
            controller = new AbortController();
            loaded = new Map();
            selected = '';
            tree.replaceChildren(...roots.map(createNode));
            select('');
            const start = roots.find(folder => path === folder.path || path?.startsWith(folder.path + '/'))?.path;
            if (!start) return Promise.resolve();
            const folders = [start];
            for (const part of path.slice(start.length + 1).split('/').filter(Boolean)) {
                folders.push(folders.at(-1) + '/' + part);
            }
            const current = controller;
            return run(async () => {
                for (const folder of folders.slice(0, -1)) {
                    const node = nodeFor(folder);
                    if (!node || !await expand(node) || current.signal.aborted) break;
                }
                if (current.signal.aborted || !nodeFor(path)) return;
                select(path);
                const option = nodeFor(path).querySelector(':scope > [data-media-folder-option]');
                option.scrollIntoView({ block: 'nearest' });
            }, status.dataset.loading);
        },
        cancel() {
            controller.abort();
        },
    };
}
