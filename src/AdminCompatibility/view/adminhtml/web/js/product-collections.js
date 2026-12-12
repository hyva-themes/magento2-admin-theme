/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const selectorUrl = document.currentScript?.src ? new URL('product-selector.js', document.currentScript.src) : null;
    const productSelector = async () => {
        if (!window.hyvaAdminProductSelector && selectorUrl) {
            try {
                await import(selectorUrl);
            } catch {
                return null;
            }
        }
        return window.hyvaAdminProductSelector ?? null;
    };

    const safeKey = key => /^[a-z0-9_]+$/i.test(key) && !['__proto__', 'constructor', 'prototype'].includes(key);
    const read = (object, path) => path.split('.').reduce(
        (value, key) => value && Object.hasOwn(value, key) ? value[key] : undefined,
        object
    );
    const write = (object, path, value) => {
        const keys = path.split('.');
        if (!keys.every(safeKey)) return;
        const key = keys.pop();
        const parent = keys.reduce((current, segment) => {
            if (!Object.hasOwn(current, segment) || typeof current[segment] !== 'object' || current[segment] === null) {
                current[segment] = {};
            }
            return current[segment];
        }, object);
        parent[key] = value;
    };
    const string = value => typeof value === 'boolean' ? String(Number(value)) : String(value ?? '');
    // A formatted price ("$1,049.00", "€ 1.049,00") as a number, read with the store's symbols; null when it is none.
    const priceValue = (value, format) => {
        if (typeof value === 'number') return Number.isFinite(value) ? value : null;
        if (typeof value !== 'string' || value.trim() === '') return null;
        const { decimal = '.', group = ',' } = format ?? {};
        const number = parseFloat((group ? value.split(group).join('') : value).split(decimal).join('.').replace(/[^0-9.-]/g, ''));
        return Number.isFinite(number) ? number : null;
    };
    const { element: make, json, fill } = window.hyvaAdminUtils;
    const button = (label, className, callback) => {
        const element = make('button', className, label);
        element.type = 'button';
        element.addEventListener('click', callback);
        return element;
    };
    const appendPayload = (output, name, value) => {
        if (value !== null && typeof value === 'object') {
            for (const [key, child] of Object.entries(value)) {
                if (safeKey(key)) appendPayload(output, name + '[' + key + ']', child);
            }
            return;
        }
        const input = make('input');
        input.type = 'hidden';
        input.name = name;
        input.value = string(value);
        output.append(input);
    };

    /*
     * Kinds. product/collection.phtml names the collection's kind (data-collection-kind); its partial
     * (product/collection/<kind>.phtml) may restyle it with a <template data-collection-kind-config> (data-classes,
     * data-labels: JSON merged over the shared ones) and load a script that registers the kind before the page is
     * ready:
     *
     *   (window.hyvaAdminProductCollectionKinds ??= {}).grouped = {
     *       // Optional, once per section: build around the lists (the downloadable switch). Return
     *       // { container, payload(append), posts(), ready() }, all optional.
     *       setup(api) {},
     *       // Optional, for every list (top level and nested): return an element to draw it yourself, or nothing
     *       // for the generic list. api.genericList() draws the generic one.
     *       list(api, collection, rows, { readonly, parent }) {},
     *   };
     *
     * See docs/form-extensions.md "Add or restyle a product collection kind" for the api.
     */
    const kinds = window.hyvaAdminProductCollectionKinds ??= {};

    function init(root) {
        const form = root.closest('form');
        if (!form || root.dataset.collectionReady !== undefined) return;
        root.dataset.collectionReady = '';

        const kindConfig = root.querySelector(':scope > template[data-collection-kind-config]');
        const kind = kinds[root.dataset.collectionKind] ?? {};
        const config = json(root, 'collectionSpec');
        if (!config) return;
        const classes = { ...json(root, 'collectionClasses', {}), ...json(kindConfig, 'classes', {}) };
        const labels = { ...json(root, 'collectionLabels', {}), ...json(kindConfig, 'labels', {}) };
        const icons = new Map([...root.querySelectorAll('template[data-collection-icon]')]
            .map(template => [template.dataset.collectionIcon, template.content.firstElementChild]));
        const icon = name => icons.get(name)?.cloneNode(true) ?? make('span');
        const target = root.querySelector('[data-collection-controls]');
        const payload = root.querySelector('[data-collection-payload]');
        const error = root.querySelector('[data-collection-error]');
        let sequence = 0;
        let uploads = 0;
        // What the kind's setup() returns: where the lists go, and its own part of the payload.
        let extension = {};
        const enableChecks = new Set();
        const checkbox = name => form.querySelector('input[type="checkbox"][name="' + CSS.escape(name) + '"]');
        const locked = collection => collection.disabledWhenChecked && checkbox(collection.disabledWhenChecked)?.checked;

        function sourceReadout(items, label) {
            if (!label || !Array.isArray(items)) return null;
            const list = make('dl', classes.summary);
            for (const item of items) {
                if (typeof item?.source_name !== 'string' || !['number', 'string'].includes(typeof item.quantity)) continue;
                const row = make('div', classes.sourceQuantity);
                row.append(make('dt', '', item.source_name), make('dd', classes.sourceAmount, string(item.quantity)));
                list.append(row);
            }
            if (!list.childElementCount) return null;
            const expandable = list.childElementCount > 3;
            const readout = make(expandable ? 'details' : 'div', classes.sourceQuantities);
            readout.dataset.collectionSourceQuantities = '';
            readout.append(make(expandable ? 'summary' : 'p',
                expandable ? classes.help + ' ' + classes.sourceDetails : classes.help, label), list);
            return readout;
        }

        // picker.js styles the selects (data-config-picker); tell it when rendered controls come and go.
        function pickers(container, state) {
            if (container?.isConnected) {
                container.dispatchEvent(new CustomEvent('hyva:admin-picker:' + state, { bubbles: true }));
            }
        }

        function announce(message) {
            error.textContent = message;
            error.hidden = !message;
        }

        function changed() {
            sync();
            root.dispatchEvent(new Event('input', { bubbles: true }));
            root.dispatchEvent(new CustomEvent('product:fields-updated', { bubbles: true }));
        }

        function showField(field, row) {
            return !field.showWhen || field.showWhen.values.includes(string(
                read(row, field.showWhen.path) ?? (field.showWhen.path === 'is_unlimited' ? '0' : '')
            ));
        }

        function rowData(collection, row) {
            if (collection.linkRows && !collection.postFields) {
                const value = { id: row.id };
                if (collection.orderKey && row[collection.orderKey] !== undefined) {
                    value[collection.orderKey] = row[collection.orderKey];
                }
                for (const field of collection.fields) {
                    const current = read(row, field.path);
                    if (current !== undefined) write(value, field.path, current);
                }
                return value;
            }
            if (collection.delete && string(row[collection.delete]) === collection.deleteValue) return row;

            const data = collection.postFields
                ? Object.fromEntries(collection.postFields.filter(key => Object.hasOwn(row, key)).map(key => [key, row[key]]))
                : structuredClone(row);
            for (const field of collection.fields) {
                if (!showField(field, row)) {
                    if (read(data, field.path) !== undefined) clear(data, field.path);
                    continue;
                }
                if (field.type === 'collection') {
                    const values = read(row, field.path);
                    if (Array.isArray(values)) {
                        write(data, field.path, values.map(value => rowData(field.collection, value)));
                    }
                }
            }
            return data;
        }

        function clear(record, path) {
            const parts = path.split('.');
            const key = parts.pop();
            const object = parts.length ? read(record, parts.join('.')) : record;
            if (object && safeKey(key)) delete object[key];
        }

        function sync() {
            const hidden = document.createDocumentFragment();
            for (const [name, value] of Object.entries(config.markers)) {
                appendPayload(hidden, name, value);
            }
            extension.payload?.((name, value) => appendPayload(hidden, name, value));
            if (!extension.posts || extension.posts()) {
                for (const field of config.fields) {
                    if (!field.disabled && field.value !== undefined) appendPayload(hidden, field.name, field.value);
                }
                for (const list of config.collections) {
                    if (list.post === false || locked(list)) continue;
                    list.rows.forEach((row, index) => appendPayload(
                        hidden, list.name + '[' + index + ']', rowData(list, row)
                    ));
                }
            }
            payload.replaceChildren(hidden);
        }

        function selectOptions(select, items) {
            for (const item of items) {
                const group = item.optgroup || (Array.isArray(item.value) ? item.value : null);
                if (group) {
                    const optgroup = make('optgroup');
                    optgroup.label = string(item.label);
                    selectOptions(optgroup, group);
                    select.append(optgroup);
                } else if (item.value !== undefined) {
                    const option = make('option', '', item.label);
                    option.value = string(item.value);
                    option.disabled = Boolean(item.disabled);
                    select.append(option);
                }
            }
        }

        function uploadControl(field, value, update, missing) {
            const wrapper = make('div', classes.item);
            const input = make('input', classes.input);
            input.type = 'file';
            const filename = make('p', classes.help);
            const reselect = missing && labels.reselectFile.replace('%1', () => missing);
            const status = make('p', classes.error, reselect);
            status.setAttribute('role', 'status');
            const refresh = next => {
                filename.textContent = array(next)[0]?.name || '';
                input.required = (field.required || Boolean(missing)) && !array(next)[0]?.file;
            };
            refresh(value);
            input.addEventListener('change', async () => {
                if (!input.files.length) return;
                const data = new FormData();
                data.append(field.uploadField, input.files[0]);
                data.append('form_key', form.elements.namedItem('form_key').value);
                const draft = config.downloadable?.fileDraft;
                if (draft) data.append(draft.field, draft.reference);
                input.disabled = true;
                uploads++;
                status.textContent = '';
                try {
                    const file = await window.hyvaAdminUtils.post(field.uploadUrl, data, { ajax: false, timeout: 0 });
                    if (file.error || !file.file || (missing && file[draft?.field] !== true)) {
                        throw new Error('Upload failed');
                    }
                    const result = [{ file: file.file, name: file.name, size: file.size, status: 'new' }];
                    if (draft && file[draft.field] === true) config.markers[draft.field] = draft.reference;
                    missing = '';
                    refresh(result);
                    update(result);
                } catch {
                    status.textContent = missing ? labels.uploadFailed + ' ' + reselect : labels.uploadFailed;
                } finally {
                    input.disabled = false;
                    input.value = '';
                    uploads--;
                }
            });
            wrapper.append(input, filename, status);
            return { input, wrapper, status };
        }

        function control(field, value, update, missing = '', inline = false) {
            const wrapper = make('div', inline ? classes.rowField : field.type === 'checkbox' ? classes.switchItem : classes.item);
            wrapper.dataset.productField = '';
            wrapper.dataset.productFieldCode = field.path;
            const label = make('label', inline ? classes.rowLabel : classes.label, field.label);
            const initial = value ?? field.default;
            let input, content, status;
            if (field.type === 'fileUploader') {
                ({ input, wrapper: content, status } = uploadControl(field, initial, update, missing));
            } else if (field.type === 'select') {
                input = make('select', classes.input);
                input.dataset.configPicker = '';
                if (initial === undefined || initial === null || initial === '') {
                    const placeholder = make('option', '', field.caption || labels.placeholder);
                    placeholder.value = '';
                    input.append(placeholder);
                }
                selectOptions(input, field.options);
                input.value = string(initial);
            } else if (field.type === 'textarea') {
                input = make('textarea', classes.textarea);
                input.value = string(initial);
            } else {
                input = make('input', field.type === 'checkbox' ? classes.switchInput : classes.input);
                if (field.type === 'checkbox') {
                    input.type = 'checkbox';
                    input.setAttribute('role', 'switch');
                    input.checked = string(initial) === string(field.values.true);
                    content = make('label', classes.switch);
                    const track = make('span', classes.track);
                    track.setAttribute('aria-hidden', 'true');
                    content.append(input, track);
                } else {
                    input.type = field.isUrl ? 'url' : field.numeric ? 'number' : 'text';
                    if (field.isUrl) input.pattern = '(?:[Hh][Tt][Tt][Pp][Ss]?|[Ff][Tt][Pp])://.*';
                    if (field.numeric) input.step = field.integer ? '1' : 'any';
                    if (field.minimum !== null) input.min = field.minimum;
                    if (field.maximum !== undefined) input.max = field.maximum;
                    if (field.maxLength !== null) input.maxLength = Number(field.maxLength);
                    input.value = string(initial);
                }
            }
            input.id = 'product-collection-' + root.dataset.collectionId + '-' + (++sequence);
            // A currency or percent sign sits joined to the input; it also describes the input to screen readers.
            let prefix = null;
            if (!content && field.type !== 'select' && field.type !== 'textarea'
                && (field.prefix || field.suffix || Object.keys(field.prefixes ?? {}).length)) {
                content = make('div', classes.inputGroup);
                const signs = [];
                if (field.prefix || field.prefixes) {
                    prefix = make('span', classes.inputPrefix, field.prefix || '');
                    prefix.hidden = !prefix.textContent;
                    input.classList.toggle(classes.inputPrefixed, !prefix.hidden);
                    signs.push(prefix);
                    content.append(prefix);
                }
                content.append(input);
                if (field.suffix) {
                    const suffix = make('span', classes.inputSuffix, field.suffix);
                    input.classList.add(classes.inputSuffixed);
                    signs.push(suffix);
                    content.append(suffix);
                }
                signs.forEach((sign, index) => { sign.id = input.id + '-sign-' + index; });
                input.setAttribute('aria-describedby', signs.map(sign => sign.id).join(' '));
            }
            if (status) {
                status.id = input.id + '-status';
                input.setAttribute('aria-describedby', status.id);
            }
            input.disabled = Boolean(field.disabled);
            if (field.type !== 'fileUploader') {
                input.required = field.required;
                const validate = () => {
                    if (field.positive) {
                        input.setCustomValidity(input.value !== '' && Number(input.value) <= 0 ? labels.positive : '');
                    }
                };
                const change = () => {
                    validate();
                    update(input.type === 'checkbox' ? field.values[input.checked ? 'true' : 'false'] : input.value);
                };
                validate();
                // The styled select (picker.js) reports a choice with change only.
                input.addEventListener(field.type === 'select' ? 'change' : 'input', change);
            }
            label.htmlFor = input.id;
            wrapper.append(label, content || input);
            if (field.notice) wrapper.append(make('p', classes.help, field.notice));
            return { wrapper, input, prefix };
        }

        function fieldEnabled(field) {
            if (!field.enableWhen) return true;
            const value = config.fields.find(control => control.name === field.enableWhen.name)?.value;
            return string(value) === field.enableWhen.value;
        }

        function refreshDependencies() {
            for (const check of enableChecks) {
                if (!check()) enableChecks.delete(check);
            }
        }

        function array(value) {
            return Array.isArray(value) ? value : [];
        }

        function deleteRow(collection, row, rows, index) {
            if (collection.delete && (row.option_id || row.option_type_id || row.link_id || row.sample_id)) {
                row[collection.delete] = collection.deleteValue;
            } else {
                rows.splice(index, 1);
            }
        }

        function orderRows(collection, rows) {
            if (!collection.orderKey) return;
            let position = collection.orderStart ?? 1;
            for (const row of rows) {
                if (collection.delete && string(row[collection.delete]) === collection.deleteValue) continue;
                row[collection.orderKey] = position++;
            }
        }

        // A product row's pieces, shared by the kinds that list products (bundle items, grouped, related): its name,
        // its link when it has a web address, and its text: the name (a link) over its stock and status badges and SKU.
        const productName = (row, identityKey = 'id') => row.name || row.sku || ('#' + row[identityKey]);
        const productUrl = row => (typeof row.url === 'string' && /^https?:/i.test(row.url) ? row.url : '');

        function productText(row, name, { tag = 'div', sku = true } = {}) {
            const text = make(tag, classes.identityText);
            const url = productUrl(row);
            const label = make(url ? 'a' : 'span', url ? classes.nameLink : classes.name, name);
            label.dataset.rowText = '';
            if (url) label.href = url;
            label.title = name;
            const sub = make(tag, classes.sub);
            if (row.inStock === false) sub.append(make('span', classes.badgeWarning, labels.outOfStock));
            if (row.enabled === false) sub.append(make('span', classes.badge, labels.disabled));
            if (sku && row.sku) sub.append(make('span', 'truncate', string(row.sku)));
            text.append(label);
            if (sub.hasChildNodes()) text.append(sub);
            return text;
        }

        // Open product and Remove on a plate at the end of a product row (ProductList::ROW_ACTIONS); null when empty.
        function productActions(row, name, { removeLabel, remove } = {}) {
            const plate = make('div', classes.rowActions);
            plate.setAttribute('role', 'group');
            plate.setAttribute('aria-label', fill(labels.actionsFor, name));
            const url = productUrl(row);
            if (url) {
                const open = make('a', classes.action);
                open.href = url;
                open.append(icon('open'));
                open.setAttribute('aria-label', fill(labels.open, name));
                open.dataset.adminTooltip = '';
                plate.append(open);
            }
            if (remove) plate.append(removeButton(removeLabel, remove, 'trash'));
            return plate.childElementCount ? plate : null;
        }

        function removeButton(label, callback, iconName = 'remove') {
            const remove = button('', classes.remove, callback);
            remove.append(icon(iconName));
            remove.setAttribute('aria-label', label);
            remove.dataset.adminTooltip = '';
            remove.dataset.collectionRemove = '';
            return remove;
        }

        function thumbnail(value) {
            const preview = make('span', classes.rowThumbnail);
            preview.setAttribute('aria-hidden', 'true');
            const placeholder = icon('image');
            preview.append(placeholder);
            if (typeof value !== 'string' || !value.trim()) return preview;

            let url;
            try {
                url = new URL(value, location.href);
            } catch {
                return preview;
            }
            if (url.protocol !== 'https:' && url.protocol !== 'http:') return preview;

            const image = make('img', classes.image);
            image.alt = '';
            image.loading = 'lazy';
            image.decoding = 'async';
            image.draggable = false;
            image.addEventListener('load', () => placeholder.remove());
            image.addEventListener('error', () => image.remove());
            image.src = url.href;
            preview.append(image);
            return preview;
        }

        /*
         * Reordering for a list of product rows: drag a row's grab handle, or from the keyboard press Space (or Enter)
         * on it to pick the row up, move it with the arrow keys, Home and End, and press Space again to drop it or
         * Escape to put it back. Every child of `cards` is one row ([data-collection-product]), in the order of `rows`.
         * `status` announces each move (role=status); `help` describes the keys. Returns handle(card, row, name), which
         * makes a row's grab handle, and reset(), for before the rows are drawn again. `nameOf(row)` names a row in the
         * announcements of a pointer drop (default: its name, SKU or id).
         */
        function reorderer({ cards, rows, collection, status: listStatus, help: reorderHelp, nameOf }) {
            const identityKey = collection.identityKey ?? 'id';
            const scroller = root.closest('main');
            const toolbar = root.closest('[data-product-editor]')?.querySelector('[data-product-toolbar]');
            const gridReorder = window.hyvaAdminProductGridReorder;
            let draggedCard = null;
            let dropTarget = null;
            let pointerDrag = null;
            let dragPoint = null;
            let scrollFrame = 0;
            // A row picked up from the keyboard: where it started, so Escape can put it back.
            let lifted = null;

            // The drop line sits on the side of the target where the dragged row will land.
            function markDropTarget(target) {
                const children = [...cards.children];
                const side = target && draggedCard
                    ? (children.indexOf(draggedCard) < children.indexOf(target) ? 'after' : 'before') : '';
                if (target === dropTarget && (!target || target.dataset.collectionDrop === side)) return;
                dropTarget?.removeAttribute('data-collection-drop');
                dropTarget = target;
                dropTarget?.setAttribute('data-collection-drop', side);
            }

            function startDrag(card) {
                draggedCard = card;
                card.setAttribute('data-collection-dragging', '');
                scroller?.addEventListener('scroll', refreshDropTarget, { passive: true });
                document.addEventListener('keydown', cancelDrag);
            }

            function resetDrag() {
                cancelAnimationFrame(scrollFrame);
                scrollFrame = 0;
                scroller?.removeEventListener('scroll', refreshDropTarget);
                document.removeEventListener('keydown', cancelDrag);
                draggedCard?.removeAttribute('data-collection-dragging');
                markDropTarget(null);
                draggedCard = pointerDrag = dragPoint = null;
            }

            function cancelDrag(event) {
                if (event.key !== 'Escape' || !pointerDrag) return;
                event.preventDefault();
                const { id, card } = pointerDrag;
                resetDrag();
                if (cards.hasPointerCapture(id)) cards.releasePointerCapture(id);
                card.querySelector('[data-collection-handle]')?.focus({ preventScroll: true });
            }

            function dropCard() {
                const source = [...cards.children].indexOf(draggedCard);
                const destination = [...cards.children].indexOf(dropTarget);
                resetDrag();
                if (source < 0 || destination < 0) return;
                const row = rows[source];
                moveCard(source, destination, nameOf?.(row) || row.name || row.sku || ('#' + row[identityKey]),
                    { preventScroll: true });
            }

            function moveCard(source, destination, name, { focus = '[data-collection-handle]', preventScroll = false } = {}) {
                if (source === destination || source < 0 || destination < 0 || destination >= rows.length) return;
                const selected = cards.children[source];
                const target = cards.children[destination];
                const affected = [...cards.children]
                    .slice(Math.min(source, destination), Math.max(source, destination) + 1)
                    .filter(card => !card.hidden);
                gridReorder.animateMove(affected, () => {
                    if (source < destination) target.after(selected);
                    else target.before(selected);
                });
                rows.splice(destination, 0, rows.splice(source, 1)[0]);
                orderRows(collection, rows);
                changed();
                const next = selected.querySelector(focus);
                (next && !next.disabled ? next : selected.querySelector('[data-collection-handle]'))?.focus({ preventScroll });
                announceOrder(labels.moved, name, selected);
            }

            function announceOrder(label, name, card) {
                const visible = [...cards.children].filter(candidate => !candidate.hidden);
                listStatus.textContent = label.replace('%1', name)
                    .replace('%2', visible.indexOf(card) + 1).replace('%3', visible.length);
            }

            // Moves a row past its visible neighbours: -1 / 1 for one step, -Infinity / Infinity for first / last.
            function moveBy(card, row, name, offset) {
                const visible = [...cards.children].filter(candidate => !candidate.hidden);
                const index = visible.indexOf(card);
                const destination = Number.isFinite(offset) ? visible[index + offset] : offset < 0 ? visible[0] : visible.at(-1);
                if (destination && destination !== card) {
                    moveCard(rows.indexOf(row), [...cards.children].indexOf(destination), name);
                }
            }

            function lift(card, row, name) {
                drop(false);
                lifted = { card, row, name, from: rows.indexOf(row) };
                card.setAttribute('data-collection-lifted', '');
                announceOrder(labels.lifted, name, card);
            }

            function drop(announce = true) {
                if (!lifted) return;
                const { card, name } = lifted;
                lifted = null;
                card.removeAttribute('data-collection-lifted');
                if (announce) announceOrder(labels.dropped, name, card);
            }

            function cancelLift() {
                if (!lifted) return;
                const { card, row, name, from } = lifted;
                const index = rows.indexOf(row);
                if (index !== from && from >= 0 && from < rows.length) moveCard(index, from, name);
                drop(false);
                announceOrder(labels.cancelled, name, card);
            }

            function hitTest(x, y) {
                const visible = [...cards.children].filter(card => !card.hidden);
                markDropTarget(gridReorder.findTarget(cards, visible, draggedCard, x, y));
            }

            function refreshDropTarget() {
                if (dragPoint) hitTest(dragPoint.x, dragPoint.y);
            }

            function scrollDuringDrag() {
                scrollFrame = 0;
                if (!dragPoint) return;
                const { x, y } = dragPoint;
                if (gridReorder.scroll(scroller, cards, toolbar, x, y)) {
                    hitTest(x, y);
                    scrollFrame = requestAnimationFrame(scrollDuringDrag);
                }
            }

            function trackDrag(event) {
                dragPoint = { x: event.clientX, y: event.clientY };
                hitTest(dragPoint.x, dragPoint.y);
                if (scroller && !scrollFrame) scrollFrame = requestAnimationFrame(scrollDuringDrag);
            }

            function enableDrag() {
                cards.addEventListener('pointerdown', event => {
                    if (!event.isPrimary || event.button !== 0 || pointerDrag) return;
                    const source = event.target.closest('[data-collection-handle]');
                    const card = source?.closest('[data-collection-product]');
                    if (card?.parentElement !== cards) return;
                    drop(false);
                    pointerDrag = { id: event.pointerId, card, x: event.clientX, y: event.clientY };
                    cards.setPointerCapture(event.pointerId);
                });
                cards.addEventListener('pointermove', event => {
                    if (pointerDrag?.id !== event.pointerId) return;
                    if (!draggedCard) {
                        if (Math.hypot(event.clientX - pointerDrag.x, event.clientY - pointerDrag.y) < 6) return;
                        startDrag(pointerDrag.card);
                    }
                    trackDrag(event);
                });
                cards.addEventListener('pointerup', event => {
                    if (pointerDrag?.id !== event.pointerId) return;
                    if (draggedCard) hitTest(event.clientX, event.clientY);
                    dropCard();
                });
                cards.addEventListener('lostpointercapture', event => {
                    if (pointerDrag?.id === event.pointerId) resetDrag();
                });
            }

            // The grab handle: drag it, or from the keyboard press Space (or Enter) to pick the row up, move it with
            // the arrow keys, Home and End, and press Space again to drop it or Escape to put it back. The arrow keys
            // also move a row that is not picked up.
            function handle(card, row, name) {
                const grip = make('button', classes.rowHandle);
                grip.type = 'button';
                grip.append(icon('grip'));
                grip.dataset.collectionHandle = '';
                // No hover tooltip: it would take the first Escape that should cancel a keyboard move.
                grip.setAttribute('aria-label', labels.reorder.replace('%1', name));
                grip.setAttribute('aria-describedby', reorderHelp.id);
                grip.setAttribute('aria-keyshortcuts', 'Space Enter ArrowUp ArrowDown Home End Escape');
                grip.addEventListener('keydown', event => {
                    if (event.altKey || event.ctrlKey || event.metaKey) return;
                    const key = event.key;
                    if (key === ' ' || key === 'Enter') {
                        event.preventDefault();
                        if (lifted?.card === card) drop();
                        else lift(card, row, name);
                    } else if (key === 'Escape' && lifted?.card === card) {
                        event.preventDefault();
                        event.stopPropagation();
                        cancelLift();
                    } else if (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(key)) {
                        event.preventDefault();
                        const rtl = getComputedStyle(cards).direction === 'rtl';
                        const earlier = key === 'ArrowUp' || key === (rtl ? 'ArrowRight' : 'ArrowLeft');
                        moveBy(card, row, name, key === 'Home' ? -Infinity : key === 'End' ? Infinity : earlier ? -1 : 1);
                    }
                });
                // Moving a row re-inserts it, which can blur the handle for a moment; a lifted row drops only when
                // focus has really gone elsewhere.
                grip.addEventListener('blur', () => setTimeout(() => {
                    if (lifted?.card === card && document.activeElement !== grip) drop(false);
                }));
                return grip;
            }

            enableDrag();
            return {
                handle,
                reset() {
                    resetDrag();
                    lifted = null;
                },
            };
        }

        // A list of the collection's rows: the kind's own when it draws one, otherwise the generic list.
        function list(collection, rows, parentReadonly = false, parent = null) {
            const readonly = Boolean(parentReadonly || collection.readonly);
            return kind.list?.(api, collection, rows, { readonly, parentReadonly, parent })
                ?? genericList(collection, rows, parentReadonly, parent);
        }

        function genericList(collection, rows, parentReadonly = false, parent = null) {
            const readonly = parentReadonly || collection.readonly;
            const reorder = collection.linkRows && !readonly && collection.orderKey && collection.reorder !== false;
            const identityKey = collection.identityKey ?? 'id';
            const attributes = collection.linkAttributes && form.elements.namedItem(collection.linkAttributes);
            const reachability = collection.reachability;
            const linkedInputs = reachability && new Map(Object.entries(reachability.inputs));
            let checkingLinks;
            const isParent = condition => condition?.values.includes(string(read(parent, condition.path)));
            const single = collection.fields.find(field => field.singleUnless && !isParent(field.singleUnless));
            const defaultControls = new Map();
            const missingFiles = new WeakMap(Object.entries(collection.missingFiles ?? {}).map(([index, entries]) =>
                [rows[index], entries]));
            const section = make('div', classes.section);
            if (collection.label) section.append(make('h3', classes.heading, collection.label));
            if (collection.description) section.append(make('p', classes.help, collection.description));
            // A row editor needs its columns and a grid for their number; otherwise its rows fall back to cards.
            const columns = !collection.linkRows && collection.layout === 'table' && Array.isArray(collection.columns)
                && classes['tableColumns' + collection.columns.length] ? collection.columns : null;
            const cards = make(collection.linkRows ? 'ol' : 'div', collection.linkRows ? classes.productRows
                : columns ? classes.table + ' ' + classes['tableColumns' + columns.length] : classes.list);
            if (collection.linkRows && collection.label) cards.setAttribute('aria-label', collection.label);
            if (columns) {
                const frame = make('div', classes.tableFrame);
                frame.append(cards);
                section.append(frame);
            } else {
                section.append(cards);
            }
            const empty = collection.empty && make('p', columns ? classes.tableEmpty : classes.help, collection.empty);
            if (empty) section.append(empty);
            const linkStatus = reachability && make('p', classes.help);
            if (linkStatus) {
                linkStatus.setAttribute('role', 'status');
                section.prepend(linkStatus);
            }
            const listStatus = make('p', 'sr-only');
            listStatus.setAttribute('role', 'status');
            if (collection.linkRows && !readonly) section.append(listStatus);
            const reorderHelp = reorder && make('p', 'sr-only', labels.reorderHelp);
            if (reorderHelp) {
                reorderHelp.id = 'product-collection-' + root.dataset.collectionId + '-help-' + (++sequence);
                section.append(reorderHelp);
            }
            const actions = make('div', classes.actions);
            const sorter = reorder && reorderer({ cards, rows, collection, status: listStatus, help: reorderHelp });
            const add = () => {
                const entry = { ...collection.defaults };
                for (const field of collection.fields) {
                    if (field.type === 'collection') write(entry, field.path, []);
                    else if (field.default !== null) write(entry, field.path, field.default);
                }
                rows.push(entry);
                orderRows(collection, rows);
                render();
                changed();
                cards.lastElementChild?.querySelector('input:not([type="hidden"]), select')?.focus();
            };
            if (!readonly && !collection.linkRows) {
                const addButton = button(collection.add, classes.button, add);
                if (columns) {
                    const plus = icon('plus');
                    plus.setAttribute('class', classes.addIcon);
                    addButton.prepend(plus);
                }
                actions.append(addButton);
            }
            if (!readonly && collection.picker) {
                const choose = button(collection.picker.label, classes.button, () => {
                    openPicker(collection, rows, () => {
                        render();
                        changed();
                    }, choose);
                });
                actions.append(choose);
            }
            if (actions.childNodes.length) section.append(actions);


            function metaItem(meta, label, value, visibleLabel = false) {
                if (meta.childElementCount) {
                    const separator = make('span', classes.rowMetaSeparator, '·');
                    separator.setAttribute('aria-hidden', 'true');
                    meta.append(separator);
                }
                const item = make('span', classes.rowMetaItem);
                const key = make('span', visibleLabel ? classes.rowMetaKey : 'sr-only', label + ':');
                const text = make('span', 'truncate', value);
                text.title = value;
                item.append(key, text);
                meta.append(item);
            }

            function linkCard(row) {
                const name = row.name || row.sku || ('#' + row[identityKey]);
                const card = make('li', classes.productRow);
                card.dataset.collectionProduct = string(row[identityKey]);
                card.dataset.productField = '';
                card.dataset.productFieldCode = collection.name;
                const identity = make('div', classes.rowIdentity);
                const settings = make('div', classes.rowFields);
                const readout = make('div', classes.rowReadout);
                readout.dataset.productReadout = '';
                readout.tabIndex = -1;
                const title = make('span', classes.productName, name);
                title.title = name;
                readout.append(title);
                // SKU, price, status and the like read as one quiet line under the name.
                const meta = make('span', classes.rowMeta);
                if (row.sku) metaItem(meta, labels.sku, string(row.sku));
                for (const field of collection.summary ?? []) {
                    const value = read(row, field.path);
                    if ((typeof value !== 'string' && typeof value !== 'number') || value === '') continue;
                    metaItem(meta, field.label, string(value));
                }
                for (const option of attributes?.selectedOptions ?? []) {
                    const value = read(row, option.value) ?? linkedInputs?.get(string(row[identityKey]))?.labels?.[option.value];
                    if ((typeof value !== 'string' && typeof value !== 'number') || value === '') continue;
                    metaItem(meta, option.textContent.trim(), string(value), true);
                }
                if (meta.hasChildNodes()) readout.append(meta);
                if (linkStatus) {
                    const status = make('p', classes.help);
                    status.dataset.linkReachability = '';
                    status.hidden = true;
                    readout.append(status);
                }
                const sources = sourceReadout(row.quantity_per_source, collection.quantityPerSource);
                if (sources) readout.append(sources);
                identity.append(readout);
                for (const definition of collection.fields) {
                    const field = definition.integerFrom
                        ? { ...definition, integer: string(read(row, definition.integerFrom)) !== '0' }
                        : definition;
                    if (isParent(field.clearWhenParent)) {
                        write(row, field.path, field.values.false);
                        continue;
                    }
                    const { wrapper, input } = control(field, read(row, field.path), value => {
                        write(row, field.path, value);
                        if (definition === single && value === field.values.true) {
                            for (const [other, otherInput] of defaultControls) {
                                if (other === row) continue;
                                write(other, field.path, field.values.false);
                                otherInput.checked = false;
                            }
                        }
                        sync();
                    }, '', true);
                    if (definition === single) defaultControls.set(row, input);
                    input.disabled = Boolean(readonly || field.disabled);
                    if (field.showWhenUnchecked) {
                        const trigger = checkbox(field.showWhenUnchecked);
                        const refresh = () => {
                            wrapper.hidden = Boolean(trigger?.checked);
                            wrapper.dataset.productConditionMet = String(!wrapper.hidden);
                            input.disabled = wrapper.hidden || Boolean(readonly || field.disabled);
                        };
                        refresh();
                        enableChecks.add(() => {
                            if (!input.isConnected) return false;
                            refresh();
                            return true;
                        });
                    }
                    settings.append(wrapper);
                }
                if (reorder && rows.length > 1 && !readonly) card.append(sorter.handle(card, row, name));
                const main = make('div', classes.rowMain);
                main.append(identity);
                if (settings.childElementCount) main.append(settings);
                card.append(thumbnail(row.thumbnail), main);
                if (!readonly) {
                    const remove = button('', classes.rowRemove, () => {
                        const index = rows.indexOf(row);
                        if (index < 0) return;
                        rows.splice(index, 1);
                        orderRows(collection, rows);
                        render();
                        changed();
                        const next = cards.children[Math.min(index, rows.length - 1)];
                        const target = next?.hidden ? cards.querySelector('li:not([hidden])') : next;
                        const fallback = section.closest('[hidden]')
                            ? form.closest('[data-product-editor]')?.querySelector('[data-product-search]')
                            : actions.querySelector('button');
                        (target?.querySelector('[data-collection-remove]') || fallback)?.focus();
                        listStatus.textContent = labels.removed?.replace('%1', name) ?? '';
                    });
                    remove.append(icon('remove'));
                    remove.setAttribute('aria-label', labels.removeProduct.replace('%1', name));
                    remove.dataset.adminTooltip = '';
                    remove.dataset.collectionRemove = '';
                    const tools = make('div', classes.rowActions);
                    tools.append(remove);
                    card.append(tools);
                }
                return card;
            }

            function render() {
                sorter?.reset();
                pickers(cards, 'unmounting');
                cards.replaceChildren();
                draw();
                pickers(cards, 'mounted');
            }

            function draw() {
                if (empty) empty.hidden = rows.length > 0;
                if (collection.linkRows) cards.hidden = !rows.length;
                if (collection.linkRows) {
                    defaultControls.clear();
                    if (linkedInputs) {
                        for (const row of rows) {
                            const id = string(row[identityKey]);
                            if (row.reachability && !linkedInputs.has(id)) linkedInputs.set(id, row.reachability);
                        }
                    }
                    if (single) {
                        const first = rows.find(row => string(read(row, single.path)) === string(single.values.true));
                        for (const row of rows) {
                            if (row !== first) write(row, single.path, single.values.false);
                        }
                    }
                    cards.append(...rows.map(linkCard));
                    if (linkStatus) checkLinks();
                    return;
                }
                const visible = rows.map((row, index) => index).filter(index =>
                    !collection.delete || string(rows[index][collection.delete]) !== collection.deleteValue);
                if (columns) {
                    cards.hidden = !visible.length;
                    // Visual headings only: every control keeps its own label, shown when the rows stack.
                    const head = make('div', classes.tableHead);
                    head.setAttribute('aria-hidden', 'true');
                    head.append(...columns.map(column => make('span', 'truncate', column.label)), make('span'));
                    if (visible.length) cards.append(head);
                }
                visible.forEach((index, position) => {
                    const row = rows[index];

                    const card = make('div', columns ? classes.tableRow : classes.card);
                    const body = columns ? card : make('div', classes.row);
                    const cells = new Map();
                    for (const column of columns ?? []) {
                        const cell = make('div', classes.tableCell);
                        for (const path of column.paths) cells.set(path, cell);
                        card.append(cell);
                    }
                    if (columns) {
                        card.setAttribute('role', 'group');
                        card.setAttribute('aria-label', labels.tableRow.replace('%1', String(position + 1)));
                    }
                    // Nested lists (an option's products or values) span the card under its fields and actions.
                    const nestedLists = [];
                    const refreshControls = [];
                    for (const field of collection.fields) {
                        if (field.type === 'collection') {
                            let children = read(row, field.path);
                            if (!Array.isArray(children)) {
                                children = [];
                                write(row, field.path, children);
                            }
                            const display = () => {
                                const nested = list(field.collection, children, readonly, row);
                                nested.classList.add(classes.wide);
                                return nested;
                            };
                            const refreshOn = field.collection.refreshOnParent;
                            let previous = refreshOn && read(row, refreshOn);
                            let nested = display();
                            refreshControls.push(() => {
                                const current = refreshOn && read(row, refreshOn);
                                if (previous !== current) {
                                    const next = display();
                                    pickers(nested, 'unmounting');
                                    nested.replaceWith(next);
                                    pickers(next, 'mounted');
                                    nested = next;
                                    previous = current;
                                    refreshDependencies();
                                }
                                const hidden = !showField(field, row);
                                nested.hidden = hidden;
                                // A type-specific values grid must not block validation when hidden.
                                if (field.showWhen) {
                                    nested.querySelectorAll('input,select,textarea').forEach(input => {
                                        input.disabled = hidden || readonly;
                                    });
                                }
                            });
                            nestedLists.push(() => nested);
                            continue;
                        }
                        const currentValue = read(row, field.path);
                        const missing = missingFiles.get(row);
                        const { wrapper, input, prefix } = control(field, currentValue, value => {
                            write(row, field.path, value);
                            if (missing) delete missing[field.path];
                            refreshControls.forEach(refresh => refresh());
                            sync();
                        }, missing?.[field.path]);
                        // A price shows the currency of the website its row is for.
                        if (prefix && field.prefixes) {
                            refreshControls.push(() => {
                                prefix.textContent = field.prefixes[string(row.website_id)] ?? field.prefix ?? '';
                                prefix.hidden = !prefix.textContent;
                                input.classList.toggle(classes.inputPrefixed, !prefix.hidden);
                            });
                        }
                        if (!readonly && (currentValue === undefined || (currentValue === null && field.type === 'select'))) {
                            const initial = field.type === 'checkbox' ? field.values[input.checked ? 'true' : 'false'] : input.value;
                            if (initial !== '') write(row, field.path, initial);
                        }
                        refreshControls.push(() => {
                            wrapper.hidden = !showField(field, row);
                            wrapper.dataset.productConditionMet = String(!wrapper.hidden);
                            input.disabled = wrapper.hidden || readonly || field.disabled || !fieldEnabled(field);
                        });
                        if (field.enableWhen) {
                            enableChecks.add(() => {
                                if (input.isConnected) {
                                    input.disabled = wrapper.hidden || readonly || field.disabled || !fieldEnabled(field);
                                }
                                return input.isConnected;
                            });
                        }
                        // A field outside the columns joins the first cell, so the row keeps its grid.
                        (cells.get(field.path) ?? (columns ? card.firstElementChild : body)).append(wrapper);
                    }
                    refreshControls.forEach(refresh => refresh());
                    if (body !== card) card.append(body);
                    if (!readonly || columns) {
                        const controls = make('div', columns ? classes.tableActions
                            : classes.cardActions ?? classes.actions);
                        card.append(controls);
                    }
                    if (!readonly) {
                        const controls = card.lastElementChild;
                        if (collection.orderKey && visible.length > 1) {
                            const move = direction => {
                                const next = position + direction;
                                if (next < 0 || next >= visible.length) return;
                                const destination = visible[next];
                                [rows[index], rows[destination]] = [rows[destination], rows[index]];
                                orderRows(collection, rows);
                                render();
                                changed();
                                cards.children[next + (columns ? 1 : 0)]?.querySelector(
                                    direction < 0 ? '[data-collection-up]' : '[data-collection-down]'
                                )?.focus();
                            };
                            const up = button('', classes.icon, () => move(-1));
                            up.append(icon('chevron-up'));
                            const down = button('', classes.icon, () => move(1));
                            down.append(icon('chevron-down'));
                            up.dataset.adminTooltip = '';
                            down.dataset.adminTooltip = '';
                            up.setAttribute('aria-label', labels.up);
                            down.setAttribute('aria-label', labels.down);
                            up.dataset.collectionUp = '';
                            down.dataset.collectionDown = '';
                            up.disabled = position === 0;
                            down.disabled = position === visible.length - 1;
                            controls.append(up, down);
                        }
                        const remove = button('', classes.icon + ' hover:text-danger', () => {
                            deleteRow(collection, row, rows, index);
                            orderRows(collection, rows);
                            render();
                            changed();
                            actions.querySelector('button')?.focus();
                        });
                        remove.append(icon('remove'));
                        remove.setAttribute('aria-label', collection.remove.replace('%1', String(position + 1)).trim());
                        remove.dataset.adminTooltip = '';
                        controls.append(remove);
                    }
                    card.append(...nestedLists.map(current => current()));
                    cards.append(card);
                });
            }

            function editedProduct(codes) {
                if (reachability.store) return linkedInputs.get('\0edited-product\0');
                const value = (code, fallback) => {
                    const name = CSS.escape(`product[${code}]`);
                    const field = form.querySelector(`[name="${name}"]:not([type="hidden"])`)
                        ?? form.elements.namedItem(`product[${code}]`);
                    return field?.type === 'checkbox' ? (field.checked ? field.value : '0') : field?.value ?? fallback;
                };
                const websiteControls = form.querySelectorAll('input[type="checkbox"][name="product[website_ids][]"]');
                const hasWebsite = websiteControls.length
                    ? Array.from(websiteControls).some(input => input.checked) : reachability.websites.length > 0;
                const reason = string(value('status', reachability.status)) !== '1' ? 'disabled'
                    : string(value('visibility', reachability.visibility)) === '1' ? 'not_visible'
                    : !hasWebsite ? 'no_website' : null;
                return { ids: Object.fromEntries(codes.map(code => [code, value(code, '')])), eligible: !reason,
                    ineligibleReason: reason };
            }

            function showLinkStatuses(ids, codes) {
                const members = ids.map(id => [id, linkedInputs.get(id)]);
                if (reachability.product) members.push([string(reachability.product), editedProduct(codes)]);
                const states = new Map();
                const groups = new Map();
                const complete = members.every(([, input]) => input && codes.every(code => Object.hasOwn(input.ids, code)));
                if (complete) {
                    for (const [id, input] of members) {
                        if (!input.eligible) {
                            states.set(id, labels.linkIneligible[input.ineligibleReason]);
                        } else if (codes.length) {
                            const key = JSON.stringify(codes.map(code => string(input.ids[code])));
                            if (!groups.has(key)) groups.set(key, []);
                            groups.get(key).push(id);
                        }
                    }
                    for (const ids of groups.values()) {
                        if (ids.length < 2) continue;
                        const preferred = ids.reduce((lowest, id) => Number(id) < Number(lowest) ? id : lowest);
                        for (const id of ids) states.set(id, id === preferred ? labels.linkPreferred : labels.linkHidden);
                    }
                }
                linkStatus.textContent = complete ? '' : labels.linkIncomplete;
                linkStatus.hidden = complete;
                for (const card of cards.children) {
                    const status = card.querySelector('[data-link-reachability]');
                    status.textContent = states.get(card.dataset.collectionProduct) ?? '';
                    status.hidden = !status.textContent;
                }
            }

            async function checkLinks() {
                checkingLinks?.abort();
                const ids = rows.map(row => string(row[identityKey])).filter(id => /^\d+$/.test(id));
                const codes = Array.from(attributes?.selectedOptions ?? [], option => option.value);
                const missing = ids.filter(id => !linkedInputs.has(id)
                    || codes.some(code => !Object.hasOwn(linkedInputs.get(id).ids, code)));
                if (!missing.length || !reachability.url) {
                    showLinkStatuses(ids, codes);
                    return;
                }
                const request = new AbortController();
                checkingLinks = request;
                try {
                    for (let offset = 0; offset < missing.length; offset += 500) {
                        const body = new URLSearchParams({ form_key: form.elements.namedItem('form_key').value });
                        for (const id of missing.slice(offset, offset + 500)) body.append('product_ids[]', id);
                        const { inputs } = await window.hyvaAdminUtils.post(reachability.url, body, {
                            signal: request.signal, timeout: 0,
                        });
                        for (const [id, input] of Object.entries(inputs)) linkedInputs.set(id, input);
                    }
                } catch {
                    if (request.signal.aborted) return;
                }
                if (!request.signal.aborted) showLinkStatuses(ids, codes);
            }

            attributes?.addEventListener('change', render);
            if (reachability?.product && !reachability.store) {
                form.addEventListener('change', event => {
                    const name = event.target.name;
                    if (['product[status]', 'product[visibility]', 'product[website_ids][]'].includes(name)
                        || Array.from(attributes?.selectedOptions ?? [], option => `product[${option.value}]`).includes(name)) {
                        checkLinks();
                    }
                });
            }
            render();
            return section;
        }

        // A product from the collection's picker listing as a row of the collection.
        function rowFromItem(collection, item) {
            const picker = collection.picker;
            const identityKey = collection.identityKey ?? 'id';
            const row = Object.fromEntries(Object.entries(picker.map ?? {}).map(([to, from]) => [to, item[from]]));
            row[identityKey] = item.entity_id;
            row.name = item.name;
            row.sku = item.sku;
            row.thumbnail = row.thumbnail ?? item.thumbnail_src;
            if (collection.reachability && item.reachability) row.reachability = item.reachability;
            // A link row also says where the product is edited and whether it is enabled and in stock, as
            // LinkedProductDetails does for the saved rows. Only id, position and the row's fields are posted.
            if (collection.linkRows && !collection.postFields) {
                row.url ??= item.thumbnail_link;
                row.enabled ??= item.status === undefined ? undefined : string(item.status) === '1';
                row.inStock ??= item.is_in_stock === undefined || item.is_in_stock === null
                    ? null : string(item.is_in_stock) === '1';
            }
            for (const field of collection.fields) {
                if (field.default !== null && read(row, field.path) === undefined) {
                    write(row, field.path, field.default);
                }
            }
            return row;
        }

        // The collection's picker listing, as the product selector and Manage products read it. Magento sends
        // these form values to the listing; they are read live so the listing follows edits.
        function pickerSource(collection) {
            const picker = collection.picker;
            const params = () => {
                const values = {
                    current_product_id: picker.product,
                    current_store_id: picker.store,
                    current_group_id: picker.group || undefined,
                };
                for (const param of picker.params ?? []) {
                    const control = param.field
                        && (form.elements.namedItem(param.field + '[]') ?? form.elements.namedItem(param.field));
                    const value = control instanceof HTMLSelectElement
                        ? Array.from(control.selectedOptions, option => option.value).join(',')
                        : control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement ? control.value : param.value;
                    if (value) values[param.name] = value;
                }
                if (picker.linked) {
                    const name = picker.attributeField ?? 'product[link_attributes][]';
                    const attributes = Array.from(form.elements.namedItem(name)?.selectedOptions ?? [], option => option.value).join(',');
                    if (attributes) values.link_attributes = attributes;
                }
                return values;
            };
            return { url: picker.url, namespace: picker.namespace, params };
        }

        async function openPicker(collection, rows, afterSelect, opener) {
            const picker = collection.picker;
            const identityKey = collection.identityKey ?? 'id';
            const selector = await productSelector();
            if (!selector) {
                announce(labels.openFailed);
                return;
            }

            function appendProduct(item) {
                if (picker.importOptions) {
                    for (const option of array(item.options)) {
                        const copy = structuredClone(option);
                        for (const key of ['option_id', 'product_id', 'option_title_id', 'option_price_id']) delete copy[key];
                        for (const value of array(copy.values)) {
                            for (const key of ['option_id', 'option_type_id', 'option_type_title_id', 'option_type_price_id']) delete value[key];
                        }
                        rows.push(copy);
                    }
                } else {
                    rows.push(rowFromItem(collection, item));
                }
            }

            let items;
            try {
                items = await selector.open({
                    title: picker.label,
                    description: picker.description,
                    confirmLabel: picker.submitLabel || undefined,
                    multiple: Boolean(picker.submitLabel),
                    source: pickerSource(collection),
                    added: picker.importOptions ? [] : rows.map(row => string(row[identityKey])),
                    include: item => Number(item.entity_id) > 0,
                    opener,
                });
            } catch {
                announce(labels.openFailed);
                return;
            }
            if (!items?.length) return;
            for (const item of items) appendProduct(item);
            orderRows(collection, rows);
            afterSelect();
        }

        // What a kind's script may use. See docs/form-extensions.md "Add or restyle a product collection kind".
        const api = {
            root, form, config, classes, labels, target,
            make, button, read, write, string, icon, array,
            control, thumbnail, sourceReadout, pickers, announce, changed, sync, refreshDependencies,
            orderRows, deleteRow, openPicker, reorderer, genericList, list,
            productSelector, pickerSource, rowFromItem, priceValue,
            productName, productUrl, productText, productActions, removeButton,
            nextId: name => 'product-collection-' + root.dataset.collectionId + '-' + name + '-' + (++sequence),
        };
        extension = kind.setup?.(api) ?? {};

        const controls = extension.container ?? target;
        for (const field of config.fields) {
            const input = control(field, field.value, value => {
                field.value = value;
                refreshDependencies();
                sync();
            });
            controls.append(input.wrapper);
        }
        for (const collection of config.collections) {
            const section = list(collection, collection.rows);
            if (!collection.disabledWhenChecked) {
                controls.append(section);
                continue;
            }
            const fieldset = make('fieldset', classes.fieldset);
            const notice = make('p', classes.help, collection.disabledMessage);
            fieldset.append(section);
            const refresh = () => {
                const unavailable = Boolean(locked(collection));
                fieldset.hidden = fieldset.disabled = unavailable;
                notice.hidden = !unavailable;
                return true;
            };
            refresh();
            enableChecks.add(refresh);
            controls.append(notice, fieldset);
        }
        extension.ready?.();
        sync();
        pickers(target, 'mounted');
        form.addEventListener('change', event => {
            if (event.target.type === 'checkbox' && !target.contains(event.target)) {
                refreshDependencies();
                if (config.collections.some(collection => collection.disabledWhenChecked === event.target.name)) sync();
            }
        });

        form.addEventListener('submit', event => {
            let message = uploads ? labels.uploading : '';
            if (!message) {
                for (const collection of config.collections) {
                    if (locked(collection)) continue;
                    const incomplete = collection.rows.find(row => (
                        (!collection.delete || string(row[collection.delete]) !== collection.deleteValue)
                        && collection.fields.some(field => field.type === 'collection' && showField(field, row)
                            && !array(read(row, field.path)).some(value =>
                                string(value[field.collection.delete]) !== field.collection.deleteValue))
                    ));
                    if (incomplete) {
                        message = labels.choiceRows.replace('%1', incomplete.title || collection.label);
                        break;
                    }
                }
            }
            announce(message);
            if (message) {
                event.preventDefault();
                event.stopImmediatePropagation();
                error.focus();
            }
        }, true);
    }

    // Start once every deferred script has run, so the kinds' scripts (printed by their partials) are registered.
    const start = () => document.querySelectorAll('[data-product-collection]').forEach(init);
    if (document.readyState === 'complete') {
        start();
    } else {
        document.addEventListener('DOMContentLoaded', start, { once: true });
        window.addEventListener('load', start, { once: true });
    }
})();
