/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const gallerySelector = '[data-media-gallery]';
    const folderSelector = '[data-gallery-folders]';
    const lookupSelector = '[data-gallery-lookup]';
    const desktop = matchMedia('(min-width: 64rem)');
    const pageSize = 24;
    const libraryClient = new URL('media-library-client.js', document.currentScript.src);
    const trashModule = new URL('media-gallery-trash.js', document.currentScript.src);
    const folderHistory = new WeakMap();
    const folderTrees = new WeakMap();
    let folderBranchId = 0;
    let preferredView = 'grid';
    let viewSettings;
    let viewChange = 0;
    let viewSaveFailed = false;

    function renderView(gallery) {
        const status = gallery?.querySelector('[data-gallery-view-status]');
        if (!status) return;
        gallery.dataset.galleryView = preferredView;
        for (const button of gallery.querySelectorAll('[data-gallery-view-option]')) {
            button.setAttribute('aria-pressed', String(button.dataset.galleryViewOption === preferredView));
        }
        status.textContent = viewSaveFailed ? status.dataset.galleryViewStatus : '';
        status.hidden = !viewSaveFailed;
    }

    function bindView(gallery) {
        const controls = gallery.querySelector('[data-gallery-view-controls]');
        if (!controls) return;
        const config = JSON.parse(controls.dataset.galleryViewControls);
        renderView(gallery);

        viewSettings ??= import(libraryClient.href)
            .then(({ readMediaSettings }) => readMediaSettings(config.read))
            .then(settings => {
                if (!viewChange && settings.preferences?.view_mode === 'list') preferredView = 'list';
                return settings;
            })
            .catch(() => {});
        viewSettings.then(() => {
            if (gallery.isConnected) renderView(gallery);
        });

        controls.addEventListener('click', async event => {
            const mode = event.target.closest('[data-gallery-view-option]')?.dataset.galleryViewOption;
            if ((mode !== 'list' && mode !== 'grid') || (mode === preferredView && !viewSaveFailed)) return;

            const change = ++viewChange;
            preferredView = mode;
            viewSaveFailed = false;
            renderView(gallery);
            try {
                const { updateMediaSettings } = await import(libraryClient.href);
                await updateMediaSettings(config, settings => ({
                    preferences: { ...settings.preferences, view_mode: mode },
                }));
            } catch {
                if (change !== viewChange) return;
                viewSaveFailed = true;
                renderView(document.querySelector(gallerySelector));
            }
        });
        return viewSettings;
    }

    function bindLookup(field) {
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

    function bindFolderTree(gallery, folders, previous) {
        const tree = folders.querySelector('[data-gallery-folder-tree][data-directories-url]');
        if (!tree) return;

        const controls = folders.querySelector('[data-gallery-folder-controls]');
        const expand = controls.querySelector('[data-gallery-expand-all]');
        const collapse = controls.querySelector('[data-gallery-collapse-all]');
        const status = folders.querySelector('[data-gallery-folder-status]');
        const template = folders.querySelector('[data-gallery-folder-template]');
        const baseUrl = folders.querySelector('#ha-gallery-all-folders').href;
        const endpoint = tree.dataset.directoriesUrl;
        const toggleSelector = '[data-gallery-folder-toggle]';
        const roots = new Set([...tree.querySelectorAll(':scope > li > a')].map(link => link.dataset.galleryFolderLink));
        const state = folderTrees.get(previous) ?? { children: new Map(), expanded: new Map(), defaultExpanded: null };
        let bulkRequest;

        folderTrees.set(gallery, state);
        gallery.addEventListener('hyva:admin-grid:refresh', () => folderTrees.delete(gallery));

        function createNode({ path, text, children }) {
            const node = template.content.firstElementChild.cloneNode(true);
            const link = node.querySelector('a');
            const toggle = node.querySelector(toggleSelector);
            const branch = node.querySelector('[data-gallery-folder-children]');
            const url = new URL(baseUrl);
            url.searchParams.set('filters[path]', path);
            link.href = url.href;
            link.removeAttribute('id');
            link.dataset.gridFocusKey = 'media-folder:' + path;
            link.dataset.galleryFolderLink = path;
            if (roots.has(path)) {
                link.draggable = false;
                link.removeAttribute('data-gallery-drag-folder');
            }
            if (path === gallery.dataset.galleryFolder) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
            link.querySelector('span').textContent = text;

            if (children === true || children?.length) {
                branch.id = 'ha-gallery-loaded-branch-' + ++folderBranchId;
                toggle.setAttribute('aria-controls', branch.id);
                toggle.setAttribute('aria-label', tree.dataset.toggleLabel.replace('%1', () => text));
            } else {
                toggle.remove();
                branch.remove();
            }
            return node;
        }

        function applyBranch(node) {
            const toggle = node.querySelector(':scope > ' + toggleSelector);
            if (!toggle) return;
            const path = node.querySelector(':scope > a').dataset.galleryFolderLink;
            const branch = node.querySelector(':scope > [data-gallery-folder-children]');
            const children = state.children.get(path);
            const expanded = state.expanded.get(path) ?? state.defaultExpanded ?? !branch.hidden;
            toggle.hidden = false;
            if (expanded && children && !branch.childElementCount) {
                branch.append(...children.map(createNode));
            }
            branch.hidden = !expanded || !branch.childElementCount;
            toggle.setAttribute('aria-expanded', String(!branch.hidden));
            if (!branch.hidden) [...branch.children].forEach(applyBranch);
        }

        function showStatus(message = '', error = false) {
            status.textContent = message;
            status.toggleAttribute('data-error', error);
        }

        function rememberTree(nodes) {
            for (const { path, children } of nodes) {
                state.children.set(path, children);
                rememberTree(children);
            }
        }

        expand.addEventListener('click', async () => {
            if (bulkRequest) return;
            if (!state.complete) {
                const controller = new AbortController();
                bulkRequest = controller;
                expand.setAttribute('aria-disabled', 'true');
                tree.setAttribute('aria-busy', 'true');
                showStatus(status.dataset.loading);
                try {
                    const { getMediaFolderTree } = await import(libraryClient.href);
                    const signal = AbortSignal.any([controller.signal, AbortSignal.timeout(15000)]);
                    const nodes = await getMediaFolderTree(endpoint, signal);
                    if (!tree.isConnected || signal.aborted) return;
                    rememberTree(nodes);
                    state.complete = true;
                } catch {
                    if (!controller.signal.aborted) showStatus(status.dataset.errorMessage, true);
                    return;
                } finally {
                    bulkRequest = undefined;
                    expand.removeAttribute('aria-disabled');
                    tree.removeAttribute('aria-busy');
                }
            }
            showStatus();
            state.expanded.clear();
            state.defaultExpanded = true;
            [...tree.children].forEach(applyBranch);
        });

        collapse.addEventListener('click', () => {
            bulkRequest?.abort();
            showStatus();
            state.expanded.clear();
            state.defaultExpanded = false;
            for (const toggle of tree.querySelectorAll(toggleSelector)) {
                toggle.setAttribute('aria-expanded', 'false');
                toggle.parentElement.querySelector(':scope > [data-gallery-folder-children]').hidden = true;
            }
        });

        tree.addEventListener('click', async event => {
            const toggle = event.target.closest(toggleSelector);
            if (!toggle || bulkRequest || toggle.hasAttribute('aria-busy')) return;
            const node = toggle.parentElement;
            const link = node.querySelector(':scope > a');
            const path = link.dataset.galleryFolderLink;
            const branch = node.querySelector(':scope > [data-gallery-folder-children]');
            const expanded = toggle.getAttribute('aria-expanded') === 'true';
            state.expanded.set(path, !expanded);
            if (expanded || branch.childElementCount || state.children.has(path)) {
                applyBranch(node);
                return;
            }

            toggle.setAttribute('aria-busy', 'true');
            showStatus();
            try {
                const { getMediaFolderChildren } = await import(libraryClient.href);
                const children = await getMediaFolderChildren(endpoint, path, AbortSignal.timeout(15000));
                if (!tree.isConnected || state.complete) return;
                state.children.set(path, children);
                if (children.length) applyBranch(node);
                else {
                    if (document.activeElement === toggle) link.focus();
                    toggle.remove();
                    branch.remove();
                }
            } catch {
                if (state.expanded.get(path) && !state.complete) showStatus(status.dataset.errorMessage, true);
            } finally {
                toggle.removeAttribute('aria-busy');
            }
        });

        controls.hidden = false;
        [...tree.children].forEach(applyBranch);
    }

    function bindRecentFolders(gallery, folders, previous, recordFolder) {
        const recents = folders.querySelector('[data-gallery-recent-folders]');
        if (!recents) return;
        const config = JSON.parse(recents.dataset.galleryRecentFolders);
        const roots = [...folders.querySelectorAll('[data-gallery-folder-tree] > li > a')].map(link =>
            ({ path: link.dataset.galleryFolderLink })
        );
        const path = gallery.dataset.galleryFolder;
        const recordVisit = recordFolder && path && path !== previous?.dataset.galleryFolder;
        const template = recents.querySelector('template');
        let loaded = false;

        function render(recentPaths) {
            const entries = recentPaths.map(({ path: folder }) => {
                const item = template.content.cloneNode(true);
                const link = item.querySelector('a');
                const url = new URL(recents.dataset.galleryRecentUrl, location.href);
                url.searchParams.set('filters[path]', folder);
                link.dataset.gridFocusKey = 'media-folder:' + folder;
                link.href = url.href;
                link.textContent = folder;
                if (folder === path) link.setAttribute('aria-current', 'location');
                return item;
            });
            recents.querySelector('ul').replaceChildren(...entries);
            recents.hidden = !entries.length;
            folderHistory.set(gallery, recentPaths);
        }

        const saved = !recordVisit && path === previous?.dataset.galleryFolder && folderHistory.get(previous);
        if (saved) {
            render(saved);
            return;
        }

        async function showRecents() {
            if (loaded) return;
            loaded = true;
            try {
                const { getMediaFolderChildren, readMediaSettings, rememberMediaFolder, resolveRecentMediaFolders }
                    = await import(libraryClient.href);
                const settings = recordVisit
                    ? await rememberMediaFolder(config, path)
                    : await readMediaSettings(config.read);
                const signal = AbortSignal.timeout(15000);
                const recentPaths = await resolveRecentMediaFolders(settings, roots, parent =>
                    getMediaFolderChildren(config.directories, parent, signal)
                );
                if (!recents.isConnected) return;
                render(recentPaths);
            } catch {
                loaded = false;
            }
        }

        if (folders.open || recordVisit) showRecents();
        folders.addEventListener('toggle', () => { if (folders.open) showRecents(); });
    }

    function bindActivity(gallery, previous, recordFolder) {
        const { galleryActivityUrl, galleryActivityKey, galleryActivityError, galleryFolder, galleryLibrary } = gallery.dataset;
        if (!galleryActivityUrl) return;
        const url = new URL(galleryActivityUrl, location.href);
        url.searchParams.set('isAjax', '1');
        const status = gallery.querySelector('[data-gallery-activity-status]');

        async function save(type, value, add = '1') {
            const body = new URLSearchParams({ form_key: galleryActivityKey, type, value, add });
            const response = await fetch(url, {
                method: 'POST',
                body,
                mode: 'same-origin',
                redirect: 'error',
                cache: 'no-store',
                keepalive: type !== 'favourites',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await response.json();
            if (!response.ok || data?.success !== true) throw new Error(data?.message || galleryActivityError);
            return data.activity;
        }

        if (recordFolder && galleryFolder && galleryFolder !== previous?.dataset.galleryFolder) {
            save('folders', galleryFolder).catch(() => {});
        }
        gallery.addEventListener('hyva:media-gallery:opened', event => {
            if (/^[1-9][0-9]*$/.test(event.detail.id)) save('recents', event.detail.id).catch(() => {});
        });
        gallery.addEventListener('click', async event => {
            const button = event.target.closest('[data-gallery-favourite]');
            if (!button || button.disabled || gallery.getAttribute('aria-busy') === 'true') return;

            button.disabled = true;
            status.textContent = '';
            try {
                const id = button.dataset.galleryFavourite;
                const removing = button.getAttribute('aria-pressed') === 'true';
                const { favourites } = await save('favourites', id, removing ? '0' : '1');
                button.setAttribute('aria-pressed', String(favourites.includes(Number(id))));
                if (removing && galleryLibrary === 'favourites' && gallery.isConnected) {
                    gallery.dispatchEvent(new CustomEvent('hyva:admin-grid:refresh', { bubbles: true }));
                }
            } catch (error) {
                status.textContent = error instanceof SyntaxError || error instanceof TypeError
                    ? galleryActivityError : error.message;
            } finally {
                button.disabled = false;
            }
        });

        const trashTrigger = gallery.querySelector('[data-gallery-native-trash-open]');
        trashTrigger?.addEventListener('click', async () => {
            if (trashTrigger.disabled || gallery.getAttribute('aria-busy') === 'true') return;
            trashTrigger.disabled = true;
            status.textContent = '';
            try {
                const { openMediaTrash } = await import(trashModule.href);
                if (gallery.isConnected) openMediaTrash(gallery, trashTrigger);
            } catch {
                status.textContent = galleryActivityError;
            } finally {
                trashTrigger.disabled = false;
            }
        });
    }

    function enhance(gallery, previous, recordFolder = true) {
        bindActivity(gallery, previous, recordFolder);
        const settings = bindView(gallery);
        const folders = gallery.querySelector(folderSelector);
        if (!folders) return;
        folders.open = desktop.matches || previous?.querySelector(folderSelector)?.open === true;
        bindFolderTree(gallery, folders, previous);
        bindRecentFolders(gallery, folders, previous, recordFolder);
        const preferences = gallery.querySelector('[data-gallery-preferences]');
        if (!preferences) return;
        const roots = [...folders.querySelectorAll('[data-gallery-folder-tree] > li > a')].map(link => ({
            path: link.dataset.galleryFolderLink,
            text: link.textContent.trim(),
        }));
        import(preferences.dataset.galleryPreferencesModule).then(({ mountMediaGalleryPreferences }) => {
            if (!gallery.isConnected) return;
            return mountMediaGalleryPreferences(gallery, preferences, roots, previous ? null : settings);
        }).catch(() => {});
    }

    document.querySelectorAll(gallerySelector).forEach(gallery => enhance(gallery));
    document.querySelectorAll(lookupSelector).forEach(bindLookup);
    document.addEventListener('hyva:admin-grid:updated', event => {
        if (event.target.matches(gallerySelector)) enhance(event.target, event.detail.previous, !event.detail.replace);
        event.target.querySelectorAll(lookupSelector).forEach(bindLookup);
    });
    desktop.addEventListener('change', () => {
        document.querySelectorAll(folderSelector).forEach(folders => {
            folders.open = desktop.matches;
        });
    });
})();
