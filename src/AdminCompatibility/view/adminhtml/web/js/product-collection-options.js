/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Customisable options (product[options], kind 'options', product/collection/options.phtml).
 *
 * One block per option: a head with the grip, the option's title, how shoppers fill it in as a sentence ("Shoppers
 * pick one value from a drop-down · Required") and remove; under it the title, type and Required, then the price,
 * SKU and limits of a text, file or date option, or the values of a select option as Repeating rows (title, price
 * with its currency or %, price type, SKU, remove; "Add a value" under them). Options and values reorder by their
 * grips, by dragging or from the keyboard (product-collections.js reorderer). With no options the card shows an empty
 * state with "Add an option" and "Import from a product".
 *
 * What is posted is unchanged: the values are written to the collection's rows, which product-collections.js posts
 * (rowData: fields that do not apply to the option's type are left out, removed saved options and values post
 * is_delete). An option list this script does not recognise keeps the generic rendering.
 */
(() => {
    'use strict';

    const simpleTypes = ['input', 'select', 'textarea', 'checkbox'];
    const plain = field => simpleTypes.includes(field.type) && !field.enableWhen && !field.integerFrom
        && !field.clearWhenParent && !field.showWhenUnchecked;

    function supported(collection, parent) {
        if (parent || collection.linkRows || collection.name !== 'product[options]') return false;
        const paths = collection.fields.map(field => field.path);
        if (!paths.includes('title') || !paths.includes('type')) return false;
        return collection.fields.every(field => field.type === 'collection'
            ? field.collection.fields.every(plain)
            : plain(field));
    }

    function optionsEditor(api, collection, rows, readonly) {
        const { make, read, write, string, classes: c, labels: l } = api;
        const byPath = new Map(collection.fields.map(field => [field.path, field]));
        const titleField = byPath.get('title');
        const typeField = byPath.get('type');
        const requireField = byPath.get('is_require');
        const headFields = [titleField, typeField, requireField].filter(Boolean);
        const detailFields = collection.fields.filter(field => field.type !== 'collection' && !headFields.includes(field));
        const listFields = collection.fields.filter(field => field.type === 'collection');
        const deleted = (list, row) => list.delete && string(row[list.delete]) === list.deleteValue;
        const showField = (field, row) => !field.showWhen
            || field.showWhen.values.includes(string(read(row, field.showWhen.path) ?? ''));
        const labelFor = field => l.fields?.[field.path] || field.label;
        const typeLabels = new Map();
        const collectTypes = options => (options ?? []).forEach(option => {
            const group = option.optgroup || (Array.isArray(option.value) ? option.value : null);
            if (group) collectTypes(group);
            else typeLabels.set(string(option.value), string(option.label));
        });
        collectTypes(typeField.options);

        const card = api.root.closest('[data-product-card]');
        const cardTitle = card?.querySelector('[data-product-card-title]');
        const frame = make('div', c.optionsFrame);
        const list = make('ol', c.options);
        const listLabel = cardTitle?.firstChild?.textContent?.trim() || collection.label;
        if (listLabel) list.setAttribute('aria-label', listLabel);
        const status = make('p', 'sr-only');
        status.setAttribute('role', 'status');
        const help = make('p', 'sr-only', l.reorderHelp);
        help.id = api.nextId('help');
        const sorter = readonly ? null : api.reorderer({
            cards: list, rows, collection, status, help, nameOf: row => row.title || l.untitled,
        });

        const plus = () => {
            const icon = api.icon('plus');
            icon.setAttribute('class', 'size-4 shrink-0 text-muted');
            return icon;
        };
        const footer = make('div', c.actions);
        const addOption = api.button(l.addOption, c.add, () => addRow());
        addOption.prepend(plus());
        const importOptions = collection.picker
            ? api.button(l.importOptions, c.add, () => openImport(importOptions))
            : null;
        footer.append(addOption, ...(importOptions ? [importOptions] : []));

        // No options: what is missing, what options are for, and how to add the first.
        const empty = make('div', c.empty);
        const emptyIcon = make('span', c.emptyIcon);
        emptyIcon.setAttribute('aria-hidden', 'true');
        emptyIcon.append(api.icon('options-empty'));
        const emptyText = make('div', c.emptyText);
        emptyText.append(make('p', c.emptyTitle, l.emptyTitle), make('p', c.emptyDesc, l.emptyText));
        empty.append(emptyIcon, emptyText);
        if (!readonly) {
            const actions = make('div', c.emptyActions);
            const emptyAdd = api.button(l.addOption, c.emptyButton, () => addRow());
            emptyAdd.prepend(plus());
            actions.append(emptyAdd);
            if (collection.picker) {
                const emptyImport = api.button(l.importOptions, c.emptyQuiet, () => openImport(emptyImport));
                actions.append(emptyImport);
            }
            empty.append(actions);
        }

        frame.append(list, empty);
        if (!readonly) frame.append(footer);
        frame.append(status, help);

        // The number of options beside the card's title ("Customisable options 2").
        let count = null;
        if (cardTitle && api.config.collections.length === 1) {
            count = cardTitle.querySelector('[data-collection-count]') ?? make('span', c.count);
            count.dataset.collectionCount = '';
            cardTitle.append(count);
        }

        /*
         * One field of an option or a value. In a row (aria) the input is named for its row and a caption shows over it
         * on a narrow screen; otherwise it has a visible label, with "(optional)" when it may stay empty. A price wears
         * the currency, or % when its price type is a percentage.
         */
        function fieldControl(field, row, refresh, { aria = '', onChange = null } = {}) {
            const current = read(row, field.path);
            const result = api.control(field, current, value => {
                write(row, field.path, value);
                onChange?.();
                refresh.forEach(update => update());
                api.sync();
            });
            const { input } = result;
            if (!readonly && (current === undefined || (current === null && field.type === 'select'))) {
                const initial = field.type === 'checkbox' ? field.values[input.checked ? 'true' : 'false'] : input.value;
                if (initial !== '') write(row, field.path, initial);
            }
            let wrapper;
            if (field.type === 'checkbox') {
                wrapper = result.wrapper;
                const label = wrapper.querySelector('label');
                if (label) label.textContent = labelFor(field);
            } else {
                input.className = field.numeric ? c.numberInput : c.input;
                input.removeAttribute('aria-describedby');
                wrapper = make('div', c.field);
                if (aria) {
                    input.setAttribute('aria-label', aria);
                    const caption = make('span', c.valueCaption, labelFor(field));
                    caption.setAttribute('aria-hidden', 'true');
                    wrapper.append(caption);
                } else {
                    const label = make('label', c.fieldLabel, labelFor(field));
                    label.htmlFor = input.id;
                    if (!field.required && field.type !== 'select') {
                        label.append(' ', make('span', c.optional, l.optionalMark));
                    }
                    wrapper.append(label);
                }
                if (field.path === 'price' || field.prefix) {
                    const group = make('div', c.inputGroup);
                    const addon = make('span', c.addonBefore);
                    addon.dataset.inputAddon = '';
                    addon.id = api.nextId('sign');
                    addon.append(make('span'));
                    const inGroup = make('span', c.inGroup);
                    inGroup.append(input);
                    group.append(addon, inGroup);
                    input.setAttribute('aria-describedby', addon.id);
                    refresh.push(() => {
                        const sign = string(row.price_type) === 'percent' ? '%' : string(field.prefix);
                        addon.firstChild.textContent = sign;
                        addon.hidden = !sign;
                        input.classList.toggle('rounded-s-none', Boolean(sign));
                    });
                    wrapper.append(group);
                } else {
                    wrapper.append(input);
                }
                if (field.notice && !aria) {
                    const notice = make('p', c.help, field.notice);
                    notice.id = api.nextId('notice');
                    input.setAttribute('aria-describedby',
                        [input.getAttribute('aria-describedby'), notice.id].filter(Boolean).join(' '));
                    wrapper.append(notice);
                } else if (field.notice) {
                    input.title = field.notice;
                }
            }
            wrapper.dataset.productField = '';
            wrapper.dataset.productFieldCode = field.path;
            refresh.push(() => {
                wrapper.hidden = !showField(field, row);
                wrapper.dataset.productConditionMet = String(!wrapper.hidden);
                input.disabled = wrapper.hidden || readonly || Boolean(field.disabled);
            });
            return wrapper;
        }

        // The grip of a row that can move, or a spacer that keeps the columns in line (none for an option's head).
        function grip(sorter, element, row, name, visible, spaced = true) {
            if (sorter && visible > 1) return sorter.handle(element, row, name);
            const spacer = make('span', spaced ? c.spacer : 'hidden');
            spacer.setAttribute('aria-hidden', 'true');
            return spacer;
        }

        // A grip speaks the row's name in its announcements: a new one replaces it once the title changes.
        function renamed(rowSorter, parent, row, handle, previous, name, card = parent) {
            if (previous === name || !handle.matches('[data-collection-handle]')) return previous;
            const fresh = rowSorter.handle(card, row, name);
            fresh.className = handle.className;
            handle.replaceWith(fresh);
            return name;
        }

        function summary(row) {
            const type = string(row.type);
            const how = !type ? l.chooseType
                : l.types?.[type] || l.otherType.replace('%1', typeLabels.get(type) || type);
            if (!requireField) return how;
            const required = string(row.is_require) === string(requireField.values?.true ?? '1');
            return how + ' · ' + (required ? l.required : l.optionalOption);
        }

        // The values of a select option as Repeating rows.
        function valuesEditor(field, row) {
            let values = read(row, field.path);
            if (!Array.isArray(values)) {
                values = [];
                write(row, field.path, values);
            }
            const valueList = field.collection;
            const columns = valueList.fields;
            const grid = c['valueColumns' + columns.length] ?? '';
            const block = make('div', c.values);
            block.dataset.productField = '';
            block.dataset.productFieldCode = field.path;
            const head = make('div', c.valuesHead);
            head.setAttribute('aria-hidden', 'true');
            const headCells = make('div', c.valuesHeadCells + ' ' + grid);
            headCells.append(...columns.map(column => make('span', 'truncate', labelFor(column))));
            head.append(make('span'), headCells, make('span'));
            const items = make('ol', c.valuesList);
            const none = make('p', c.valuesEmpty, l.noValues);
            const add = api.button(l.addValue, c.add, () => addValue());
            add.prepend(plus());
            const valueStatus = make('p', 'sr-only');
            valueStatus.setAttribute('role', 'status');
            const valueSorter = readonly ? null : api.reorderer({
                cards: items, rows: values, collection: valueList, status: valueStatus, help,
                nameOf: value => string(value.title).trim() || l.untitledValue,
            });
            // Rows are named by their place ("Price, value 2"): renumbered whenever rows move, come or go.
            const numbering = new WeakMap();
            const renumber = () => [...items.children].filter(item => !item.hidden)
                .forEach((item, position) => numbering.get(item)?.(position));
            new MutationObserver(renumber).observe(items, { childList: true });
            block.append(head, items, none);
            if (!readonly) block.append(add);
            block.append(valueStatus);

            function drawValue(value, index, position, visible) {
                const item = make('li', c.valueRow);
                item.dataset.collectionProduct = String(index);
                if (deleted(valueList, value)) {
                    item.hidden = true;
                    return item;
                }
                const refresh = [];
                const name = () => string(value.title).trim() || l.untitledValue;
                let handle = grip(valueSorter, item, value, name(), visible);
                handle.classList.add(...c.valueGrip.split(' '));
                let handleName = name();
                const cells = make('div', c.valueCells + ' ' + grid);
                const named = [];
                columns.forEach((column, columnIndex) => {
                    const cell = fieldControl(column, value, refresh, {
                        aria: l.valueLabel.replace('%1', labelFor(column)).replace('%2', String(position + 1)),
                        onChange: column.path === 'title' ? () => {
                            handleName = renamed(valueSorter, item, value, handle, handleName, name());
                            handle = item.firstElementChild;
                        } : null,
                    });
                    named.push([cell.querySelector('[aria-label]'), column]);
                    const last = columnIndex === columns.length - 1 && (columns.length - 1) % 2 === 1;
                    if (columns.length > 1 && (columnIndex === 0 || last)) cell.classList.add(...c.valueWide.split(' '));
                    cells.append(cell);
                });
                refresh.forEach(update => update());
                item.append(handle, cells);
                let remove = null;
                if (!readonly) {
                    remove = api.button('', c.valueRemove, () => removeValue(value));
                    remove.append(api.icon('options-remove'));
                    remove.dataset.adminTooltip = l.removeValueTip;
                    remove.dataset.collectionRemove = '';
                    item.append(remove);
                }
                numbering.set(item, place => {
                    for (const [input, column] of named) {
                        input?.setAttribute('aria-label',
                            l.valueLabel.replace('%1', labelFor(column)).replace('%2', String(place + 1)));
                    }
                    remove?.setAttribute('aria-label', l.removeValue.replace('%1', String(place + 1)));
                });
                numbering.get(item)(position);
                return item;
            }

            function renderValues() {
                valueSorter?.reset();
                api.pickers(items, 'unmounting');
                const visible = values.filter(value => !deleted(valueList, value)).length;
                let position = 0;
                items.replaceChildren(...values.map((value, index) => drawValue(
                    value, index, deleted(valueList, value) ? -1 : position++, visible
                )));
                head.hidden = !visible;
                none.hidden = visible > 0;
                api.pickers(items, 'mounted');
                return visible;
            }

            function addValue() {
                const entry = { ...valueList.defaults };
                for (const column of columns) {
                    if (column.default !== null) write(entry, column.path, column.default);
                }
                values.push(entry);
                api.orderRows(valueList, values);
                renderValues();
                api.changed();
                items.lastElementChild?.querySelector('input:not([type="hidden"]):not(:disabled), select')?.focus();
            }

            function removeValue(value) {
                const position = values.filter(other => !deleted(valueList, other)).indexOf(value);
                api.deleteRow(valueList, value, values, values.indexOf(value));
                api.orderRows(valueList, values);
                const remaining = renderValues();
                api.changed();
                valueStatus.textContent = l.valueRemoved.replace('%1', String(position + 1));
                const next = [...items.children].filter(item => !item.hidden)[Math.min(position, remaining - 1)];
                (next?.querySelector('[data-collection-remove]') ?? add)?.focus();
            }

            let shown = null;
            return {
                block,
                // The values apply to the select types only: hidden and left out of validation otherwise.
                refresh() {
                    const visible = showField(field, row);
                    if (visible === shown) return;
                    shown = visible;
                    block.hidden = !visible;
                    block.dataset.productConditionMet = String(visible);
                    if (visible) renderValues();
                    else block.querySelectorAll('input, select, textarea').forEach(input => { input.disabled = true; });
                },
            };
        }

        function drawOption(row, index, position, visible) {
            const item = make('li', c.option);
            item.dataset.collectionProduct = String(index);
            if (deleted(collection, row)) {
                item.hidden = true;
                return item;
            }
            const refresh = [];
            const name = () => string(row.title).trim() || l.untitled;
            const head = make('div', c.optionHead);
            let handle = grip(sorter, item, row, name(), visible, false);
            let handleName = name();
            const text = make('div', c.optionHeadText);
            const title = make('h4', c.optionTitle);
            title.id = api.nextId('option');
            const sentence = make('p', c.optionSummary);
            text.append(title, sentence);
            head.append(handle, text);
            let remove = null;
            if (!readonly) {
                remove = api.button('', c.remove, () => removeRow(row));
                remove.append(api.icon('options-remove'));
                remove.dataset.adminTooltip = '';
                remove.dataset.collectionRemove = '';
                head.append(remove);
            }
            refresh.push(() => {
                title.textContent = name();
                sentence.textContent = summary(row);
                remove?.setAttribute('aria-label', l.removeOption.replace('%1', name()));
                handleName = renamed(sorter, head, row, handle, handleName, name(), item);
                handle = head.firstElementChild;
            });

            const body = make('fieldset', c.optionBody);
            body.setAttribute('aria-labelledby', title.id);
            const mainFields = make('div', c.optionMain);
            mainFields.append(...headFields.map(field => fieldControl(field, row, refresh)));
            const details = make('div', c.optionDetails);
            details.append(...detailFields.map(field => fieldControl(field, row, refresh)));
            body.append(mainFields, details);
            for (const field of listFields) {
                if (field.path === 'values') {
                    const values = valuesEditor(field, row);
                    refresh.push(values.refresh);
                    body.append(values.block);
                    continue;
                }
                // Another module's list inside an option keeps the generic rendering.
                let children = read(row, field.path);
                if (!Array.isArray(children)) {
                    children = [];
                    write(row, field.path, children);
                }
                const nested = api.genericList(field.collection, children, readonly, row);
                refresh.push(() => {
                    nested.hidden = !showField(field, row);
                    nested.querySelectorAll('input, select, textarea').forEach(input => {
                        input.disabled = nested.hidden || readonly;
                    });
                });
                body.append(nested);
            }
            refresh.forEach(update => update());
            item.append(head, body);
            return item;
        }

        function render() {
            sorter?.reset();
            api.pickers(list, 'unmounting');
            const visible = rows.filter(row => !deleted(collection, row)).length;
            let position = 0;
            list.replaceChildren(...rows.map((row, index) => drawOption(
                row, index, deleted(collection, row) ? -1 : position++, visible
            )));
            empty.hidden = visible > 0;
            footer.hidden = !visible;
            if (count) {
                count.textContent = String(visible);
                count.hidden = !visible;
            }
            api.pickers(list, 'mounted');
            return visible;
        }

        function addRow() {
            const entry = { ...collection.defaults };
            for (const field of collection.fields) {
                if (field.type === 'collection') write(entry, field.path, []);
                else if (field.default !== null) write(entry, field.path, field.default);
            }
            rows.push(entry);
            api.orderRows(collection, rows);
            render();
            api.changed();
            [...list.children].filter(item => !item.hidden).at(-1)
                ?.querySelector('input:not([type="hidden"]):not(:disabled)')?.focus();
        }

        function removeRow(row) {
            const name = string(row.title).trim() || l.untitled;
            const position = rows.filter(other => !deleted(collection, other)).indexOf(row);
            api.deleteRow(collection, row, rows, rows.indexOf(row));
            api.orderRows(collection, rows);
            const remaining = render();
            api.changed();
            status.textContent = l.optionRemoved.replace('%1', name);
            const next = [...list.children].filter(item => !item.hidden)[Math.min(position, remaining - 1)];
            (next?.querySelector('[data-collection-remove]') ?? (remaining ? addOption : empty.querySelector('button')))
                ?.focus();
        }

        function openImport(opener) {
            const before = rows.length;
            api.openPicker(collection, rows, () => {
                render();
                api.changed();
                [...list.children][before]?.querySelector('input:not([type="hidden"]):not(:disabled)')?.focus();
            }, opener);
        }

        render();
        return frame;
    }

    (window.hyvaAdminProductCollectionKinds ??= {}).options = {
        list(api, collection, rows, { readonly, parent }) {
            return supported(collection, parent) ? optionsEditor(api, collection, rows, readonly) : undefined;
        },
    };
})();
