/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// The shared file field (Hyva\AdminCompatibility\Ui\FileField): the Image upload zone (U1) or row (U3) around a real
// <input type="file">, and an Image row for each chosen file.
// The input stays in the form, keeps the keyboard focus (the zone shows its ring) and is what posts; a file that is
// dropped is assigned to it through DataTransfer, so the form posts exactly what it would after "Choose file".
(() => {
    'use strict';

    const selector = 'input[type="file"][data-file-field]';
    const previewLimit = 10 * 1024 * 1024;
    const svg = (paths, classes) => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"'
        + ' stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"'
        + ' class="' + classes + '">' + paths + '</svg>';
    const uploadPaths = '<path d="M12 3v12"/><path d="m17 8-5-5-5 5"/><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>';
    const imagesPaths = '<path d="m22 11-1.296-1.296a2.4 2.4 0 0 0-3.408 0L11 16"/>'
        + '<path d="M4 8a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2"/><circle cx="13" cy="7" r="1" fill="currentColor"/>'
        + '<rect x="8" y="2" width="14" height="14" rx="2"/>';
    const chevronPaths = '<path d="m6 9 6 6 6-6"/>';
    const uploadIcon = svg(uploadPaths, '');
    const imageUpIcon = svg('<path d="M10.3 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10l-3.1-3.1a2 2 0 0 0-2.814.014L6 21"/>'
        + '<path d="m14 19.5 3-3 3 3"/><path d="M17 22v-5.5"/><circle cx="9" cy="9" r="2"/>', '');
    const fileIcon = svg('<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/>', '');
    const trashIcon = svg('<path d="M10 11v6"/><path d="M14 11v6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/>'
        + '<path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>', 'size-4');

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
            style: 'unit', unit: units[unit], unitDisplay: unit ? 'short' : 'long', maximumFractionDigits: unit < 2 ? 0 : 1,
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
        // "JPG, PNG or WebP" in the page's language.
        return new Intl.ListFormat(document.documentElement.lang || undefined, { type: 'disjunction' })
            .format([...names].map(name => name === 'WEBP' ? 'WebP' : name === 'JPEG' && names.has('JPG') ? '' : name)
                .filter(Boolean));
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

    // A small menu (Replace: Upload, From the gallery) under its button; the arrow keys move, Escape closes it.
    let menuId = 0;
    function menu(classes, button, items) {
        const panel = element('div', classes.menu);
        panel.id = 'ha-file-menu-' + ++menuId;
        panel.popover = 'auto';
        panel.setAttribute('role', 'menu');
        button.setAttribute('popovertarget', panel.id);
        button.setAttribute('aria-haspopup', 'menu');
        button.setAttribute('aria-expanded', 'false');
        for (const [label, icon, action] of items) {
            const item = element('button', classes.menuItem);
            item.type = 'button';
            item.setAttribute('role', 'menuitem');
            item.innerHTML = svg(icon, classes.menuIcon);
            item.append(label);
            item.addEventListener('click', event => {
                event.preventDefault();
                panel.hidePopover();
                button.focus({ preventScroll: true });
                action();
            });
            panel.append(item);
        }
        panel.addEventListener('toggle', event => {
            button.setAttribute('aria-expanded', String(event.newState === 'open'));
            if (event.newState !== 'open') return;
            const rect = button.getBoundingClientRect();
            const left = Math.max(8, Math.min(document.dir === 'rtl' ? rect.left : rect.right - panel.offsetWidth,
                innerWidth - panel.offsetWidth - 8));
            const below = rect.bottom + 4;
            panel.style.left = left + 'px';
            panel.style.top = (below + panel.offsetHeight <= innerHeight - 8 ? below
                : Math.max(8, rect.top - panel.offsetHeight - 4)) + 'px';
            panel.querySelector('button')?.focus({ preventScroll: true });
        });
        panel.addEventListener('keydown', event => {
            const entries = [...panel.querySelectorAll('button')];
            const index = entries.indexOf(document.activeElement);
            const next = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: entries.length - 1 }[event.key];
            if (next === undefined) return;
            event.preventDefault();
            entries.at(next % entries.length)?.focus();
        });
        return panel;
    }

    const isMac = /Mac|iP(hone|ad|od)/.test(navigator.platform || navigator.userAgent);

    function enhance(input) {
        if (input.dataset.fileFieldReady !== undefined) return;
        input.dataset.fileFieldReady = '';
        const options = JSON.parse(input.dataset.fileField || '{}');
        const texts = options.texts || {};
        const classes = options.classes || {};
        const list = options.list !== false;
        const compact = options.layout === 'row';
        input.id ||= 'ha-file-' + Math.random().toString(36).slice(2, 10);

        // The zone (U1) or the row (U3): the whole of it chooses a file; the input inside keeps the focus.
        const zone = element('div', compact ? classes.row : classes.zone);
        zone.dataset.fileZone = '';
        const prompt = element('div', compact ? classes.rowButton : 'contents');
        const icon = element('span', compact ? classes.iconSmall : classes.icon);
        icon.innerHTML = compact ? (options.image ? imageUpIcon : fileIcon) : uploadIcon;
        const words = element('span', classes.message);
        words.setAttribute('aria-hidden', 'true');
        words.append(element('span', classes.title, input.multiple ? texts.uploadMany : texts.upload));
        // "From the gallery" for image fields, when the page has the picker (the user may open the gallery) and the
        // media URL is on this origin: at the row's end, or in the zone's corner.
        const mediaDialog = options.image && options.mediaDialog ? document.getElementById(options.mediaDialog) : null;
        const hasGallery = Boolean(mediaDialog?.dataset.mediaConfig && takesImages(input) && sameOriginMedia(mediaDialog));
        let gallery = null;
        if (hasGallery) {
            media.dialog ??= mediaDialog;
            gallery = element('button', classes.gallery + (compact ? ' flex-none' : ' ' + classes.corner));
            gallery.type = 'button';
            gallery.innerHTML = svg(imagesPaths, 'size-4');
            gallery.append(texts.gallery);
            gallery.dataset.fileGallery = '';
            gallery.setAttribute('aria-haspopup', 'dialog');
            gallery.setAttribute('aria-controls', mediaDialog.id);
        }
        // The second line says what is accepted: types, size, and paste for images.
        const types = input.accept ? describeAccept(input.accept, texts) : '';
        const described = options.hint || [
            types,
            options.maxSize ? fill(texts.upTo, size(options.maxSize)) : '',
            options.image && !compact ? fill(texts.paste, isMac ? '⌘V' : 'Ctrl+V') : '',
        ].filter(Boolean).join(' · ');
        if (described) {
            const hint = element('span', classes.hint, described);
            hint.id = input.id + '-file-hint';
            words.append(hint);
            input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), hint.id].filter(Boolean).join(' '));
            gallery?.setAttribute('aria-describedby', hint.id);
        }
        prompt.append(icon, words);

        const items = element('ul', 'm-0 grid min-w-0 list-none gap-2 p-0 empty:hidden');
        const error = element('p', 'm-0 text-small text-danger', '');
        error.id = input.id + '-file-error';
        error.hidden = true;
        const status = element('p', 'sr-only', '');
        status.setAttribute('role', 'status');
        const wrapper = element('div', '@container grid min-w-0 gap-2');
        wrapper.dataset.fileFieldWrapper = '';

        input.before(wrapper);
        // Visually hidden but focusable: Space or Enter opens the file chooser as it always did.
        input.className = 'peer absolute size-px overflow-hidden whitespace-nowrap opacity-0 [clip-path:inset(50%)]';
        zone.append(input, prompt);
        if (gallery) zone.append(gallery);
        wrapper.append(zone, items, error, status);

        // The stored file the template printed after the input (FileField::current()): a single-file field shows it
        // instead of the zone, with Replace, until a new file is chosen or the stored one is marked for deletion.
        const current = !input.multiple ? wrapper.parentElement?.querySelector(':scope > [data-file-current]') : null;
        const currentDelete = current?.querySelector('input[type="checkbox"]');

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

        const openGallery = async opener => {
            if (input.disabled || opener.hasAttribute('aria-busy') || media.dialog.open) return;
            opener.setAttribute('aria-busy', 'true');
            showError('');
            try {
                await openMedia({ input, options, texts, check, assign, button: opener });
            } catch {
                showError(texts.galleryLoad);
            } finally {
                opener.removeAttribute('aria-busy');
            }
        };

        // Replace: a menu (Upload, From the gallery) where the gallery can be opened, otherwise the file chooser.
        const replaceButton = () => {
            const button = element('button', options.button + ' gap-1.5');
            button.type = 'button';
            button.append(texts.replaceMenu);
            button.dataset.fileReplace = '';
            if (!hasGallery) {
                button.addEventListener('click', event => {
                    event.preventDefault();
                    if (!input.disabled) input.click();
                });
                return [button];
            }
            button.insertAdjacentHTML('beforeend', svg(chevronPaths, 'size-3.5 text-muted'));
            return [button, menu(classes, button, [
                [texts.uploadItem, uploadPaths, () => input.click()],
                [texts.fromGallery, imagesPaths, () => openGallery(button)],
            ])];
        };

        if (current) {
            const actions = current.querySelector('[data-file-current-actions]');
            actions?.prepend(...replaceButton());
        }

        function describe(file, meta, thumb) {
            const parts = [size(file.size)];
            if (!thumb) parts.unshift(file.name.includes('.') ? file.name.split('.').pop().toUpperCase() : '');
            meta.textContent = parts.filter(Boolean).join(' · ');
        }

        function render() {
            const files = [...input.files];
            items.replaceChildren();
            const chosen = list && files.length > 0;
            const showCurrent = Boolean(current) && !chosen && !currentDelete?.checked;
            if (current) current.hidden = chosen;
            zone.hidden = (!input.multiple && chosen) || showCurrent;
            if (!list) return;
            for (const file of files) {
                const item = element('li', classes.item);
                const image = options.image && file.type.startsWith('image/') && file.size <= previewLimit;
                const thumb = element('span', image ? classes.thumb : classes.fileType);
                const text = element('span', classes.text);
                const meta = element('span', classes.meta);
                text.append(element('span', classes.name, file.name), meta);
                describe(file, meta, image);
                if (image) {
                    // A data: URL, as the admin's content security policy allows those for images and not blob:.
                    const picture = element('img', classes.image);
                    picture.alt = '';
                    picture.addEventListener('load', () => {
                        meta.textContent = picture.naturalWidth + ' × ' + picture.naturalHeight + ' · ' + size(file.size);
                    }, { once: true });
                    const reader = new FileReader();
                    reader.addEventListener('load', () => { picture.src = reader.result; });
                    reader.readAsDataURL(file);
                    thumb.append(picture);
                } else {
                    thumb.textContent = file.name.includes('.') ? file.name.split('.').pop().slice(0, 4) : '';
                    thumb.setAttribute('aria-hidden', 'true');
                }
                const actions = element('span', classes.actions);
                if (!input.multiple) actions.append(...replaceButton());
                const remove = element('button', options.remove);
                remove.type = 'button';
                remove.setAttribute('aria-label', fill(texts.remove, file.name));
                remove.title = options.image ? texts.removeImage : texts.removeFile;
                remove.innerHTML = trashIcon;
                remove.addEventListener('click', event => {
                    // A label around the field would otherwise open the chooser as well.
                    event.preventDefault();
                    if (input.disabled) return;
                    assign([...input.files].filter(other => other !== file));
                    status.textContent = texts.cleared;
                    (zone.hidden ? current?.querySelector('[data-file-replace]') : input)?.focus();
                });
                actions.append(remove);
                item.append(thumb, text, actions);
                items.append(item);
            }
            sync();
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
            const hadFocus = document.activeElement === input;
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
            // The zone hides once a single file is chosen: the focus moves to its row's Replace.
            if (hadFocus && zone.hidden) items.querySelector('[data-file-replace]')?.focus({ preventScroll: true });
        });

        // A required field left empty: the browser's message shows in the zone too, beside the visually hidden input.
        input.addEventListener('invalid', () => {
            zone.hidden = false;
            showError(input.validationMessage);
        });
        currentDelete?.addEventListener('change', render);

        // Reset empties the input without a change event. The form clears its fields only after the reset listeners
        // (a Reset button's microtasks run before that), so the zone follows on the next task, unless it was cancelled.
        input.form?.addEventListener('reset', event => setTimeout(() => {
            if (event.defaultPrevented) return;
            showError('');
            status.textContent = '';
            render();
        }));

        zone.addEventListener('click', event => {
            if (input.disabled || event.target === input || gallery?.contains(event.target)
                || [...input.labels].some(label => label.contains(event.target))) return;
            input.click();
        });

        gallery?.addEventListener('click', event => {
            // A label around the field would otherwise open the file chooser as well.
            event.preventDefault();
            event.stopPropagation();
            // Not disabled while the picker loads: the button keeps the focus the dialog gives back.
            openGallery(gallery);
        });

        const take = files => {
            if (input.disabled || !files.length) return;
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
        };

        // An image pasted while the zone has the focus (⌘V or Ctrl+V) is taken as if chosen.
        if (options.image) {
            zone.addEventListener('paste', event => {
                const pasted = [...(event.clipboardData?.files || [])];
                if (!pasted.length) return;
                event.preventDefault();
                take(pasted);
                if (input.files.length) status.textContent = fill(texts.pasted, pasted.map(file => file.name).join(', '));
            });
        }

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
            take([...event.dataTransfer.files]);
            if (!zone.hidden) input.focus();
        });

        // The zone follows the input's disabled state ("Use system value", locked fields), whoever changes it.
        function sync() {
            zone.toggleAttribute('data-disabled', input.disabled);
            if (gallery) gallery.disabled = input.disabled;
            wrapper.parentElement?.querySelectorAll('[data-file-replace]').forEach(button => { button.disabled = input.disabled; });
            items.querySelectorAll('button').forEach(button => { button.disabled = input.disabled; });
        }
        new MutationObserver(sync).observe(input, { attributes: true, attributeFilter: ['disabled'] });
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
