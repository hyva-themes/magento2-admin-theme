/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const image = document.querySelector('[data-category-image]');
    if (!image) return;

    const mediaBundle = new URL('media-picker.js', document.currentScript.src);
    const form = image.closest('form');
    const config = JSON.parse(image.dataset.imageConfig);
    const value = image.querySelector('[data-category-image-value]');
    const inherited = image.querySelector('[data-category-image-inherit]');
    const inheritDisabled = inherited?.disabled;
    const preview = image.querySelector('[data-category-image-preview]');
    const thumbnail = image.querySelector('[data-category-image-thumbnail]');
    const filename = image.querySelector('[data-category-image-filename]');
    const empty = image.querySelector('[data-category-image-empty]');
    const input = image.querySelector('[data-category-image-file]');
    const upload = image.querySelector('[data-category-image-upload]');
    const browse = image.querySelector('[data-category-image-browse]');
    const picker = browse && document.getElementById(browse.getAttribute('aria-controls'));
    const remove = image.querySelector('[data-category-image-remove]');
    const status = image.querySelector('[data-category-image-message]');
    const formKey = form.elements.namedItem('form_key').value;
    const headers = {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'};
    const request = {mode: 'same-origin', redirect: 'error', headers};
    let openPicker;
    const allowed = new Set(config.extensions.map(extension => extension.toLowerCase()));
    let current = config.preview;
    let defaultPreview = config.defaultPreview;
    let fields = config.draftFields;
    let pending = false;
    const mediaInsert = config.filesystem ? {forceStaticPath: true} : undefined;

    function message(element, text = '', error = false) {
        element.textContent = text;
        element.hidden = !text;
        element.toggleAttribute('data-error', error);
    }

    function imageUrl(raw) {
        if (typeof raw !== 'string' || !raw || !URL.canParse(raw, window.location.origin)) return null;
        const url = new URL(raw, window.location.origin);
        return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password ? url : null;
    }

    function render() {
        const item = inherited?.checked ? defaultPreview : current;
        const url = imageUrl(item?.url);
        preview.hidden = !url;
        empty.hidden = Boolean(url);
        if (url) thumbnail.src = url.href;
        else thumbnail.removeAttribute('src');
        filename.textContent = item?.name || '';
        remove.hidden = !fields && !value.value;
    }

    function apply(item, payload) {
        current = item;
        fields = payload;
        if (!item) value.value = '';
        render();
        value.dispatchEvent(new Event('input', {bubbles: true}));
    }

    function mediaPath(raw) {
        const base = imageUrl(config.mediaUrl);
        const url = imageUrl(raw);
        if (!base || !url || base.origin !== url.origin || !url.pathname.startsWith(base.pathname)) return '';
        try {
            return decodeURIComponent(url.pathname.slice(base.pathname.length));
        } catch {
            return '';
        }
    }

    function onLibraryDelete(path, folder) {
        const matches = item => folder ? item?.mediaPath?.startsWith(path + '/') : item?.mediaPath === path;
        const removedDefault = matches(defaultPreview);
        if (removedDefault) defaultPreview = null;
        if (matches(current)) {
            apply(null);
            message(status, image.dataset.libraryDeleted);
        } else if (removedDefault) {
            render();
            message(status, image.dataset.defaultDeleted);
        }
    }

    function busy(state) {
        pending = state;
        upload.disabled = remove.disabled = state;
        if (browse) browse.disabled = state;
        if (inherited) inherited.disabled = state || inheritDisabled;
        image.toggleAttribute('aria-busy', state);
    }

    async function post(url, body) {
        body.set('form_key', formKey);
        const response = await fetch(url, {...request, method: 'POST', body, signal: AbortSignal.timeout(30000)});
        return response.ok ? response.json() : null;
    }

    const extension = name => name.split('.').at(-1).toLowerCase();
    const canUpload = () => !pending && !picker?.open && !input.matches(':disabled');

    async function uploadImage(file) {
        if (!file || !canUpload()) return;
        if (!allowed.has(extension(file.name))) {
            message(status, image.dataset.fileTypeError, true);
            return;
        }
        if (file.size > config.maxSize) {
            message(status, image.dataset.fileSizeError, true);
            return;
        }
        const body = new FormData();
        body.set('image', file);
        body.set('param_name', 'image');
        busy(true);
        message(status, image.dataset.uploading);
        try {
            const result = await post(config.uploadUrl, body);
            if (result?.error || !imageUrl(result?.url) || typeof result.name !== 'string'
                || !result.name || typeof result.tmp_name !== 'string') {
                throw new Error(typeof result?.error === 'string' ? result.error : image.dataset.uploadError);
            }
            const {name, url, tmp_name} = result;
            apply({name, url, mediaPath: mediaPath(url)}, {name, url, tmp_name});
            message(status);
        } catch (error) {
            message(status, error.name === 'Error' && error.message ? error.message : image.dataset.uploadError, true);
        } finally {
            busy(false);
        }
    }

    upload.addEventListener('click', () => input.click());
    input.addEventListener('change', event => {
        event.stopPropagation();
        const [file] = input.files;
        input.value = '';
        uploadImage(file);
    });
    const dropHint = image.querySelector('[data-category-image-drop-hint]');
    if (dropHint) {
        import(new URL('media-upload.js', mediaBundle).href).then(({ bindMediaDropTarget }) => {
            bindMediaDropTarget(image, {
                indicator: image.querySelector('[data-media-drop-indicator]'),
                canDrop: canUpload,
                receive(files) {
                    if (files.length === 1) uploadImage(files[0]);
                    else message(status, image.dataset.fileCountError, true);
                },
            });
            const syncHint = () => { dropHint.hidden = Boolean(inherited?.checked); };
            inherited?.addEventListener('change', syncHint);
            syncHint();
        }).catch(() => {});
    }
    remove.addEventListener('click', () => {
        apply(null);
        message(status);
        upload.focus();
    });
    inherited?.addEventListener('change', render);
    form.addEventListener('formdata', ({formData}) => {
        if (!fields || inherited?.checked) return;
        formData.delete(value.name);
        for (const [name, fieldValue] of Object.entries(fields)) formData.set(`${value.name}[0][${name}]`, fieldValue);
    });
    form.addEventListener('submit', event => {
        if (!pending && !picker?.open) return;
        event.preventDefault();
        message(status, image.dataset.pendingError, true);
    }, true);

    if (!picker) return;
    form.after(picker);
    browse.addEventListener('click', async () => {
        if (pending) return;
        busy(true);
        message(status);
        try {
            const { createMediaPicker } = await import(mediaBundle.href);
            openPicker ??= createMediaPicker(picker, {
                formKey,
                pathStore: config.filesystem ? undefined : config.store,
                onDelete: onLibraryDelete,
                acceptAsset: path => allowed.has(extension(path)),
                onInitialFolderMissing: () => openPicker(undefined, mediaInsert),
                selectImage(content, path) {
                    const base = imageUrl(config.mediaUrl);
                    const selected = imageUrl(content);
                    if (!base || !selected || !content.startsWith('/') || content.startsWith('//')
                        || !selected.pathname.startsWith(base.pathname) || selected.search || selected.hash) return false;

                    const name = path.split('/').pop();
                    const url = new URL(selected.pathname, base.origin).href;
                    apply({name, url, mediaPath: mediaPath(url)}, {name, url: content});
                    return true;
                },
            });
        } catch {
            message(status, image.dataset.browseError, true);
        } finally {
            busy(false);
        }
        if (openPicker && !browse.matches(':disabled') && !picker.open) {
            browse.focus({ preventScroll: true });
            openPicker(config.mediaInitial, mediaInsert);
        }
    });
})();
