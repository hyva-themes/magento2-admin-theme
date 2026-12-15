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
    const utils = window.hyvaAdminUtils;
    const config = utils.json(image, 'imageConfig');
    if (!config) return;
    const value = image.querySelector('[data-category-image-value]');
    const inherited = image.querySelector('[data-category-image-inherit]');
    const inheritDisabled = inherited?.disabled;
    const preview = image.querySelector('[data-category-image-preview]');
    const thumbnail = image.querySelector('[data-category-image-thumbnail]');
    const filename = image.querySelector('[data-category-image-filename]');
    const path = image.querySelector('[data-category-image-path]');
    const empty = image.querySelector('[data-category-image-empty]');
    const input = image.querySelector('[data-category-image-file]');
    // With an image the row's Replace menu uploads and browses; without one the drop zone, its suggestions and
    // "Browse all" / "From the gallery" do.
    const uploads = [...image.querySelectorAll('[data-category-image-upload]')];
    const browses = [...image.querySelectorAll('[data-category-image-browse]')];
    const suggestions = [...image.querySelectorAll('[data-category-image-suggestion]')];
    const replace = image.querySelector('[data-category-image-replace]');
    const menu = replace && document.getElementById(replace.getAttribute('popovertarget'));
    const zone = image.querySelector('[data-category-image-zone]');
    const picker = browses.length ? document.getElementById(browses[0].getAttribute('aria-controls')) : null;
    const remove = image.querySelector('[data-category-image-remove]');
    const status = image.querySelector('[data-category-image-message]');
    const formKey = utils.formKey(form);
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
        path.textContent = item?.product ? image.dataset.fromProduct.replace('%1', () => item.product) : item?.mediaPath || '';
        path.dataset.text = path.textContent;
    }

    // The row's second line starts with the image's size once it has loaded: "2400 × 1800 · catalog/category/…".
    thumbnail.addEventListener('load', () => {
        const text = path.dataset.text ?? path.textContent;
        path.dataset.text = text;
        path.textContent = [thumbnail.naturalWidth + ' × ' + thumbnail.naturalHeight, text].filter(Boolean).join(' · ');
    });

    // After the image changes, focus what took its place: Replace for a new image, the drop zone when it is gone.
    function settle() {
        (preview.hidden ? zone : replace)?.focus({preventScroll: true});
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
        for (const control of [...uploads, ...browses, ...suggestions, remove, replace]) {
            if (control) control.disabled = state;
        }
        if (inherited) inherited.disabled = state || inheritDisabled;
        image.toggleAttribute('aria-busy', state);
    }

    async function post(url, body) {
        body.set('form_key', formKey);
        // An OK answer with `error: true` is the upload's result; any other refusal reads as null.
        return utils.post(url, body).catch(failure => {
            if (!failure.response) throw failure;
            return failure.response.ok ? failure.body : null;
        });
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
            settle();
        } catch (error) {
            message(status, error.name === 'Error' && error.message ? error.message : image.dataset.uploadError, true);
        } finally {
            busy(false);
        }
    }

    for (const upload of uploads) {
        upload.addEventListener('click', () => {
            menu?.hidePopover?.();
            input.click();
        });
    }
    for (const suggestion of suggestions) {
        suggestion.addEventListener('click', () => {
            const {name, url, content} = suggestion.dataset;
            if (!imageUrl(url) || !content.startsWith('/') || content.startsWith('//')) return;
            apply({name, url, mediaPath: mediaPath(url), product: suggestion.dataset.product}, {name, url: content});
            message(status);
            settle();
        });
    }
    input.addEventListener('change', event => {
        event.stopPropagation();
        const [file] = input.files;
        input.value = '';
        uploadImage(file);
    });
    if (zone) {
        import(new URL('media-upload.js', mediaBundle).href).then(({ bindMediaDropTarget }) => {
            bindMediaDropTarget(image, {
                canDrop: canUpload,
                receive(files) {
                    if (files.length === 1) uploadImage(files[0]);
                    else message(status, image.dataset.fileCountError, true);
                },
            });
        }).catch(() => {});
    }
    remove.addEventListener('click', () => {
        apply(null);
        message(status);
        settle();
    });
    inherited?.addEventListener('change', render);
    // Magento's image field posts the stored image's rows while it is unchanged and nothing without an image.
    const posted = utils.json(image, 'imagePosted') ?? [];
    const stored = value.value;
    const postRows = (formData, rows) => rows.forEach((row, index) => Object.entries(row).forEach(([name, rowValue]) => {
        if (rowValue !== null && typeof rowValue !== 'object') formData.set(`${value.name}[${index}][${name}]`, String(rowValue));
    }));
    form.addEventListener('formdata', ({formData}) => {
        if (fields && !inherited?.checked) {
            formData.delete(value.name);
            postRows(formData, [fields]);
            return;
        }
        if (value.value === '') {
            formData.delete(value.name);
        } else if (value.value === stored && posted.length) {
            formData.delete(value.name);
            postRows(formData, posted);
        }
    });
    form.addEventListener('submit', event => {
        if (!pending && !picker?.open) return;
        event.preventDefault();
        message(status, image.dataset.pendingError, true);
    }, true);

    if (!picker) return;
    form.after(picker);
    let browse;
    const openBrowse = async () => {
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
                    queueMicrotask(settle);
                    return true;
                },
            });
        } catch {
            message(status, image.dataset.browseError, true);
        } finally {
            busy(false);
        }
        if (openPicker && !browse.matches(':disabled') && !picker.open) {
            (browse.checkVisibility() ? browse : replace ?? zone)?.focus({ preventScroll: true });
            openPicker(config.mediaInitial, mediaInsert);
        }
    };
    for (const button of browses) {
        button.addEventListener('click', () => {
            browse = button;
            menu?.hidePopover?.();
            openBrowse();
        });
    }
})();
