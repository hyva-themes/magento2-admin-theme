/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

const pageSize = 40;
// Hyva\AdminCompatibility\ViewModel\SharedTemplates::ID
const sharedId = 'hyva-shared-template-id';
const { get, post, importModule } = window.hyvaAdminUtils;
// The endpoint's own answer (its message, error or empty result) whatever the HTTP status; a failed request rejects.
const answer = failure => {
    if (failure.response) return failure.body;
    throw failure;
};
const gallerySort = {
    newest: ['created_at', 'desc'], oldest: ['created_at', 'asc'], name: ['title', 'asc'], name_desc: ['title', 'desc'],
    largest: ['size', 'desc'],
};
const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });


const formatBytes = value => (Number(value) > 0 ? window.hyvaAdminUtils.formatSize(Number(value)) : '');

function formatDate(value) {
    if (typeof value !== 'string' || !value) return '';
    const date = new Date(value.replace(' ', 'T') + (/[zZ]|[+-]\d\d:?\d\d$/.test(value) ? '' : 'Z'));
    return Number.isNaN(date.getTime()) ? '' : dateFormat.format(date);
}

function dimensions(item) {
    const width = Number(item.width);
    const height = Number(item.height);
    return width > 0 && height > 0 ? `${width} × ${height}` : '';
}

function readState(key) {
    try {
        const value = JSON.parse(localStorage.getItem(key) ?? '{}');
        return value && typeof value === 'object' && !Array.isArray(value) ? value : {};
    } catch {
        return {};
    }
}

function writeState(key, patch) {
    try {
        localStorage.setItem(key, JSON.stringify({ ...readState(key), ...patch }));
    } catch {
        // Private browsing or a full quota only loses the remembered folder.
    }
}

/**
 * The image at `url` (this site's) as a File named `name`, read only up to `max` bytes and only when the server says
 * its type is one `accepts` takes; null otherwise. Used by the image fields and the product gallery.
 */
export async function downloadImage(url, name, max, accepts = type => type.startsWith('image/')) {
    const response = await fetch(url, {
        mode: 'same-origin', redirect: 'error', cache: 'no-store', credentials: 'same-origin',
        signal: AbortSignal.timeout(30000),
    });
    const type = response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase() || '';
    if (!response.ok || !response.body || !accepts(type) || Number(response.headers.get('Content-Length')) > max) {
        await response.body?.cancel();
        return null;
    }
    // Streamed, so a file over the limit stops downloading at the limit.
    const reader = response.body.getReader();
    const chunks = [];
    let bytes = 0;
    while (true) {
        const { done, value } = await reader.read();
        if (done) break;
        bytes += value.byteLength;
        if (bytes > max) {
            await reader.cancel();
            return null;
        }
        chunks.push(value);
    }
    return bytes ? new File(chunks, name, { type }) : null;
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

/**
 * Creates the shared image picker for a dialog rendered by gallery/image-picker.phtml and returns its open function.
 *
 * Callers pass selectImage(content, path, metadata), which returns (a promise of) true when it used the image. With
 * multiple: true the picker lets the user choose several images and calls selectImage once per image, in order.
 * Extensions are documented in the AdminCompatibility README ("Media picker extensions").
 */
export function createMediaPicker(dialog, {
    formKey, selectImage, afterSelect, onDelete, pathStore, acceptAsset, onInitialFolderMissing, multiple = false,
}) {
    const config = JSON.parse(dialog.dataset.mediaConfig);
    const labels = dialog.dataset;
    const $ = selector => dialog.querySelector(selector);
    const search = $('[data-media-picker-search]');
    const sortControl = $('[data-media-picker-sort]');
    const layoutControls = [...dialog.querySelectorAll('[data-media-picker-layout]')];
    const close = $('[data-media-picker-close]');
    const cancel = $('[data-media-picker-cancel-dialog]');
    const chooseButton = $('[data-media-picker-choose]');
    const summary = $('[data-media-picker-summary]');
    const notice = $('[data-media-picker-notice]');
    const crumbs = $('[data-media-picker-crumbs]');
    const crumbTemplate = $('[data-media-picker-crumb]');
    const count = $('[data-media-picker-count]');
    const sidebar = $('[data-media-picker-sidebar]');
    const sidebarToggle = $('[data-media-picker-sidebar-toggle]');
    const viewList = $('[data-media-picker-views]');
    const tree = $('[data-media-picker-tree]');
    const treeTemplate = $('[data-media-picker-tree-item]');
    const folderStatus = $('[data-media-picker-folder-status]');
    const main = $('[data-media-picker-main]');
    const scroller = $('[data-media-picker-scroller]');
    const status = $('[data-media-picker-status]');
    const statusText = $('[data-media-picker-status-text]');
    const retry = $('[data-media-picker-retry]');
    const results = $('[data-media-picker-results]');
    const skeleton = $('[data-media-picker-skeleton]');
    const template = $('[data-media-picker-template]');
    const more = $('[data-media-picker-more]');
    const drop = $('[data-media-picker-drop]');
    const preview = $('[data-media-picker-preview]');
    const folderDelete = $('[data-media-picker-delete-folder]');
    const actionTemplate = $('[data-media-picker-actions-template]');
    // Pickers with the same details dialog share one copy of it (gallery/image-picker.phtml); this picker's IDs
    // replace the shared placeholder in each clone.
    const ownDetails = $('[data-media-picker-details-template]');
    const detailsTemplate = ownDetails?.content.firstElementChild ? ownDetails
        : [...document.querySelectorAll('template[data-media-picker-details-template]')]
            .find(item => item.dataset.detailsKey === ownDetails?.dataset.detailsKey && item.content.firstElementChild);
    const confirmation = $('[data-media-picker-confirm]');
    const cancelDelete = confirmation?.querySelector('[data-media-picker-cancel]');
    const confirmDelete = confirmation?.querySelector('[data-media-picker-confirm-delete]');
    const deleteError = confirmation?.querySelector('[data-media-picker-delete-error]');
    const deleteUsage = confirmation?.querySelector('[data-media-picker-delete-usage]');
    const upload = $('[data-media-picker-upload]');
    const uploadInput = upload?.querySelector('[data-media-upload-file]');
    const uploadTrigger = upload?.querySelector('[data-media-upload-trigger]');
    const creator = upload?.querySelector('[data-media-create-folder]');
    const creatorToggle = creator?.querySelector('[data-media-create-folder-toggle]');
    const folderName = creator?.querySelector('[data-media-folder-name]');
    const folderHeading = creator?.querySelector('[data-media-folder-heading]');
    const rootFolder = config.filesystem ? 'root' : '';
    const storageKey = 'hyva-admin-media-picker:' + labels.storageKey;
    const folderNames = new Map([[rootFolder, labels.rootFolder]]);
    const treeNodes = new Map();
    const rootIds = new Set();
    const views = new Map();
    const selection = new Map();
    const replacedActions = new Set();
    const rendered = new Map();
    let node = rootFolder;
    let ancestors = [];
    let initialNode;
    let insertion;
    let loadedNode;
    let directoryPath;
    let parentFolder;
    let canDeleteFolder = false;
    let loading;
    let loadingPage = 1;
    let timer;
    let page = 1;
    let busy = false;
    let openingDetails = false;
    let deletion;
    let view = 'browse';
    let browseFilter = null;
    let sort = 'newest';
    let layout = 'grid';
    let active;
    let previewed;
    let previewRequest = 0;
    let treeLoaded = false;
    let pick = multiple;

    function message(text = '', { error = false, busy: isBusy = false, canRetry = false } = {}) {
        statusText.textContent = text;
        status.hidden = !text;
        status.toggleAttribute('data-error', error);
        status.toggleAttribute('data-busy', isBusy);
        if (retry) retry.hidden = !canRetry;
    }

    function notify(text = '', error = false) {
        notice.textContent = text;
        notice.hidden = !text;
        notice.toggleAttribute('data-error', error);
    }

    function emit(name, detail = {}) {
        dialog.dispatchEvent(new CustomEvent('hyva:media-picker:' + name, { detail: { picker: api, ...detail } }));
    }

    function syncControls() {
        const source = currentView();
        search.disabled = busy || Boolean(source && source.searchable === false);
        if (sortControl) sortControl.disabled = busy || Boolean(source && !source.sortable);
    }

    function setBusy(value) {
        busy = value;
        for (const control of [more, close, cancel]) control.disabled = value;
        syncControls();
        results.inert = value;
        if (sidebar) sidebar.inert = value;
        if (folderDelete) folderDelete.disabled = value;
        layoutControls.forEach(button => { button.disabled = value; });
        updateFooter();
        syncUploadControls();
        // A cancelled next page leaves the loaded pages in place; give the pager back so scrolling can resume.
        if (loading && loadingPage > 1 && !loading.signal.aborted) {
            loading.abort();
            loading = undefined;
            more.hidden = false;
            message();
        } else {
            loading?.abort();
        }
        clearTimeout(timer);
    }

    // Media Storage IDs are file names within a folder, so a selection that spans folders is keyed by folder too.
    function itemKey(item) {
        if (typeof item.encoded_id !== 'string' || !item.encoded_id) return 'view:' + String(item.id ?? item.path);
        return typeof item.folder === 'string' ? item.folder + '\n' + item.encoded_id : item.encoded_id;
    }

    function itemLabel(item) {
        return item.title || String(item.path ?? '').split('/').at(-1);
    }

    function currentView() {
        return view === 'browse' ? null : views.get(view);
    }

    /* Footer and details pane. */

    function updateFooter() {
        const chosen = [...selection.values()];
        if (!chosen.length) {
            summary.textContent = labels.noneSelected;
        } else if (chosen.length === 1) {
            const [item] = chosen;
            summary.textContent = [itemLabel(item), dimensions(item)].filter(Boolean).join(' · ');
        } else {
            summary.textContent = labels.manySelected.replace('%1', chosen.length);
        }
        chooseButton.textContent = chosen.length > 1 ? labels.chooseMany.replace('%1', chosen.length) : labels.chooseOne;
        chooseButton.disabled = busy || !chosen.length;
    }

    function setPreview(item) {
        previewed = item;
        if (!preview) return;
        const empty = preview.querySelector('[data-media-picker-preview-empty]');
        const body = preview.querySelector('[data-media-picker-preview-body]');
        empty.hidden = Boolean(item);
        body.hidden = !item;
        if (!item) {
            emit('preview', { item: null, body });
            return;
        }
        const image = body.querySelector('[data-media-picker-preview-image]');
        const source = mediaSource(item) ?? item.preview_src;
        const request = ++previewRequest;
        image.onerror = () => missing(image);
        image.removeAttribute('data-missing');
        image.hidden = false;
        if (!source) {
            missing(image);
        } else if (image.getAttribute('src') !== source) {
            // Never the image previewed before: the tile's thumbnail (already loaded) stands in until the full image
            // has decoded, or the pane stays empty when there is none.
            const thumbnail = item.preview_src !== source ? item.preview_src : null;
            if (thumbnail) image.src = thumbnail;
            else image.removeAttribute('src');
            const loader = new Image();
            loader.src = source;
            loader.decode().then(() => {
                if (request !== previewRequest) return;
                image.removeAttribute('data-missing');
                image.hidden = false;
                image.src = source;
            }, () => {
                if (request === previewRequest && !thumbnail) missing(image);
            });
        }
        body.querySelector('[data-media-picker-preview-name]').textContent = itemLabel(item);
        body.querySelector('[data-media-picker-preview-path]').textContent = item.path ?? '';
        const values = {
            dimensions: dimensions(item),
            size: formatBytes(item.size),
            type: String(item.content_type ?? item.type ?? '').replace(/^image\//, '').toUpperCase(),
            date: formatDate(item.created_at ?? item.updated_at),
            title: item.title && item.title !== itemLabel({ path: item.path }) ? item.title : '',
            description: typeof item.description === 'string' ? item.description : '',
        };
        for (const row of body.querySelectorAll('[data-media-picker-preview-row]')) {
            const value = values[row.dataset.mediaPickerPreviewRow] ?? '';
            row.hidden = !value;
            row.querySelector('[data-media-picker-preview-value]').textContent = value;
        }
        const more = body.querySelector('[data-media-picker-preview-details]');
        if (more) more.hidden = !assetId(item) || !detailsTemplate || item.selectable === false;
        const original = mediaSource(item);
        const copy = body.querySelector('[data-media-picker-preview-copy]');
        if (copy) copy.hidden = !original || !navigator.clipboard;
        const download = body.querySelector('[data-media-picker-preview-download]');
        if (download) {
            download.hidden = !original;
            if (original) download.href = original;
            else download.removeAttribute('href');
        }
        emit('preview', { item, body });
    }

    function missing(image) {
        image.removeAttribute('src');
        image.hidden = true;
        image.toggleAttribute('data-missing', true);
    }

    function mediaSource(item) {
        if (item.selectable === false || typeof config.mediaUrl !== 'string' || !config.mediaUrl) return null;
        const path = config.filesystem ? [item.directory ?? directoryPath, item.path].filter(Boolean).join('/') : item.path;
        if (typeof path !== 'string' || !path) return null;
        const url = new URL(path.split('/').map(encodeURIComponent).join('/'), new URL(config.mediaUrl, location.href));
        return ['http:', 'https:'].includes(url.protocol) ? url.href : null;
    }

    function syncPressed() {
        for (const [key, { button, card }] of rendered) {
            if (!button.hasAttribute('aria-pressed')) continue;
            button.setAttribute('aria-pressed', String(selection.has(key)));
            card.toggleAttribute('data-selected', selection.has(key));
        }
        updateFooter();
    }

    function select(item, { toggle = false } = {}) {
        if (item.selectable === false) {
            setPreview(item);
            return;
        }
        const key = itemKey(item);
        if (!pick) {
            selection.clear();
            selection.set(key, item);
        } else if (toggle && selection.has(key)) {
            selection.delete(key);
        } else {
            selection.set(key, item);
        }
        setPreview(selection.has(key) ? item : [...selection.values()].at(-1));
        syncPressed();
        emit('selection', { items: [...selection.values()] });
    }

    /* Choosing images. */

    async function insert({ encoded_id: id, path, title, size, type, folder }) {
        const body = new URLSearchParams({ filename: id, as_is: '1', force_static_path: '0', form_key: formKey });
        // The file's own folder: the selection can outlive a change of folder.
        if (config.filesystem) body.set('node', folder ?? node);
        if (insertion) {
            body.set(config.filesystem ? 'store' : 'store_id', config.filesystem ? '' : insertion.store ?? config.galleryStoreId ?? 0);
            body.set('as_is', '0');
            if (insertion.forceStaticPath) body.set('force_static_path', '1');
        } else if (!config.filesystem && (typeof pathStore === 'function' ? pathStore() : pathStore) !== undefined) {
            body.set('store', typeof pathStore === 'function' ? pathStore() : pathStore);
            body.set('as_is', '0');
            body.set('force_static_path', '1');
        }
        const inserted = await post(config.insertUrl, body, { as: config.filesystem ? 'text' : 'json' });
        const image = config.filesystem ? { content: inserted, size, type } : inserted;
        return selectImage(image.content, path, {
            size: image.size, type: image.type, sourceSize: size, title: config.filesystem ? path : title ?? '',
        });
    }

    async function choose(items = [...selection.values()]) {
        if (busy || !items.length) return;
        setBusy(true);
        let done = 0;
        try {
            for (const item of items) {
                if (!(await insert(item))) throw new Error();
                done++;
            }
            emit('choose', { items });
            dialog.close();
            afterSelect?.();
        } catch {
            if (done) items.slice(0, done).forEach(item => selection.delete(itemKey(item)));
            notify(labels.selectError, true);
        } finally {
            setBusy(false);
            syncPressed();
        }
    }

    /* Deleting images and folders. */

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
        if (deleteUsage) deleteUsage.hidden = true;
        confirmDelete.disabled = Boolean(target.asset);
        confirmation.showModal();
        if (target.asset) checkUsage(target);
    }

    async function checkUsage(target) {
        const controller = new AbortController();
        target.usage = controller;
        const { usagePrefix, usageLoading, usageError } = confirmation.dataset;
        const url = new URL(config.deleteUsageUrl, location.href);
        url.searchParams.set('ids[]', target.id);
        deleteUsage.textContent = usageLoading;
        deleteUsage.hidden = false;
        try {
            const data = await get(url, null, { signal: controller.signal }).catch(failure => {
                if (failure.response) return null;
                throw failure;
            });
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
        notify(confirmation.dataset.folderLoading);
        setBusy(true);
        try {
            const data = await get(url).catch(answer);
            if (!/^[a-f0-9]{64}$/.test(data.revision ?? '')) {
                notify(typeof data.message === 'string' ? data.message : confirmation.dataset.folderError, true);
                return;
            }

            notify();
            openDeletion({ trigger: folderDelete, node, parent: parentFolder, revision: data.revision,
                path: config.filesystem ? directoryPath : node }, folderNames.get(node) ?? node);
        } catch {
            notify(confirmation.dataset.folderError, true);
        } finally {
            setBusy(false);
            if (!confirmation.open) folderDelete.focus({ preventScroll: true });
        }
    });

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
            const response = await post(url, body, { as: 'response', headers: { Accept: 'application/json' } });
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
        if (target.key) selection.delete(target.key);
        if (removingFolder) {
            folderNames.delete(target.node);
            forgetTreeChildren(target.parent);
        }
        const refreshed = removingFolder ? selectFolder(target.parent, folderNames.get(target.parent)) : load();
        search.focus({ preventScroll: true });
        if (await refreshed) notify(removingFolder ? confirmation.dataset.folderSuccess : confirmation.dataset.success);
    });

    function assetId(item) {
        const value = typeof item.id === 'string' || Number.isSafeInteger(item.id) ? String(item.id) : '';
        return !config.filesystem && /^[1-9]\d*$/.test(value) ? value : '';
    }

    async function showAssetDetails(trigger, id, item) {
        if (busy || openingDetails || !detailsTemplate) return;
        openingDetails = true;
        let details;
        try {
            const { openMediaAssetDetails } = await import('./media-asset-details.js');
            if (!dialog.open || !trigger.isConnected || busy) return;
            details = detailsTemplate.content.firstElementChild.cloneNode(true);
            for (const element of [details, ...details.querySelectorAll('*')]) {
                for (const attribute of element.attributes) {
                    if (attribute.value.includes(sharedId)) {
                        attribute.value = attribute.value.replaceAll(sharedId, ownDetails.dataset.detailsId);
                    }
                }
            }
            document.body.append(details);
            openMediaAssetDetails(details, dialog, trigger, id, dirty => {
                details.remove();
                if (!dialog.open) return;
                if (dirty) load();
                (trigger.isConnected ? trigger : search).focus({ preventScroll: true });
            }, { thumbnail: item?.preview_src, width: item?.width, height: item?.height, path: item?.path });
        } catch {
            details?.remove();
            if (dialog.open) notify(labels.detailsError, true);
        } finally {
            openingDetails = false;
        }
    }

    function addActions(actions, item, label) {
        if (item.selectable === false || !actionTemplate) return;
        const asset = assetId(item);
        const { revision, path, encoded_id: id } = item;
        const target = config.filesystem && /^[a-f0-9]{64}$/.test(revision ?? '')
            ? { id, revision, node, path: directoryPath ? directoryPath + '/' + path : undefined }
            : config.deleteUsageUrl && deleteUsage && asset ? { id: asset, asset: true, path } : null;
        const canDelete = target && config.deleteUrl && confirmation && !replacedActions.has('delete');
        const content = actionTemplate.content.cloneNode(true);
        const details = content.querySelector('[data-media-picker-details]');
        if (details && asset && detailsTemplate) {
            details.setAttribute('aria-label', labels.detailsLabel.replace('%1', () => label));
            details.addEventListener('click', () => showAssetDetails(details, asset, item));
        } else {
            details?.remove();
        }
        const remove = content.querySelector('[data-media-picker-delete]');
        if (remove && canDelete) {
            remove.setAttribute('aria-label', confirmation.dataset.label.replace('%1', () => label));
            remove.addEventListener('click', () => {
                if (busy || (config.filesystem && loadedNode !== node)) return;
                openDeletion({ ...target, key: itemKey(item), trigger: remove }, label);
            });
        } else {
            remove?.remove();
        }
        actions.append(content);
    }

    preview?.querySelector('[data-media-picker-preview-copy]')?.addEventListener('click', async ({ currentTarget: copy }) => {
        const url = previewed && mediaSource(previewed);
        if (!url) return;
        try {
            await navigator.clipboard.writeText(url);
            notify(copy.dataset.copied);
        } catch {
            notify(copy.dataset.copyError, true);
        }
    });
    preview?.querySelector('[data-media-picker-preview-details]')?.addEventListener('click', event => {
        const id = previewed && assetId(previewed);
        if (id) showAssetDetails(event.currentTarget, id, previewed);
    });

    /* Folder tree and breadcrumbs. */

    async function folderChildren(parent, signal) {
        if (!config.filesystem) {
            const { getMediaFolderChildren } = await import('./media-library-client.js');
            const items = await getMediaFolderChildren(config.directoryUrl, parent, signal);
            return items.map(({ path, text, children }) => ({ id: path, label: text, hasChildren: children }));
        }
        const url = new URL(config.listingUrl, location.href);
        url.searchParams.set('node', parent || rootFolder);
        url.searchParams.set('folders_only', '1');
        const data = await get(url, null, { signal, timeout: 0 }).catch(failure => {
            if (failure.response) return null;
            throw failure;
        });
        if (!Array.isArray(data?.folders)) throw new Error();
        return data.folders.filter(item => typeof item.id === 'string' && typeof item.title === 'string')
            .map(({ id, title }) => ({ id, label: title, hasChildren: null }));
    }

    function renderTreeLevel(container, parent, items, level) {
        container.replaceChildren(...items.map(({ id, label, hasChildren }) => {
            const entry = treeTemplate.content.firstElementChild.cloneNode(true);
            const toggle = entry.querySelector('[data-media-picker-tree-toggle]');
            const button = entry.querySelector('[data-media-picker-tree-folder]');
            const children = entry.querySelector('[data-media-picker-tree-children]');
            entry.querySelector('[data-media-picker-tree-label]').textContent = label;
            button.title = label;
            folderNames.set(id, label);
            const treeNode = { id, label, parent, toggle, button, children, level, loaded: false, hasChildren };
            treeNodes.set(id, treeNode);
            if (parent === rootFolder) rootIds.add(id);
            toggle.setAttribute('aria-label', labels.toggleFolder.replace('%1', () => label));
            toggle.hidden = hasChildren === false;
            toggle.addEventListener('click', () => expand(treeNode, toggle.getAttribute('aria-expanded') !== 'true'));
            button.addEventListener('click', () => {
                closeSidebar();
                selectFolder(id, label);
            });
            button.addEventListener('keydown', event => {
                const open = toggle.getAttribute('aria-expanded') === 'true';
                const forward = getComputedStyle(button).direction === 'rtl' ? 'ArrowLeft' : 'ArrowRight';
                const back = forward === 'ArrowRight' ? 'ArrowLeft' : 'ArrowRight';
                if (event.key === forward && !toggle.hidden && !open) expand(treeNode, true);
                else if (event.key === back && open) expand(treeNode, false);
                else if (event.key === back && treeNodes.get(parent)) treeNodes.get(parent).button.focus();
                else return;
                event.preventDefault();
            });
            return entry;
        }));
        markCurrentFolder();
    }

    async function expand(treeNode, open) {
        const { toggle, children } = treeNode;
        toggle.setAttribute('aria-expanded', String(open));
        children.hidden = !open;
        if (!open || treeNode.loaded) return;
        treeNode.loaded = true;
        try {
            const items = await folderChildren(treeNode.id, AbortSignal.timeout(30000));
            renderTreeLevel(children, treeNode.id, items, treeNode.level + 1);
            if (!items.length) {
                toggle.hidden = true;
                children.hidden = true;
            }
        } catch {
            treeNode.loaded = false;
            toggle.setAttribute('aria-expanded', 'false');
            children.hidden = true;
        }
    }

    function forgetTreeChildren(id) {
        const treeNode = treeNodes.get(id);
        if (treeNode) {
            treeNode.loaded = false;
            treeNode.toggle.hidden = false;
            if (treeNode.toggle.getAttribute('aria-expanded') === 'true') expand(treeNode, true);
        } else if (id === rootFolder) {
            treeLoaded = false;
            loadTree();
        }
    }

    async function loadTree() {
        if (!tree || treeLoaded) return;
        treeLoaded = true;
        folderStatus.hidden = false;
        folderStatus.removeAttribute('data-error');
        folderStatus.textContent = folderStatus.dataset.loading;
        try {
            const items = await folderChildren(rootFolder, AbortSignal.timeout(30000));
            renderTreeLevel(tree, rootFolder, items, 1);
            updateFolderDeletion();
            renderCrumbs();
            folderStatus.hidden = items.length > 0;
            folderStatus.textContent = items.length ? '' : folderStatus.dataset.empty;
            revealFolder();
        } catch {
            treeLoaded = false;
            folderStatus.setAttribute('data-error', '');
            folderStatus.textContent = folderStatus.dataset.loadError;
        }
    }

    function folderChain() {
        if (node === rootFolder) return [];
        if (config.filesystem) return [...ancestors.map(({ id }) => id), node];
        const parts = node.split('/');
        return parts.map((_, index) => parts.slice(0, index + 1).join('/'));
    }

    async function revealFolder() {
        if (view !== 'browse' || !treeLoaded) return;
        const target = node;
        for (const id of folderChain().slice(0, -1)) {
            const treeNode = treeNodes.get(id);
            if (!treeNode || target !== node) break;
            if (treeNode.toggle.getAttribute('aria-expanded') !== 'true') await expand(treeNode, true);
        }
        markCurrentFolder();
        treeNodes.get(node)?.button.scrollIntoView({ block: 'nearest' });
    }

    function markCurrentFolder() {
        for (const [id, { button }] of treeNodes) {
            button.setAttribute('aria-current', String(view === 'browse' && id === node));
        }
        for (const button of viewList?.querySelectorAll('[data-media-picker-view]') ?? []) {
            const id = button.dataset.mediaPickerView;
            button.setAttribute('aria-current', String(id === view && (id !== 'browse' || node === rootFolder)));
        }
    }

    function renderCrumbs() {
        const trail = view !== 'browse'
            ? [{ id: null, label: currentView()?.label ?? '' }]
            : [{ id: rootFolder, label: labels.rootFolder }, ...folderChain().map(id => ({
                id, label: folderNames.get(id) ?? ancestors.find(item => item.id === id)?.title ?? id.split('/').at(-1),
            }))];
        crumbs.replaceChildren(...trail.map(({ id, label }, index) => {
            const entry = crumbTemplate.content.firstElementChild.cloneNode(true);
            const button = entry.querySelector('button');
            button.textContent = label;
            button.title = label;
            if (index === trail.length - 1) {
                button.setAttribute('aria-current', 'page');
                button.addEventListener('click', () => search.focus());
            } else {
                button.addEventListener('click', () => selectFolder(id, label));
            }
            return entry;
        }));
        if (folderDelete) folderDelete.hidden = view !== 'browse' || !canDeleteFolder;
    }

    /* Listing. */

    async function browse(number, query, signal) {
        const url = new URL(config.listingUrl, location.href);
        if (config.filesystem) {
            url.searchParams.set('node', node);
            url.searchParams.set('page', number);
            url.searchParams.set('page_size', pageSize);
            url.searchParams.set('sort', sort);
        } else {
            url.searchParams.set('namespace', 'media_gallery_listing');
            url.searchParams.set('paging[current]', number);
            url.searchParams.set('paging[pageSize]', pageSize);
            if (node !== rootFolder) url.searchParams.set('filters[path]', node);
            const [field, direction] = gallerySort[sort] ?? gallerySort.newest;
            url.searchParams.set('sorting[field]', field);
            url.searchParams.set('sorting[direction]', direction);
        }
        if (query) url.searchParams.set('search', query);
        const response = await get(url, null, { as: 'response', signal, timeout: 0, headers: { Accept: 'application/json' } });
        if (config.filesystem && response.status === 404) return { missingFolder: true };
        return response.ok ? response.json() : null;
    }

    function renderItem(item) {
        const selectable = item.selectable !== false;
        const { path, encoded_id: id, thumbnail_url: thumbnail } = item;
        if (typeof path !== 'string' || (selectable && (typeof id !== 'string' || !id || (acceptAsset && !acceptAsset(path))))) {
            return null;
        }
        const hasThumbnail = typeof thumbnail === 'string' && Boolean(thumbnail);
        if (hasThumbnail ? !URL.canParse(thumbnail, location.href) : selectable && view === 'browse') return null;
        const image = hasThumbnail ? new URL(thumbnail, location.href) : null;
        if (image && (!['http:', 'https:'].includes(image.protocol) || image.username || image.password)) return null;

        const card = template.content.firstElementChild.cloneNode(true);
        const button = card.querySelector('[data-media-picker-item]');
        const actions = card.querySelector('[data-media-picker-actions]');
        const label = itemLabel(item);
        const preview = card.querySelector('img');
        if (image) {
            // Magento creates thumbnails lazily; fall back to the original when one is missing.
            preview.addEventListener('error', () => {
                const original = mediaSource(item);
                if (original && preview.src !== original) preview.src = original;
                else missing(preview);
            });
            preview.src = image.href;
            item.preview_src = image.href;
        } else {
            missing(preview);
        }
        card.querySelector('[data-media-picker-label]').textContent = label;
        const meta = [dimensions(item), formatBytes(item.size)].filter(Boolean).join(' · ');
        card.querySelector('[data-media-picker-meta]').textContent = typeof item.meta === 'string' && item.meta ? item.meta : meta;
        const pathLabel = card.querySelector('[data-media-picker-path]');
        pathLabel.textContent = path;
        if (view !== 'browse') pathLabel.classList.remove('hidden');
        button.title = path;
        const key = itemKey(item);
        if (selectable) {
            button.setAttribute('aria-pressed', String(selection.has(key)));
            card.toggleAttribute('data-selected', selection.has(key));
        } else {
            button.removeAttribute('aria-pressed');
            button.setAttribute('aria-disabled', 'true');
        }
        button.addEventListener('click', () => {
            setActive(card);
            select(item, { toggle: true });
        });
        button.addEventListener('dblclick', () => {
            if (!selectable || busy) return;
            select(item);
            choose(pick ? [...selection.values()] : [item]);
        });
        button.addEventListener('focus', () => setActive(card));
        addActions(actions, item, label);
        emit('render-item', { item, card, actions, view, label });
        for (const control of actions.querySelectorAll('button, a, input')) control.tabIndex = -1;
        rendered.set(key, { item, card, button, actions });
        return card;
    }

    function setActive(card) {
        if (active === card) return;
        if (active?.isConnected) {
            active.querySelector('[data-media-picker-item]').tabIndex = -1;
            active.querySelectorAll('[data-media-picker-actions] :is(button, a, input)').forEach(control => { control.tabIndex = -1; });
        }
        active = card;
        if (!card) return;
        card.querySelector('[data-media-picker-item]').tabIndex = 0;
        card.querySelectorAll('[data-media-picker-actions] :is(button, a, input)').forEach(control => { control.tabIndex = 0; });
    }

    function showSkeleton(show) {
        skeleton.hidden = !show;
        skeleton.dataset.layout = layout;
    }

    async function load(number = 1) {
        loading?.abort();
        const controller = new AbortController();
        loading = controller;
        loadingPage = number;
        const source = currentView();
        if (number === 1) {
            results.replaceChildren();
            rendered.clear();
            active = undefined;
            scroller.scrollTop = 0;
            showSkeleton(true);
            if (count) count.textContent = '';
        }
        more.hidden = true;
        message(labels.loading, { busy: true });
        try {
            const signal = AbortSignal.any([controller.signal, AbortSignal.timeout(30000)]);
            const query = search.value.trim();
            // An extension can narrow the folder listing (setBrowseFilter); views replace it outright.
            const filter = source ? null : browseFilter;
            const data = source || filter
                ? await (source ?? filter).load({ page: number, pageSize, query, sort, signal, folder: node, root: node === rootFolder })
                : await browse(number, query, signal);
            if (controller !== loading || controller.signal.aborted || !dialog.open) return;
            if (data?.missingFolder) {
                if (node === initialNode && onInitialFolderMissing) {
                    onInitialFolderMissing();
                    return;
                }
                if (node !== rootFolder) {
                    writeState(storageKey, { folder: null });
                    return selectFolder(rootFolder, labels.rootFolder);
                }
            }
            if (!Array.isArray(data?.items) || data.errorMessage) throw new Error();
            if (!source && !filter && config.filesystem && number === 1) {
                if (!Array.isArray(data.folders)) throw new Error();
                directoryPath = data.directoryPath;
                parentFolder = typeof data.parent === 'string' ? data.parent : undefined;
                ancestors = Array.isArray(data.ancestors) ? data.ancestors.filter(item => typeof item?.id === 'string') : [];
                ancestors.forEach(({ id, title }) => { if (!folderNames.has(id)) folderNames.set(id, title); });
                canDeleteFolder = Boolean(config.deleteFolderUrl && parentFolder !== undefined && data.canDeleteFolder === true);
                renderCrumbs();
                revealFolder();
            }
            if (!source && number === 1) loadedNode = node;
            if (!source && config.filesystem) {
                for (const item of data.items) Object.assign(item, { folder: node, directory: directoryPath });
            }
            const cards = data.items.map(item => source?.selectable === false ? { ...item, selectable: false } : item)
                .map(renderItem).filter(Boolean);
            results.append(...cards);
            if (number === 1) setActive(results.querySelector('[data-media-picker-item][aria-pressed="true"]')?.closest('[data-media-picker-card]')
                ?? results.firstElementChild);
            page = number;
            const total = Number(data.totalRecords ?? data.total_count);
            more.hidden = data.hasMore !== undefined ? !data.hasMore : !(total > page * pageSize);
            if (count && Number.isFinite(total)) count.textContent = total === 1 ? labels.folderCountOne : labels.folderCount.replace('%1', total);
            const empty = query ? labels.emptySearch : (source ?? filter)?.empty ?? labels.empty;
            message(results.children.length ? '' : empty);
            return true;
        } catch {
            if (controller === loading && !controller.signal.aborted && dialog.open) {
                message(labels.loadError, { error: true, canRetry: true });
            }
        } finally {
            if (controller === loading) showSkeleton(false);
        }
    }

    // Enhanced Media Gallery folders can be deleted below the configured roots; Media Storage reports it per folder.
    function updateFolderDeletion() {
        if (config.filesystem) return;
        const protectedRoot = !rootIds.size || [...rootIds].some(root => root === node || root.startsWith(node + '/'));
        parentFolder = node.includes('/') ? node.slice(0, node.lastIndexOf('/')) : undefined;
        canDeleteFolder = Boolean(config.folderCheckUrl && config.deleteFolderUrl && parentFolder && !protectedRoot);
    }

    async function selectFolder(id, label) {
        initialNode = id === initialNode ? initialNode : undefined;
        if (label) folderNames.set(id, label);
        if (view !== 'browse') setView('browse');
        if (node !== id && config.filesystem) ancestors = ancestorsFor(id);
        node = id;
        if (config.filesystem) {
            parentFolder = undefined;
            canDeleteFolder = false;
        }
        updateFolderDeletion();
        loadedNode = undefined;
        clearTimeout(timer);
        if (config.filesystem) search.value = '';
        markCurrentFolder();
        renderCrumbs();
        syncUploadControls();
        writeState(storageKey, { folder: id === rootFolder ? null : { id, label: folderNames.get(id) ?? label } });
        emit('folder', { id, label: folderNames.get(id) ?? label });
        revealFolder();
        return load();
    }

    function ancestorsFor(id) {
        const chain = [];
        for (let parent = treeNodes.get(id)?.parent; parent && parent !== rootFolder; parent = treeNodes.get(parent)?.parent) {
            chain.unshift({ id: parent, title: folderNames.get(parent) ?? parent });
        }
        return chain;
    }

    function setView(next) {
        view = next;
        syncControls();
        markCurrentFolder();
        renderCrumbs();
        syncUploadControls();
    }

    function showView(id) {
        if (busy || (id !== 'browse' && !views.has(id))) return;
        closeSidebar();
        if (id === 'browse') return selectFolder(rootFolder, labels.rootFolder);
        clearTimeout(timer);
        setView(id);
        emit('view', { id });
        return load();
    }

    function setLayout(next) {
        layout = next === 'list' ? 'list' : 'grid';
        results.dataset.layout = layout;
        skeleton.dataset.layout = layout;
        layoutControls.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.mediaPickerLayout === layout)));
    }

    /* Upload and new folders. */

    function destination() {
        return view === 'browse' && node !== rootFolder ? node : '';
    }

    function syncUploadControls() {
        if (!upload) return;
        const target = destination();
        const blocked = busy || !target;
        const hint = target ? '' : upload.dataset.chooseFolder;
        if (uploadTrigger) {
            uploadTrigger.disabled = blocked;
            uploadTrigger.title = hint;
        }
        if (creatorToggle) {
            creatorToggle.setAttribute('aria-disabled', String(blocked));
            if (blocked && creator.open) creator.open = false;
        }
        if (folderHeading && target) {
            folderHeading.textContent = folderHeading.dataset.template.replace('%1', () => folderNames.get(target) ?? target);
        }
    }

    async function uploadToStorage(file, target) {
        const extension = file.name.includes('.') ? file.name.split('.').at(-1).toLowerCase() : '';
        if (!config.upload.extensions.includes(extension)) return upload.dataset.uploadTypeError;
        if (config.upload.maxSize > 0 && file.size > config.upload.maxSize) return upload.dataset.uploadSizeError;
        const body = new FormData();
        body.set('form_key', formKey);
        body.set('node', target);
        body.set('image', file);
        const result = await post(config.upload.url, body, { timeout: 60000 }).catch(answer);
        const filename = typeof result?.file === 'string' ? result.file.split('/').at(-1) : '';
        if (result?.error !== 0 || !filename) {
            return typeof result?.error === 'string' && result.error ? result.error : upload.dataset.uploadError;
        }
        return '';
    }

    async function uploadFiles(files) {
        const target = destination();
        if (busy || !files.length || !target || !config.upload?.url) return;
        setBusy(true);
        const { dataset } = upload;
        let uploaded = 0;
        let errors = [];
        try {
            if (config.filesystem) {
                for (const [index, file] of files.entries()) {
                    notify(dataset.uploadProgress.replace('%1', index + 1).replace('%2', files.length));
                    const error = await uploadToStorage(file, target).catch(() => dataset.uploadError);
                    if (error) errors.push(`${file.name} — ${error}`);
                    else uploaded++;
                }
            } else {
                const { uploadMediaImages } = await import('./media-upload.js');
                ({ uploaded, errors } = await uploadMediaImages(files, {
                    url: config.upload.url, folder: target, formKey, limit: config.upload.maxSize,
                    extensions: config.upload.extensions, messages: dataset,
                    progress: (index, total) => notify(dataset.uploadProgress.replace('%1', index).replace('%2', total)),
                }));
            }
        } catch {
            errors = [dataset.uploadError];
        } finally {
            setBusy(false);
        }
        if (uploaded) {
            sort = 'newest';
            syncSort();
            search.value = '';
            await load();
            const names = new Set(files.map(file => file.name));
            const matches = [...rendered.values()].filter(({ item }) => names.has(String(item.path).split('/').at(-1)));
            for (const { item, card } of pick ? matches : matches.slice(0, 1)) {
                select(item);
                setActive(card);
            }
        }
        const complete = uploaded === 1 ? dataset.uploaded : dataset.uploadComplete.replace('%1', uploaded);
        notify([...(uploaded ? [complete] : []), ...errors].join('\n'), errors.length > 0);
    }

    uploadTrigger?.addEventListener('click', () => {
        if (!uploadTrigger.disabled) uploadInput.click();
    });
    uploadInput?.addEventListener('change', () => {
        const files = [...uploadInput.files];
        uploadInput.value = '';
        uploadFiles(files);
    });
    if (upload && config.upload?.url && main && drop) {
        import('./media-upload.js').then(({ bindMediaDropTarget }) => {
            bindMediaDropTarget(main, {
                indicator: drop,
                canDrop: () => {
                    const target = destination();
                    drop.querySelector('[data-media-picker-drop-label]').textContent = upload.dataset.dropLabel
                        .replace('%1', () => folderNames.get(target) ?? target);
                    return dialog.open && !busy && Boolean(target);
                },
                receive: files => uploadFiles(files),
            });
        }).catch(() => {});
    }

    async function createFolder() {
        const parent = destination();
        if (busy || !parent || !config.upload?.createUrl) return;
        const name = folderName.value.trim();
        if (!/^[A-Za-z0-9_-]{1,128}$/.test(name)) {
            folderName.setAttribute('aria-invalid', 'true');
            folderName.focus();
            notify(creator.dataset.nameError, true);
            return;
        }
        const path = parent + '/' + name;
        setBusy(true);
        notify(creator.dataset.creating);
        let created;
        try {
            const body = new URLSearchParams(config.filesystem
                ? { node: parent, name, form_key: formKey }
                : { 'paths[]': path, form_key: formKey });
            const result = await post(config.upload.createUrl, body).catch(answer);
            const success = config.filesystem ? !result.error && result.name === name && typeof result.id === 'string'
                : result.success === true;
            if (!success) {
                notify(typeof result.message === 'string' ? result.message : creator.dataset.createError, true);
                return;
            }
            created = config.filesystem ? { id: result.id, label: result.name } : { id: path, label: name };
        } catch {
            notify(creator.dataset.createError, true);
        } finally {
            setBusy(false);
        }
        if (!created) return;
        creator.open = false;
        folderName.value = '';
        const treeNode = treeNodes.get(parent);
        if (treeNode) {
            treeNode.loaded = false;
            treeNode.toggle.hidden = false;
            await expand(treeNode, true);
        }
        await selectFolder(created.id, created.label);
        notify(creator.dataset.created);
        search.focus({ preventScroll: true });
    }

    creatorToggle?.addEventListener('click', event => {
        if (creatorToggle.getAttribute('aria-disabled') === 'true') event.preventDefault();
    });
    creator?.addEventListener('toggle', () => {
        if (creator.open) {
            folderName.removeAttribute('aria-invalid');
            folderName.focus();
        }
    });
    folderName?.addEventListener('input', () => folderName.removeAttribute('aria-invalid'));
    folderName?.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        createFolder();
    });
    creator?.querySelector('[data-media-folder-create]')?.addEventListener('click', createFolder);
    creator?.querySelector('[data-media-folder-cancel]')?.addEventListener('click', () => {
        creator.open = false;
        creatorToggle.focus();
    });

    /* Sidebar on narrow screens. */

    function closeSidebar() {
        if (!sidebar?.hasAttribute('data-open')) return false;
        sidebar.removeAttribute('data-open');
        sidebarToggle?.setAttribute('aria-expanded', 'false');
        return true;
    }

    sidebarToggle?.addEventListener('click', () => {
        const open = !sidebar.hasAttribute('data-open');
        sidebar.toggleAttribute('data-open', open);
        sidebarToggle.setAttribute('aria-expanded', String(open));
        if (open) (sidebar.querySelector('[aria-current="true"]') ?? sidebar.querySelector('button'))?.focus();
    });

    /* Keyboard: arrows move through the images, Space selects, Enter uses the focused image. */

    results.addEventListener('keydown', event => {
        const button = event.target.closest('[data-media-picker-item]');
        if (!button || event.altKey || event.ctrlKey || event.metaKey) return;
        const cards = [...results.children];
        const index = cards.indexOf(button.closest('[data-media-picker-card]'));
        const columns = layout === 'list' ? 1
            : Math.max(1, cards.filter(card => card.offsetTop === cards[0].offsetTop).length);
        const rtl = getComputedStyle(results).direction === 'rtl';
        const moves = {
            ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1, ArrowDown: columns, ArrowUp: -columns,
            Home: -index, End: cards.length - 1 - index,
        };
        if (event.key in moves) {
            event.preventDefault();
            const next = Math.min(cards.length - 1, Math.max(0, index + moves[event.key]));
            if (event.key === 'ArrowDown' && index + columns >= cards.length && !more.hidden) load(page + 1);
            const card = cards[next];
            setActive(card);
            card.querySelector('[data-media-picker-item]').focus();
            card.scrollIntoView({ block: 'nearest' });
            return;
        }
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            const entry = [...rendered.values()].find(value => value.button === button);
            if (!entry || entry.item.selectable === false) return;
            if (!selection.has(itemKey(entry.item))) select(entry.item);
            choose(pick ? [...selection.values()] : [entry.item]);
        }
    });

    /* Toolbar. */

    viewList?.addEventListener('click', event => {
        const button = event.target.closest('[data-media-picker-view]');
        if (button) showView(button.dataset.mediaPickerView);
    });
    layoutControls.forEach(button => button.addEventListener('click', () => {
        setLayout(button.dataset.mediaPickerLayout);
        writeState(storageKey, { layout });
    }));
    // The styled select (picker.js) redraws its trigger on change; the picker's own handler ignores that sync.
    function syncSort() {
        if (!sortControl || sortControl.value === sort) return;
        sortControl.value = sort;
        sortControl.dispatchEvent(new CustomEvent('change', { detail: { mediaPickerSync: true } }));
    }

    sortControl?.addEventListener('change', event => {
        if (event.detail?.mediaPickerSync) return;
        sort = sortControl.value in gallerySort ? sortControl.value : 'newest';
        writeState(storageKey, { sort });
        load();
    });
    search.addEventListener('input', () => {
        loading?.abort();
        clearTimeout(timer);
        timer = setTimeout(() => load(), 250);
    });
    search.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown' && results.firstElementChild) {
            event.preventDefault();
            (active ?? results.firstElementChild).querySelector('[data-media-picker-item]').focus();
            return;
        }
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        clearTimeout(timer);
        load();
    });
    retry?.addEventListener('click', () => {
        if (view === 'browse' && tree && !treeLoaded) loadTree();
        load(rendered.size ? page + 1 : 1);
    });
    more.addEventListener('click', () => load(page + 1));
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(entries => {
            if (entries.some(entry => entry.isIntersecting) && !more.hidden && !busy && dialog.open) load(page + 1);
        }, { root: scroller, rootMargin: '0px 0px 240px' }).observe(more);
    }
    chooseButton.addEventListener('click', () => choose());
    close.addEventListener('click', () => dialog.close());
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => {
        if (busy) {
            event.preventDefault();
        } else if (creator?.open) {
            event.preventDefault();
            creator.open = false;
            creatorToggle.focus();
        } else if (closeSidebar()) {
            event.preventDefault();
            sidebarToggle?.focus();
        }
    });
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        loading?.abort();
        clearTimeout(timer);
        closeSidebar();
        if (creator) creator.open = false;
        emit('close');
    });

    /* Extensions. */

    const api = {
        dialog,
        config,
        formKey,
        get view() {
            return view;
        },
        get folder() {
            return { id: node, label: folderNames.get(node) ?? '', root: node === rootFolder };
        },
        get selection() {
            return [...selection.values()];
        },
        addView(id, definition) {
            if (typeof id !== 'string' || id === 'browse' || typeof definition?.load !== 'function') return;
            views.set(id, { searchable: true, sortable: false, selectable: true, ...definition });
        },
        replaceAction(name) {
            replacedActions.add(name);
        },
        showView,
        selectFolder(id, label) {
            if (busy) return Promise.resolve(false);
            closeSidebar();
            return selectFolder(id, label);
        },
        refresh: () => load(),
        notify,
        itemLabel,
        forgetItem(item) {
            selection.delete(itemKey(item));
            syncPressed();
        },
        // Narrows the folder listing: { load, empty } as for addView, or null to show the folder again.
        setBrowseFilter(definition) {
            browseFilter = typeof definition?.load === 'function' ? definition : null;
            return view === 'browse' && dialog.open ? load() : Promise.resolve(false);
        },
        // Applies saved changes (for example a new title) to an item and redraws its card and the details pane.
        updateItem(item, changes) {
            const key = itemKey(item);
            const entry = rendered.get(key);
            for (const target of new Set([item, entry?.item, selection.get(key)].filter(Boolean))) Object.assign(target, changes);
            if (entry) entry.card.querySelector('[data-media-picker-label]').textContent = itemLabel(entry.item);
            updateFooter();
            if (previewed && itemKey(previewed) === key) setPreview(previewed);
        },
    };
    const extensions = Promise.all([...dialog.querySelectorAll('[data-media-picker-extension]')].map(element =>
        importModule(element.dataset.mediaPickerExtension, import.meta.url)
            .then(module => module.register?.(Object.create(api, { element: { value: element } })))
            .catch(() => {})
    ));

    const remembered = readState(storageKey);
    setLayout(remembered.layout);
    if (remembered.sort in gallerySort) sort = remembered.sort;

    return async (initial, insertOptions) => {
        insertion = insertOptions;
        const saved = readState(storageKey).folder;
        const start = initial ?? (typeof saved?.id === 'string' && typeof saved.label === 'string' ? saved : undefined);
        initialNode = initial?.id;
        node = start?.id ?? rootFolder;
        if (start) folderNames.set(node, start.label);
        ancestors = [];
        loadedNode = undefined;
        parentFolder = undefined;
        canDeleteFolder = false;
        selection.clear();
        pick = multiple;
        view = 'browse';
        search.value = '';
        syncSort();
        notify();
        setPreview(null);
        setView('browse');
        updateFolderDeletion();
        renderCrumbs();
        updateFooter();
        dialog.showModal();
        emit('open', { initial: start });
        loadTree();
        await extensions;
        if (dialog.open) load();
    };
}
