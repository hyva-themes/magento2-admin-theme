/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const gridReorder = window.hyvaAdminProductGridReorder;
    const mediaBundle = new URL('media-picker.js', document.currentScript.src);
    const imageTypes = new Map([
        ['jpg', ['image/jpeg', 'image/jpg']], ['jpeg', ['image/jpeg', 'image/jpg']],
        ['gif', ['image/gif']], ['png', ['image/png']], ['webp', ['image/webp']], ['avif', ['image/avif']],
    ]);
    const imageExtension = path => /\.([a-z0-9]+)$/i.exec(path)?.[1].toLowerCase();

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

    let filenameId = 0;
    for (const gallery of document.querySelectorAll('[data-product-gallery]')) {
        const config = JSON.parse(gallery.dataset.gallerySource);
        const form = gallery.closest('form');
        const list = gallery.querySelector('[data-gallery-items]');
        const template = gallery.querySelector('[data-gallery-card]');
        const empty = gallery.querySelector('[data-gallery-empty]');
        const status = gallery.querySelector('[data-gallery-status]');
        const orderStatus = gallery.querySelector('[data-gallery-order-status]');
        const scroller = gallery.closest('main');
        const toolbar = gallery.closest('[data-product-editor]')?.querySelector('[data-product-toolbar]');
        const defaultOrder = gallery.querySelector('[data-gallery-default-order]');
        const roles = [...gallery.querySelectorAll('[data-gallery-role]')];
        const addTile = list.querySelector('[data-gallery-add]');
        // Until the role selects are filled, a tile shows the roles the product was loaded with.
        let rolesReady = false;
        const rows = [];
        const maxNewRows = 25;
        let pending = 0;
        let importing = false;
        let dirty = config.images.some(image => Boolean(image.draft));
        let reordered = false;
        let drag;

        function markChanged() {
            dirty = true;
            gallery.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function title(row) {
            return shownValue(row, 'label') || shownValue(row, 'video_title') || row.fields.file.split('/').at(-1);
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

        function updateOrderControls() {
            const current = presentRows();
            current.forEach(({ handle, earlier, later, preview }, index) => {
                handle.disabled = defaultOrder?.checked || current.length < 2;
                earlier.disabled = handle.disabled || index === 0;
                later.disabled = handle.disabled || index === current.length - 1;
                preview.classList.toggle('cursor-grab!', !handle.disabled);
            });
        }

        function syncPositions() {
            presentRows().forEach((row, index) => {
                row.fields.position = index + 1;
                row.element.querySelector('[data-gallery-field="position"]').value = row.fields.position;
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

        function announcePosition(row) {
            const current = presentRows();
            orderStatus.textContent = gallery.dataset.moveAnnouncement
                .replace(/%([123])/g, (_, part) => [title(row), current.indexOf(row) + 1, current.length][part - 1]);
        }

        function moveRow(row, target, focus, preventScroll = false) {
            if (!target || row === target) return;
            const from = rows.indexOf(row);
            const to = rows.indexOf(target);
            const affected = rows.slice(Math.min(from, to), Math.max(from, to) + 1).map(item => item.element);
            rows.splice(from, 1);
            rows.splice(to, 0, row);
            gridReorder.animateMove(affected, () => list.insertBefore(row.element, rows[to + 1]?.element ?? addTile));
            reordered = true;
            syncPositions();
            updateOrderControls();
            updateRoles();
            markChanged();

            announcePosition(row);
            (focus.disabled ? row.handle : focus).focus({ preventScroll });
        }

        function moveAdjacent(row, offset, focus) {
            const current = presentRows();
            moveRow(row, current[current.indexOf(row) + offset], focus);
        }

        function resetDrag() {
            cancelAnimationFrame(drag.frame);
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
            updateRoleBadges();
        }

        function roleValue(code) {
            const select = roles.find(item => item.dataset.galleryRole === code);
            return rolesReady && select ? select.value : config.roles?.[code]?.value;
        }

        // Each tile shows its roles as quiet badges and as the checkboxes in its details.
        function updateRoleBadges() {
            const codes = Object.keys(config.roles ?? {});
            for (const row of rows) {
                const badges = row.element.querySelector('[data-gallery-role-badges]');
                const own = row.fields.removed !== '1' ? codes.filter(code => roleValue(code) === row.fields.file) : [];
                badges.replaceChildren(...own.map(code => {
                    const badge = document.createElement('span');
                    badge.className = 'inline-flex h-5 max-w-full items-center truncate rounded-pill bg-surface/90 px-1.5 text-micro font-medium text-secondary';
                    badge.textContent = config.roles[code].label;
                    return badge;
                }));
                for (const toggle of row.element.querySelectorAll('[data-gallery-role-toggle]')) {
                    toggle.checked = own.includes(toggle.dataset.galleryRoleToggle);
                }
            }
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
            row.visibilityBadge?.toggleAttribute('hidden', !hidden);
            row.element.toggleAttribute('data-gallery-hidden', hidden);
            const toggle = row.controls.find(control => control.dataset.galleryField === 'disabled');
            if (row.hide && toggle) {
                row.hide.disabled = toggle.disabled;
                row.hide.setAttribute('aria-pressed', String(hidden));
                row.hide.setAttribute('aria-label', gallery.dataset[hidden ? 'showLabel' : 'hideLabel']
                    .replace('%1', () => row.element.getAttribute('aria-label')));
            }
        }

        // The tile shows the resized copy when the server made one and falls back to the original (url, which stays
        // the image's address everywhere else) when there is none or it fails to load.
        function addRow(fields, url, defaults = {}, draft = {}, scopedFields = config.scopedFields, undoRoles = [],
            thumbnailUrl = url) {
            const element = template.content.firstElementChild.cloneNode(true);
            const row = {
                fields: { ...fields, ...draft, removed: Number(draft.removed ?? fields.removed) ? '1' : '0' },
                initial: fields,
                defaults,
                scopedFields,
                undoRoles,
                element,
                preview: element.querySelector('[data-gallery-preview]'),
                visibilityBadge: element.querySelector('[data-gallery-visibility-badge]'),
                handle: element.querySelector('[data-gallery-move]'),
                earlier: element.querySelector('[data-gallery-earlier]'),
                later: element.querySelector('[data-gallery-later]'),
                hide: element.querySelector('[data-gallery-hide]'),
                controls: [...element.querySelectorAll('[data-gallery-field]')],
            };
            rows.push(row);
            const image = element.querySelector('img');
            if (thumbnailUrl && thumbnailUrl !== url) {
                image.addEventListener('error', () => { image.src = url; }, { once: true });
            }
            image.src = thumbnailUrl || url;
            image.alt = shownValue(row, 'label') || '';
            const name = element.querySelector('[data-gallery-filename]');
            name.textContent = fields.file.split('/').at(-1);
            name.title = name.textContent;
            name.id = 'hyva-gallery-filename-' + ++filenameId;
            element.querySelector('[data-gallery-field="disabled"]')?.setAttribute('aria-describedby', name.id);
            element.setAttribute('aria-label', name.textContent);
            element.querySelector('[data-gallery-removed-label]').textContent = name.textContent;
            const isVideo = fields.media_type === 'external-video';
            const video = element.querySelector('[data-gallery-video]');
            video.hidden = !isVideo;
            const details = element.querySelector('[data-gallery-details]') ?? video;
            details.addEventListener('invalid', () => { details.open = true; }, true);
            element.querySelector('[data-gallery-video-badge]').hidden = !isVideo;
            element.querySelector('[data-gallery-order]').hidden = !config.canEdit;
            row.handle.setAttribute('aria-label', gallery.dataset.moveLabel.replace('%1', () => name.textContent));
            row.earlier.setAttribute('aria-label', gallery.dataset.moveEarlierLabel.replace('%1', () => name.textContent));
            row.later.setAttribute('aria-label', gallery.dataset.moveLaterLabel.replace('%1', () => name.textContent));
            row.earlier.addEventListener('click', () => moveAdjacent(row, -1, row.earlier));
            row.later.addEventListener('click', () => moveAdjacent(row, 1, row.later));

            // The tile's action row: open the details at the alt text or the roles, and hide or show the item.
            const openDetails = selector => {
                details.open = true;
                const target = [...details.querySelectorAll(selector)].find(control => !control.disabled);
                (target ?? details.querySelector('summary')).focus();
            };
            const edit = element.querySelector('[data-gallery-edit]');
            edit.setAttribute('aria-label', gallery.dataset.editLabel.replace('%1', () => name.textContent));
            edit.addEventListener('click', () => openDetails('[data-gallery-field="label"], [data-gallery-field="video_title"]'));
            const setRoles = element.querySelector('[data-gallery-set-roles]');
            setRoles?.setAttribute('aria-label', gallery.dataset.rolesLabel.replace('%1', () => name.textContent));
            setRoles?.addEventListener('click', () => openDetails('[data-gallery-role-toggle]'));
            row.hide?.addEventListener('click', () => {
                const toggle = row.controls.find(control => control.dataset.galleryField === 'disabled');
                if (!toggle || toggle.disabled) return;
                toggle.checked = !toggle.checked;
                toggle.dispatchEvent(new Event('input', { bubbles: true }));
                toggle.dispatchEvent(new Event('change', { bubbles: true }));
            });
            for (const toggle of element.querySelectorAll('[data-gallery-role-toggle]')) {
                toggle.addEventListener('change', () => {
                    const select = roles.find(item => item.dataset.galleryRole === toggle.dataset.galleryRoleToggle);
                    if (!select) return;
                    select.value = toggle.checked ? row.fields.file : 'no_selection';
                    select.dispatchEvent(new Event('change', { bubbles: true }));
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
                        control.setCustomValidity(provider ? '' : gallery.dataset.videoError);
                        if (provider) row.fields.video_provider = provider;
                    }
                    if (key === 'video_title') control.required = true;
                    row.fields[key] = control.type === 'checkbox' ? String(Number(control.checked)) : control.value;
                    if (key === 'label') image.alt = control.value;
                    if (key === 'disabled') updateVisibility(row);
                    if (key === 'label' || key === 'video_title') updateRoles();
                    dirty = true;
                });
                if (key === 'position') {
                    control.addEventListener('change', () => {
                        if (!control.validity.valid) return;
                        const active = document.activeElement === control;
                        reordered = false;
                        sortByPosition();
                        updateOrderControls();
                        updateRoles();
                        announcePosition(row);
                        if (active) control.focus();
                    });
                }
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
                    if (key === 'label') image.alt = control.value;
                    markChanged();
                });
            }

            const remove = element.querySelector('[data-gallery-remove]');
            remove.hidden = !config.canEdit || config.scoped;
            remove.setAttribute('aria-label', gallery.dataset.removeLabel.replace('%1', () => name.textContent));
            remove.addEventListener('click', () => {
                row.undoRoles = roles.filter(select => select.value === row.fields.file).map(select => select.dataset.galleryRole);
                row.fields.removed = '1';
                updateHidden(row);
                updateOrderControls();
                updateRoles();
                markChanged();
                element.querySelector('[data-gallery-undo]').focus();
            });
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
                markChanged();
                remove.focus();
            });
            list.insertBefore(element, addTile);
            updateHidden(row);
        }

        config.images.forEach(image => addRow(image.fields, image.url, image.defaults, image.draft, image.scopedFields, image.undoRoles,
            image.thumbnailUrl));
        if (dirty) sortByPosition();
        empty.hidden = presentRows().length > 0;
        updateRoleBadges();
        if (!config.canEdit) continue;
        if (defaultOrder) {
            defaultOrder.checked = rows.every(row => Boolean(Number(row.fields.position_use_default)));
            defaultOrder.addEventListener('change', () => {
                for (const row of rows) {
                    row.fields.position_use_default = Number(defaultOrder.checked);
                    syncControl(row, row.controls.find(input => input.dataset.galleryField === 'position'));
                    updateHidden(row);
                }
                sortByPosition();
                updateOrderControls();
                markChanged();
            });
        }
        updateOrderControls();

        list.addEventListener('pointerdown', event => {
            if (!event.isPrimary || event.button !== 0) return;
            const target = event.target;
            const handle = target.closest('[data-gallery-move]');
            const preview = event.pointerType !== 'touch' && !target.closest('button')
                ? target.closest('[data-gallery-preview]') : null;
            const source = handle ?? preview;
            const row = rowAt(source);
            if (!row || row.handle.disabled) return;
            drag = {
                row, source, target: null, pointerId: event.pointerId, frame: 0,
                startX: event.clientX, startY: event.clientY,
            };
            source.setPointerCapture(event.pointerId);
        });
        list.addEventListener('pointermove', event => {
            if (!drag || event.pointerId !== drag.pointerId) return;
            if (!drag.row.element.hasAttribute('data-gallery-dragging')) {
                if (Math.hypot(event.clientX - drag.startX, event.clientY - drag.startY) < 6) return;
                drag.row.element.setAttribute('data-gallery-dragging', '');
                document.addEventListener('keydown', cancelDrag);
            }
            drag.x = event.clientX;
            drag.y = event.clientY;
            updateDropTarget();
            if (scroller && !drag.frame) drag.frame = requestAnimationFrame(scrollDuringDrag);
        });
        list.addEventListener('pointerup', event => {
            if (!drag || event.pointerId !== drag.pointerId) return;
            const { row } = drag;
            const target = row.element.hasAttribute('data-gallery-dragging') ? targetAt(event.clientX, event.clientY) : null;
            resetDrag();
            moveRow(row, target, row.handle, true);
        });
        list.addEventListener('lostpointercapture', event => {
            if (drag?.pointerId === event.pointerId) resetDrag();
        });
        list.addEventListener('keydown', event => {
            const handle = event.target.closest('[data-gallery-move]');
            if (!handle || handle.disabled || !['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) return;
            event.preventDefault();
            const rtl = getComputedStyle(list).direction === 'rtl';
            const earlier = event.key === 'ArrowUp' || event.key === (rtl ? 'ArrowRight' : 'ArrowLeft');
            moveAdjacent(rowAt(handle), earlier ? -1 : 1, handle);
        });

        updateRoles();
        for (const select of roles) {
            const value = config.roles[select.dataset.galleryRole].value;
            if (![...select.options].some(option => option.value === value)) select.add(new Option(value, value));
            select.value = value;
            select.addEventListener('change', () => {
                markChanged();
                updateRoleBadges();
            });
        }
        rolesReady = true;
        updateRoleBadges();

        const formKey = form.elements.namedItem('form_key').value;
        async function upload(file, extra = {}) {
            const body = new FormData();
            body.set('form_key', formKey);
            body.set('image', file);
            const response = await fetch(config.uploadUrl, {
                method: 'POST',
                credentials: 'same-origin',
                redirect: 'error',
                body,
            });
            if (!response.ok) throw new Error(gallery.dataset.uploadError);
            const result = await response.json();
            if (result.error || typeof result.file !== 'string' || !result.file.endsWith('.tmp')
                || typeof result.url !== 'string' || !/^https?:/.test(new URL(result.url, window.location.href).protocol)) {
                throw new Error(result.error || gallery.dataset.uploadError);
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
            }
            markChanged();
        }

        async function uploadBatch(files, extra) {
            if (pending || importing || !files.length) return false;
            if (rows.length - config.images.length + files.length > maxNewRows) {
                status.textContent = gallery.dataset.limitError;
                return false;
            }
            pending = 1;
            status.textContent = gallery.dataset.uploadLabel;
            let error = '';
            for (const file of files) {
                try {
                    await upload(file, extra);
                } catch (exception) {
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
        gallery.querySelector('[data-gallery-choose]')?.addEventListener('click', () => files.click());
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
                else status.textContent = gallery.dataset.uploadError;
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
                    if (pending || importing || picker.open) return;
                    browse.disabled = true;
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
                        browse.disabled = false;
                    }
                    if (openPicker && browse.isConnected && !pending) {
                        browse.focus({ preventScroll: true });
                        openPicker(undefined, filesystem ? { forceStaticPath: true } : undefined);
                    }
                });
            }
        }
        const addVideo = gallery.querySelector('[data-gallery-add-video]');
        if (addVideo) {
            const controls = [...addVideo.querySelectorAll('[data-video-new]')];
            const poster = addVideo.querySelector('[data-video-preview]');
            const toggleInputs = () => {
                controls.forEach(control => { control.disabled = !addVideo.open; });
                poster.disabled = !addVideo.open;
            };
            toggleInputs();
            addVideo.addEventListener('toggle', toggleInputs);
            addVideo.querySelector('[data-gallery-video-submit]').addEventListener('click', async () => {
                const values = Object.fromEntries(controls.map(control => [control.dataset.videoNew, control.value.trim()]));
                const provider = findProvider(values.video_url);
                if (!values.video_url || !values.video_title || !poster.files.length) {
                    status.textContent = gallery.dataset.requiredError;
                    return;
                }
                if (!provider) {
                    status.textContent = gallery.dataset.videoError;
                    return;
                }
                if (await uploadBatch([...poster.files], {
                    ...values, video_provider: provider, video_metadata: '', media_type: 'external-video',
                })) {
                    controls.forEach(control => { control.value = ''; });
                    poster.value = '';
                    addVideo.open = false;
                }
            });
        }

        form.addEventListener('submit', event => {
            if (!pending && !importing) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            status.textContent = gallery.dataset.saveUploadError;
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
