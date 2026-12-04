/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const scriptUrl = document.currentScript.src;
    const selectionModule = new URL('media-gallery-selection.js', scriptUrl);
    const folderBrowserModule = new URL('media-folder-browser.js', scriptUrl);
    const gallerySelector = '[data-media-gallery]';
    const selectionSelector = '[data-gallery-select]';
    const moveActions = new Set(['move-assets', 'move-folder']);

    function importOwnOrigin(value) {
        const url = new URL(value, scriptUrl);
        return url.origin === new URL(scriptUrl).origin
            ? import(url.href)
            : Promise.reject(new Error('Refusing a module from another origin.'));
    }
    const notices = new WeakMap();
    const selections = new WeakMap();

    function showMessage(element, message = '', error = false) {
        element.hidden = !message;
        element.toggleAttribute('data-error', error);
        element.textContent = message;
    }

    async function request(url, fallback, { body, signal } = {}) {
        const endpoint = new URL(url, location.href);
        endpoint.searchParams.set('isAjax', '1');
        const response = await fetch(endpoint, {
            method: body ? 'POST' : 'GET',
            body,
            signal,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            cache: 'no-store',
            mode: 'same-origin',
            redirect: 'error',
        });
        const data = await response.json().catch(() => null);
        if (!response.ok || data?.success !== true) {
            const message = data?.message ?? data?.error;
            throw new Error(typeof message === 'string' ? message : fallback);
        }
        return data;
    }

    function refresh(gallery, href) {
        gallery.dispatchEvent(new CustomEvent('hyva:admin-grid:refresh', { bubbles: true, detail: { href } }));
    }

    function bind(gallery, previous) {
        const toolbar = gallery.querySelector('[data-gallery-actions]');
        if (!toolbar) return;

        const labels = toolbar.dataset;
        const renamePrefix = labels.assetRenameRoot ? labels.assetRenameRoot + '/' : '';
        const notice = toolbar.querySelector('[data-gallery-action-notice]');
        const dialogs = new Map([...toolbar.querySelectorAll('[data-gallery-action]')]
            .map(dialog => [dialog.dataset.galleryAction, dialog]));
        const uploadButton = toolbar.querySelector('[data-gallery-open="upload"]');
        const uploadDialog = dialogs.get('upload');
        const uploadInput = uploadDialog?.querySelector('input[type="file"][name="image"]');
        const uploadFiles = uploadDialog?.querySelector('[data-gallery-upload-files]');
        const deleteButton = toolbar.querySelector('[data-gallery-open="delete-assets"]');
        const selectionButtons = [...toolbar.querySelectorAll('[data-gallery-selection-action]')];
        const selectionActions = new Set(selectionButtons.map(button => button.dataset.galleryOpen));
        const extensionDelete = toolbar.querySelector('[data-gallery-delete-action]');
        const selectionPanel = toolbar.querySelector('[data-gallery-selection]');
        const selectionSummary = selectionPanel?.querySelector('[data-gallery-selection-summary]');
        const selection = selectionButtons.length ? selections.get(previous) ?? new Map() : new Map();
        const boxes = () => [...gallery.querySelectorAll(selectionSelector)];
        const assetPath = id => selection.get(id) ?? boxes().find(box => box.value === id)?.dataset.galleryPath;
        const parentFolder = path => path.slice(0, Math.max(0, path.lastIndexOf('/')));
        let current;
        let busy = false;
        let enhancedSelection = false;
        let drag;
        let dropTarget;

        if (notices.has(previous)) showMessage(notice, ...notices.get(previous));
        if (selectionButtons.length) selections.set(gallery, selection);

        function describeSelection(ids) {
            const visible = new Set(boxes().map(box => box.value));
            const outside = ids.filter(id => !visible.has(id)).length;
            const text = outside ? labels.selectionOutside : labels.selectionText;
            return text?.replace('%1', ids.length).replace('%2', outside) ?? '';
        }

        function updateSelection(preview = false) {
            const count = selection.size;
            for (const box of boxes()) box.checked = selection.has(box.value);
            if (preview) return;
            for (const button of selectionButtons) {
                const selectedCount = button.querySelector('[data-gallery-selected-count]');
                const enabled = button.dataset.galleryOpen === 'rename-asset'
                    ? count === 1 && assetPath(selection.keys().next().value)?.startsWith(renamePrefix) : count > 0;
                button.disabled = !enabled;
                button.hidden = !enabled;
                if (selectedCount) {
                    selectedCount.hidden = count === 0;
                    selectedCount.textContent = count ? `(${count})` : '';
                }
            }
            if (selectionPanel && selectionSummary) {
                selectionPanel.hidden = count === 0;
                selectionSummary.textContent = count ? describeSelection([...selection.keys()]) : '';
            }
        }

        function folderUrl(path) {
            const url = new URL(gallery.dataset.gridEndpoint, location.href);
            url.searchParams.set('filters[path]', path);
            return url.href;
        }

        async function checkUsage(state) {
            const { ids, status, submit, controller } = state;
            const url = new URL(labels.detailsUrl, location.href);
            ids.forEach(id => url.searchParams.append('ids[]', id));
            submit.disabled = true;
            showMessage(status, labels.detailsLoading);
            try {
                const { imageDetails } = await request(url, labels.requestFailed, { signal: controller.signal });
                if (controller.signal.aborted) return;
                if (!ids.every(id => imageDetails?.[id])) throw new Error(labels.selectionChanged || labels.requestFailed);

                const usage = new Map();
                for (const id of ids) {
                    for (const field of imageDetails[id].details ?? []) {
                        if (!Array.isArray(field.value)) continue;
                        for (const item of field.value) {
                            if (typeof item.name === 'string' && Number.isInteger(item.number) && item.number > 0) {
                                usage.set(item.name, (usage.get(item.name) ?? 0) + item.number);
                            }
                        }
                    }
                }
                const summary = [...usage].map(([name, count]) => `${name} (${count})`).join(', ');
                showMessage(status, summary ? labels.usagePrefix.replace('%1', summary) : '');
                state.usageChecked = true;
                if (state.action === 'move-assets') updateMove(state);
                else submit.disabled = false;
            } catch (error) {
                if (!controller.signal.aborted) {
                    showMessage(status, error instanceof TypeError ? labels.requestFailed : error.message, true);
                }
            }
        }

        function canMove(action, ids, source, target) {
            if (!target) return false;
            return action === 'move-folder'
                ? Boolean(source && target !== source && !target.startsWith(source + '/') && target !== parentFolder(source))
                : ids.some(id => assetPath(id) && parentFolder(assetPath(id)) !== target);
        }

        function updateMove(state) {
            state.submit.disabled = !state.usageChecked && state.action === 'move-assets'
                || !canMove(state.action, state.ids, state.source, state.browser?.path);
        }

        async function browseMoveTarget(state, target) {
            const root = state.dialog.querySelector('[data-media-folder-browser]');
            try {
                const [{ createMediaFolderBrowser }, { getMediaFolderChildren }] = await Promise.all([
                    import(folderBrowserModule.href), importOwnOrigin(gallery.dataset.galleryLibraryModule),
                ]);
                if (current !== state || !gallery.isConnected) return;
                const roots = [...gallery.querySelectorAll('[data-gallery-folder-tree] > li > a')].map(link => ({
                    path: link.dataset.galleryFolderLink, text: link.textContent.trim(),
                }));
                state.browser = createMediaFolderBrowser(root, roots, (path, signal) => getMediaFolderChildren(
                    labels.directoriesUrl, path, AbortSignal.any([signal, AbortSignal.timeout(15000)])
                ), state.controller.signal);
                root.addEventListener('change', () => updateMove(state), { signal: state.controller.signal });
                root.hidden = false;
                await state.browser.open(target);
                if (current === state) updateMove(state);
            } catch {
                if (current === state) showMessage(state.status, labels.requestFailed, true);
            }
        }

        async function checkFolder(state) {
            const { folder, status, submit, controller } = state;
            submit.disabled = true;
            showMessage(status, labels.folderChecking);
            try {
                const url = new URL(labels.folderCheckUrl, location.href);
                url.searchParams.set('path', folder);
                const signal = AbortSignal.any([controller.signal, AbortSignal.timeout(15000)]);
                const { revision } = await request(url, labels.requestFailed, { signal });
                if (controller.signal.aborted || current !== state) return;
                if (typeof revision !== 'string' || !/^[a-f0-9]{64}$/.test(revision)) throw new Error(labels.requestFailed);
                state.revision = revision;
                showMessage(status);
                submit.disabled = false;
            } catch (error) {
                if (!controller.signal.aborted && current === state) {
                    showMessage(status, error instanceof TypeError ? labels.requestFailed : error.message, true);
                }
            }
        }

        function showUploadFiles() {
            if (!uploadFiles) return;
            const entries = [...uploadInput.files].map(file => {
                const entry = document.createElement('li');
                entry.textContent = file.name;
                return entry;
            });
            uploadFiles.replaceChildren(...entries);
            uploadFiles.hidden = entries.length === 0;
        }

        function open(action, trigger, ids = [], refreshOnCancel = false, movement = {}) {
            const dialog = dialogs.get(action);
            if (!dialog || current || gallery.getAttribute('aria-busy') === 'true'
                || (selectionActions.has(action) && !ids.length)) return;
            const form = dialog.querySelector('form');
            current = {
                action, dialog, form, trigger, ids, refreshOnCancel, source: movement.source ?? gallery.dataset.galleryFolder,
                status: dialog.querySelector('[data-gallery-dialog-status]'),
                submit: dialog.querySelector('[data-gallery-submit]'),
                controller: new AbortController(),
            };
            form.reset();
            showMessage(current.status);
            const summary = dialog.querySelector('[data-gallery-dialog-selection]');
            if (summary) summary.textContent = describeSelection(ids);
            dialog.showModal();
            if (action === 'delete-folder') {
                current.folder = gallery.dataset.galleryFolder;
                checkFolder(current);
            } else if (action === 'delete-assets' || action === 'rename-asset') {
                if (action === 'rename-asset') {
                    const filename = assetPath(ids[0]).split('/').at(-1);
                    const dot = filename.lastIndexOf('.');
                    form.elements.name.value = dot > 0 ? filename.slice(0, dot) : filename;
                    form.elements.name.select();
                }
                checkUsage(current);
            } else if (moveActions.has(action)) {
                const state = current;
                state.submit.disabled = true;
                if (action === 'move-folder') {
                    dialog.querySelector('[data-gallery-dialog-folder]').textContent = labels.sourceFolderLabel.replace('%1', state.source);
                } else {
                    checkUsage(state);
                }
                browseMoveTarget(state, movement.target ?? gallery.dataset.galleryFolder);
            } else if (action === 'rename-folder') {
                form.elements.name.value = current.source.split('/').at(-1);
                form.elements.name.select();
            } else if (action === 'upload' && uploadInput) {
                showUploadFiles();
            }
        }

        if (uploadButton && uploadInput) {
            uploadInput.addEventListener('change', showUploadFiles);
            importOwnOrigin(labels.uploadModule).then(({ bindMediaDropTarget, stageMediaFiles }) => {
                if (!gallery.isConnected) return;
                const addDroppedFiles = files => stageMediaFiles(uploadInput, files);
                const surface = gallery.querySelector('[data-gallery-upload-target]');
                if (surface) {
                    bindMediaDropTarget(surface, {
                        indicator: surface.querySelector('[data-gallery-drop-indicator]'),
                        canDrop: () => !current && gallery.getAttribute('aria-busy') !== 'true',
                        receive(files) {
                            open('upload', uploadButton);
                            if (current?.dialog === uploadDialog) addDroppedFiles(files);
                        },
                    });
                }
                const dropZone = uploadDialog.querySelector('[data-gallery-upload-drop]');
                if (dropZone) {
                    bindMediaDropTarget(dropZone, {
                        canDrop: () => current?.dialog === uploadDialog && !busy,
                        receive: addDroppedFiles,
                    });
                }
            }).catch(() => {});
        }

        async function upload(state, body, folder) {
            const { uploadMediaImages } = await importOwnOrigin(labels.uploadModule);
            const { uploaded, errors } = await uploadMediaImages(body.getAll('image'), {
                url: state.form.action, folder, formKey: body.get('form_key'), limit: Number(labels.uploadLimit),
                extensions: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], messages: labels,
                progress: (index, count) => showMessage(
                    state.status, labels.uploadProgress.replace('%1', index).replace('%2', count)
                ),
            });
            if (!uploaded) throw new Error(errors.join('\n') || labels.requestFailed);
            const message = [labels.uploadComplete.replace('%1', uploaded), ...errors].join('\n');
            return { message, href: folderUrl(folder), error: errors.length > 0 };
        }

        async function submit(state, body) {
            const { action, ids, form } = state;
            const folder = body.get('folder');
            body.delete('folder');
            if (action === 'upload') return upload(state, body, folder);

            let href;
            if (action === 'create') {
                const path = `${folder}/${body.get('name')}`;
                body.delete('name');
                body.set('paths[]', path);
                href = folderUrl(path);
            } else if (action === 'delete-folder') {
                body.set('path', state.folder);
                body.set('media_revision', state.revision);
                href = gallery.dataset.galleryParentUrl;
            } else if (action === 'add-keywords') {
                body.set('ids', ids.join(','));
            } else if (action === 'move-assets') {
                body.set('ids', ids.join(','));
                body.set('target', state.browser.path);
            } else if (action === 'move-folder' || action === 'rename-folder') {
                body.set('source', state.source);
                if (action === 'move-folder') body.set('targetParent', state.browser.path);
            } else if (action === 'rename-asset') {
                body.set('id', ids[0]);
            } else {
                ids.forEach(id => body.append('ids[]', id));
            }

            const { message, path } = await request(form.action, labels.requestFailed, { body });
            if (path && (action === 'move-folder' || action === 'rename-folder')) {
                const active = gallery.dataset.galleryFolder;
                if (active === state.source || active.startsWith(state.source + '/')) {
                    href = folderUrl(path + active.slice(state.source.length));
                }
                for (const [id, selectedPath] of selection) {
                    if (selectedPath.startsWith(state.source + '/')) {
                        selection.set(id, path + selectedPath.slice(state.source.length));
                    }
                }
            }
            return { message, href };
        }

        toolbar.addEventListener('click', event => {
            const trigger = event.target.closest('[data-gallery-open]');
            if (!trigger) return;
            const action = trigger.dataset.galleryOpen;
            const ids = selectionActions.has(action) ? [...selection.keys()] : [];
            if (trigger.dataset.galleryEvent) {
                requestAction(trigger, ids, trigger);
            } else {
                open(action, trigger, ids);
            }
        });

        function requestAction(button, ids, trigger) {
            if (!ids.length || current || gallery.getAttribute('aria-busy') === 'true') return;
            gallery.dispatchEvent(new CustomEvent(button.dataset.galleryEvent, { bubbles: true, detail: { ids, trigger } }));
        }

        gallery.addEventListener('hyva:media-gallery:action-complete', event => {
            const { ids, message } = event.detail;
            ids.forEach(id => selection.delete(String(id)));
            updateSelection();
            showMessage(notice, message);
            notices.set(gallery, [message]);
            refresh(gallery);
        });

        function highlightDrop(target) {
            if (dropTarget === target) return;
            dropTarget?.removeAttribute('data-gallery-drop-active');
            target?.setAttribute('data-gallery-drop-active', '');
            dropTarget = target;
        }

        function getDropTarget(event) {
            if (!drag || !event.dataTransfer?.types.includes('application/x-hyva-admin-media')) return null;
            const target = event.target.closest('[data-gallery-drop-folder]');
            const path = target?.dataset.galleryFolderLink;
            return canMove(drag.action, drag.ids, drag.source, path) ? target : null;
        }

        gallery.addEventListener('dragstart', event => {
            if (current || gallery.getAttribute('aria-busy') === 'true') return;
            const asset = event.target.closest('[data-gallery-drag-asset]');
            const folder = event.target.closest('[data-gallery-drag-folder]');
            if (asset && dialogs.has('move-assets')) {
                const id = asset.dataset.galleryDetails;
                drag = { action: 'move-assets', ids: selection.has(id) ? [...selection.keys()] : [id], trigger: asset };
            } else if (folder && dialogs.has('move-folder')) {
                drag = { action: 'move-folder', ids: [], source: folder.dataset.galleryFolderLink, trigger: folder };
            }
            if (drag && event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('application/x-hyva-admin-media', 'move');
            }
        });
        gallery.addEventListener('dragover', event => {
            const target = getDropTarget(event);
            if (target) {
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
            }
            highlightDrop(target);
        });
        gallery.addEventListener('dragleave', event => {
            if (dropTarget && !dropTarget.contains(event.relatedTarget)) highlightDrop(null);
        });
        gallery.addEventListener('drop', event => {
            const target = getDropTarget(event);
            if (target) {
                event.preventDefault();
                open(drag.action, drag.trigger, drag.ids, false, { source: drag.source, target: target.dataset.galleryFolderLink });
            }
            drag = undefined;
            highlightDrop(null);
        });
        gallery.addEventListener('dragend', () => {
            drag = undefined;
            highlightDrop(null);
        });

        gallery.addEventListener('change', event => {
            const box = event.target;
            if (enhancedSelection || !box.matches(selectionSelector) || !/^[1-9]\d*$/.test(box.value)) return;
            if (box.checked) selection.set(box.value, box.dataset.galleryPath || '');
            else selection.delete(box.value);
            updateSelection();
        });
        if (boxes().length) import(selectionModule.href).then(({ bindGallerySelection }) => {
            if (!gallery.isConnected) return;
            bindGallerySelection(gallery, selection, updateSelection, extensionDelete
                ? trigger => requestAction(extensionDelete, [...selection.keys()], trigger)
                : deleteButton ? trigger => open('delete-assets', trigger, [...selection.keys()]) : null);
            enhancedSelection = true;
            const selectVisible = gallery.querySelector('[data-gallery-select-visible]');
            if (selectVisible) selectVisible.hidden = false;
        }).catch(() => {});
        selectionPanel?.querySelector('[data-gallery-clear-selection]')?.addEventListener('click', () => {
            const focus = gallery.querySelector(`${selectionSelector}:checked`)
                ?? gallery.querySelector('form[data-grid-request][role="search"] [name="search"]') ?? gallery;
            selection.clear();
            updateSelection();
            focus.focus({ preventScroll: true });
        });
        gallery.addEventListener('hyva:media-gallery:delete', event => {
            const { assetId, trigger, refreshOnCancel } = event.detail ?? {};
            const id = String(assetId);
            if (event.target === gallery && /^[1-9]\d*$/.test(id)) {
                open('delete-assets', trigger ?? deleteButton, [id], refreshOnCancel);
            }
        });
        gallery.addEventListener('hyva:admin-grid:before-refresh', event => {
            if (busy) event.preventDefault();
        });

        function closeDialog(dialog) {
            if (current?.dialog !== dialog || busy) return;
            const { controller, trigger, refreshOnCancel, browser } = current;
            current = undefined;
            controller.abort();
            browser?.cancel();
            if (dialog.open) dialog.close();
            (trigger?.isConnected && !trigger.disabled ? trigger : gallery).focus({ preventScroll: true });
            if (refreshOnCancel) refresh(gallery);
        }

        for (const dialog of dialogs.values()) {
            dialog.querySelectorAll('[data-gallery-cancel]')
                .forEach(cancel => cancel.addEventListener('click', () => closeDialog(dialog)));
            dialog.addEventListener('cancel', event => {
                if (current?.dialog !== dialog) return;
                event.preventDefault();
                closeDialog(dialog);
            });
            dialog.addEventListener('close', () => {
                if (!dialog.open) closeDialog(dialog);
            });
            dialog.querySelector('form').addEventListener('submit', async event => {
                event.preventDefault();
                const state = current;
                if (state?.dialog !== dialog || busy || state.submit.disabled) return;
                const body = new FormData(state.form);
                const controls = [...state.form.querySelectorAll('input:not([type="hidden"]), select, button')];
                busy = true;
                dialog.setAttribute('aria-busy', 'true');
                controls.forEach(control => control.disabled = true);
                let result;
                try {
                    result = await submit(state, body);
                } catch (error) {
                    if (selectionActions.has(state.action)) state.refreshOnCancel = true;
                    showMessage(state.status, error instanceof TypeError ? labels.requestFailed : error.message, true);
                } finally {
                    busy = false;
                    dialog.removeAttribute('aria-busy');
                    controls.forEach(control => control.disabled = false);
                }

                if (!result) {
                    if (state.action === 'delete-folder' || state.action === 'delete-assets') {
                        state.submit.disabled = true;
                        cancel.focus({ preventScroll: true });
                    }
                    if (moveActions.has(state.action)) updateMove(state);
                    return;
                }
                state.refreshOnCancel = false;
                for (const id of state.ids) selection.delete(id);
                if (state.action === 'delete-folder') {
                    for (const [id, path] of selection) {
                        if (path.startsWith(`${state.folder}/`)) selection.delete(id);
                    }
                }
                updateSelection();
                closeDialog(dialog);
                const message = [result.message, result.error];
                showMessage(notice, ...message);
                notices.set(gallery, message);
                refresh(gallery, result.href);
            });
        }
        updateSelection();
    }

    document.querySelectorAll(gallerySelector).forEach(gallery => bind(gallery));
    document.addEventListener('hyva:admin-grid:updated', event => {
        if (event.target.matches(gallerySelector)) bind(event.target, event.detail.previous);
    });
})();
