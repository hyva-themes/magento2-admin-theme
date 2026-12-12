/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The images of the new variants in the variation wizard (a part of product-configurable-generation.js): step three's
 * choice (the same set for every new variant, one set per value of an option, or later), each set's images and roles,
 * each new variant's own image in Review, the uploads, and the image fields Apply adds to each new variant.
 *
 * An image set is { files: Map(file => attachment), roles: { image: file, thumbnail: file, … } }; an attachment is
 * { file, url, name } as the upload answered it. `state.imageAttribute` is '' (later), '*' (the same set for all) or
 * the code of the option the sets follow.
 *
 * Adds to the wizard's context: resetImages(applied), renderImageOptions(), prepareImages(), bindRowImage(media, row),
 * checkImages(), applyImages(rows).
 */
(() => {
    'use strict';

    const ns = window.hyvaAdminConfigurable;
    const sharedImageMode = '*';
    const emptyImageSet = { files: new Map(), roles: {} };

    ns.wizard.images = w => {
        const { dialog, field, form, config, text, buttons, state: s } = w;
        const imageGroup = field('image-group');
        const imageModes = [...dialog.querySelectorAll('[data-generation-image-mode]')];
        const imageSelect = field('image-attribute');
        const imageOptions = field('image-options');
        const sharedPanel = field('shared-images');
        const sharedEditor = field('image-set');
        const imageSetTemplate = sharedEditor?.cloneNode(true);
        const imageOptionTemplate = field('image-option')?.content.firstElementChild;
        const sharedImageTemplate = field('shared-image')?.content.firstElementChild;
        const refreshRows = () => s.rowImageViews.forEach(refresh => refresh());
        s.sharedSet = emptyImageSet;

        Object.assign(w, { resetImages, renderImageOptions, prepareImages, bindRowImage, checkImages, applyImages });

        // The image a new variant gets: its own, or the first of its set (the thumbnail when one is chosen).
        function variationImage(row) {
            const shared = s.imageAttribute === sharedImageMode;
            const option = s.imageAttribute && !shared ? ns.values(row.configurable_attribute)[s.imageAttribute] : null;
            const set = shared ? s.sharedSet : s.imagesByOption.get(option);
            const grouped = set?.files.get(set.roles.thumbnail) ?? set?.files.values().next().value;
            const overridden = s.images.has(row.variationKey);
            return {
                attachment: overridden ? s.images.get(row.variationKey) : grouped,
                set: overridden ? null : set,
                inherited: grouped && !overridden,
                canRestore: grouped && overridden,
                shared,
            };
        }

        function resetImages(applied) {
            s.images = new Map(applied?.images);
            s.imagesByOption = new Map(applied?.imagesByOption);
            s.sharedSet = applied?.sharedSet ?? emptyImageSet;
            s.imageAttribute = applied?.imageAttribute ?? '';
            const mode = s.imageAttribute === sharedImageMode ? sharedImageMode : s.imageAttribute ? 'option' : '';
            for (const radio of imageModes) radio.checked = radio.value === mode;
        }

        // Images for the new variants: the same set for all, one set per value of an option, or later (per variant).
        function renderImageOptions() {
            if (!imageGroup) return;
            const attributes = s.selected.length ? s.selected : w.selection();
            const shared = s.imageAttribute === sharedImageMode;
            const attribute = !shared && s.imageAttribute
                ? attributes.find(item => item.code === s.imageAttribute) ?? attributes[0] : null;
            if (!shared) s.imageAttribute = attribute?.code ?? '';
            const mode = shared ? sharedImageMode : attribute ? 'option' : '';
            for (const radio of imageModes) {
                radio.checked = radio.value === mode;
                w.perLabel(radio.closest('label').querySelector('[data-generation-per-label]'), attributes);
            }
            imageSelect.replaceChildren(...attributes.map(item => new Option(item.label, item.code)));
            imageSelect.value = attribute?.code ?? '';
            field('image-pick').hidden = attributes.length < 2;
            sharedPanel.hidden = s.imageAttribute !== sharedImageMode;
            field('image-per').hidden = !attribute;
            imageOptions.replaceChildren(...(attribute?.options ?? []).map(({ value, label }) => {
                const container = imageOptionTemplate.cloneNode(true);
                container.querySelector('[data-generation-image-label]').textContent = label;
                container.dataset.option = value;
                const editor = imageSetTemplate.cloneNode(true);
                container.append(editor);
                bindImageSet(editor, () => s.imagesByOption.get(value), set => s.imagesByOption.set(value, set))();
                return container;
            }));
        }

        // An image set's editor: its images (add, remove) and which one has each role.
        function bindImageSet(editor, read, write) {
            const list = editor.querySelector('[data-generation-shared-files]');
            const roles = editor.querySelector('[data-generation-shared-roles]');
            const controls = [...roles.querySelectorAll('[data-generation-shared-role]')];
            const refresh = () => {
                const set = read() ?? emptyImageSet;
                const attachments = [...set.files.values()];
                list.hidden = roles.hidden = !attachments.length;
                list.replaceChildren(...attachments.map(attachment => {
                    const item = sharedImageTemplate.cloneNode(true);
                    const button = item.querySelector('button');
                    item.querySelector('img').src = attachment.url;
                    item.querySelector('span').textContent = attachment.name;
                    button.setAttribute('aria-label', text.sharedImageRemove.replace('%1', () => attachment.name));
                    button.addEventListener('click', () => {
                        if (s.uploading) return;
                        const current = read();
                        const files = new Map(current.files);
                        files.delete(attachment.file);
                        const assigned = Object.fromEntries(Object.entries(current.roles).filter(([, file]) => file !== attachment.file));
                        write({ files, roles: assigned });
                        update();
                        editor.querySelector('[data-generation-choose-image]').focus({ preventScroll: true });
                    });
                    return item;
                }));
                for (const input of controls) {
                    input.replaceChildren(input.options[0], ...attachments.map(image => new Option(image.name, image.file)));
                    input.value = set.roles[input.dataset.generationSharedRole] ?? '';
                }
            };
            const update = () => {
                refresh();
                refreshRows();
            };
            bindImageUpload(editor, attachment => {
                const set = read() ?? emptyImageSet;
                const files = new Map(set.files);
                files.set(attachment.file, attachment);
                const assigned = set.files.size ? set.roles : Object.fromEntries(config.media.roles.map(role => [role, attachment.file]));
                write({ files, roles: assigned });
            }, update);
            for (const input of controls) {
                input.addEventListener('change', () => {
                    const set = read();
                    const assigned = { ...set.roles };
                    const role = input.dataset.generationSharedRole;
                    if (input.value) assigned[role] = input.value;
                    else delete assigned[role];
                    write({ files: set.files, roles: assigned });
                    refreshRows();
                });
            }
            return refresh;
        }
        const refreshSharedSet = sharedEditor && bindImageSet(sharedEditor, () => s.sharedSet, set => { s.sharedSet = set; });

        // Review: a new variant's own image, or the one its set gives it.
        function bindRowImage(container, row, heading) {
            const image = container.querySelector('[data-generation-thumbnail]');
            const choose = container.querySelector('[data-generation-choose-image]');
            const remove = container.querySelector('[data-generation-remove-image]');
            const useGroup = container.querySelector('[data-generation-restore-image]');
            const status = container.querySelector('[data-generation-image-status]');
            const restoreLabel = useGroup?.textContent.trim();
            const write = attachment => s.images.set(row.variationKey, attachment);
            const refresh = () => {
                const { attachment, inherited, canRestore, shared } = variationImage(row);
                image.hidden = remove.hidden = !attachment;
                if (useGroup) {
                    useGroup.hidden = !canRestore;
                    useGroup.textContent = shared ? text.sharedImageRestore : restoreLabel;
                }
                if (attachment) image.src = attachment.url;
                else image.removeAttribute('src');
                status.textContent = attachment?.name ?? '';
                if (inherited) {
                    status.textContent = shared ? text.sharedImageLabel
                        : text.groupImageLabel.replace('%1', () => attachment.name);
                }
            };
            choose.setAttribute('aria-label', choose.dataset.label.replace('%1', () => heading));
            remove.addEventListener('click', () => {
                if (s.uploading) return;
                write(null);
                refresh();
                choose.focus({ preventScroll: true });
            });
            useGroup?.addEventListener('click', () => {
                if (s.uploading) return;
                s.images.delete(row.variationKey);
                refresh();
                choose.focus({ preventScroll: true });
            });
            bindImageUpload(container, write, refresh);
            refresh();
            s.rowImageViews.push(refresh);
        }

        // While a file uploads, the wizard cannot move on, close or change where images go.
        function busy(uploading) {
            s.uploading = buttons.apply.disabled = buttons.back.disabled = buttons.preview.disabled = buttons.close.disabled = uploading;
            for (const radio of imageModes) radio.disabled = uploading;
            if (imageSelect) imageSelect.disabled = uploading;
        }

        function bindImageUpload(container, write, refresh) {
            const choose = container.querySelector('[data-generation-choose-image]');
            const input = container.querySelector('[data-generation-image]');
            const status = container.querySelector('[data-generation-image-status]');
            choose.addEventListener('click', () => { if (!s.uploading) input.click(); });
            input.addEventListener('change', async () => {
                const files = [...input.files];
                input.value = '';
                if (s.uploading || !files.length) return;
                busy(true);
                status.textContent = text.uploadLabel;
                try {
                    for (const file of files) write(await uploadImage(file));
                    status.textContent = '';
                    refresh();
                } catch {
                    refresh();
                    status.textContent = text.uploadError;
                } finally {
                    busy(false);
                }
            });
        }

        async function uploadImage(file) {
            const body = new FormData();
            body.set('form_key', form.elements.namedItem('form_key').value);
            body.set('hyva_admin_variation_media', config.media.reference);
            body.set('image', file);
            const response = await w.request(config.media.url, body, { ajax: false });
            if (!response.ok) throw new Error();
            const result = await response.json();
            if (result.error || typeof result.file !== 'string' || typeof result.url !== 'string'
                || !/^\/[a-z0-9_-]\/[a-z0-9_-]\/[a-z0-9_-][a-z0-9_-][a-z0-9_.-]*\.(jpe?g|gif|png|webp|avif)\.tmp$/i.test(result.file)
            ) throw new Error();
            const url = window.hyvaAdminUtils.webUrl(result.url);
            if (!url || !decodeURIComponent(url.pathname).endsWith('/tmp/catalog/product' + result.file.slice(0, -4))) {
                throw new Error();
            }
            return { file: result.file, url: url.href, name: file.name };
        }

        // Before Review: its rows are drawn again, and the sets follow the options chosen now.
        function prepareImages() {
            s.rowImageViews = [];
            renderImageOptions();
            refreshSharedSet?.();
        }

        // Apply: every set the choice needs has images and a thumbnail (or base image); otherwise step three says so.
        function checkImages() {
            const shared = s.imageAttribute === sharedImageMode;
            if (shared && (!s.sharedSet.files.size || (config.media.roles.includes('thumbnail') && !s.sharedSet.roles.thumbnail))) {
                s.generated = w.readRows();
                w.showStep('bulk');
                w.message(text.sharedImageError);
                (s.sharedSet.files.size ? sharedPanel.querySelector('[data-generation-shared-role="thumbnail"]')
                    : sharedPanel.querySelector('[data-generation-choose-image]')).focus();
                return false;
            }
            const attribute = s.selected.find(item => item.code === s.imageAttribute);
            const missing = attribute?.options.find(({ value }) => {
                const set = s.imagesByOption.get(value);
                return !set?.files.size || (!set.roles.image && !set.roles.thumbnail);
            });
            if (missing) {
                s.generated = w.readRows();
                w.showStep('bulk');
                w.message(text.groupImageError.replace('%1', () => missing.label));
                const panel = imageOptions.querySelector('[data-option="' + missing.value + '"]');
                const selector = s.imagesByOption.get(missing.value)?.files.size
                    ? '[data-generation-shared-role="thumbnail"], [data-generation-shared-role="image"]'
                    : '[data-generation-choose-image]';
                panel.querySelector(selector)?.focus();
                return false;
            }
            return true;
        }

        // Apply: each new variant's image fields as Magento's wizard writes them. True when any variant has one.
        function applyImages(rows) {
            let hasImages = false;
            for (const row of rows) {
                const { attachment, set } = variationImage(row);
                if (!attachment) continue;
                hasImages = true;
                const attachments = set ? [...set.files.values()] : [attachment];
                const roles = set?.roles ?? Object.fromEntries(config.media.roles.map(role => [role, attachment.file]));
                Object.assign(row, roles);
                row.thumbnail_image = attachment.url;
                row.media_gallery = {
                    images: Object.fromEntries(attachments.map(({ file }, index) => [
                        index, { file, position: String(index + 1), disabled: 0, label: '' },
                    ])),
                };
            }
            return hasImages;
        }

        const chooseMode = value => {
            s.imageAttribute = value;
            renderImageOptions();
            refreshRows();
        };
        for (const radio of imageModes) {
            radio.addEventListener('change', () => {
                chooseMode(radio.value === 'option' ? imageSelect.value || s.selected[0]?.code || '' : radio.value);
            });
        }
        imageSelect?.addEventListener('change', () => chooseMode(imageSelect.value));
    };
})();
