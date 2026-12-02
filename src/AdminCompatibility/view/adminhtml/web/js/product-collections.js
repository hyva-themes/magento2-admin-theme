/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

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
    const childName = (name, key) => key.split('.').reduce((result, part) => result + '[' + part + ']', name);
    const string = value => typeof value === 'boolean' ? String(Number(value)) : String(value ?? '');
    const make = (tag, className, label) => {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (label) element.textContent = label;
        return element;
    };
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

    function init(root) {
        const form = root.closest('form');
        if (!form) return;

        const config = JSON.parse(root.dataset.collectionSpec);
        const classes = JSON.parse(root.dataset.collectionClasses);
        const labels = JSON.parse(root.dataset.collectionLabels);
        const icons = new Map([...root.querySelectorAll('template[data-collection-icon]')]
            .map(template => [template.dataset.collectionIcon, template.content.firstElementChild]));
        const icon = name => icons.get(name)?.cloneNode(true) ?? make('span');
        const target = root.querySelector('[data-collection-controls]');
        const payload = root.querySelector('[data-collection-payload]');
        const error = root.querySelector('[data-collection-error]');
        let sequence = 0;
        let uploads = 0;
        let downloadFlag = config.downloadable?.control;
        let downloadPanel;
        let downloadMessage;
        let renderWeight;
        const weightField = form.elements.namedItem('product[product_has_weight]');
        const enableChecks = new Set();
        const checkbox = name => form.querySelector('input[type="checkbox"][name="' + CSS.escape(name) + '"]');
        const locked = collection => collection.disabledWhenChecked && checkbox(collection.disabledWhenChecked)?.checked;

        function hasWeight() {
            return weightField ? weightField.value === '1' : config.downloadable?.hasWeight;
        }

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
            if (downloadFlag && (!hasWeight() || downloadFlag.value === '1')) {
                appendPayload(hidden, downloadFlag.name, downloadFlag.value);
            }
            if (!downloadFlag || downloadFlag.value === '1') {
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
                    const response = await fetch(field.uploadUrl, {
                        method: 'POST', mode: 'same-origin', redirect: 'error', body: data
                    });
                    const file = await response.json();
                    if (!response.ok || file.error || !file.file || (missing && file[draft?.field] !== true)) {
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

        function control(field, value, update, missing = '') {
            const wrapper = make('div', classes.item);
            wrapper.dataset.productField = '';
            wrapper.dataset.productFieldCode = field.path;
            const label = make('label', classes.label, field.label);
            const initial = value ?? field.default;
            let input, content, status;
            if (field.type === 'fileUploader') {
                ({ input, wrapper: content, status } = uploadControl(field, initial, update, missing));
            } else if (field.type === 'select') {
                input = make('select', classes.input);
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
                input = make('input', field.type === 'checkbox' ? 'peer sr-only' : classes.input);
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
                input.addEventListener('input', change);
            }
            label.htmlFor = input.id;
            wrapper.append(label, content || input);
            if (field.notice) wrapper.append(make('p', classes.help, field.notice));
            return { wrapper, input };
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

        function thumbnail(value, draggable = false) {
            const dragClass = draggable ? (classes.thumbnailDrag ?? 'touch-none cursor-grab select-none') : '';
            const preview = make('span', classes.thumbnail + (dragClass ? ' ' + dragClass : ''));
            preview.setAttribute('aria-hidden', 'true');
            if (draggable) preview.dataset.collectionThumbnailDrag = '';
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

        function list(collection, rows, parentReadonly = false, parent = null) {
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
            const cards = make(collection.linkRows ? 'ol' : 'div', collection.linkRows ? classes.productCards : classes.list);
            if (collection.linkRows && collection.label) cards.setAttribute('aria-label', collection.label);
            section.append(cards);
            const empty = collection.empty && make('p', classes.help, collection.empty);
            if (empty) section.append(empty);
            const linkStatus = reachability && make('p', classes.help);
            if (linkStatus) {
                linkStatus.setAttribute('role', 'status');
                section.prepend(linkStatus);
            }
            const listStatus = make('p', 'sr-only');
            listStatus.setAttribute('role', 'status');
            if (collection.linkRows && !readonly) section.append(listStatus);
            const actions = make('div', classes.actions);
            const scroller = root.closest('main');
            const toolbar = root.closest('[data-product-editor]')?.querySelector('[data-product-toolbar]');
            const gridReorder = window.hyvaAdminProductGridReorder;
            let draggedCard = null;
            let dropTarget = null;
            let pointerDrag = null;
            let dragPoint = null;
            let scrollFrame = 0;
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
            if (!readonly && !collection.linkRows) actions.append(button(collection.add, classes.button, add));
            if (!readonly && collection.picker) {
                actions.append(button(collection.picker.label, classes.button, () => {
                    openPicker(collection, rows, () => {
                        render();
                        changed();
                    });
                }));
            }
            if (actions.childNodes.length) section.append(actions);

            function markDropTarget(target) {
                if (target === dropTarget) return;
                dropTarget?.removeAttribute('data-collection-drop-target');
                dropTarget = target;
                dropTarget?.setAttribute('data-collection-drop-target', '');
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
                moveCard(source, destination, row.name || row.sku || ('#' + row[identityKey]), { preventScroll: true });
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
                updateOrderButtons();
                const next = selected.querySelector(focus);
                (next && !next.disabled ? next : selected.querySelector('[data-collection-handle]'))?.focus({ preventScroll });
                listStatus.textContent = labels.moved
                    .replace('%1', name).replace('%2', destination + 1).replace('%3', rows.length);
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
                    const source = event.target.closest('[data-collection-thumbnail-drag], [data-collection-handle]');
                    const card = source?.closest('[data-collection-product]');
                    if (card?.parentElement !== cards) return;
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

            function updateOrderButtons() {
                const visible = [...cards.children].filter(card => !card.hidden);
                visible.forEach((card, index) => {
                    const up = card.querySelector('[data-collection-up]');
                    const down = card.querySelector('[data-collection-down]');
                    if (up) up.disabled = index === 0;
                    if (down) down.disabled = index === visible.length - 1;
                });
            }

            if (reorder) {
                enableDrag();
                new MutationObserver(changes => {
                    if (changes.some(change => change.target.parentElement === cards)) updateOrderButtons();
                }).observe(cards, { attributes: true, attributeFilter: ['hidden'], subtree: true });
            }

            function orderControls(card, row, name) {
                const controls = make('div', classes.productOrder);
                const move = (direction, focus) => {
                    const visible = [...cards.children].filter(candidate => !candidate.hidden);
                    const destination = visible[visible.indexOf(card) + direction];
                    if (destination) moveCard(rows.indexOf(row), [...cards.children].indexOf(destination), name, { focus });
                };
                const grip = make('button', classes.icon + ' ' + classes.productDrag);
                grip.type = 'button';
                grip.append(icon('grip'));
                grip.dataset.collectionHandle = '';
                grip.dataset.adminTooltip = '';
                grip.setAttribute('aria-label', labels.reorder.replace('%1', name));
                grip.setAttribute('aria-keyshortcuts', 'ArrowUp ArrowDown ArrowLeft ArrowRight');
                grip.addEventListener('keydown', event => {
                    if (!['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(event.key)) return;
                    event.preventDefault();
                    const rtl = getComputedStyle(cards).direction === 'rtl';
                    const previous = event.key === 'ArrowUp' || event.key === (rtl ? 'ArrowRight' : 'ArrowLeft');
                    move(previous ? -1 : 1);
                });
                const arrow = (direction, label, key, iconName) => {
                    const control = button('', classes.icon, () => move(direction, '[' + key + ']'));
                    control.append(icon(iconName));
                    control.setAttribute(key, '');
                    control.setAttribute('aria-label', label);
                    control.dataset.adminTooltip = '';
                    return control;
                };
                controls.append(
                    grip,
                    arrow(-1, labels.up, 'data-collection-up', 'chevron-up'),
                    arrow(1, labels.down, 'data-collection-down', 'chevron-down')
                );
                return controls;
            }

            function linkCard(row) {
                const name = row.name || row.sku || ('#' + row[identityKey]);
                const card = make('li', classes.productCard);
                card.dataset.collectionProduct = string(row[identityKey]);
                card.dataset.productField = '';
                card.dataset.productFieldCode = collection.name;
                const identity = make('div', classes.productIdentity);
                const readout = make('div', classes.item);
                readout.dataset.productReadout = '';
                readout.tabIndex = -1;
                const title = make('span', classes.productName, name);
                title.title = name;
                readout.append(title);
                if (row.sku) {
                    const sku = make('span', classes.productSku, row.sku);
                    sku.title = row.sku;
                    readout.append(sku);
                }
                const summary = make('dl', classes.summary);
                for (const field of collection.summary ?? []) {
                    const value = read(row, field.path);
                    if (typeof value !== 'string' && typeof value !== 'number') continue;
                    const detail = make('div');
                    detail.append(make('dt', 'sr-only', field.label), make('dd', '', string(value)));
                    summary.append(detail);
                }
                for (const option of attributes?.selectedOptions ?? []) {
                    const value = read(row, option.value) ?? linkedInputs?.get(string(row[identityKey]))?.labels?.[option.value];
                    if ((typeof value !== 'string' && typeof value !== 'number') || value === '') continue;
                    const detail = make('div');
                    detail.append(make('dt', 'font-medium', option.textContent), make('dd', '', string(value)));
                    summary.append(detail);
                }
                if (summary.hasChildNodes()) readout.append(summary);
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
                    });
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
                    identity.append(wrapper);
                }
                card.append(thumbnail(row.thumbnail, reorder && rows.length > 1), identity);
                if (!readonly) {
                    const remove = button('', classes.icon + ' ' + classes.productRemove + ' hover:text-danger', () => {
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
                    card.append(remove);
                    if (reorder && rows.length > 1) card.append(orderControls(card, row, name));
                }
                return card;
            }

            function render() {
                resetDrag();
                cards.replaceChildren();
                if (empty) empty.hidden = rows.length > 0;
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
                    if (reorder) updateOrderButtons();
                    if (linkStatus) checkLinks();
                    return;
                }
                const visible = rows.map((row, index) => index).filter(index =>
                    !collection.delete || string(rows[index][collection.delete]) !== collection.deleteValue);
                visible.forEach((index, position) => {
                    const row = rows[index];

                    const card = make('div', classes.card);
                    const body = make('div', classes.row);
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
                                    nested.replaceWith(next);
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
                            body.append(nested);
                            continue;
                        }
                        const currentValue = read(row, field.path);
                        const missing = missingFiles.get(row);
                        const { wrapper, input } = control(field, currentValue, value => {
                            write(row, field.path, value);
                            if (missing) delete missing[field.path];
                            refreshControls.forEach(refresh => refresh());
                            sync();
                        }, missing?.[field.path]);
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
                        body.append(wrapper);
                    }
                    refreshControls.forEach(refresh => refresh());
                    card.append(body);
                    if (!readonly) {
                        const controls = make('div', classes.actions);
                        if (collection.orderKey && visible.length > 1) {
                            const move = direction => {
                                const next = position + direction;
                                if (next < 0 || next >= visible.length) return;
                                const destination = visible[next];
                                [rows[index], rows[destination]] = [rows[destination], rows[index]];
                                orderRows(collection, rows);
                                render();
                                changed();
                                cards.children[next]?.querySelector(
                                    direction < 0 ? '[data-collection-up]' : '[data-collection-down]'
                                )?.focus();
                            };
                            const up = button('', classes.icon, () => move(-1));
                            up.append(icon('sort-up'));
                            const down = button('', classes.icon, () => move(1));
                            down.append(icon('sort-down'));
                            up.setAttribute('aria-label', labels.up);
                            down.setAttribute('aria-label', labels.down);
                            up.dataset.collectionUp = '';
                            down.dataset.collectionDown = '';
                            up.disabled = position === 0;
                            down.disabled = position === visible.length - 1;
                            controls.append(up, down);
                        }
                        controls.append(button(collection.remove, classes.quiet, () => {
                            deleteRow(collection, row, rows, index);
                            orderRows(collection, rows);
                            render();
                            changed();
                            actions.querySelector('button')?.focus();
                        }));
                        card.append(controls);
                    }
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
                        const response = await fetch(reachability.url, { method: 'POST', body, mode: 'same-origin',
                            redirect: 'error', signal: request.signal,
                            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                        if (!response.ok) throw new Error();
                        const { inputs } = await response.json();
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

        function openPicker(collection, rows, afterSelect) {
            const picker = collection.picker;
            const identityKey = collection.identityKey ?? 'id';
            const dialog = make('dialog', classes.dialog);
            const title = make('h3', classes.heading, picker.label);
            title.id = 'product-collection-picker-' + root.dataset.collectionId;
            const close = button(labels.close, classes.quiet, () => dialog.close());
            dialog.setAttribute('aria-labelledby', title.id);
            const input = make('input', classes.input);
            input.type = 'search';
            input.setAttribute('aria-label', labels.search);
            input.placeholder = labels.search;
            const searchBy = make('select', classes.input);
            searchBy.setAttribute('aria-label', labels.searchBy);
            for (const field of ['name', 'sku']) {
                const option = make('option', '', labels[field]);
                option.value = field;
                searchBy.append(option);
            }
            const status = make('p', classes.help);
            status.setAttribute('role', 'status');
            const results = make('div', classes.list);
            const pagination = make('div', classes.actions);
            let request, timeout, page = 1;
            const selected = new Map();
            const pageSize = 12;
            const previous = button(labels.previous, classes.quiet, () => { page--; load(); });
            const next = button(labels.next, classes.quiet, () => { page++; load(); });
            pagination.append(previous, next);
            const addSelected = picker.submitLabel ? button(picker.submitLabel, classes.primary, () => {
                addProducts(selected.values());
            }) : null;
            const selectedCount = addSelected ? make('span', classes.help) : null;
            if (addSelected) {
                addSelected.disabled = true;
                selectedCount.setAttribute('role', 'status');
                pagination.append(addSelected, selectedCount);
            }
            const header = make('div', classes.product);
            header.append(title, close);
            const controls = make('div', classes.row);
            controls.append(input, searchBy);
            const content = make('div', classes.list);
            content.append(header, controls, status, results, pagination);
            dialog.append(content);
            dialog.addEventListener('close', () => {
                request?.abort();
                clearTimeout(timeout);
                dialog.remove();
            });
            document.body.append(dialog);
            dialog.showModal();
            input.focus();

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
                    const row = Object.fromEntries(Object.entries(picker.map ?? {}).map(([to, from]) => [to, item[from]]));
                    row[identityKey] = item.entity_id;
                    row.name = item.name;
                    row.sku = item.sku;
                    row.thumbnail = row.thumbnail ?? item.thumbnail_src;
                    if (collection.reachability && item.reachability) row.reachability = item.reachability;
                    for (const field of collection.fields) {
                        if (field.default !== null && read(row, field.path) === undefined) {
                            write(row, field.path, field.default);
                        }
                    }
                    rows.push(row);
                }
            }

            function addProducts(items) {
                for (const item of items) appendProduct(item);
                orderRows(collection, rows);
                afterSelect();
                dialog.close();
            }

            async function load() {
                request?.abort();
                const active = new AbortController();
                request = active;
                status.textContent = labels.adding;
                results.replaceChildren();
                previous.disabled = next.disabled = true;
                try {
                    const url = new URL(picker.url, location.origin);
                    url.searchParams.set('namespace', picker.namespace);
                    url.searchParams.set('isAjax', 'true');
                    url.searchParams.set('current_product_id', picker.product);
                    url.searchParams.set('current_store_id', picker.store);
                    if (picker.group) url.searchParams.set('current_group_id', picker.group);
                    url.searchParams.set('paging[current]', page);
                    url.searchParams.set('paging[pageSize]', pageSize);
                    const keyword = input.value.trim();
                    if (keyword) url.searchParams.set('filters[' + searchBy.value + ']', keyword);
                    for (const param of picker.params ?? []) {
                        // Magento sends these form values to the listing. Read them live so the picker follows edits.
                        const control = param.field
                            && (form.elements.namedItem(param.field + '[]') ?? form.elements.namedItem(param.field));
                        const value = control instanceof HTMLSelectElement
                            ? Array.from(control.selectedOptions, option => option.value).join(',')
                            : control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement ? control.value : param.value;
                        if (value) url.searchParams.set(param.name, value);
                    }
                    if (picker.linked) {
                        const name = picker.attributeField ?? 'product[link_attributes][]';
                        const attributes = Array.from(form.elements.namedItem(name)?.selectedOptions ?? [], option => option.value).join(',');
                        if (attributes) url.searchParams.set('link_attributes', attributes);
                    }
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        cache: 'no-store', mode: 'same-origin', redirect: 'error', signal: active.signal
                    });
                    const json = await response.json();
                    if (!response.ok || !Array.isArray(json.items)) throw new Error('Listing unavailable');
                    if (active.signal.aborted) return;
                    const available = json.items.filter(item => Number(item.entity_id)
                        && (picker.importOptions || !rows.some(row => string(row[identityKey]) === string(item.entity_id))));
                    for (const item of available) {
                        const id = string(item.entity_id);
                        const action = button(item.name, classes.button, () => {
                            if (!addSelected) {
                                addProducts([item]);
                                return;
                            }
                            if (selected.has(id)) {
                                selected.delete(id);
                            } else {
                                selected.set(id, item);
                            }
                            updateSelection();
                            addSelected.disabled = selected.size === 0;
                            selectedCount.textContent = selected.size && labels.selectedCount
                                ? labels.selectedCount.replace('%1', selected.size) : '';
                        });
                        function updateSelection() {
                            const active = selected.has(id);
                            action.className = active ? classes.primary : classes.button;
                            action.setAttribute('aria-pressed', String(active));
                        }
                        if (addSelected) updateSelection();
                        action.setAttribute('aria-label', labels.choose.replace('%1', item.name));
                        const row = make('div', classes.product);
                        const identity = make('div', classes.pickerIdentity);
                        if (collection.linkRows) identity.append(thumbnail(item.thumbnail_src));
                        identity.append(action);
                        row.append(identity, make('span', classes.help, item.sku));
                        const sources = sourceReadout(item.quantity_per_source, collection.quantityPerSource);
                        if (sources) row.append(sources);
                        results.append(row);
                    }
                    status.textContent = available.length ? '' : labels.empty;
                    previous.disabled = page <= 1;
                    next.disabled = page * pageSize >= Number(json.totalRecords);
                } catch {
                    if (!active.signal.aborted) status.textContent = labels.openFailed;
                }
            }
            input.addEventListener('input', () => {
                clearTimeout(timeout);
                page = 1;
                timeout = setTimeout(load, 240);
            });
            input.addEventListener('keydown', event => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    clearTimeout(timeout);
                    page = 1;
                    load();
                }
            });
            searchBy.addEventListener('change', () => { page = 1; load(); });
            load();
        }

        if (downloadFlag) {
            downloadPanel = make('div', classes.list);
            downloadMessage = make('p', classes.help, config.downloadable.weightMessage);
            const switcher = control(downloadFlag, downloadFlag.value, value => {
                downloadFlag.value = value;
                renderWeight();
                sync();
            });
            renderWeight = () => {
                if (hasWeight()) downloadFlag.value = '0';
                switcher.input.checked = downloadFlag.value === '1';
                switcher.input.disabled = Boolean(hasWeight()) || downloadFlag.disabled;
                downloadPanel.hidden = downloadFlag.value !== '1';
                downloadPanel.querySelectorAll('input,select,textarea').forEach(input => {
                    if (downloadPanel.hidden) {
                        if (input.dataset.collectionDisabled === undefined) {
                            input.dataset.collectionDisabled = input.disabled ? '1' : '0';
                        }
                        input.disabled = true;
                    } else if (input.dataset.collectionDisabled !== undefined) {
                        input.disabled = input.dataset.collectionDisabled === '1';
                        delete input.dataset.collectionDisabled;
                    }
                });
                downloadMessage.hidden = !hasWeight();
            };
            if (weightField) {
                weightField.addEventListener('change', () => { renderWeight(); sync(); });
            }
            target.append(switcher.wrapper, downloadMessage, downloadPanel);
        }

        const controls = downloadPanel || target;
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
        renderWeight?.();
        sync();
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

    document.querySelectorAll('[data-product-collection]').forEach(init);
})();
