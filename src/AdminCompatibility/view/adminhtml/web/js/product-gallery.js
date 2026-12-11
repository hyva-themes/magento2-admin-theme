/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// The product's images and videos (product/widgets/gallery.phtml, Hyva\AdminCompatibility\Ui\ImageGallery): tiles in
// order, each with a "⋯" menu (Make main, Edit label or video, Hide, Roles, Remove), reordered by dragging a tile or
// from the keyboard (Space picks it up, the arrow keys move it, Space drops it, Escape puts it back). The script
// keeps every image's fields and posts them as Magento's gallery does (product[media_gallery][images][n][…] and the
// role values product[<role>]), so the save is the same as before.
(() => {
    const gridReorder = window.hyvaAdminProductGridReorder;
    const mediaBundle = new URL('media-picker.js', document.currentScript.src);
    const imageTypes = new Map([
        ['jpg', ['image/jpeg', 'image/jpg']], ['jpeg', ['image/jpeg', 'image/jpg']],
        ['gif', ['image/gif']], ['png', ['image/png']], ['webp', ['image/webp']], ['avif', ['image/avif']],
    ]);
    const imageExtension = path => /\.([a-z0-9]+)$/i.exec(path)?.[1].toLowerCase();
    const fill = (text, ...values) => text.replace(/%([1-9])/g, (_, index) => values[index - 1] ?? '');

    // max caps the download; it is not an expected size, because Magento re-encodes uploaded images after the
    // gallery has recorded the original's size.
    async function downloadImage(url, name, max, types) {
        const response = await fetch(url, {
            mode: 'same-origin', redirect: 'error', cache: 'no-store', signal: AbortSignal.timeout(30000),
        });
        const type = response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase();
        const length = Number(response.headers.get('Content-Length'));
        if (!response.ok || !response.body || !types.includes(type) || length > max) {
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

    function findProvider(value) {
        let url;
        try {
            url = new URL(value);
        } catch {
            return '';
        }
        if (url.protocol !== 'https:' || url.username || url.password) return '';
        const host = url.hostname.replace(/^www\./, '');
        const videoId = /^[A-Za-z0-9_-]{11}$/;
        if (host === 'youtu.be' && videoId.test(url.pathname.slice(1))) return 'youtube';
        if (host === 'youtube.com' && url.pathname === '/watch' && videoId.test(url.searchParams.get('v') || '')) {
            return 'youtube';
        }
        if (['youtube.com', 'youtube-nocookie.com'].includes(host)
            && /^\/(?:shorts|embed|live)\/[A-Za-z0-9_-]{11}\/?$/.test(url.pathname)) return 'youtube';
        if (['vimeo.com', 'player.vimeo.com'].includes(host)
            && /^\/(?:video\/)?\d+(?:\/[A-Za-z0-9]+)?\/?$/.test(url.pathname)) return 'vimeo';
        return '';
    }

    // A dialog closes on its close buttons and on a click on its backdrop; focus goes back to where it came from.
    function bindDialog(dialog, returnFocus) {
        dialog.addEventListener('click', event => {
            if (event.target.closest('[data-gallery-dialog-close]')) {
                dialog.close();
                return;
            }
            if (event.target !== dialog) return;
            const rect = dialog.getBoundingClientRect();
            if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top
                || event.clientY > rect.bottom) dialog.close();
        });
        dialog.addEventListener('close', () => returnFocus()?.focus({ preventScroll: true }));
    }

    let tileId = 0;
    for (const gallery of document.querySelectorAll('[data-product-gallery]')) {
        const config = JSON.parse(gallery.dataset.gallerySource);
        const texts = gallery.dataset;
        const form = gallery.closest('form');
        const list = gallery.querySelector('[data-gallery-items]');
        const template = gallery.querySelector('[data-gallery-card]');
        const uploadingTemplate = gallery.querySelector('[data-gallery-uploading]');
        const empty = gallery.querySelector('[data-gallery-empty]');
        const status = gallery.querySelector('[data-gallery-status]');
        const orderStatus = gallery.querySelector('[data-gallery-order-status]');
        const scroller = gallery.closest('main');
        const toolbar = gallery.closest('[data-product-editor]')?.querySelector('[data-product-toolbar]');
        const defaultOrder = gallery.querySelector('[data-gallery-default-order]');
        const roles = [...gallery.querySelectorAll('[data-gallery-role]')];
        const addItem = list.querySelector('[data-gallery-add-item]');
        const addTile = list.querySelector('[data-gallery-add]');
        const addMenu = addTile?.nextElementSibling;
        // Until the role selects are filled, a tile shows the roles the product was loaded with.
        let rolesReady = false;
        const rows = [];
        const maxNewRows = 25;
        let pending = 0;
        let importing = false;
        let dirty = config.images.some(image => Boolean(image.draft));
        let reordered = false;
        let drag;
        // A tile picked up from the keyboard: { row, index } (where it started, for Escape).
        let lifted;

        function markChanged() {
            dirty = true;
            gallery.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function fileName(row) {
            return row.fields.file.split('/').at(-1);
        }

        function title(row) {
            return shownValue(row, 'label') || shownValue(row, 'video_title') || fileName(row);
        }

        function shownValue(row, key) {
            return Object.hasOwn(row.defaults, key) && Number(row.fields[key + '_use_default'])
                ? row.defaults[key] : row.fields[key];
        }

        function syncControl(row, control) {
            const value = shownValue(row, control.dataset.galleryField);
            if (control.type === 'checkbox') control.checked = Boolean(Number(value));
            else control.value = value ?? '';
        }

        function presentRows() {
            return rows.filter(row => row.fields.removed !== '1');
        }

        function movable() {
            return config.canEdit && !defaultOrder?.checked && presentRows().length > 1;
        }

        // The thumbnail's name says where the image is; a tile that can't move loses the grab cursor.
        function updateOrderControls() {
            const current = presentRows();
            const canMove = movable();
            current.forEach((row, index) => {
                row.handle.setAttribute('aria-label', fill(texts.moveLabel, title(row), index + 1, current.length));
                row.handle.toggleAttribute('data-gallery-fixed', !canMove);
                row.handle.classList.toggle('cursor-default!', !canMove);
                if (canMove) row.handle.setAttribute('aria-describedby', 'hyva-gallery-order-help');
                else row.handle.removeAttribute('aria-describedby');
            });
        }

        function syncPositions() {
            presentRows().forEach((row, index) => {
                row.fields.position = index + 1;
            });
        }

        function sortByPosition() {
            const position = row => {
                const value = shownValue(row, 'position');
                return value === '' ? Infinity : Number(value ?? Infinity);
            };
            const sorted = presentRows().sort((a, b) => position(a) - position(b));
            let visibleIndex = 0;
            rows.forEach((row, index) => {
                if (row.fields.removed !== '1') rows[index] = sorted[visibleIndex++];
                const element = rows[index].element;
                if (list.children[index] !== element) list.insertBefore(element, list.children[index]);
            });
        }

        function announce(text, row) {
            const current = presentRows();
            orderStatus.textContent = fill(text, title(row), current.indexOf(row) + 1, current.length);
        }

        function moveRow(row, target, focus, preventScroll = false) {
            if (!target || row === target) return false;
            const from = rows.indexOf(row);
            const to = rows.indexOf(target);
            const affected = rows.slice(Math.min(from, to), Math.max(from, to) + 1).map(item => item.element);
            rows.splice(from, 1);
            rows.splice(to, 0, row);
            gridReorder.animateMove(affected, () => list.insertBefore(row.element, rows[to + 1]?.element ?? addItem));
            reordered = true;
            syncPositions();
            updateOrderControls();
            updateRoles();
            markChanged();
            focus?.focus({ preventScroll });
            return true;
        }

        function moveTo(row, index) {
            const current = presentRows();
            return moveRow(row, current[Math.max(0, Math.min(current.length - 1, index))], row.handle);
        }

        function resetDrag() {
            cancelAnimationFrame(drag.frame);
            clearTimeout(drag.timer);
            document.removeEventListener('keydown', cancelDrag);
            drag.row.element.removeAttribute('data-gallery-dragging');
            drag.target?.element.removeAttribute('data-gallery-drop');
            drag = undefined;
        }

        function cancelDrag(event) {
            if (event.key !== 'Escape' || !drag) return;
            event.preventDefault();
            const { row, source, pointerId } = drag;
            resetDrag();
            if (source.hasPointerCapture(pointerId)) source.releasePointerCapture(pointerId);
            row.handle.focus({ preventScroll: true });
        }

        function rowAt(element) {
            const card = element?.closest('[data-gallery-item]');
            return card && rows.find(row => row.element === card && row.fields.removed !== '1');
        }

        function targetAt(x, y) {
            const cards = presentRows().map(row => row.element);
            return rowAt(gridReorder.findTarget(list, cards, drag.row.element, x, y));
        }

        function updateDropTarget() {
            const target = targetAt(drag.x, drag.y);
            if (target === drag.target) return;
            drag.target?.element.removeAttribute('data-gallery-drop');
            drag.target = target;
            // The drop line sits on the side of the target the dragged tile lands on.
            target?.element.setAttribute('data-gallery-drop',
                rows.indexOf(target) < rows.indexOf(drag.row) ? 'before' : 'after');
        }

        function scrollDuringDrag() {
            drag.frame = 0;
            if (!gridReorder.scroll(scroller, list, toolbar, drag.x, drag.y)) return;
            updateDropTarget();
            drag.frame = requestAnimationFrame(scrollDuringDrag);
        }

        function updateRoles() {
            for (const select of roles) {
                const value = select.value;
                const label = select.selectedOptions[0]?.textContent ?? value;
                select.options.length = 1;
                for (const row of rows) {
                    if (row.fields.removed !== '1') select.add(new Option(title(row), row.fields.file));
                }
                if (![...select.options].some(option => option.value === value)
                    && !rows.some(row => row.fields.file === value && row.fields.removed === '1')) {
                    select.add(new Option(label, value));
                }
                select.value = [...select.options].some(option => option.value === value) ? value : 'no_selection';
            }
            updateRoleMarks();
        }

        function roleValue(code) {
            const select = roles.find(item => item.dataset.galleryRole === code);
            return rolesReady && select ? select.value : config.roles?.[code]?.value;
        }

        // The main image (Magento's base image, the "image" role) carries the Main badge; each tile's menu ticks the
        // roles it holds.
        function updateRoleMarks() {
            const codes = Object.keys(config.roles ?? {});
            for (const row of rows) {
                const present = row.fields.removed !== '1';
                const own = present ? codes.filter(code => roleValue(code) === row.fields.file) : [];
                const main = own.includes('image');
                row.element.querySelector('[data-gallery-main]').hidden = !main;
                const makeMain = row.element.querySelector('[data-gallery-make-main]');
                if (makeMain) makeMain.hidden = main && presentRows()[0] === row;
                for (const toggle of row.element.querySelectorAll('[data-gallery-role-toggle]')) {
                    toggle.setAttribute('aria-checked', String(own.includes(toggle.dataset.galleryRoleToggle)));
                }
            }
        }

        function setRole(code, file) {
            const select = roles.find(item => item.dataset.galleryRole === code);
            if (!select) return;
            if (![...select.options].some(option => option.value === file)) select.add(new Option(file, file));
            select.value = file;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function updateLabel(row) {
            const label = row.element.querySelector('[data-gallery-label]');
            const text = shownValue(row, 'label') || (row.fields.media_type === 'external-video' ? shownValue(row, 'video_title') : '');
            label.textContent = text || texts.noLabel;
            label.toggleAttribute('data-empty', !text);
            label.title = text || fileName(row);
            row.image.alt = shownValue(row, 'label') || '';
        }

        function updateHidden(row) {
            const removed = row.fields.removed === '1';
            row.element.querySelector('[data-gallery-present]').hidden = removed;
            row.element.querySelector('[data-gallery-removed]').hidden = !removed;
            row.controls.forEach(control => {
                const key = control.dataset.galleryField;
                control.disabled = removed || !config.canEdit || (config.scoped && Boolean(Number(row.fields[key + '_use_default'])))
                    || (key.startsWith('video_') && row.fields.media_type !== 'external-video');
            });
            updateVisibility(row);
            empty.hidden = presentRows().length > 0;
        }

        function updateVisibility(row) {
            const hidden = Boolean(Number(shownValue(row, 'disabled')));
            row.element.querySelector('[data-gallery-visibility-badge]').hidden = !hidden;
            row.element.toggleAttribute('data-gallery-hidden', hidden);
            const toggle = row.controls.find(control => control.dataset.galleryField === 'disabled');
            if (row.hide && toggle) {
                row.hide.disabled = toggle.disabled;
                row.hide.querySelector('[data-gallery-hide-on]').classList.toggle('hidden', hidden);
                row.hide.querySelector('[data-gallery-hide-off]').classList.toggle('hidden', !hidden);
                row.hide.querySelector('[data-gallery-hide-off]').classList.toggle('contents', hidden);
                row.hide.querySelector('[data-gallery-hide-on]').classList.toggle('contents', !hidden);
            }
        }

        function closeMenu(row) {
            if (row.menu?.matches(':popover-open')) row.menu.hidePopover();
        }

        // The tile shows the resized copy when the server made one and falls back to the original (url, which stays
        // the image's address everywhere else) when there is none or it fails to load.
        function addRow(fields, url, defaults = {}, draft = {}, scopedFields = config.scopedFields, undoRoles = [],
            thumbnailUrl = url, before = addItem) {
            const element = template.content.firstElementChild.cloneNode(true);
            const id = 'hyva-gallery-tile-' + ++tileId;
            const row = {
                fields: { ...fields, ...draft, removed: Number(draft.removed ?? fields.removed) ? '1' : '0' },
                initial: fields,
                defaults,
                scopedFields,
                undoRoles,
                element,
                image: element.querySelector('[data-gallery-preview] img'),
                handle: element.querySelector('[data-gallery-move]'),
                more: element.querySelector('[data-gallery-more]'),
                menu: element.querySelector('[data-gallery-menu]'),
                hide: element.querySelector('[data-gallery-hide]'),
                details: element.querySelector('[data-gallery-details]'),
                controls: [...element.querySelectorAll('[data-gallery-field]')],
            };
            rows.push(row);
            const { image, details } = row;
            if (thumbnailUrl && thumbnailUrl !== url) {
                image.addEventListener('error', () => { image.src = url; }, { once: true });
            }
            image.src = thumbnailUrl || url;
            image.addEventListener('load', () => image.previousElementSibling?.remove(), { once: true });
            const name = fileName(row);
            element.querySelector('[data-gallery-filename]').textContent = name;
            element.querySelector('[data-gallery-details-image]').src = thumbnailUrl || url;
            element.querySelector('[data-gallery-removed-label]').textContent = name;
            element.setAttribute('aria-label', name);
            const isVideo = fields.media_type === 'external-video';
            element.querySelector('[data-gallery-video]').hidden = !isVideo;
            element.querySelector('[data-gallery-video-badge]').hidden = !isVideo;
            element.querySelectorAll('[data-gallery-edit-image]').forEach(part => { part.hidden = isVideo; });
            element.querySelectorAll('[data-gallery-edit-video]').forEach(part => { part.hidden = !isVideo; });
            details.id = id + '-details';
            details.setAttribute('aria-labelledby', id + '-details-title');
            details.querySelector('[data-gallery-details-title]').id = id + '-details-title';
            const hideLabel = details.querySelector('[data-gallery-hide-label]');
            hideLabel.id = id + '-hide';
            details.querySelector('[data-gallery-field="disabled"]').setAttribute('aria-labelledby', hideLabel.id);
            details.addEventListener('invalid', () => { if (!details.open) details.showModal(); }, true);
            bindDialog(details, () => (row.more?.isConnected && !row.more.closest('[hidden]') ? row.more : row.handle));

            if (row.menu) {
                row.menu.id = id + '-menu';
                row.more.setAttribute('popovertarget', row.menu.id);
                const label = fill(texts.moreLabel, name);
                row.more.setAttribute('aria-label', label);
                row.menu.setAttribute('aria-label', label);
                const remove = element.querySelector('[data-gallery-remove]');
                if (remove) remove.hidden = !config.canEdit || config.scoped;

                // The dialog opens at the first of these fields that can be edited.
                const openDetails = selectors => {
                    closeMenu(row);
                    details.showModal();
                    const usable = control => control && !control.disabled && !control.readOnly && !control.closest('[hidden]');
                    selectors.map(selector => details.querySelector(selector)).find(usable)?.focus();
                };
                element.querySelector('[data-gallery-edit]').addEventListener('click', () => openDetails(
                    isVideo ? ['[data-gallery-field="video_title"]', '[data-gallery-field="label"]']
                        : ['[data-gallery-field="label"]']
                ));
                element.querySelector('[data-gallery-make-main]')?.addEventListener('click', () => {
                    closeMenu(row);
                    const first = presentRows()[0];
                    if (first !== row && movable()) moveRow(row, first, null);
                    setRole('image', row.fields.file);
                    announce(texts.mainAnnouncement, row);
                    row.more.focus({ preventScroll: true });
                });
                row.hide?.addEventListener('click', () => {
                    const toggle = row.controls.find(control => control.dataset.galleryField === 'disabled');
                    closeMenu(row);
                    row.more.focus({ preventScroll: true });
                    if (!toggle || toggle.disabled) return;
                    toggle.checked = !toggle.checked;
                    toggle.dispatchEvent(new Event('input', { bubbles: true }));
                    toggle.dispatchEvent(new Event('change', { bubbles: true }));
                });
                // A role stays ticked on one image only: ticking it here takes it from the image that had it.
                for (const toggle of element.querySelectorAll('[data-gallery-role-toggle]')) {
                    toggle.addEventListener('click', () => {
                        const on = toggle.getAttribute('aria-checked') !== 'true';
                        setRole(toggle.dataset.galleryRoleToggle, on ? row.fields.file : 'no_selection');
                    });
                }
                remove?.addEventListener('click', () => {
                    closeMenu(row);
                    if (lifted) drop();
                    row.undoRoles = roles.filter(select => select.value === row.fields.file).map(select => select.dataset.galleryRole);
                    row.fields.removed = '1';
                    updateHidden(row);
                    updateOrderControls();
                    updateRoles();
                    markChanged();
                    orderStatus.textContent = fill(texts.removedAnnouncement, title(row));
                    element.querySelector('[data-gallery-undo]').focus();
                });
            }

            for (const control of row.controls) {
                const key = control.dataset.galleryField;
                if (config.scoped && key.startsWith('video_') && row.scopedFields.includes(key)) {
                    control.readOnly = false;
                    control.required = key === 'video_title';
                }
                syncControl(row, control);
                control.addEventListener('input', () => {
                    if (key === 'video_url') {
                        const provider = findProvider(control.value.trim());
                        control.setCustomValidity(provider ? '' : texts.videoError);
                        if (provider) row.fields.video_provider = provider;
                    }
                    if (key === 'video_title') control.required = true;
                    row.fields[key] = control.type === 'checkbox' ? String(Number(control.checked)) : control.value;
                    if (key === 'disabled') updateVisibility(row);
                    if (key === 'label' || key === 'video_title') {
                        updateLabel(row);
                        updateRoles();
                        updateOrderControls();
                    }
                    dirty = true;
                });
            }
            for (const checkbox of element.querySelectorAll('[data-gallery-default]')) {
                const key = checkbox.dataset.galleryDefault;
                const flag = key + '_use_default';
                if (key.startsWith('video_') && !row.scopedFields.includes(flag)) continue;
                checkbox.closest('label').hidden = false;
                const control = row.controls.find(input => input.dataset.galleryField === key);
                checkbox.checked = Boolean(Number(row.fields[flag]));
                checkbox.addEventListener('change', () => {
                    row.fields[flag] = Number(checkbox.checked);
                    syncControl(row, control);
                    updateHidden(row);
                    updateLabel(row);
                    markChanged();
                });
            }

            element.querySelector('[data-gallery-undo]').addEventListener('click', () => {
                row.fields.removed = '0';
                updateHidden(row);
                if (reordered) syncPositions();
                else sortByPosition();
                updateOrderControls();
                updateRoles();
                for (const select of roles) {
                    if (select.value === 'no_selection' && row.undoRoles.includes(select.dataset.galleryRole)) {
                        select.value = row.fields.file;
                    }
                }
                updateRoleMarks();
                markChanged();
                (row.more ?? row.handle).focus();
            });
            list.insertBefore(element, before);
            updateLabel(row);
            updateHidden(row);
            return row;
        }

        config.images.forEach(image => addRow(image.fields, image.url, image.defaults, image.draft, image.scopedFields, image.undoRoles,
            image.thumbnailUrl));
        if (dirty) sortByPosition();
        empty.hidden = presentRows().length > 0;
        updateRoleMarks();
        updateOrderControls();
        if (!config.canEdit) continue;
        if (defaultOrder) {
            defaultOrder.checked = rows.every(row => Boolean(Number(row.fields.position_use_default)));
            defaultOrder.addEventListener('change', () => {
                for (const row of rows) {
                    row.fields.position_use_default = Number(defaultOrder.checked);
                    updateHidden(row);
                }
                sortByPosition();
                updateOrderControls();
                markChanged();
            });
        }

        // Keyboard: Space or Enter on a thumbnail picks it up; the arrow keys (Home, End) move it; Space or Enter drops
        // it; Escape puts it back where it was; leaving it drops it.
        function lift(row) {
            lifted = { row, index: presentRows().indexOf(row) };
            row.element.setAttribute('data-gallery-lifted', '');
            row.handle.setAttribute('aria-pressed', 'true');
            announce(texts.liftedLabel, row);
        }

        function drop(cancel = false) {
            if (!lifted) return;
            const { row, index } = lifted;
            lifted = undefined;
            if (cancel) moveTo(row, index);
            row.element.removeAttribute('data-gallery-lifted');
            row.handle.removeAttribute('aria-pressed');
            announce(cancel ? texts.cancelledLabel : texts.droppedLabel, row);
        }

        list.addEventListener('keydown', event => {
            const handle = event.target.closest('[data-gallery-move]');
            const row = handle && rowAt(handle);
            if (!row || event.altKey || event.ctrlKey || event.metaKey) return;
            if (!lifted && [' ', 'Enter'].includes(event.key) && movable()) {
                event.preventDefault();
                lift(row);
                return;
            }
            if (lifted?.row !== row) return;
            const rtl = getComputedStyle(list).direction === 'rtl';
            const current = presentRows();
            const index = current.indexOf(row);
            const step = { ArrowUp: -1, ArrowDown: 1, ArrowLeft: rtl ? 1 : -1, ArrowRight: rtl ? -1 : 1 }[event.key];
            if (step) {
                event.preventDefault();
                if (moveTo(row, index + step)) announce(texts.moveAnnouncement, row);
            } else if (event.key === 'Home' || event.key === 'End') {
                event.preventDefault();
                if (moveTo(row, event.key === 'Home' ? 0 : current.length - 1)) announce(texts.moveAnnouncement, row);
            } else if ([' ', 'Enter'].includes(event.key)) {
                event.preventDefault();
                drop();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                drop(true);
            }
        });
        // Space on a button clicks it on key up: the pick-up has already happened.
        list.addEventListener('keyup', event => {
            if (event.key === ' ' && event.target.closest('[data-gallery-move]')) event.preventDefault();
        });
        list.addEventListener('focusout', event => {
            if (lifted && event.target === lifted.row.handle && !lifted.row.handle.contains(event.relatedTarget)) {
                // Moving the tile in the page keeps its focus; only a real blur drops it.
                requestAnimationFrame(() => {
                    if (lifted && document.activeElement !== lifted.row.handle) drop();
                });
            }
        });

        // Pointer: drag a thumbnail. A mouse or pen drags at once; a finger first holds still for a moment, so a
        // swipe over the gallery still scrolls the page.
        function beginDrag() {
            drag.row.element.setAttribute('data-gallery-dragging', '');
            document.addEventListener('keydown', cancelDrag);
        }

        list.addEventListener('pointerdown', event => {
            if (!event.isPrimary || event.button !== 0 || drag) return;
            const source = event.target.closest('[data-gallery-move]');
            const row = rowAt(source);
            if (!row || !movable()) return;
            if (lifted) drop();
            drag = {
                row, source, target: null, pointerId: event.pointerId, frame: 0, touch: event.pointerType === 'touch',
                startX: event.clientX, startY: event.clientY, x: event.clientX, y: event.clientY,
            };
            if (drag.touch) {
                drag.timer = setTimeout(() => {
                    if (!drag) return;
                    source.setPointerCapture(drag.pointerId);
                    beginDrag();
                    navigator.vibrate?.(10);
                }, 350);
            } else {
                source.setPointerCapture(event.pointerId);
            }
        });
        list.addEventListener('pointermove', event => {
            if (!drag || event.pointerId !== drag.pointerId) return;
            const distance = Math.hypot(event.clientX - drag.startX, event.clientY - drag.startY);
            if (!drag.row.element.hasAttribute('data-gallery-dragging')) {
                if (drag.touch) {
                    if (distance > 8) resetDrag();
                    return;
                }
                if (distance < 6) return;
                beginDrag();
            }
            drag.x = event.clientX;
            drag.y = event.clientY;
            updateDropTarget();
            if (scroller && !drag.frame) drag.frame = requestAnimationFrame(scrollDuringDrag);
        });
        // While a finger drags a tile, the page does not scroll under it.
        list.addEventListener('touchmove', event => {
            if (drag?.row.element.hasAttribute('data-gallery-dragging')) event.preventDefault();
        }, { passive: false });
        list.addEventListener('contextmenu', event => {
            if (drag?.touch) event.preventDefault();
        });
        list.addEventListener('pointerup', event => {
            if (!drag || event.pointerId !== drag.pointerId) return;
            const { row } = drag;
            const dragged = row.element.hasAttribute('data-gallery-dragging');
            const target = dragged ? targetAt(event.clientX, event.clientY) : null;
            resetDrag();
            if (target && moveRow(row, target, row.handle, true)) announce(texts.moveAnnouncement, row);
        });
        list.addEventListener('pointercancel', event => {
            if (drag?.pointerId === event.pointerId) resetDrag();
        });
        list.addEventListener('lostpointercapture', event => {
            if (drag?.pointerId === event.pointerId && drag.row.element.hasAttribute('data-gallery-dragging')) resetDrag();
        });

        updateRoles();
        for (const select of roles) {
            const value = config.roles[select.dataset.galleryRole].value;
            if (![...select.options].some(option => option.value === value)) select.add(new Option(value, value));
            select.value = value;
            select.addEventListener('change', () => {
                markChanged();
                updateRoleMarks();
            });
        }
        rolesReady = true;
        updateRoleMarks();

        // Uploads: one at a time, each shown as a tile with its progress and Cancel until it becomes an image.
        const formKey = form.elements.namedItem('form_key').value;
        let currentUpload = null;
        function send(file, progress) {
            return new Promise((resolve, reject) => {
                const request = new XMLHttpRequest();
                currentUpload = request;
                const body = new FormData();
                body.set('form_key', formKey);
                body.set('image', file);
                request.open('POST', config.uploadUrl);
                request.responseType = 'json';
                request.withCredentials = true;
                request.upload.addEventListener('progress', event => {
                    if (event.lengthComputable) progress(event.loaded / event.total);
                });
                request.addEventListener('load', () => {
                    if (request.status < 200 || request.status >= 300 || request.responseURL && new URL(request.responseURL).origin !== location.origin) {
                        reject(new Error(texts.uploadError));
                    } else resolve(request.response);
                });
                request.addEventListener('error', () => reject(new Error(texts.uploadError)));
                request.addEventListener('abort', () => reject(new DOMException('', 'AbortError')));
                request.send(body);
            });
        }

        async function upload(file, extra = {}) {
            const tile = uploadingTemplate.content.firstElementChild.cloneNode(true);
            tile.querySelector('[data-gallery-upload-name]').textContent = file.name;
            const bar = tile.querySelector('[data-gallery-upload-bar]');
            const percent = tile.querySelector('[data-gallery-upload-percent]');
            const percentFormat = new Intl.NumberFormat(document.documentElement.lang || undefined, { style: 'percent' });
            tile.querySelector('[data-gallery-upload-cancel]').addEventListener('click', () => currentUpload?.abort());
            list.insertBefore(tile, addItem);
            status.textContent = fill(texts.uploadLabel, file.name);
            let result;
            try {
                result = await send(file, share => {
                    bar.style.width = Math.round(share * 100) + '%';
                    percent.textContent = percentFormat.format(share);
                });
            } finally {
                currentUpload = null;
                tile.remove();
            }
            if (!result || result.error || typeof result.file !== 'string' || !result.file.endsWith('.tmp')
                || typeof result.url !== 'string' || !/^https?:/.test(new URL(result.url, window.location.href).protocol)) {
                throw new Error(result?.error || texts.uploadError);
            }
            const first = !rows.some(row => row.fields.removed !== '1');
            const lastPosition = rows.reduce((position, row) => Math.max(position, Number(row.fields.position) || 0), 0);
            addRow({
                value_id: '',
                file: result.file,
                media_type: 'image',
                position: lastPosition + 1,
                label: '',
                disabled: '0',
                ...extra,
            }, result.url);
            updateOrderControls();
            updateRoles();
            if (first) {
                for (const select of roles) {
                    if (select.value === 'no_selection') select.value = result.file;
                }
                updateRoleMarks();
            }
            markChanged();
        }

        async function uploadBatch(files, extra) {
            if (pending || importing || !files.length) return false;
            if (rows.length - config.images.length + files.length > maxNewRows) {
                status.textContent = texts.limitError;
                return false;
            }
            pending = 1;
            let error = '';
            for (const file of files) {
                try {
                    await upload(file, extra);
                } catch (exception) {
                    if (exception.name === 'AbortError') {
                        error ||= texts.uploadCancelled;
                        continue;
                    }
                    error ||= exception.message;
                }
            }
            pending = 0;
            status.textContent = error;
            return !error;
        }

        const files = gallery.querySelector('[data-gallery-files]');
        // The file input lists the extensions Magento's upload accepts on this edition (WebP and AVIF on Mage-OS).
        const accepted = new Set((files?.accept || '').split(',').map(type => type.trim().replace(/^\./, '').toLowerCase()));
        const uploadTypes = new Map([...imageTypes].filter(([extension]) => accepted.has(extension)));
        const closeAddMenu = () => {
            if (addMenu?.matches(':popover-open')) addMenu.hidePopover();
            addTile?.focus({ preventScroll: true });
        };
        gallery.querySelector('[data-gallery-choose]')?.addEventListener('click', () => {
            closeAddMenu();
            files.click();
        });
        files?.addEventListener('change', () => {
            const batch = [...files.files];
            files.value = '';
            uploadBatch(batch);
        });
        // Image files dropped on the add tile upload as if chosen.
        if (addTile) {
            const carriesFiles = event => event.dataTransfer?.types.includes('Files');
            addTile.addEventListener('dragover', event => {
                if (!carriesFiles(event)) return;
                event.preventDefault();
                event.dataTransfer.dropEffect = 'copy';
                addTile.setAttribute('data-gallery-dropping', '');
            });
            addTile.addEventListener('dragleave', () => addTile.removeAttribute('data-gallery-dropping'));
            addTile.addEventListener('drop', event => {
                if (!carriesFiles(event)) return;
                event.preventDefault();
                addTile.removeAttribute('data-gallery-dropping');
                const batch = [...event.dataTransfer.files].filter(file => uploadTypes.has(imageExtension(file.name)));
                if (batch.length) uploadBatch(batch);
                else status.textContent = texts.uploadError;
            });
        }

        const browse = gallery.querySelector('[data-gallery-library]');
        const picker = browse && document.getElementById(browse.getAttribute('aria-controls'));
        const mediaRoot = gallery.dataset.galleryMediaRoot;
        if (picker && URL.canParse(mediaRoot)) {
            const root = new URL(mediaRoot);
            if (root.origin === location.origin && !root.username && !root.password && !root.search && !root.hash) {
                const basePath = root.pathname.replace(/\/?$/, '/');
                const limit = Number(gallery.dataset.galleryMediaLimit);
                const { filesystem } = JSON.parse(picker.dataset.mediaConfig);
                let openPicker;
                browse.hidden = false;
                picker.dataset.selectError = gallery.dataset.libraryImportError;
                form.after(picker);

                async function selectImage(content, path, metadata) {
                    const types = uploadTypes.get(imageExtension(path));
                    if (pending || importing || !types?.includes(metadata.type) || typeof content !== 'string'
                        || !content.startsWith('/') || content.startsWith('//')
                    ) return false;

                    const url = new URL(content, root);
                    if (url.origin !== root.origin || !url.pathname.startsWith(basePath) || url.search || url.hash) return false;
                    const relative = decodeURIComponent(url.pathname.slice(basePath.length));
                    const rendition = !filesystem && relative === '.renditions/' + path;
                    const parts = (rendition ? path : relative).split('/');
                    const name = parts.at(-1);
                    const size = Number(rendition ? metadata.sourceSize : metadata.size);
                    if (parts.some(part => !part || part === '.' || part === '..' || /[\\\u0000-\u001f\u007f]/.test(part))
                        || (!rendition && path !== (filesystem ? name : relative)) || !Number.isSafeInteger(size)
                        || size < 1 || (limit > 0 && size > limit)
                    ) return false;

                    // Magento can authorize the WYSIWYG rendition of the chosen original.
                    if (rendition) url.pathname = basePath + parts.map(encodeURIComponent).join('/');
                    importing = true;
                    let file;
                    try {
                        file = await downloadImage(url, name, limit > 0 ? limit : Number.MAX_SAFE_INTEGER, types);
                    } finally {
                        importing = false;
                    }
                    return file ? uploadBatch([file]) : false;
                }

                browse.addEventListener('click', async () => {
                    closeAddMenu();
                    if (pending || importing || picker.open || browse.hasAttribute('aria-busy')) return;
                    browse.setAttribute('aria-busy', 'true');
                    try {
                        const { createMediaPicker } = await import(mediaBundle.href);
                        openPicker ??= createMediaPicker(picker, {
                            formKey,
                            pathStore: filesystem ? undefined : 0,
                            acceptAsset: path => uploadTypes.has(imageExtension(path)),
                            multiple: true,
                            selectImage,
                        });
                    } catch {
                        status.textContent = picker.dataset.loadError;
                    } finally {
                        browse.removeAttribute('aria-busy');
                    }
                    if (openPicker && addTile.isConnected && !pending) {
                        addTile.focus({ preventScroll: true });
                        openPicker(undefined, filesystem ? { forceStaticPath: true } : undefined);
                    }
                });
            }
        }

        const addVideo = gallery.querySelector('[data-gallery-add-video]');
        if (addVideo) {
            const controls = [...addVideo.querySelectorAll('[data-video-new]')];
            const poster = addVideo.querySelector('[data-video-preview]');
            const videoStatus = addVideo.querySelector('[data-gallery-video-status]');
            bindDialog(addVideo, () => addTile);
            gallery.querySelector('[data-gallery-add-video-open]')?.addEventListener('click', () => {
                if (addMenu?.matches(':popover-open')) addMenu.hidePopover();
                videoStatus.textContent = '';
                addVideo.showModal();
            });
            addVideo.querySelector('[data-gallery-video-submit]').addEventListener('click', async () => {
                const values = Object.fromEntries(controls.map(control => [control.dataset.videoNew, control.value.trim()]));
                const provider = findProvider(values.video_url);
                if (!values.video_url || !values.video_title || !poster.files.length) {
                    videoStatus.textContent = texts.requiredError;
                    return;
                }
                if (!provider) {
                    videoStatus.textContent = texts.videoError;
                    return;
                }
                videoStatus.textContent = '';
                addVideo.close();
                if (await uploadBatch([...poster.files], {
                    ...values, video_provider: provider, video_metadata: '', media_type: 'external-video',
                })) {
                    controls.forEach(control => { control.value = ''; });
                    poster.value = '';
                }
            });
        }

        form.addEventListener('submit', event => {
            if (!pending && !importing) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            status.textContent = texts.saveUploadError;
        }, true);

        form.addEventListener('formdata', event => {
            if (config.scoped) {
                const differs = (row, key) => String(row.fields[key] ?? '') !== String(row.initial[key] ?? '');
                const changed = dirty ? rows.filter(row => row.scopedFields.some(key => differs(row, key))) : [];
                if (!changed.length && form.elements.namedItem('hyva_admin_product_draft')) {
                    event.formData.set('hyva_admin_scoped_gallery_unchanged', '1');
                }
                if (changed.length && config.draftToken && form.elements.namedItem('hyva_admin_product_draft')) {
                    event.formData.set('hyva_admin_scoped_gallery_draft', config.draftToken);
                }
                changed.forEach((row, index) => {
                    const videoChanged = row.scopedFields.some(key => key.startsWith('video_') && differs(row, key));
                    const fields = videoChanged ? row.scopedFields : config.scopedFields;
                    for (const key of fields) {
                        event.formData.set('product[media_gallery][images][' + index + '][' + key + ']', row.fields[key] ?? '');
                    }
                });
                return;
            }
            if (!dirty) return;
            if (config.defaultDraftToken && form.elements.namedItem('hyva_admin_product_draft')
                && rows.every(({ fields }) => fields.value_id && (config.deferRemovals || fields.removed !== '1'))) {
                event.formData.set('hyva_admin_default_gallery_draft', config.defaultDraftToken);
                const undo = rows.filter(({ fields, undoRoles }) => fields.removed === '1' && undoRoles.length);
                if (undo.length) {
                    event.formData.set('hyva_admin_default_gallery_undo_roles', JSON.stringify(Object.fromEntries(
                        undo.map(({ fields, undoRoles }) => [fields.value_id, undoRoles])
                    )));
                }
            }
            for (const select of roles) event.formData.set('product[' + select.dataset.galleryRole + ']', select.value);

            rows.forEach(({ fields }, index) => {
                if (fields.removed === '1' && !fields.value_id) return;
                for (const [key, value] of Object.entries(fields)) {
                    event.formData.set('product[media_gallery][images][' + index + '][' + key + ']', value ?? '');
                }
            });
        });
    }
})();
