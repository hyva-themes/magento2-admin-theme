/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

export const openMediaAssetDetails = (() => {
    'use strict';

    const textPattern = /^[a-zA-Z0-9_.,\s-]*$/;
    const tagPattern = /^[a-zA-Z0-9_.,-]+$/;

    function safeUrl(value, sameOrigin = false) {
        if (!value) return null;
        try {
            const url = new URL(value, location.href);
            if (!['https:', 'http:'].includes(url.protocol) || (sameOrigin && url.origin !== location.origin)) {
                return null;
            }
            return url;
        } catch {
            return null;
        }
    }

    async function request(url, fallback, { method, body, signal } = {}) {
        const { get, post } = window.hyvaAdminUtils;
        const options = { signal, timeout: 0 };
        const result = await (method === 'POST' ? post(url, body, options) : get(url, null, options)).catch(failure => {
            if (!failure.response) throw failure;
            return failure.body ?? Promise.reject(new Error(fallback));
        });
        if (!result.success) throw new Error(result.message || result.error || fallback);
        return result;
    }

    function setMessage(element, message = '') {
        element.textContent = message;
        element.hidden = !message;
    }

    const reducedMotion = () => window.hyvaAdminMotion
        ? window.hyvaAdminMotion.reduced()
        : matchMedia('(prefers-reduced-motion: reduce)').matches;

    function setImage(element, url) {
        element.hidden = !url;
        if (url) element.src = url.href;
        else element.removeAttribute('src');
    }

    /**
     * hint: what the opener already knows about the image ({ thumbnail, width, height, path }). Without one, the
     * trigger's data-gallery-asset-width/-height/-path and an already loaded thumbnail inside it are used.
     */
    function openDetails(dialog, gallery, trigger, id, onClose, hint = null) {
        const get = key => dialog.querySelector(`[data-details-${key}]`);
        const clone = key => get(`${key}-template`).content.firstElementChild.cloneNode(true);
        const lifecycle = new AbortController();
        const listener = { signal: lifecycle.signal };
        const form = get('form');
        const close = get('close');
        const heading = get('heading');
        const status = get('status');
        const error = get('error');
        const image = get('image');
        const frame = get('frame');
        const thumbnail = get('thumbnail');
        const imageSkeleton = get('image-skeleton');
        const skeleton = get('skeleton');
        const footer = get('footer');
        const readActions = get('read-actions');
        const source = get('source');
        const placeholder = get('image-unavailable');
        const original = get('original');
        const tagInput = get('tag-input');
        const metadata = get('metadata');
        const replace = get('replace');
        const replacement = get('replacement');
        const imageEdit = get('image-edit');
        const commerceDetails = dialog.hasAttribute('data-details-commerce');
        const replaceConfig = JSON.parse(dialog.dataset.detailsReplaceConfig || 'null');
        const assetId = Number(id);
        const setError = message => {
            setMessage(error, message);
            error.focus();
        };
        let asset;
        let tags = [];
        let saving = false;
        let dirty = false;
        let deleting = false;
        let revision = 0;
        let imageRequest = 0;
        let ratioKnown = false;

        // The frame keeps the image's proportions, so nothing moves when the bytes arrive.
        function setRatio(width, height) {
            if (!(Number(width) > 0 && Number(height) > 0)) return false;
            frame.style.aspectRatio = `${Number(width)} / ${Number(height)}`;
            return true;
        }

        function knownPreview() {
            if (hint) return hint;
            const shown = trigger.querySelector('img');
            const loaded = shown?.complete && shown.naturalWidth > 0 ? shown : null;
            return {
                thumbnail: loaded?.currentSrc || null,
                width: Number(trigger.dataset.galleryAssetWidth) || loaded?.naturalWidth,
                height: Number(trigger.dataset.galleryAssetHeight) || loaded?.naturalHeight,
            };
        }

        // Until the full image has decoded: the thumbnail scaled up when there is one, else a skeleton. Never the
        // image of the asset this dialog showed before.
        function resetPreview() {
            imageRequest++;
            const known = knownPreview();
            frame.style.removeProperty('aspect-ratio');
            ratioKnown = setRatio(known.width, known.height);
            image.hidden = true;
            image.removeAttribute('data-loaded');
            image.removeAttribute('src');
            placeholder.hidden = true;
            const preview = safeUrl(known.thumbnail);
            setImage(thumbnail, preview);
            // The skeleton shows until the thumbnail is there (it usually is: the card has just shown it).
            imageSkeleton.hidden = Boolean(preview && thumbnail.complete && thumbnail.naturalWidth);
        }

        function unavailable() {
            image.hidden = true;
            image.removeAttribute('data-loaded');
            image.removeAttribute('src');
            thumbnail.hidden = true;
            imageSkeleton.hidden = true;
            placeholder.hidden = false;
        }

        // The image is shown once decoded, fading in over the stand-in unless motion is reduced. A replaced image
        // swaps in place the same way, so the old one stays until the new one is ready.
        function showImage(url) {
            if (!url) {
                imageRequest++;
                unavailable();
                return;
            }
            if (image.getAttribute('src') === url.href) return;
            const request = ++imageRequest;
            const current = () => request === imageRequest && !lifecycle.signal.aborted;
            const loader = new Image();
            loader.src = url.href;
            loader.decode().then(() => {
                if (!current()) return;
                image.src = url.href;
                return image.decode();
            }).then(() => {
                if (!current()) return;
                if (!ratioKnown) ratioKnown = setRatio(image.naturalWidth, image.naturalHeight);
                placeholder.hidden = true;
                image.hidden = false;
                if (image.hasAttribute('data-loaded')) return;
                void image.offsetWidth;
                image.setAttribute('data-loaded', '');
                const settle = () => {
                    if (request !== imageRequest) return;
                    thumbnail.hidden = true;
                    imageSkeleton.hidden = true;
                };
                if (reducedMotion()) settle();
                else setTimeout(settle, 400);
            }).catch(() => {
                if (current()) unavailable();
            });
        }

        async function loadAsset() {
            const url = safeUrl(dialog.dataset.detailsUrl, true);
            if (!url) throw new Error(dialog.dataset.readError);
            url.searchParams.set(commerceDetails ? 'id' : 'ids[]', id);
            const result = await request(url, dialog.dataset.readError, listener);
            const entry = commerceDetails ? result.asset : result.imageDetails?.[id];
            if (!entry) throw new Error(dialog.dataset.readError);
            if (!commerceDetails) return entry;

            const rows = [
                { title: dialog.dataset.labelWidth, value: entry.width ? `${entry.width} px` : '' },
                { title: dialog.dataset.labelHeight, value: entry.height ? `${entry.height} px` : '' },
                { title: dialog.dataset.labelSize, value: entry.size ? `${(entry.size / 1024).toFixed(2)} KiB` : '' },
                { title: dialog.dataset.labelUsage, value: entry.used_in },
                ...Object.entries(entry.exif || {}).map(([title, value]) => ({ title, value })),
            ];
            return { ...entry, image_url: entry.url, tags: entry.keywords || [], details: rows };
        }

        function renderTags(list, keywords, editable = false) {
            const items = keywords.map(tag => {
                const item = clone('tag');
                item.firstElementChild.textContent = tag;
                if (editable) {
                    const button = clone('remove-tag');
                    button.dataset.detailsRemoveTag = tag;
                    button.setAttribute('aria-label', dialog.dataset.removeTag.replace('%1', () => tag));
                    item.append(button);
                }
                return item;
            });
            list.replaceChildren(...items);
            list.hidden = !items.length;
        }

        function renderMetadata(entry) {
            const rows = (entry.details || []).map(({ title, value }) => {
                const row = clone('row');
                row.querySelector('dt').textContent = title;
                const description = row.querySelector('dd');
                if (Array.isArray(value) && value.length) {
                    for (const { name, number, link } of value) {
                        const url = safeUrl(link, true);
                        const element = url ? clone('usage-link') : document.createElement('span');
                        if (url) {
                            url.searchParams.set('filters[asset_id]', `[${id}]`);
                            element.href = url.href;
                        }
                        element.textContent = `${name} (${number})`;
                        description.append(element);
                    }
                } else {
                    description.textContent = Array.isArray(value) || !value ? '—' : value;
                }
                return row;
            });
            metadata.replaceChildren(...rows);
            renderSections(entry);
        }

        // Rows other modules add under their own key of the details response, as Magento's dialog shows them.
        function renderSections(entry) {
            const extra = get('extra');
            if (!extra) return;
            const sections = JSON.parse(dialog.dataset.detailsSections || '[]').flatMap(({ key, label }) => {
                const rows = (Array.isArray(entry[key]) ? entry[key] : [])
                    .filter(row => row && row.value !== null && row.value !== undefined && row.value !== '');
                if (!rows.length) return [];
                const section = clone('section');
                section.querySelector('h3').textContent = label;
                section.querySelector('dl').replaceChildren(...rows.map(({ title, value }) => {
                    const row = clone('row');
                    row.querySelector('dt').textContent = String(title ?? '');
                    row.querySelector('dd').textContent = String(value);
                    return row;
                }));
                return [section];
            });
            extra.replaceChildren(...sections);
            extra.hidden = !sections.length;
        }

        function renderAsset() {
            const url = safeUrl(asset.image_url);
            image.alt = asset.title || asset.path || '';
            if (!ratioKnown) ratioKnown = setRatio(asset.width, asset.height);
            showImage(url);
            original.hidden = !url;
            if (url) original.href = url.href;
            else original.removeAttribute('href');
            setImage(source, safeUrl(asset.source));
            get('name').textContent = asset.title || asset.path;
            get('path').textContent = asset.path;
            setMessage(get('type'), asset.content_type);
            setMessage(get('description'), asset.description);
            const format = String(asset.content_type || '').toLowerCase();
            const isImage = format.startsWith('image/') || /^(jpe?g|png|webp|gif|svg\+xml|bmp|tiff?|avif|x-icon)$/.test(format);
            if (replace) replace.hidden = !isImage;
            if (imageEdit) imageEdit.hidden = !/^(?:image\/)?(jpe?g|png|webp)$/.test(format);
            renderTags(get('tags'), asset.tags || []);
            renderMetadata(asset);
        }

        function setEditing(editing) {
            heading.textContent = editing ? dialog.dataset.editTitle : dialog.dataset.readTitle;
            form.hidden = !editing;
            get('read').hidden = editing;
            get('read-actions').hidden = editing;
            get('edit-actions').hidden = !editing;
            setMessage(status);
            setMessage(error);
            if (editing) {
                form.reset();
                form.elements.id.value = id;
                form.elements.title.value = asset.title ?? '';
                form.elements.description.value = asset.description ?? '';
                for (const input of [form.elements.title, form.elements.description, tagInput]) {
                    input.setCustomValidity('');
                }
                tags = [...new Set(asset.tags || [])];
                renderTags(get('edit-tags'), tags, true);
                form.elements.title.focus();
            } else {
                get('edit').focus();
            }
        }

        function addTag() {
            const tag = tagInput.value.trim();
            if (!tag) return true;
            tagInput.setCustomValidity(tagPattern.test(tag) ? '' : dialog.dataset.invalidTag);
            if (!tagInput.reportValidity()) return false;
            if (!tags.includes(tag)) {
                tags.push(tag);
                renderTags(get('edit-tags'), tags, true);
            }
            tagInput.value = '';
            return true;
        }

        function setSaving(active) {
            saving = active;
            close.disabled = active;
            for (const key of ['fields', 'cancel', 'save', 'replace', 'image-edit']) {
                const control = get(key);
                if (control) control.disabled = active;
            }
        }

        function refreshAsset(requestRevision, replaced = false) {
            loadAsset().then(updated => {
                if (revision !== requestRevision || lifecycle.signal.aborted) return;
                asset = updated;
                if (replaced) {
                    const preview = safeUrl(asset.image_url);
                    preview?.searchParams.set('_updated', String(Date.now()));
                    asset.image_url = preview?.href;
                }
                renderAsset();
            }).catch(() => {});
        }

        if (imageEdit) {
            window.addEventListener('hyva:admin-gallery-image-saved', event => {
                if (Number(event.detail?.id) !== assetId) return;
                dirty = true;
                if (!event.detail.copy) refreshAsset(++revision, true);
            }, listener);
        }

        replacement?.addEventListener('change', async () => {
            const file = replacement.files[0];
            replacement.value = '';
            if (saving || !file || !asset || replace.hidden) return;
            const url = safeUrl(replaceConfig?.url, true);
            if (!url) return setError(dialog.dataset.replaceError);
            const body = new FormData();
            body.append('id', id);
            body.append('form_key', replaceConfig.formKey);
            body.append('image', file);
            const requestRevision = ++revision;
            setSaving(true);
            setMessage(error);
            setMessage(status, dialog.dataset.replacing);
            let result;
            try {
                result = await request(url, dialog.dataset.replaceError, { method: 'POST', body });
            } catch (failure) {
                setMessage(status);
                setError(failure instanceof SyntaxError || failure instanceof TypeError
                    ? dialog.dataset.replaceError : failure.message);
                return;
            } finally {
                setSaving(false);
            }
            dirty = true;
            setMessage(status, result.message || dialog.dataset.replaced);
            refreshAsset(requestRevision, true);
        }, listener);

        if (form) {
            form.addEventListener('input', event => event.target.setCustomValidity?.(''), listener);
            tagInput.addEventListener('keydown', event => {
                if (event.key === 'Enter' && !event.isComposing) {
                    event.preventDefault();
                    addTag();
                }
            }, listener);
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (saving || !asset) return;
                for (const input of [form.elements.title, form.elements.description]) {
                    const sameValue = input.value === (asset[input.name] ?? '');
                    const valid = (sameValue || textPattern.test(input.value))
                        && (input.name !== 'title' || input.value.trim().length);
                    input.setCustomValidity(valid ? '' : dialog.dataset.invalidText);
                    if (!input.reportValidity()) return;
                }
                if (!addTag()) return;
                const url = safeUrl(form.action, true);
                if (!url) {
                    setError(dialog.dataset.saveError);
                    return;
                }
                const body = new URLSearchParams(new FormData(form));
                if (commerceDetails) body.set('keywords', tags.join(','));
                else tags.forEach(tag => body.append('keywords[]', tag));
                const changes = { title: body.get('title'), description: body.get('description'), tags: [...tags] };
                const requestRevision = ++revision;
                setSaving(true);
                setMessage(error);
                setMessage(status, dialog.dataset.saving);
                let result;
                try {
                    result = await request(url, dialog.dataset.saveError, { method: 'POST', body });
                } catch (failure) {
                    setMessage(status);
                    setError(failure instanceof SyntaxError || failure instanceof TypeError
                        ? dialog.dataset.saveError : failure.message);
                    return;
                } finally {
                    setSaving(false);
                }
                dirty = true;
                asset = { ...asset, ...changes };
                renderAsset();
                setEditing(false);
                setMessage(status, result.message || dialog.dataset.saved);
                refreshAsset(requestRevision);
            }, listener);
        }

        source.addEventListener('error', () => { source.hidden = true; }, listener);
        thumbnail.addEventListener('load', () => { imageSkeleton.hidden = true; }, listener);
        thumbnail.addEventListener('error', () => { thumbnail.hidden = true; }, listener);

        dialog.addEventListener('click', event => {
            const button = event.target.closest('button');
            if (!button || saving) return;
            if (button === close) dialog.close();
            else if (button === get('edit')) setEditing(true);
            else if (button === get('cancel')) setEditing(false);
            else if (button === replace) replacement.click();
            else if (button === imageEdit && asset) {
                window.dispatchEvent(new CustomEvent('hyva:admin-gallery-image-edit', {
                    detail: { id: assetId, trigger: button },
                }));
            }
            else if (button === get('add-tag')) {
                addTag();
                tagInput.focus();
            } else if (button.hasAttribute('data-details-remove-tag')) {
                tags = tags.filter(tag => tag !== button.dataset.detailsRemoveTag);
                renderTags(get('edit-tags'), tags, true);
                tagInput.focus();
            } else if ((button === get('delete') || button.dataset.detailsActionEvent) && asset) {
                deleting = true;
                dialog.close();
                gallery.dispatchEvent(new CustomEvent(button.dataset.detailsActionEvent || 'hyva:media-gallery:delete', {
                    bubbles: true,
                    detail: { assetId: id, ids: [id], path: asset.path, trigger, refreshOnCancel: dirty },
                }));
            }
        }, listener);
        dialog.addEventListener('cancel', event => {
            if (saving) event.preventDefault();
        }, listener);
        dialog.addEventListener('close', () => {
            lifecycle.abort();
            if (onClose) {
                onClose(dirty);
                return;
            }
            if (deleting) return;
            if (trigger.isConnected) trigger.focus({ preventScroll: true });
            if (dirty) gallery.dispatchEvent(new CustomEvent('hyva:admin-grid:refresh', { bubbles: true }));
        }, { once: true });
        gallery.addEventListener('hyva:admin-grid:before-refresh', event => {
            if (event.defaultPrevented) return;
            if (saving) event.preventDefault();
            else if (dialog.open) {
                dirty = false;
                dialog.close();
            }
        }, listener);

        // The dialog opens at its full size: the image frame, a skeleton for the text and the footer's space are
        // there while the details load, and "Loading" is only announced.
        function setLoading(loading) {
            skeleton.hidden = !loading;
            get('read').hidden = loading;
            readActions?.classList.toggle('invisible', loading);
            original.classList.toggle('invisible', loading);
            status.classList.toggle('sr-only', loading);
        }

        heading.textContent = dialog.dataset.readTitle;
        if (form) {
            form.hidden = true;
            readActions.hidden = false;
            get('edit-actions').hidden = true;
        }
        if (replace) replace.hidden = true;
        if (imageEdit) imageEdit.hidden = true;
        // The caption keeps its lines while loading: the path the opener knows (or a blank line) and the link's space.
        original.hidden = false;
        get('path').textContent = hint?.path || trigger.dataset.galleryAssetPath || '\u00a0';
        resetPreview();
        get('content').hidden = false;
        if (footer) footer.hidden = false;
        setLoading(true);
        setMessage(error);
        setMessage(status, dialog.dataset.loading);
        dialog.showModal();
        loadAsset().then(entry => {
            if (lifecycle.signal.aborted) return;
            asset = entry;
            renderAsset();
            setLoading(false);
            setMessage(status);
            gallery.dispatchEvent(new CustomEvent('hyva:media-gallery:opened', {
                bubbles: true, detail: { id, asset, dialog, signal: lifecycle.signal, setError, markDirty: () => { dirty = true; } },
            }));
        }).catch(failure => {
            if (lifecycle.signal.aborted) return;
            setLoading(false);
            get('content').hidden = true;
            if (footer) footer.hidden = true;
            setMessage(status);
            setMessage(error, failure instanceof SyntaxError || failure instanceof TypeError
                ? dialog.dataset.readError : failure.message);
        });
    }

    return openDetails;
})();
