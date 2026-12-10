/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// The shared file field (Hyva\AdminCompatibility\Ui\FileField): a drop zone around a real <input type="file">.
// The input stays in the form, keeps the keyboard focus (the zone shows its ring) and is what posts; a file that is
// dropped is assigned to it through DataTransfer, so the form posts exactly what it would after "Choose file".
(() => {
    'use strict';

    const selector = 'input[type="file"][data-file-field]';
    const previewLimit = 10 * 1024 * 1024;
    const svg = (paths, classes) => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"'
        + ' stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"'
        + ' class="' + classes + '">' + paths + '</svg>';
    const uploadIcon = svg('<path d="M12 15V4"/><path d="m7.5 8.5 4.5-4.5 4.5 4.5"/>'
        + '<path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/>', 'size-5');
    const fileIcon = svg('<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
        'size-5');
    const closeIcon = svg('<path d="M18 6 6 18"/><path d="m6 6 12 12"/>', 'size-4');

    const ZONE = 'ha-file-zone @container relative grid min-w-0 gap-3 rounded-control border border-dashed border-line-strong'
        + ' bg-surface p-3 text-body text-ink transition-[background-color,border-color]'
        + ' duration-(--duration-fast) hover:border-line-hover hover:bg-subtle'
        + ' has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-offset-2'
        + ' has-[input:focus-visible]:outline-focus'
        + ' data-[drag]:border-solid data-[drag]:border-action data-[drag]:bg-accent-subtle'
        + ' data-[error]:border-danger'
        + ' has-[input:disabled]:cursor-not-allowed has-[input:disabled]:border-line has-[input:disabled]:bg-muted-surface'
        + ' has-[input:disabled]:text-disabled has-[input:disabled]:hover:bg-muted-surface'
        + ' motion-reduce:transition-none';
    // Narrow zones stack the prompt in the middle; from 30rem it is one centred row: icon, then the words.
    const PROMPT = 'flex min-w-0 cursor-pointer flex-col items-center gap-2 py-1 text-center'
        + ' @min-[30rem]:flex-row @min-[30rem]:justify-center @min-[30rem]:gap-3 @min-[30rem]:text-start'
        + ' [[data-disabled]_&]:cursor-not-allowed';
    const ICON = 'grid size-10 flex-none place-items-center rounded-full bg-accent-subtle text-accent-strong'
        + ' [[data-drag]_&]:bg-surface [[data-disabled]_&]:bg-subtle [[data-disabled]_&]:text-disabled';
    const ITEM = 'flex min-w-0 items-center gap-3 rounded-control bg-subtle py-1.5 ps-1.5 pe-1';
    const THUMB = 'grid size-10 flex-none place-items-center overflow-hidden rounded-[.5rem] border border-line'
        + ' bg-surface text-muted';

    const element = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const fill = (text, ...values) => values.reduce((result, value, index) => result.replace('%' + (index + 1), value), text);

    function size(bytes) {
        const units = ['byte', 'kilobyte', 'megabyte', 'gigabyte'];
        let value = bytes;
        let unit = 0;
        while (value >= 1024 && unit < units.length - 1) {
            value /= 1024;
            unit++;
        }
        return new Intl.NumberFormat(document.documentElement.lang || undefined, {
            style: 'unit', unit: units[unit], unitDisplay: 'narrow', maximumFractionDigits: unit < 2 ? 0 : 1,
        }).format(value);
    }

    // The accept attribute as a reader would say it: ".csv,text/csv" → "CSV", "image/*" → "images".
    function describeAccept(accept, texts) {
        const names = new Set();
        for (const token of accept.split(',').map(part => part.trim().toLowerCase()).filter(Boolean)) {
            if (token.startsWith('.')) names.add(token.slice(1).toUpperCase());
            else if (token.endsWith('/*')) names.add(token === 'image/*' ? texts.images : token.slice(0, -2));
            else if (!accept.includes('.')) names.add(token.split('/').pop().replace(/^x-/, '').toUpperCase());
        }
        return [...names].join(', ');
    }

    function accepts(input, file) {
        const tokens = input.accept.split(',').map(part => part.trim().toLowerCase()).filter(Boolean);
        if (!tokens.length) return true;
        const name = file.name.toLowerCase();
        const type = (file.type || '').toLowerCase();
        return tokens.some(token => token.startsWith('.') ? name.endsWith(token)
            : token.endsWith('/*') ? type.startsWith(token.slice(0, -1)) : type === token);
    }

    // Image fields can take an asset from the Media Gallery: the shared picker (media-picker.js) in the dialog the page
    // renders for them (form/file-field-media.phtml) lets the user choose one, which is fetched from its media URL and
    // assigned to the input like a dropped file, so the form still posts an upload to the controller it always used.
    const mediaBundle = new URL('media-picker.js', document.currentScript.src);
    const imageTypes = {
        jpg: 'image/jpeg', jpeg: 'image/jpeg', jpe: 'image/jpeg', png: 'image/png', apng: 'image/apng', gif: 'image/gif',
        webp: 'image/webp', avif: 'image/avif', svg: 'image/svg+xml', bmp: 'image/bmp', ico: 'image/x-icon',
        tif: 'image/tiff', tiff: 'image/tiff',
    };
    const imageType = name => imageTypes[name.split('.').pop().toLowerCase()] || '';
    const takesImages = input => !input.accept.trim()
        || Object.keys(imageTypes).some(extension => accepts(input, { name: 'image.' + extension, type: imageTypes[extension] }));
    const media = { open: null, field: null, dialog: null, selectError: '' };
    // The asset is read with the admin's own fetch, which the admin's content security policy (connect-src 'self')
    // and the browser's same-origin rule allow only from this origin: with media on another host (a CDN), the
    // gallery is not offered rather than letting every choice fail.
    const sameOriginMedia = dialog => {
        try {
            const { mediaUrl } = JSON.parse(dialog.dataset.mediaConfig);
            return Boolean(mediaUrl) && new URL(mediaUrl, location.href).origin === location.origin;
        } catch {
            return false;
        }
    };

    // The chosen asset, read only up to the field's size limit and only when the server says it is an image.
    async function download(url, name, max) {
        const response = await fetch(url, {
            mode: 'same-origin', redirect: 'error', cache: 'no-store', credentials: 'same-origin',
            signal: AbortSignal.timeout(30000),
        });
        const type = response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase() || '';
        if (!response.ok || !response.body || !type.startsWith('image/') || Number(response.headers.get('Content-Length')) > max) {
            await response.body?.cancel();
            return null;
        }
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

    // The asset the picker inserted, as a media URL of this site and the file name to post, or null.
    function mediaFile(content, path, metadata, config) {
        if (typeof content !== 'string' || !content.startsWith('/') || content.startsWith('//')
            || !URL.canParse(config.mediaUrl || '', location.href)) return null;
        const root = new URL(config.mediaUrl, location.href);
        const url = new URL(content, root);
        const basePath = root.pathname.replace(/\/?$/, '/');
        if (root.origin !== location.origin || url.origin !== root.origin || !url.pathname.startsWith(basePath)
            || url.search || url.hash) return null;
        let relative;
        try {
            relative = decodeURIComponent(url.pathname.slice(basePath.length));
        } catch {
            return null;
        }
        // The Media Gallery may insert a resized rendition: the field takes the original.
        const rendition = !config.filesystem && relative === '.renditions/' + path;
        const parts = (rendition ? path : relative).split('/');
        if (parts.some(part => !part || part === '.' || part === '..' || /[\\\u0000-\u001f\u007f]/.test(part))) return null;
        if (rendition) url.pathname = basePath + parts.map(encodeURIComponent).join('/');
        const size = Number(rendition ? metadata?.sourceSize : metadata?.size);
        return { url, name: parts.at(-1), size: Number.isSafeInteger(size) && size > 0 ? size : 0 };
    }

    async function openMedia(field) {
        const dialog = media.dialog;
        if (!media.open) {
            const { createMediaPicker } = await import(mediaBundle.href);
            const config = JSON.parse(dialog.dataset.mediaConfig);
            media.selectError = dialog.dataset.selectError || '';
            // A refused asset says why in the picker, which stays open for another choice.
            const refuse = message => {
                dialog.dataset.selectError = message;
                return false;
            };
            dialog.addEventListener('hyva:media-picker:selection', () => { dialog.dataset.selectError = media.selectError; });
            media.open = createMediaPicker(dialog, {
                formKey: window.FORM_KEY || document.querySelector('input[name="form_key"]')?.value || '',
                pathStore: config.filesystem ? undefined : 0,
                acceptAsset: path => Boolean(media.field)
                    && accepts(media.field.input, { name: path, type: imageType(path) }),
                async selectImage(content, path, metadata) {
                    const current = media.field;
                    const asset = current && mediaFile(content, path, metadata, config);
                    if (!asset) return false;
                    const { texts, options } = current;
                    const known = current.check([{ name: asset.name, type: imageType(asset.name), size: asset.size }]);
                    if (known) return refuse(known);
                    let file = null;
                    try {
                        file = await download(asset.url, asset.name, options.maxSize || Number.MAX_SAFE_INTEGER);
                    } catch {
                        file = null;
                    }
                    if (!file) {
                        return refuse(options.maxSize && asset.size > options.maxSize
                            ? fill(texts.size, asset.name, size(options.maxSize)) : fill(texts.galleryFetch, asset.name));
                    }
                    const problem = current.check([file]);
                    if (problem) return refuse(problem);
                    if (current.input.disabled || !current.input.isConnected) return false;
                    current.assign(current.input.multiple ? [...current.input.files, file] : [file]);
                    return true;
                },
            });
        }
        media.field = field;
        dialog.dataset.selectError = media.selectError;
        // The dialog gives the focus back to the button that opened it.
        field.button.focus({ preventScroll: true });
        media.open(undefined, JSON.parse(dialog.dataset.mediaConfig).filesystem ? { forceStaticPath: true } : undefined);
    }

    function enhance(input) {
        if (input.dataset.fileFieldReady !== undefined) return;
        input.dataset.fileFieldReady = '';
        const options = JSON.parse(input.dataset.fileField || '{}');
        const texts = options.texts || {};
        const list = options.list !== false;
        input.id ||= 'ha-file-' + Math.random().toString(36).slice(2, 10);

        const zone = element('div', ZONE);
        zone.dataset.fileZone = '';
        const prompt = element('div', PROMPT);
        const icon = element('span', ICON);
        icon.innerHTML = uploadIcon;
        const words = element('div', 'grid min-w-0 justify-items-center gap-1 @min-[30rem]:justify-items-start');
        const line = element('div', 'flex min-w-0 flex-wrap items-center justify-center gap-x-2 gap-y-1'
            + ' @min-[30rem]:justify-start');
        // The visible button is a picture of the input, which keeps the focus and is announced by its own label.
        const button = element('span', options.button + ' [[data-disabled]_&]:cursor-not-allowed'
            + ' [[data-disabled]_&]:opacity-65');
        button.setAttribute('aria-hidden', 'true');
        const drag = element('span', 'text-small text-muted', input.multiple ? texts.dragMany : texts.drag);
        drag.setAttribute('aria-hidden', 'true');
        line.append(button);
        // "Choose from Media Gallery" for image fields, when the page has the picker (the user may open the gallery)
        // and the media URL is on this origin.
        const mediaDialog = options.image && options.mediaDialog ? document.getElementById(options.mediaDialog) : null;
        let gallery = null;
        if (mediaDialog?.dataset.mediaConfig && takesImages(input) && sameOriginMedia(mediaDialog)) {
            media.dialog ??= mediaDialog;
            gallery = element('button', options.button + ' disabled:cursor-not-allowed disabled:opacity-65', texts.gallery);
            gallery.type = 'button';
            gallery.dataset.fileGallery = '';
            gallery.setAttribute('aria-haspopup', 'dialog');
            gallery.setAttribute('aria-controls', mediaDialog.id);
            line.append(gallery);
        }
        line.append(drag);
        words.append(line);
        const described = options.hint || [
            input.accept && describeAccept(input.accept, texts) ? fill(texts.accepted, describeAccept(input.accept, texts)) : '',
            options.maxSize ? fill(texts.upTo, size(options.maxSize)) : '',
        ].filter(Boolean).join(' · ');
        if (described) {
            const hint = element('span', 'text-small text-muted', described);
            hint.id = input.id + '-file-hint';
            words.append(hint);
            input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), hint.id].filter(Boolean).join(' '));
            gallery?.setAttribute('aria-describedby', hint.id);
        }
        prompt.append(icon, words);

        const items = element('ul', 'm-0 grid min-w-0 list-none gap-1.5 p-0 empty:hidden');
        const error = element('p', 'm-0 text-small text-danger', '');
        error.id = input.id + '-file-error';
        error.hidden = true;
        const status = element('p', 'sr-only', '');
        status.setAttribute('role', 'status');

        input.before(zone);
        // Visually hidden but focusable: Space or Enter opens the file chooser as it always did.
        input.className = 'peer absolute size-px overflow-hidden whitespace-nowrap opacity-0 [clip-path:inset(50%)]';
        zone.append(input, prompt, items, error, status);

        const showError = message => {
            error.textContent = message;
            error.hidden = !message;
            zone.toggleAttribute('data-error', Boolean(message));
            if (message) {
                input.setAttribute('aria-invalid', 'true');
                input.setAttribute('aria-errormessage', error.id);
            } else {
                input.removeAttribute('aria-invalid');
                input.removeAttribute('aria-errormessage');
            }
        };

        const assign = files => {
            const transfer = new DataTransfer();
            files.forEach(file => transfer.items.add(file));
            input.files = transfer.files;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        };

        function render() {
            const files = [...input.files];
            button.textContent = files.length && !input.multiple ? texts.replace
                : input.multiple ? texts.chooseMany : texts.choose;
            items.replaceChildren();
            if (!list) return;
            for (const file of files) {
                const item = element('li', ITEM);
                const thumb = element('span', THUMB);
                if (options.image && file.type.startsWith('image/') && file.size <= previewLimit) {
                    // A data: URL, as the admin's content security policy allows those for images and not blob:.
                    const image = element('img', 'size-full object-contain');
                    image.alt = '';
                    const reader = new FileReader();
                    reader.addEventListener('load', () => { image.src = reader.result; });
                    reader.readAsDataURL(file);
                    thumb.append(image);
                } else {
                    thumb.innerHTML = fileIcon;
                }
                const text = element('span', 'grid min-w-0 flex-1');
                text.append(element('span', 'truncate text-body font-medium text-ink', file.name),
                    element('span', 'text-small text-muted tabular-nums', size(file.size)));
                const remove = element('button', options.remove + ' text-muted hover:text-ink');
                remove.type = 'button';
                remove.setAttribute('aria-label', fill(texts.remove, file.name));
                remove.innerHTML = closeIcon;
                remove.addEventListener('click', event => {
                    // A label around the field would otherwise open the chooser as well.
                    event.preventDefault();
                    if (input.disabled) return;
                    assign([...input.files].filter(chosen => chosen !== file));
                    status.textContent = texts.cleared;
                    input.focus();
                });
                item.append(thumb, text, remove);
                items.append(item);
            }
        }

        // Files the chooser or a drop delivered: refuse the ones the field says it does not take.
        function check(files) {
            const refused = files.find(file => !accepts(input, file));
            if (refused) return fill(texts.type, refused.name);
            const large = options.maxSize ? files.find(file => file.size > options.maxSize) : null;
            if (large) return fill(texts.size, large.name, size(options.maxSize));
            return '';
        }

        input.addEventListener('change', () => {
            const files = [...input.files];
            const problem = check(files);
            if (problem) {
                input.value = '';
                showError(problem);
            } else {
                showError('');
                if (files.length) status.textContent = fill(texts.chosen, files.map(file => file.name).join(', '));
            }
            render();
        });

        // A required field left empty: the browser's message shows in the zone too, beside the visually hidden input.
        input.addEventListener('invalid', () => showError(input.validationMessage));

        // Reset empties the input without a change event. The form clears its fields only after the reset listeners
        // (a Reset button's microtasks run before that), so the zone follows on the next task, unless it was cancelled.
        input.form?.addEventListener('reset', event => setTimeout(() => {
            if (event.defaultPrevented) return;
            showError('');
            status.textContent = '';
            render();
        }));

        prompt.addEventListener('click', event => {
            if (input.disabled || gallery?.contains(event.target)
                || [...input.labels].some(label => label.contains(event.target))) return;
            input.click();
        });

        gallery?.addEventListener('click', async event => {
            // A label around the field would otherwise open the file chooser as well.
            event.preventDefault();
            // Not disabled while the picker loads: the button keeps the focus the dialog gives back.
            if (input.disabled || gallery.hasAttribute('aria-busy') || media.dialog.open) return;
            gallery.setAttribute('aria-busy', 'true');
            showError('');
            try {
                await openMedia({ input, options, texts, check, assign, button: gallery });
            } catch {
                showError(texts.galleryLoad);
            } finally {
                gallery.removeAttribute('aria-busy');
            }
        });

        const hasFiles = event => [...(event.dataTransfer?.types || [])].includes('Files');
        let depth = 0;
        zone.addEventListener('dragenter', event => {
            if (!hasFiles(event)) return;
            event.preventDefault();
            depth++;
            if (!input.disabled) zone.dataset.drag = '';
        });
        zone.addEventListener('dragover', event => {
            if (!hasFiles(event)) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = input.disabled ? 'none' : 'copy';
        });
        zone.addEventListener('dragleave', () => {
            depth = Math.max(0, depth - 1);
            if (!depth) delete zone.dataset.drag;
        });
        zone.addEventListener('drop', event => {
            if (!hasFiles(event)) return;
            event.preventDefault();
            depth = 0;
            delete zone.dataset.drag;
            if (input.disabled) return;
            const files = [...event.dataTransfer.files];
            if (!files.length) return;
            if (!input.multiple && files.length > 1) {
                showError(texts.one);
                return;
            }
            const problem = check(files);
            if (problem) {
                showError(problem);
                return;
            }
            assign(input.multiple ? [...input.files, ...files] : files);
            input.focus();
        });

        // The zone follows the input's disabled state ("Use system value", locked fields), whoever changes it.
        const sync = () => {
            zone.toggleAttribute('data-disabled', input.disabled);
            if (gallery) gallery.disabled = input.disabled;
        };
        new MutationObserver(sync).observe(input, { attributes: true, attributeFilter: ['disabled'] });
        sync();
        render();
    }

    const scan = root => {
        if (root.matches?.(selector)) enhance(root);
        root.querySelectorAll?.(selector).forEach(enhance);
    };
    scan(document);
    new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(scan)))
        .observe(document.documentElement, { childList: true, subtree: true });
})();
