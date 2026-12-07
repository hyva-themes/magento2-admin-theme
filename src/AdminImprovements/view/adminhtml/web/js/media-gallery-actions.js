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
    const menuModule = new URL('media-gallery-menu.js', scriptUrl);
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

    function openFolder(gallery, link) {
        refresh(gallery, link.href);
    }

    function bind(gallery, previous) {
        const toolbar = gallery.querySelector('[data-gallery-actions]');
        if (!toolbar) {
            import(menuModule.href).then(({ bindGalleryMenu }) => bindGalleryMenu(gallery, {
                selection: new Map(), selectable: false, selectOnly() {}, roots: [], can: () => false, run() {},
                openFolder: link => openFolder(gallery, link),
            })).catch(() => {});
            return;
        }

        const labels = toolbar.dataset;
        const renamePrefix = labels.assetRenameRoot ? labels.assetRenameRoot + '/' : '';
        const notice = toolbar.querySelector('[data-gallery-action-notice]');
        const dialogs = new Map([...toolbar.querySelectorAll('[data-gallery-action]')]
            .map(dialog => [dialog.dataset.galleryAction, dialog]));
        const uploadButton = toolbar.querySelector('[data-gallery-open="upload"]');
        const uploadDialog = dialogs.get('upload');
        const uploadInput = uploadDialog?.querySelector('input[type="file"][name="image"]');
        const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
        let uploadPanel;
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
                // The sidebar's top-level folders, and whether it knows they have none below them.
                const tree = gallery.querySelector('[data-gallery-folder-tree]');
                const roots = [...tree?.querySelectorAll(':scope > li > a') ?? []].map(link => ({
                    path: link.dataset.galleryFolderLink, text: link.textContent.trim(),
                    children: tree.hasAttribute('data-directories-url')
                        && Boolean(link.parentElement.querySelector(':scope > [data-gallery-folder-toggle]')),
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
                const { revision, files, folders } = await request(url, labels.requestFailed, { signal });
                if (controller.signal.aborted || current !== state) return;
                if (typeof revision !== 'string' || !/^[a-f0-9]{64}$/.test(revision)) throw new Error(labels.requestFailed);
                state.revision = revision;
                showMessage(status, Number.isInteger(files) && Number.isInteger(folders)
                    ? (files + folders ? labels.folderContents.replace('%1', files).replace('%2', folders) : labels.folderEmpty)
                    : '');
                updateFolderConfirm(state);
            } catch (error) {
                if (!controller.signal.aborted && current === state) {
                    showMessage(status, error instanceof TypeError ? labels.requestFailed : error.message, true);
                }
            }
        }

        // A folder goes only once its check has passed and its name has been typed.
        function updateFolderConfirm(state) {
            const input = state.form.elements.confirm_name;
            const name = state.folder.split('/').at(-1);
            state.submit.disabled = !state.revision || (input && input.value.trim() !== name);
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
            const prompt = dialog.querySelector('[data-gallery-dialog-prompt]');
            if (action === 'delete-folder') {
                const state = current;
                state.folder = movement.source ?? gallery.dataset.galleryFolder;
                const name = state.folder.split('/').at(-1);
                if (prompt?.dataset.template) prompt.textContent = prompt.dataset.template.replace('%1', state.folder);
                const label = dialog.querySelector('[data-gallery-confirm-label]');
                if (label) label.textContent = label.dataset.template.replace('%1', name);
                form.elements.confirm_name?.addEventListener('input', () => updateFolderConfirm(state), { signal: state.controller.signal });
                checkFolder(state);
            } else if (action === 'delete-assets' || action === 'rename-asset') {
                if (action === 'delete-assets' && prompt?.dataset.promptOne) {
                    const one = ids.length === 1 ? (assetPath(ids[0]) ?? '').split('/').at(-1) : '';
                    prompt.textContent = one
                        ? prompt.dataset.promptOne.replace('%1', one)
                        : prompt.dataset.promptMany.replace('%1', ids.length);
                }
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
            }
            if (action === 'upload') uploadPanel?.reset();
            if ((action === 'create' || action === 'upload') && (movement.target ?? gallery.dataset.galleryFolder) !== '') {
                const target = movement.target ?? gallery.dataset.galleryFolder;
                const field = form.elements.folder;
                if (field instanceof HTMLSelectElement && ![...field.options].some(option => option.value === target)) {
                    field.add(new Option(target, target));
                }
                if (field) field.value = target;
                const destination = dialog.querySelector('[data-gallery-dialog-destination]');
                if (destination) destination.textContent = destination.dataset.template.replace('%1', target);
            }
        }

        if (uploadButton && uploadInput) {
            Promise.all([
                importOwnOrigin(labels.uploadModule), importOwnOrigin(labels.uploadPanelModule),
            ]).then(([{ bindMediaDropTarget }, { createUploadPanel }]) => {
                if (!gallery.isConnected) return;
                uploadPanel = createUploadPanel(uploadDialog, {
                    url: uploadDialog.querySelector('form').action, formKey: formKey(), limit: Number(labels.uploadLimit),
                    extensions: labels.uploadExtensions.split(' ').filter(Boolean), messages: labels,
                });
                uploadInput.addEventListener('change', () => uploadPanel.add([...uploadInput.files]));

                // Files dragged over the gallery: one large drop zone naming where they will go. Over a folder in
                // the sidebar or a folder tile, that folder is the destination.
                const surface = gallery.querySelector('[data-gallery-library-view]');
                const indicator = gallery.querySelector('[data-gallery-drop-indicator]');
                const message = indicator?.querySelector('[data-gallery-drop-message]');
                let fileTarget = gallery.dataset.galleryFolder;
                let fileHover;
                const hover = element => {
                    if (fileHover === element) return;
                    fileHover?.removeAttribute('data-gallery-drop-active');
                    element?.setAttribute('data-gallery-drop-active', '');
                    fileHover = element;
                };
                if (surface) {
                    surface.addEventListener('dragover', event => {
                        if (!event.dataTransfer?.types.includes('Files') || drag) return;
                        const folder = event.target.closest('[data-gallery-drop-folder]');
                        hover(folder);
                        fileTarget = folder?.dataset.galleryFolderLink ?? gallery.dataset.galleryFolder;
                        if (message) message.textContent = fileTarget ? labels.dropFolder.replace('%1', fileTarget) : labels.dropChoose;
                    });
                    surface.addEventListener('dragleave', event => {
                        if (!surface.contains(event.relatedTarget)) hover(null);
                    });
                    surface.addEventListener('drop', () => hover(null));
                    bindMediaDropTarget(surface, {
                        indicator,
                        // Not while an extension's view (such as Trash) replaces the library.
                        canDrop: () => !current && !busy && gallery.getAttribute('aria-busy') !== 'true'
                            && !gallery.querySelector('[data-gallery-upload-target]')?.hidden,
                        receive(files) {
                            const target = fileTarget;
                            open('upload', uploadButton, [], false, { target });
                            if (current?.dialog !== uploadDialog) return;
                            uploadPanel.add(files);
                            // With a known destination the upload starts at once; at the top level, pick a folder first.
                            if (target && uploadPanel.pending) uploadDialog.querySelector('form').requestSubmit();
                        },
                    });
                }
                const dropZone = uploadDialog.querySelector('[data-gallery-upload-drop]');
                if (dropZone) {
                    bindMediaDropTarget(dropZone, {
                        canDrop: () => current?.dialog === uploadDialog && !busy,
                        receive: files => uploadPanel.add(files),
                    });
                }
            }).catch(() => {});
        }

        async function runUpload(state) {
            if (!uploadPanel || uploadPanel.running) return;
            const folder = state.form.elements.folder?.value ?? '';
            if (!folder) {
                showMessage(state.status, labels.requestFailed, true);
                return;
            }
            const controls = [...state.form.querySelectorAll('input:not([type="hidden"]), select')];
            busy = true;
            state.dialog.setAttribute('aria-busy', 'true');
            controls.forEach(control => control.disabled = true);
            state.submit.disabled = true;
            showMessage(state.status);
            let result;
            try {
                result = await uploadPanel.start(folder);
            } finally {
                busy = false;
                state.dialog.removeAttribute('aria-busy');
                controls.forEach(control => control.disabled = false);
            }
            if (!result) return;
            if (result.uploaded) {
                state.refreshOnCancel = true;
                gallery.setAttribute('data-gallery-highlight-new', '');
            }
            if (result.uploaded && !result.failed && !result.canceled) {
                // Let the ring resolve into its check and the count be read before the dialog goes and the new
                // images arrive; without motion there is only the reading to wait for.
                const reduced = window.hyvaAdminMotion ? window.hyvaAdminMotion.reduced() : reducedMotion.matches;
                await new Promise(resolve => setTimeout(resolve, reduced ? 900 : 1100));
                if (current !== state) return;
                const message = labels.uploadComplete.replace('%1', result.uploaded);
                state.refreshOnCancel = false;
                closeDialog(state.dialog);
                showMessage(notice, message);
                notices.set(gallery, [message]);
                refresh(gallery, folderUrl(folder));
            }
        }

        async function submit(state, body) {
            const { action, ids, form } = state;
            const folder = body.get('folder');
            body.delete('folder');
            body.delete('confirm_name');

            let href;
            if (action === 'create') {
                const path = `${folder}/${body.get('name')}`;
                body.delete('name');
                body.set('paths[]', path);
                href = folderUrl(path);
            } else if (action === 'delete-folder') {
                body.set('path', state.folder);
                body.set('media_revision', state.revision);
                const active = gallery.dataset.galleryFolder;
                if (active === state.folder || active.startsWith(state.folder + '/')) href = folderUrl(parentFolder(state.folder));
            } else if (action === 'add-keywords') {
                body.set('ids', ids.join(','));
            } else if (action === 'move-assets') {
                body.set('ids', ids.join(','));
                body.set('target', state.browser.path);
                state.origins = new Map();
                for (const id of ids) {
                    const from = assetPath(id) ? parentFolder(assetPath(id)) : null;
                    if (from !== null && from !== state.browser.path) state.origins.set(from, [...state.origins.get(from) ?? [], id]);
                }
            } else if (action === 'move-folder' || action === 'rename-folder') {
                body.set('source', state.source);
                if (action === 'move-folder') body.set('targetParent', state.browser.path);
            } else if (action === 'rename-asset') {
                body.set('id', ids[0]);
            } else {
                ids.forEach(id => body.append('ids[]', id));
            }

            const target = state.browser?.path;
            const { message, path } = await request(form.action, labels.requestFailed, { body });
            if (action === 'move-assets' && state.origins.size) {
                offerUndo({ action, ids: [...state.origins.values()].flat(), origins: state.origins, target, url: form.action });
            } else if (action === 'move-folder' && path) {
                offerUndo({ action, ids: [], source: state.source, target, path, url: form.action });
            }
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

        function formKey() {
            return toolbar.querySelector('input[name="form_key"]')?.value ?? '';
        }

        function folderLabel(path) {
            return path || labels.mediaRoot;
        }

        // Moves without a dialog (drag and drop), then offers Undo: the reverse move, grouped by original folder.
        async function moveNow({ action, ids, source, target }) {
            const url = dialogs.get(action)?.querySelector('form')?.action;
            if (!url || busy || current) return;
            const origins = new Map();
            if (action === 'move-assets') {
                for (const id of ids) {
                    const path = assetPath(id);
                    if (!path) continue;
                    const from = parentFolder(path);
                    if (from === target) continue;
                    origins.set(from, [...origins.get(from) ?? [], id]);
                }
                if (!origins.size) return;
            }
            const moving = action === 'move-assets' ? [...origins.values()].flat() : [];
            const body = new URLSearchParams({ form_key: formKey() });
            if (action === 'move-assets') {
                body.set('ids', moving.join(','));
                body.set('target', target);
            } else {
                body.set('source', source);
                body.set('targetParent', target);
            }
            busy = true;
            gallery.setAttribute('data-gallery-moving', '');
            try {
                const result = await request(url, labels.requestFailed, { body });
                let href;
                if (action === 'move-folder' && result.path) {
                    const active = gallery.dataset.galleryFolder;
                    if (active === source || active.startsWith(source + '/')) href = folderUrl(result.path + active.slice(source.length));
                    for (const [id, path] of selection) {
                        if (path.startsWith(source + '/')) selection.set(id, result.path + path.slice(source.length));
                    }
                } else {
                    const moved = Array.isArray(result.moved) ? new Set(result.moved.map(entry => String(entry.id))) : null;
                    for (const id of moving) {
                        if (moved && !moved.has(id)) continue;
                        const path = assetPath(id);
                        if (path) selection.set(id, `${target}/${path.split('/').at(-1)}`);
                    }
                }
                showMessage(notice, result.message ?? '');
                notices.set(gallery, [result.message ?? '']);
                offerUndo({ action, ids: moving, origins, source, target, path: result.path, url, message: result.message });
                if (action === 'move-assets' && gallery.dataset.galleryRecursive !== '1') await leave(moving);
                busy = false;
                refresh(gallery, href);
            } catch (error) {
                const message = error instanceof TypeError ? labels.requestFailed : error.message;
                showMessage(notice, message, true);
                notices.set(gallery, [message, true]);
            } finally {
                busy = false;
                gallery.removeAttribute('data-gallery-moving');
            }
        }

        // Moved images step out of the view before it refreshes; the ones left glide into place (media-gallery.js).
        function leave(ids) {
            if (matchMedia('(prefers-reduced-motion: reduce)').matches) return Promise.resolve();
            const style = getComputedStyle(gallery);
            const options = {
                duration: parseFloat(style.getPropertyValue('--duration-base')) || 180,
                easing: style.getPropertyValue('--ease-exit').trim() || 'ease-in',
                fill: 'forwards',
            };
            const cards = ids.map(id => gallery.querySelector(`[data-gallery-card-id="${CSS.escape(id)}"]`)).filter(Boolean);
            return Promise.all(cards.map(card => card.animate(
                [{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'scale(0.96)' }], options,
            ).finished.catch(() => {})));
        }

        function offerUndo(move) {
            const toasts = window.hyvaAdminToasts;
            if (!toasts?.change) return;
            const count = move.action === 'move-assets' ? move.ids.length : 1;
            const from = move.action === 'move-assets'
                ? (move.origins.size === 1 ? folderLabel(move.origins.keys().next().value) : labels.moveSeveralFolders.replace('%1', move.origins.size))
                : folderLabel(parentFolder(move.source));
            const icon = gallery.querySelector('[data-gallery-folder-tree] svg')?.cloneNode(true);
            icon?.setAttribute('class', 'size-4.5');
            toasts.change({
                icon,
                eyebrow: move.action === 'move-assets'
                    ? labels.moveAssetsDone.replace('%1', count)
                    : labels.moveFolderDone.replace('%1', move.source.split('/').at(-1)),
                title: folderLabel(move.target),
                before: { label: labels.moveFrom, value: from },
                now: { label: labels.moveTo, value: folderLabel(move.target) },
                undoLabel: labels.undo,
                keepLabel: labels.keep,
                undo: () => undoMove(move),
            });
        }

        async function undoMove(move) {
            const live = document.querySelector(gallerySelector) ?? gallery;
            try {
                if (move.action === 'move-assets') {
                    for (const [folder, ids] of move.origins) {
                        await request(move.url, labels.requestFailed, {
                            body: new URLSearchParams({ form_key: formKey(), ids: ids.join(','), target: folder }),
                        });
                    }
                } else if (move.path) {
                    await request(move.url, labels.requestFailed, {
                        body: new URLSearchParams({
                            form_key: formKey(), source: move.path, targetParent: parentFolder(move.source),
                        }),
                    });
                }
                window.hyvaAdminToasts?.show(labels.undoDone);
            } catch (error) {
                const message = error instanceof TypeError ? labels.requestFailed : error.message;
                live.dispatchEvent(new CustomEvent('hyva:media-gallery:notice', { detail: { message, error: true } }));
            }
            let href;
            if (move.action === 'move-folder' && move.path) {
                const active = live.dataset.galleryFolder;
                if (active === move.path || active.startsWith(move.path + '/')) href = folderUrl(move.source + active.slice(move.path.length));
            }
            refresh(live, href);
        }

        gallery.addEventListener('hyva:media-gallery:notice', event => {
            showMessage(notice, event.detail.message, event.detail.error);
            notices.set(gallery, [event.detail.message, event.detail.error]);
        });

        function highlightDrop(target, valid = true) {
            if (dropTarget?.element === target && dropTarget.valid === valid) return;
            dropTarget?.element.removeAttribute('data-gallery-drop-active');
            dropTarget?.element.removeAttribute('data-gallery-drop-invalid');
            target?.setAttribute(valid ? 'data-gallery-drop-active' : 'data-gallery-drop-invalid', '');
            dropTarget = target ? { element: target, valid } : undefined;
            scheduleExpand(target);
        }

        // Hovering a collapsed tree folder while dragging opens it, so deep folders can be reached.
        let expandTimer;
        function scheduleExpand(target) {
            clearTimeout(expandTimer);
            const toggle = target?.parentElement?.querySelector(':scope > [data-gallery-folder-toggle][aria-expanded="false"]');
            if (toggle && !toggle.hidden) expandTimer = setTimeout(() => toggle.click(), 650);
        }

        function getDropTarget(event) {
            if (!drag || !event.dataTransfer?.types.includes('application/x-hyva-admin-media')) return null;
            const target = event.target.closest('[data-gallery-drop-folder]');
            if (!target) return null;
            const path = target.dataset.galleryFolderLink;
            return { element: target, path, valid: canMove(drag.action, drag.ids, drag.source, path) };
        }

        // The drag image: the first image (or a folder) with a count badge, built off-screen for the browser to copy.
        function dragGhost(trigger, count) {
            const ghost = document.createElement('div');
            ghost.className = 'fixed -top-96 start-0 flex items-center gap-2 rounded-control border border-line bg-surface p-1.5 pe-3'
                + ' text-sm font-medium text-ink shadow-(--shadow-float)';
            const image = trigger.querySelector('img');
            const preview = document.createElement('span');
            preview.className = 'grid size-10 place-items-center overflow-hidden rounded-control bg-canvas text-accent-strong';
            if (image) {
                const copy = image.cloneNode();
                copy.className = 'size-full object-cover';
                preview.append(copy);
            } else {
                const icon = trigger.querySelector('svg')?.cloneNode(true);
                if (icon) preview.append(icon);
            }
            const name = document.createElement('span');
            name.className = 'max-w-48 truncate';
            name.textContent = trigger.querySelector('[data-admin-tooltip-text]')?.textContent.trim()
                ?? trigger.dataset.galleryFolderName ?? trigger.textContent.trim();
            ghost.append(preview, name);
            if (count > 1) {
                const badge = document.createElement('span');
                badge.className = 'absolute -end-2 -top-2 grid h-5 min-w-5 place-items-center rounded-pill bg-action px-1.5'
                    + ' text-xs font-semibold text-accent-ink tabular-nums';
                badge.textContent = String(count);
                ghost.append(badge);
            }
            document.body.append(ghost);
            requestAnimationFrame(() => requestAnimationFrame(() => ghost.remove()));
            return ghost;
        }

        // Scroll the page (and the folder sidebar) while a drag rests near an edge.
        let scrollFrame;
        let pointer;
        function autoScroll() {
            scrollFrame = undefined;
            if (!drag || !pointer) return;
            const edge = 56;
            const speed = distance => Math.ceil((edge - Math.max(0, distance)) / 4);
            const sidebar = gallery.querySelector('[data-gallery-folders]');
            const box = sidebar?.getBoundingClientRect();
            let scrolled = false;
            if (box && sidebar.scrollHeight > sidebar.clientHeight && pointer.x >= box.left && pointer.x <= box.right
                && pointer.y >= box.top && pointer.y <= box.bottom) {
                if (pointer.y - box.top < edge) sidebar.scrollTop -= speed(pointer.y - box.top);
                else if (box.bottom - pointer.y < edge) sidebar.scrollTop += speed(box.bottom - pointer.y);
                scrolled = true;
            }
            if (!scrolled) {
                if (pointer.y < edge) scrollBy(0, -speed(pointer.y));
                else if (innerHeight - pointer.y < edge) scrollBy(0, speed(innerHeight - pointer.y));
            }
            if (pointer.y < edge || innerHeight - pointer.y < edge || scrolled) scrollFrame = requestAnimationFrame(autoScroll);
        }

        function endDrag() {
            gallery.querySelectorAll('[data-gallery-dragging]').forEach(element => element.removeAttribute('data-gallery-dragging'));
            drag = undefined;
            pointer = undefined;
            highlightDrop(null);
            if (scrollFrame) cancelAnimationFrame(scrollFrame);
            scrollFrame = undefined;
        }

        gallery.addEventListener('dragstart', event => {
            if (current || busy || gallery.getAttribute('aria-busy') === 'true') return;
            const asset = event.target.closest('[data-gallery-drag-asset]');
            const folder = event.target.closest('[data-gallery-drag-folder]');
            if (asset && dialogs.has('move-assets')) {
                const id = asset.dataset.galleryDetails;
                const ids = selection.has(id) ? [...selection.keys()] : [id];
                drag = { action: 'move-assets', ids, trigger: asset };
                for (const box of boxes()) {
                    if (ids.includes(box.value)) box.closest('[data-gallery-card]')?.setAttribute('data-gallery-dragging', '');
                }
            } else if (folder && dialogs.has('move-folder')) {
                drag = { action: 'move-folder', ids: [], source: folder.dataset.galleryFolderLink, trigger: folder };
                folder.setAttribute('data-gallery-dragging', '');
            }
            if (drag && event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('application/x-hyva-admin-media', 'move');
                event.dataTransfer.setDragImage(dragGhost(drag.trigger, drag.ids.length || 1), 20, 20);
            }
        });
        gallery.addEventListener('dragover', event => {
            if (drag) {
                pointer = { x: event.clientX, y: event.clientY };
                scrollFrame ??= requestAnimationFrame(autoScroll);
            }
            const target = getDropTarget(event);
            if (target?.valid) {
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
            } else if (target && event.dataTransfer) {
                event.dataTransfer.dropEffect = 'none';
            }
            highlightDrop(target?.element ?? null, target?.valid ?? true);
        });
        gallery.addEventListener('dragleave', event => {
            if (dropTarget && !dropTarget.element.contains(event.relatedTarget)) highlightDrop(null);
        });
        gallery.addEventListener('drop', event => {
            const target = getDropTarget(event);
            if (target?.valid) {
                event.preventDefault();
                moveNow({ action: drag.action, ids: drag.ids, source: drag.source, target: target.path });
            }
            endDrag();
        });
        gallery.addEventListener('dragend', endDrag);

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
            const stopUpload = () => busy && current?.dialog === dialog && current.action === 'upload' && uploadPanel?.running;
            dialog.querySelectorAll('[data-gallery-cancel]').forEach(cancel => cancel.addEventListener('click', () => {
                if (stopUpload()) uploadPanel.cancel();
                else closeDialog(dialog);
            }));
            dialog.addEventListener('cancel', event => {
                if (current?.dialog !== dialog) return;
                event.preventDefault();
                if (stopUpload()) uploadPanel.cancel();
                else closeDialog(dialog);
            });
            dialog.addEventListener('close', () => {
                if (!dialog.open) closeDialog(dialog);
            });
            dialog.querySelector('form').addEventListener('submit', async event => {
                event.preventDefault();
                const state = current;
                if (state?.dialog !== dialog || busy || state.submit.disabled) return;
                if (state.action === 'upload') {
                    runUpload(state);
                    return;
                }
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

        import(menuModule.href).then(({ bindGalleryMenu }) => {
            if (!gallery.isConnected) return;
            const roots = JSON.parse(toolbar.dataset.folderRoots || '[]');
            bindGalleryMenu(gallery, {
                selection,
                selectable: selectionButtons.length > 0 && boxes().length > 0,
                roots,
                selectOnly(id) {
                    selection.clear();
                    const path = assetPath(id);
                    if (path !== undefined) selection.set(id, path);
                    updateSelection();
                },
                can(action) {
                    if (action === 'delete-assets') return dialogs.has(action) || Boolean(extensionDelete);
                    return dialogs.has(action);
                },
                run(action, { ids, folder, trigger }) {
                    if (action === 'delete-assets' && extensionDelete) requestAction(extensionDelete, ids, trigger);
                    else if (action === 'create' || action === 'upload') open(action, trigger, [], false, { target: folder });
                    else if (action === 'move-assets' || action === 'delete-assets') open(action, trigger, ids);
                    else open(action, trigger, [], false, { source: folder });
                },
                openFolder: link => openFolder(gallery, link),
            });
        }).catch(() => {});
    }

    document.querySelectorAll(gallerySelector).forEach(gallery => bind(gallery));
    document.addEventListener('hyva:admin-grid:updated', event => {
        if (event.target.matches(gallerySelector)) bind(event.target, event.detail.previous);
    });
})();
