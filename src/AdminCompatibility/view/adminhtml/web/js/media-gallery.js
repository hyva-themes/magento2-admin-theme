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
    const folderHistory = new WeakMap();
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

    function enhance(gallery, previous, recordFolder = true) {
        const settings = bindView(gallery);
        const folders = gallery.querySelector(folderSelector);
        if (!folders) return;
        folders.open = desktop.matches || previous?.querySelector(folderSelector)?.open === true;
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
