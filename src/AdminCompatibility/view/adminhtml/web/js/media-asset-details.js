/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

import { updateMediaSettings } from './media-library-client.js';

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

    async function request(url, fallback, options = {}) {
        const response = await fetch(url, {
            mode: 'same-origin',
            redirect: 'error',
            cache: 'no-store',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            ...options,
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || result.error || fallback);
        return result;
    }

    function setMessage(element, message = '') {
        element.textContent = message;
        element.hidden = !message;
    }

    function setImage(element, url) {
        element.hidden = !url;
        if (url) element.src = url.href;
        else element.removeAttribute('src');
    }

    function openDetails(dialog, gallery, trigger, id, onClose) {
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
        const source = get('source');
        const placeholder = get('image-unavailable');
        const original = get('original');
        const tagInput = get('tag-input');
        const metadata = get('metadata');
        const favourite = get('favourite');
        const replace = get('replace');
        const replacement = get('replacement');
        const imageEdit = get('image-edit');
        const commerceDetails = dialog.hasAttribute('data-details-commerce');
        const replaceConfig = JSON.parse(dialog.dataset.detailsReplaceConfig || 'null');
        const library = JSON.parse(dialog.dataset.mediaLibrarySettings || 'null');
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

        function showFavourite(settings) {
            if (lifecycle.signal.aborted) return;
            const active = Boolean(settings.favourites?.includes(assetId));
            favourite.setAttribute('aria-pressed', String(active));
            favourite.querySelector('svg').setAttribute('fill', active ? 'currentColor' : 'none');
            favourite.hidden = false;
        }

        function recordRecent() {
            const recent = { id: assetId, url: asset.image_url || '', title: asset.title || asset.path || '' };
            updateMediaSettings(library, settings => {
                const assets = settings.recent_assets || [];
                if (assets[0]?.id === assetId && assets[0].url === recent.url && assets[0].title === recent.title) {
                    return null;
                }
                return { recent_assets: [recent, ...assets.filter(entry => entry.id !== assetId)] };
            }).then(showFavourite).catch(() => {});
        }

        async function toggleFavourite() {
            const active = favourite.getAttribute('aria-pressed') !== 'true';
            favourite.disabled = true;
            setMessage(error);
            try {
                const settings = await updateMediaSettings(library, saved => {
                    const ids = saved.favourites || [];
                    if (ids.includes(assetId) === active) return null;
                    return { favourites: active ? [assetId, ...ids] : ids.filter(value => value !== assetId) };
                });
                showFavourite(settings);
                gallery.dispatchEvent(new CustomEvent('hyva:media-library:favourite', {
                    detail: { id: assetId, active: Boolean(settings.favourites?.includes(assetId)), dialog },
                }));
            } catch {
                if (!lifecycle.signal.aborted) setError(dialog.dataset.favouriteError);
            } finally {
                if (!lifecycle.signal.aborted) favourite.disabled = false;
            }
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
        }

        function renderAsset() {
            const url = safeUrl(asset.image_url);
            image.alt = asset.title || asset.path || '';
            setImage(image, url);
            placeholder.hidden = Boolean(url);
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

        image.addEventListener('error', () => {
            image.hidden = true;
            placeholder.hidden = false;
        }, listener);
        source.addEventListener('error', () => { source.hidden = true; }, listener);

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
            else if (button === favourite && library && asset) toggleFavourite();
            else if (button === get('add-tag')) {
                addTag();
                tagInput.focus();
            } else if (button.hasAttribute('data-details-remove-tag')) {
                tags = tags.filter(tag => tag !== button.dataset.detailsRemoveTag);
                renderTags(get('edit-tags'), tags, true);
                tagInput.focus();
            } else if (button === get('trash') && asset) {
                deleting = true;
                dialog.close();
                gallery.dispatchEvent(new CustomEvent('hyva:media-gallery:trash', {
                    bubbles: true,
                    detail: { ids: [id], trigger, refreshOnCancel: dirty },
                }));
            } else if (button === get('delete') && asset) {
                deleting = true;
                dialog.close();
                gallery.dispatchEvent(new CustomEvent('hyva:media-gallery:delete', {
                    bubbles: true,
                    detail: { assetId: id, path: asset.path, trigger, refreshOnCancel: dirty },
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

        heading.textContent = dialog.dataset.readTitle;
        get('read').hidden = false;
        if (form) {
            form.hidden = true;
            get('read-actions').hidden = false;
            get('edit-actions').hidden = true;
        }
        get('content').hidden = true;
        if (favourite) {
            favourite.hidden = true;
            favourite.disabled = false;
        }
        if (get('footer')) get('footer').hidden = true;
        setMessage(error);
        setMessage(status, dialog.dataset.loading);
        dialog.showModal();
        loadAsset().then(entry => {
            if (lifecycle.signal.aborted) return;
            asset = entry;
            renderAsset();
            get('content').hidden = false;
            if (get('footer')) get('footer').hidden = false;
            setMessage(status);
            if (favourite && library) recordRecent();
            gallery.dispatchEvent(new CustomEvent('hyva:media-gallery:opened', { detail: { id } }));
        }).catch(failure => {
            if (lifecycle.signal.aborted) return;
            setMessage(status);
            setMessage(error, failure instanceof SyntaxError || failure instanceof TypeError
                ? dialog.dataset.readError : failure.message);
        });
    }

    return openDetails;
})();
