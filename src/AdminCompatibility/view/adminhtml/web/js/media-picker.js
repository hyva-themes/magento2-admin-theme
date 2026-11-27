/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

const pageSize = 20;
const request = {
    mode: 'same-origin', redirect: 'error',
    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
};

function bindUpload(dialog, panel, config, { formKey, isBusy, setBusy, activeFolder, selectFolder, getFolderNodes, refresh }) {
    const folder = panel.querySelector('[data-media-upload-folder]');
    const current = panel.querySelector('[data-media-upload-current]');
    const file = panel.querySelector('[data-media-upload-file]');
    const dropZone = panel.querySelector('[data-media-upload-drop]');
    const dropHint = dropZone?.querySelector('[data-media-upload-drop-hint]');
    const submit = panel.querySelector('[data-media-upload-submit]');
    const status = panel.querySelector('[data-media-upload-status]');
    const creator = panel.querySelector('[data-media-create-folder]');
    const name = creator?.querySelector('[data-media-folder-name]');
    const create = creator?.querySelector('[data-media-folder-create]');
    const paths = new Map();
    const loaded = new Set();
    let pending;
    const destination = () => config.filesystem ? activeFolder()?.id ?? '' : paths.has(folder.value) ? folder.value : '';

    function message(text = '', error = false) {
        status.textContent = text;
        status.hidden = !text;
        status.toggleAttribute('data-error', error);
    }

    function sync() {
        const selected = Boolean(destination());
        if (submit) submit.disabled = !selected || !file.files.length;
        if (create) create.disabled = !selected;
        if (current) current.textContent = activeFolder()?.label ?? current.dataset.empty;
        if (config.filesystem && file) file.disabled = !selected;
        if (dropHint?.hasAttribute('data-ready')) dropHint.hidden = file.disabled;
    }

    function forgetFolder(path, parent) {
        if (!folder) return;
        const removed = value => value === path || value.startsWith(path + '/');
        const selected = folder.value;
        pending?.abort();
        loaded.delete(parent);
        for (const option of [...folder.options]) {
            if (!removed(option.value)) continue;
            paths.delete(option.value);
            loaded.delete(option.value);
            option.remove();
        }
        if (removed(selected)) {
            folder.value = paths.has(parent) ? parent : '';
            folder.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    async function directories(parent = '') {
        pending?.abort();
        if (loaded.has(parent) || (parent && paths.get(parent) !== true)) return;
        const active = new AbortController();
        pending = active;
        message(panel.dataset.foldersLoading);
        try {
            const signal = AbortSignal.any([active.signal, AbortSignal.timeout(15000)]);
            const nodes = await getFolderNodes(parent, signal);
            if (pending !== active || active.signal.aborted || !dialog.open || !panel.open) return;
            loaded.add(parent);
            for (const { path, children } of nodes) {
                if (paths.has(path)) continue;
                paths.set(path, children);
                folder.add(new Option(path, path));
            }
            message(paths.size ? '' : panel.dataset.foldersEmpty);
            if (!parent) {
                folder.disabled = !paths.size;
                if (paths.has('wysiwyg')) folder.value = 'wysiwyg';
                folder.dispatchEvent(new Event('change', { bubbles: true }));
            }
            return nodes;
        } catch {
            if (pending === active && !active.signal.aborted && dialog.open && panel.open) {
                message(panel.dataset.foldersError, true);
            }
        }
    }

    panel.querySelector(':scope > summary').addEventListener('click', event => {
        if (isBusy()) event.preventDefault();
    });
    panel.addEventListener('toggle', () => {
        if (!panel.open) {
            pending?.abort();
            return;
        }
        if (folder && dialog.open && !isBusy()) directories(loaded.has('') ? folder.value : '');
    });
    folder?.addEventListener('change', () => {
        sync();
        if (folder.value && !isBusy()) directories(folder.value);
    });
    file?.addEventListener('change', () => {
        message();
        sync();
    });
    if (file && dropZone && dropHint) {
        import('./media-upload.js').then(({ bindMediaDropTarget, stageMediaFiles }) => {
            bindMediaDropTarget(dropZone, {
                indicator: dropZone.querySelector('[data-media-drop-indicator]'),
                canDrop: () => dialog.open && panel.open && !isBusy() && !file.matches(':disabled'),
                receive(files) {
                    if (file.multiple || files.length === 1) stageMediaFiles(file, files);
                    else message(panel.dataset.uploadCountError, true);
                },
            });
            dropHint.setAttribute('data-ready', '');
            sync();
        }).catch(() => {});
    }
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        pending?.abort();
        panel.open = false;
        if (file) file.value = '';
        if (creator) {
            creator.open = false;
            name.value = '';
            name.removeAttribute('aria-invalid');
        }
        message();
        sync();
    });
    async function uploadToStorage(chosen, target) {
        const extension = chosen.name.includes('.') ? chosen.name.split('.').at(-1).toLowerCase() : '';
        if (!config.extensions.includes(extension)) return { error: panel.dataset.uploadTypeError };
        if (config.maxSize > 0 && chosen.size > config.maxSize) return { error: panel.dataset.uploadSizeError };

        const body = new FormData();
        body.set('form_key', formKey);
        body.set('node', target);
        body.set('image', chosen);
        const response = await fetch(config.url, { ...request, method: 'POST', body, signal: AbortSignal.timeout(60000) });
        const result = await response.json().catch(() => null);
        const filename = typeof result?.file === 'string' ? result.file.split('/').at(-1) : '';
        if (!response.ok || result?.error !== 0 || !filename) {
            const detail = result?.error;
            return { error: typeof detail === 'string' && detail ? detail : panel.dataset.uploadError };
        }
        return { filename };
    }

    submit?.addEventListener('click', async () => {
        const files = Array.from(file.files);
        const target = destination();
        if (isBusy() || !files.length || !target) return;
        setBusy(true);
        pending?.abort();
        message(panel.dataset.uploading);
        try {
            if (config.filesystem) {
                const { filename, error } = await uploadToStorage(files[0], target);
                if (error) {
                    message(error, true);
                    return;
                }
                file.value = '';
                message(panel.dataset.uploaded);
                await refresh(target, filename);
                return;
            }

            const { uploadMediaImages } = await import('./media-upload.js');
            const { uploaded, errors } = await uploadMediaImages(files, {
                url: config.url, folder: target, formKey, limit: config.maxSize, extensions: config.extensions,
                messages: panel.dataset,
                progress: (index, count) => message(panel.dataset.uploadProgress.replace('%1', index).replace('%2', count)),
            });
            if (uploaded) {
                file.value = '';
                await refresh(target);
            }
            const complete = uploaded === 1 ? panel.dataset.uploaded : panel.dataset.uploadComplete.replace('%1', uploaded);
            message([...(uploaded ? [complete] : []), ...errors].join('\n'), errors.length > 0);
        } catch {
            message(panel.dataset.uploadError, true);
        } finally {
            setBusy(false);
            sync();
        }
    });

    if (!create || !config.createUrl) return { sync, forgetFolder };
    name.addEventListener('input', () => name.removeAttribute('aria-invalid'));
    name.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        create.click();
    });
    create.addEventListener('click', async () => {
        const parent = destination();
        if (isBusy() || !parent) return;
        if (!/^[A-Za-z0-9_-]{1,128}$/.test(name.value)) {
            name.setAttribute('aria-invalid', 'true');
            name.focus();
            message(creator.dataset.nameError, true);
            return;
        }

        const path = parent + '/' + name.value;
        setBusy(true);
        pending?.abort();
        message(creator.dataset.creating);
        let created = false;
        try {
            const body = new URLSearchParams(config.filesystem
                ? { node: parent, name: name.value, form_key: formKey }
                : { 'paths[]': path, form_key: formKey });
            const response = await fetch(config.createUrl, { ...request, method: 'POST', body, signal: AbortSignal.timeout(15000) });
            const result = await response.json();
            const success = config.filesystem ? !result.error && result.name === name.value && typeof result.id === 'string'
                : result.success === true;
            if (!response.ok || !success) {
                message(typeof result.message === 'string' ? result.message : creator.dataset.createError, true);
                return;
            }

            if (config.filesystem) {
                if (!await selectFolder(result.id, result.name)) throw new Error();
            } else {
                loaded.delete(parent);
                paths.set(parent, true);
                const children = await directories(parent);
                if (!children?.some(node => node.path === path)) throw new Error();
                folder.value = path;
                folder.dispatchEvent(new Event('change', { bubbles: true }));
            }
            creator.open = false;
            name.value = '';
            created = true;
            message(creator.dataset.created);
        } catch {
            message(creator.dataset.createError, true);
        } finally {
            setBusy(false);
            sync();
            if (created) {
                const control = config.filesystem ? file ?? panel.querySelector(':scope > summary')
                    : document.getElementById(folder.id + '-trigger') ?? folder;
                control.focus({ preventScroll: true });
            }
        }
    });
    return { sync, forgetFolder };
}

export function isImageMarkup(markup) {
    if (typeof markup !== 'string') return false;
    const template = document.createElement('template');
    template.innerHTML = markup.trim();
    const image = template.content.firstElementChild;
    if (image?.tagName !== 'IMG' || template.content.childNodes.length !== 1
        || image.getAttributeNames().some(name => !['src', 'alt', 'title', 'width', 'height'].includes(name))) return false;

    const src = image.getAttribute('src') ?? '';
    const url = URL.canParse(src) ? new URL(src) : null;
    const directive = /^\{\{media\s+url=(?:"[^"\\]+"|'[^'\\]+')\s*\}\}$/.test(src);
    return directive || Boolean(url && ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password);
}

export function createMediaPicker(dialog, { formKey, selectImage, afterSelect, onDelete, pathStore, acceptAsset, onInitialFolderMissing }) {
    const config = JSON.parse(dialog.dataset.mediaConfig);
    const search = dialog.querySelector('[data-media-picker-search]');
    const browsePlaceholder = search.placeholder;
    const close = dialog.querySelector('[data-media-picker-close]');
    const results = dialog.querySelector('[data-media-picker-results]');
    const status = dialog.querySelector('[data-media-picker-status]');
    const template = dialog.querySelector('[data-media-picker-template]');
    const more = dialog.querySelector('[data-media-picker-more]');
    const upload = dialog.querySelector('[data-media-picker-upload]');
    const uploadFields = upload?.querySelector('[data-media-upload-fields]');
    const folderBrowser = dialog.querySelector('[data-media-picker-folder-browser]');
    const folderNavigation = dialog.querySelector('[data-media-picker-folder-navigation]');
    const viewControls = dialog.querySelector('[data-media-picker-views]');
    const folderStatus = dialog.querySelector('[data-media-picker-folder-status]');
    const folders = dialog.querySelector('[data-media-picker-folders]');
    const folderTemplate = dialog.querySelector('[data-media-picker-folder]');
    const directory = dialog.querySelector('[data-media-picker-directory]');
    const folderDelete = dialog.querySelector('[data-media-picker-delete-folder]');
    const actionTemplate = dialog.querySelector('[data-media-picker-actions-template], [data-media-picker-delete-template]');
    const detailsTemplate = dialog.querySelector('[data-media-picker-details-template]');
    const confirmation = dialog.querySelector('[data-media-picker-confirm]');
    const cancelDelete = confirmation?.querySelector('[data-media-picker-cancel]');
    const confirmDelete = confirmation?.querySelector('[data-media-picker-confirm-delete]');
    const deleteError = confirmation?.querySelector('[data-media-picker-delete-error]');
    const deleteUsage = confirmation?.querySelector('[data-media-picker-delete-usage]');
    const rootFolder = config.filesystem ? 'root' : '';
    const recentFolders = dialog.querySelector('[data-media-picker-recent-folders]');
    const folderNames = new Map([[rootFolder, dialog.dataset.rootFolder]]);
    const directoryParents = new Map();
    const directoryRoots = new Set();
    let node = rootFolder;
    let initialNode;
    let insertion;
    let loadedNode;
    let directoryPath;
    let parentFolder;
    let uploadControls;
    let loading;
    let loadingFolders;
    let timer;
    let page = 1;
    let busy = false;
    let openingDetails = false;
    let newestFirst = false;
    let deletion;
    let view = 'browse';

    function message(text, error = false) {
        status.textContent = text;
        status.hidden = !text;
        status.toggleAttribute('data-error', error);
    }

    function setBusy(value) {
        busy = search.disabled = more.disabled = close.disabled = results.inert = value;
        if (uploadFields) uploadFields.disabled = value;
        if (folders) folders.inert = value;
        if (folderBrowser) folderBrowser.inert = value;
        if (folderDelete) folderDelete.disabled = value;
        if (viewControls) viewControls.inert = value;
        loading?.abort();
        clearTimeout(timer);
    }

    async function choose({ encoded_id: id, path, title, size, type }) {
        if (busy) return;
        setBusy(true);
        try {
            const body = new URLSearchParams({ filename: id, as_is: '1', force_static_path: '0', form_key: formKey });
            if (config.filesystem) body.set('node', node);
            if (insertion) {
                body.set(config.filesystem ? 'store' : 'store_id', config.filesystem ? '' : insertion.store ?? config.galleryStoreId ?? 0);
                body.set('as_is', '0');
                if (insertion.forceStaticPath) body.set('force_static_path', '1');
            } else if (!config.filesystem && pathStore !== undefined) {
                body.set('store', pathStore);
                body.set('as_is', '0');
                body.set('force_static_path', '1');
            }
            const response = await fetch(config.insertUrl, {
                ...request, method: 'POST', signal: AbortSignal.timeout(15000),
                body,
            });
            if (!response.ok) throw new Error();
            const image = config.filesystem ? { content: await response.text(), size, type } : await response.json();
            if (!(await selectImage(image.content, path, {
                size: image.size, type: image.type, sourceSize: size, title: config.filesystem ? path : title ?? '',
            }))) throw new Error();
            dialog.close();
            afterSelect?.();
        } catch {
            message(dialog.dataset.selectError, true);
        } finally {
            setBusy(false);
        }
    }

    function openDeletion(target, label) {
        deletion?.usage?.abort();
        deletion = target;
        const { dataset } = confirmation;
        confirmation.querySelector('[data-media-picker-confirm-title]').textContent = dataset.title.replace('%1', () => label);
        const warning = confirmation.querySelector('[data-media-picker-delete-warning]');
        if (warning) warning.textContent = target.parent ? dataset.folderWarning : dataset.warning;
        const confirmLabel = target.parent ? dataset.folderConfirm : dataset.confirmLabel;
        if (confirmLabel) confirmDelete.textContent = confirmLabel;
        deleteError.hidden = true;
        deleteError.textContent = '';
        confirmDelete.disabled = Boolean(target.asset);
        confirmation.showModal();
        if (target.asset) checkUsage(target);
    }

    async function checkUsage(target) {
        const active = new AbortController();
        target.usage = active;
        const { usagePrefix, usageLoading, usageError } = confirmation.dataset;
        const url = new URL(config.deleteUsageUrl, location.href);
        url.searchParams.set('ids[]', target.id);
        deleteUsage.textContent = usageLoading;
        deleteUsage.hidden = false;
        try {
            const signal = AbortSignal.any([active.signal, AbortSignal.timeout(15000)]);
            const response = await fetch(url, { ...request, cache: 'no-store', signal });
            const data = response.ok ? await response.json() : null;
            if (deletion !== target || !confirmation.open) return;
            const details = data?.imageDetails?.[target.id]?.details;
            if (data?.success !== true || !Array.isArray(details)) throw new Error();
            const entities = details.flatMap(field => Array.isArray(field?.value) ? field.value : [])
                .filter(item => typeof item?.name === 'string' && Number.isInteger(item.number) && item.number > 0)
                .map(item => `${item.name} (${item.number})`);
            deleteUsage.textContent = entities.length ? usagePrefix.replace('%1', () => entities.join(', ')) : '';
            deleteUsage.hidden = !entities.length;
            confirmDelete.disabled = false;
        } catch {
            if (deletion !== target || !confirmation.open) return;
            deleteUsage.hidden = true;
            deleteError.textContent = usageError;
            deleteError.hidden = false;
        }
    }

    folderDelete?.addEventListener('click', async () => {
        if (busy || loadedNode !== node || !parentFolder || !confirmation || !config.deleteFolderUrl) return;
        const url = new URL(config.folderCheckUrl || config.listingUrl, location.href);
        url.searchParams.set(config.filesystem ? 'node' : 'path', node);
        if (config.filesystem) url.searchParams.set('folder_delete', '1');
        message(confirmation.dataset.folderLoading);
        setBusy(true);
        try {
            const response = await fetch(url, { ...request, cache: 'no-store', signal: AbortSignal.timeout(15000) });
            const data = await response.json();
            if (!response.ok || !/^[a-f0-9]{64}$/.test(data.revision ?? '')) {
                message(typeof data.message === 'string' ? data.message : confirmation.dataset.folderError, true);
                return;
            }

            message('');
            const label = config.filesystem ? directory.textContent : node;
            openDeletion({ trigger: folderDelete, node, parent: parentFolder, revision: data.revision,
                path: config.filesystem ? directoryPath : node }, label);
        } catch {
            message(confirmation.dataset.folderError, true);
        } finally {
            setBusy(false);
            if (!confirmation.open) folderDelete.focus({ preventScroll: true });
        }
    });

    async function showAssetDetails(trigger, id) {
        if (busy || openingDetails) return;
        openingDetails = true;
        let details;
        const listeners = new AbortController();
        try {
            const { openMediaAssetDetails } = await import('./media-asset-details.js');
            if (!dialog.open || !trigger.isConnected || busy) return;
            details = detailsTemplate.content.firstElementChild.cloneNode(true);
            document.body.append(details);
            let unfavourited = false;
            const onFavourite = event => {
                if (event.detail.dialog === details) unfavourited = !event.detail.active;
            };
            if (view === 'favourites') {
                dialog.addEventListener('hyva:media-library:favourite', onFavourite, { signal: listeners.signal });
            }
            openMediaAssetDetails(details, dialog, trigger, id, dirty => {
                listeners.abort();
                details.remove();
                if (!dialog.open) return;
                if (dirty || unfavourited) load();
                (trigger.isConnected ? trigger : search).focus({ preventScroll: true });
            });
        } catch {
            listeners.abort();
            details?.remove();
            if (dialog.open) message(dialog.dataset.detailsError, true);
        } finally {
            openingDetails = false;
        }
    }

    function addActions(card, label, { path, encoded_id: id, id: assetId, revision }) {
        if (!actionTemplate) return card;
        const value = typeof assetId === 'string' || Number.isSafeInteger(assetId) ? String(assetId) : '';
        const asset = !config.filesystem && /^[1-9]\d*$/.test(value) ? value : '';
        const canRead = asset && detailsTemplate;
        const target = config.filesystem && /^[a-f0-9]{64}$/.test(revision ?? '')
            ? { id, revision, node, path: directoryPath ? directoryPath + '/' + path : undefined }
            : config.deleteUsageUrl && deleteUsage && asset ? { id: asset, asset: true, path } : null;
        const canDelete = target && config.deleteUrl && confirmation;
        if (!canRead && !canDelete) return card;

        const wrapper = actionTemplate.content.firstElementChild.cloneNode(true);
        const details = wrapper.querySelector('[data-media-picker-details]');
        if (details && canRead) {
            details.setAttribute('aria-label', dialog.dataset.detailsLabel.replace('%1', () => label));
            details.addEventListener('click', () => showAssetDetails(details, asset));
        } else {
            details?.remove();
        }
        const remove = wrapper.querySelector('[data-media-picker-delete]');
        if (remove && canDelete) {
            remove.setAttribute('aria-label', confirmation.dataset.label.replace('%1', () => label));
            remove.addEventListener('click', () => {
                if (busy || (config.filesystem && loadedNode !== node)) return;
                openDeletion({ ...target, trigger: remove }, label);
            });
        } else {
            remove?.remove();
        }
        wrapper.prepend(card);

        return wrapper;
    }

    confirmation?.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    confirmation?.addEventListener('close', () => {
        if (confirmation.open) return;
        deletion?.usage?.abort();
        const target = deletion?.trigger;
        deletion = undefined;
        if (dialog.open) (target?.isConnected ? target : search).focus({ preventScroll: true });
    });
    cancelDelete?.addEventListener('click', () => confirmation.close());
    confirmDelete?.addEventListener('click', async () => {
        if (!deletion || busy || confirmDelete.disabled) return;
        setBusy(true);
        cancelDelete.disabled = confirmDelete.disabled = true;
        confirmation.setAttribute('aria-busy', 'true');
        deleteError.hidden = true;
        const target = deletion;
        const removingFolder = Boolean(target.parent);
        let removed = false;
        let error = removingFolder ? confirmation.dataset.folderError : confirmation.dataset.error;
        try {
            const body = new URLSearchParams({ form_key: formKey });
            if (target.asset) {
                body.set('ids[]', target.id);
            } else {
                body.set('media_revision', target.revision);
                body.set(config.filesystem ? 'node' : 'path', target.node);
                if (!removingFolder) body.set('files[]', target.id);
            }
            const url = removingFolder ? config.deleteFolderUrl : config.deleteUrl;
            const response = await fetch(url, { ...request, method: 'POST', body, signal: AbortSignal.timeout(15000) });
            const text = await response.text();
            const result = response.headers.get('content-type')?.includes('application/json') && text.trim() ? JSON.parse(text) : null;
            removed = response.ok && (target.asset || !config.filesystem ? result?.success === true
                : removingFolder ? Array.isArray(result) && !result.length : text.trim() === '');
            if (!removed && typeof result?.message === 'string') error = result.message;
        } catch {
        } finally {
            cancelDelete.disabled = confirmDelete.disabled = false;
            confirmation.removeAttribute('aria-busy');
            setBusy(false);
        }
        if (!removed) {
            deleteError.textContent = error;
            deleteError.hidden = false;
            confirmDelete.focus();
            return;
        }
        deletion = undefined;
        confirmation.close();
        if (target.path) onDelete?.(target.path, removingFolder);
        if (removingFolder) {
            folderNames.delete(target.node);
            directoryParents.delete(target.node);
            uploadControls?.forgetFolder(target.node, target.parent);
        }
        const refreshed = removingFolder ? selectFolder(target.parent, folderNames.get(target.parent)) : load();
        search.focus({ preventScroll: true });
        if (await refreshed) message(removingFolder ? confirmation.dataset.folderSuccess : confirmation.dataset.success);
    });

    function renderFolders(data) {
        if (!folders || !folderTemplate || !directory) return;
        const choices = data.folders.filter(item => typeof item.id === 'string' && typeof item.title === 'string');
        choices.forEach(({ id, title }) => folderNames.set(id, title));
        parentFolder = typeof data.parent === 'string' ? data.parent : undefined;
        if (parentFolder !== undefined) choices.unshift({ id: parentFolder, title: dialog.dataset.parentFolder });
        if (folderDelete) folderDelete.hidden = !parentFolder || data.canDeleteFolder !== true;
        directory.textContent = folderNames.get(node);
        uploadControls?.sync();
        folders.replaceChildren(...choices.map(({ id, title }) => {
            const button = folderTemplate.content.firstElementChild.cloneNode(true);
            button.textContent = title;
            button.addEventListener('click', () => {
                search.focus();
                selectFolder(id, folderNames.get(id) ?? (config.filesystem ? title : id.split('/').at(-1)));
            });
            return button;
        }));
    }

    async function getFolderNodes(parent, signal, directoryUrl = config.directoryUrl) {
        const { getMediaFolderChildren } = await import('./media-library-client.js');
        const items = await getMediaFolderChildren(directoryUrl, parent, signal);
        for (const { path } of items) {
            directoryParents.set(path, parent);
            if (!parent) directoryRoots.add(path);
        }
        return items;
    }

    async function renderRecentFolders(roots, signal) {
        try {
            const { readMediaSettings, resolveRecentMediaFolders } = await import('./media-library-client.js');
            const settings = await readMediaSettings(config.folderSettings.read, signal);
            const candidates = await resolveRecentMediaFolders(settings, roots, parent => getFolderNodes(parent, signal));
            if (signal.aborted || node !== rootFolder || !dialog.open || !folderBrowser.open) return;
            const buttons = candidates.map(({ path, text }) => {
                const button = folderTemplate.content.firstElementChild.cloneNode(true);
                button.classList.add('h-auto', 'wrap-anywhere', 'text-start');
                button.textContent = path;
                button.addEventListener('click', () => {
                    search.focus();
                    selectFolder(path, text);
                });
                return button;
            });
            recentFolders.lastElementChild.replaceChildren(...buttons);
            recentFolders.hidden = !buttons.length;
        } catch {
            // Folder browsing remains available when personal settings are unavailable.
        }
    }

    async function loadFolderChoices() {
        loadingFolders?.abort();
        const active = new AbortController();
        loadingFolders = active;
        const selected = node;
        const parent = selected
            ? directoryParents.get(selected) ?? selected.slice(0, Math.max(0, selected.lastIndexOf('/')))
            : null;
        if (recentFolders) recentFolders.hidden = true;
        renderFolders({ folders: [], parent });
        folderStatus.hidden = false;
        folderStatus.removeAttribute('data-error');
        folderStatus.textContent = folderStatus.dataset.loading;
        try {
            const signal = AbortSignal.any([active.signal, AbortSignal.timeout(15000)]);
            const items = await getFolderNodes(selected, signal);
            if (active.signal.aborted || !folderBrowser.open || !dialog.open) return;
            loadedNode = selected;
            const protectedRoot = [...directoryRoots].some(root => root === selected || root.startsWith(selected + '/'));
            renderFolders({
                folders: items.map(({ path, text }) => ({ id: path, title: text })),
                parent,
                canDeleteFolder: Boolean(config.folderCheckUrl && parent && !protectedRoot),
            });
            folderStatus.hidden = Boolean(items.length || selected);
            folderStatus.textContent = folderStatus.hidden ? '' : folderStatus.dataset.empty;
            if (recentFolders && selected === rootFolder) renderRecentFolders(items, signal);
        } catch {
            if (active.signal.aborted || !folderBrowser.open || !dialog.open) return;
            folderStatus.setAttribute('data-error', '');
            folderStatus.textContent = folderStatus.dataset.loadError;
        }
    }

    async function selectFolder(id, label, recent = false) {
        initialNode = undefined;
        folderNames.set(id, label);
        parentFolder = undefined;
        if (folderDelete) folderDelete.hidden = true;
        node = id;
        loadedNode = undefined;
        newestFirst = recent;
        clearTimeout(timer);
        if (config.filesystem || recent) search.value = '';
        if (folderBrowser) {
            directory.textContent = label;
            if (folderBrowser.open) loadFolderChoices();
        }
        uploadControls?.sync();
        const loaded = await load();
        if (loaded && id && recentFolders) {
            import('./media-library-client.js')
                .then(({ rememberMediaFolder }) => rememberMediaFolder(config.folderSettings, id))
                .catch(() => {});
        }
        return loaded;
    }

    async function browse(number, query, signal) {
        const url = new URL(config.listingUrl, location.href);
        const isInitialFolder = config.filesystem && node === initialNode;
        if (config.filesystem) {
            url.searchParams.set('node', node);
            url.searchParams.set('page', number);
        } else {
            url.searchParams.set('namespace', 'media_gallery_listing');
            url.searchParams.set('paging[current]', number);
            url.searchParams.set('paging[pageSize]', pageSize);
            if (node !== rootFolder) url.searchParams.set('filters[path]', node);
        }
        if (newestFirst) {
            url.searchParams.set('sorting[field]', 'created_at');
            url.searchParams.set('sorting[direction]', 'desc');
        }
        if (query) url.searchParams.set('search', query);
        const response = await fetch(url, { ...request, signal });
        if (isInitialFolder && response.status === 404 && onInitialFolderMissing) return { missingInitialFolder: true };
        return response.ok ? response.json() : null;
    }

    async function libraryResults(number, query, signal) {
        const { searchMediaLibrary } = await import('./media-library-client.js');
        const data = await searchMediaLibrary(config.library, view, {
            search: query, pageSize, currentPage: number, contentType: 'image/',
        }, signal);
        const items = data.items.flatMap(item => {
            const path = item?.path;
            if (!Number.isSafeInteger(item?.id) || item.id < 1 || typeof path !== 'string' || /[\x00-\x1f\\]/.test(path)
                || path.split('/').some(segment => !segment || segment === '.' || segment === '..')) return [];

            // Use the encoding expected by Magento's image insertion action.
            const bytes = new TextEncoder().encode(path);
            const encodedId = btoa(String.fromCharCode(...bytes)).replaceAll('+', ':').replaceAll('/', '_').replaceAll('=', '-');
            return [{ ...item, encoded_id: encodedId }];
        });
        return { items, totalRecords: data.total_count };
    }

    function setView(next) {
        view = next;
        search.placeholder = view === 'browse' ? browsePlaceholder : search.dataset.libraryPlaceholder || browsePlaceholder;
        for (const button of viewControls?.querySelectorAll('[data-media-picker-view]') ?? []) {
            button.setAttribute('aria-pressed', String(button.dataset.mediaPickerView === view));
        }
        if (folderNavigation) folderNavigation.hidden = view !== 'browse';
        if (upload) upload.hidden = view !== 'browse';
        if (view !== 'browse') loadingFolders?.abort();
    }

    async function load(number = 1) {
        loading?.abort();
        const active = new AbortController();
        loading = active;
        const inLibrary = view !== 'browse';
        if (number === 1) results.replaceChildren();
        more.hidden = true;
        message(dialog.dataset.loading);
        try {
            const signal = AbortSignal.any([active.signal, AbortSignal.timeout(15000)]);
            const query = search.value.trim();
            const data = await (inLibrary ? libraryResults(number, query, signal) : browse(number, query, signal));
            if (active !== loading || active.signal.aborted || !dialog.open) return;
            if (data?.missingInitialFolder) {
                onInitialFolderMissing();
                return;
            }
            if (!Array.isArray(data?.items) || data.errorMessage) throw new Error();
            if (config.filesystem && number === 1) {
                if (!Array.isArray(data.folders)) throw new Error();
                directoryPath = data.directoryPath;
                loadedNode = node;
                renderFolders(data);
            }
            for (const item of data.items) {
                const { path, title, encoded_id: id, thumbnail_url: thumbnail } = item;
                if (typeof id !== 'string' || !id || typeof path !== 'string' || (acceptAsset && !acceptAsset(path))) continue;
                const hasThumbnail = typeof thumbnail === 'string' && Boolean(thumbnail);
                if (hasThumbnail ? !URL.canParse(thumbnail, location.href) : !inLibrary) continue;
                const image = hasThumbnail ? new URL(thumbnail, location.href) : null;
                if (image && (!['http:', 'https:'].includes(image.protocol) || image.username || image.password)) continue;
                const card = template.content.firstElementChild.cloneNode(true);
                const label = title || path.split('/').at(-1);
                const preview = card.querySelector('img');
                if (image) preview.src = image.href;
                else preview.hidden = true;
                const caption = card.querySelector('[data-media-picker-label]') ?? card.querySelector('span');
                caption.textContent = label;
                const pathLabel = card.querySelector('[data-media-picker-path]');
                if (view === 'images' && pathLabel) {
                    pathLabel.textContent = path;
                    pathLabel.hidden = false;
                }
                card.addEventListener('click', () => choose(item));
                results.append(addActions(card, label, item));
            }
            page = number;
            more.hidden = Number(data.totalRecords) <= page * pageSize;
            const empty = viewControls?.querySelector('[aria-pressed="true"]')?.dataset.empty;
            message(results.children.length ? '' : empty ?? dialog.dataset.empty);
            return true;
        } catch {
            if (active === loading && !active.signal.aborted && dialog.open) message(dialog.dataset.loadError, true);
        }
    }

    viewControls?.addEventListener('click', event => {
        const button = event.target.closest('[data-media-picker-view]');
        if (!button || busy || button.dataset.mediaPickerView === view) return;
        clearTimeout(timer);
        setView(button.dataset.mediaPickerView);
        if (view === 'browse' && folderBrowser?.open && loadedNode !== node) loadFolderChoices();
        load();
    });
    search.addEventListener('input', () => {
        newestFirst = false;
        loading?.abort();
        clearTimeout(timer);
        timer = setTimeout(() => load(), 180);
    });
    search.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        clearTimeout(timer);
        load();
    });
    close.addEventListener('click', () => dialog.close());
    more.addEventListener('click', () => load(page + 1));
    folderBrowser?.addEventListener('toggle', () => {
        if (!folderBrowser.open) loadingFolders?.abort();
        else if (dialog.open && loadedNode !== node) loadFolderChoices();
    });
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        loading?.abort();
        loadingFolders?.abort();
        clearTimeout(timer);
    });

    if (upload && config.upload) {
        uploadControls = bindUpload(dialog, upload, config.upload, {
            formKey,
            isBusy: () => busy,
            setBusy,
            activeFolder: () => loadedNode && loadedNode !== rootFolder ? { id: loadedNode, label: folderNames.get(loadedNode) } : null,
            selectFolder,
            getFolderNodes: (parent, signal) => getFolderNodes(parent, signal, config.upload.directoryUrl || config.directoryUrl),
            refresh(folder, filename) {
                if (!config.filesystem) return selectFolder(folder, folder.split('/').at(-1), true);
                search.value = filename;
                return load();
            },
        });
    }

    return (initial, insertOptions) => {
        setView('browse');
        insertion = insertOptions;
        initialNode = initial?.id;
        node = initialNode ?? rootFolder;
        if (initial) folderNames.set(node, initial.label);
        loadedNode = undefined;
        parentFolder = undefined;
        if (folderDelete) folderDelete.hidden = true;
        if (folderBrowser) {
            folderBrowser.open = false;
            directory.textContent = folderNames.get(node);
        }
        if (recentFolders) recentFolders.hidden = true;
        newestFirst = false;
        search.value = '';
        uploadControls?.sync();
        dialog.showModal();
        load();
    };
}
