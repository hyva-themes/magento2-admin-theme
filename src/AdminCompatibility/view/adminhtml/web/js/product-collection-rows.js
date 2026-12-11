/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The generic product collection kind ('list', product/collection/list.phtml), for a row editor with columns
 * ('layout' => 'table' with 'columns', such as tier prices): Repeating rows (design system RepeatingRows, record
 * inputs I-21). Column headings over the rows from 35rem; under it each row is a small grid with its first cell on a
 * line of its own and a caption over each input. Every input is named for its row ("Price, row 2"), renumbered after
 * adds and removes; the remove button is neutral at rest and red on hover; "Add a …" sits under the rows, and with no
 * rows the card shows an empty state with the same action. A price wears its currency (its website's), a percentage
 * its sign. Every other collection of the kind keeps the generic rendering.
 *
 * What is posted is unchanged: the rows' values are written to the collection's rows and product-collections.js
 * posts them (rowData), as for the generic rendering.
 */
(() => {
    'use strict';

    const simpleTypes = ['input', 'select', 'textarea'];

    function supported(collection, parent) {
        return !parent && !collection.linkRows && collection.layout === 'table' && Array.isArray(collection.columns)
            && collection.columns.length > 0
            && collection.fields.every(field => simpleTypes.includes(field.type) && !field.enableWhen
                && !field.integerFrom && !field.clearWhenParent && !field.showWhenUnchecked);
    }

    function repeatingRows(api, collection, rows, readonly) {
        const { make, read, write, string, classes: c, labels: l } = api;
        const fields = new Map(collection.fields.map(field => [field.path, field]));
        // A choice with one option that every row already has (one website) needs no column: its value stays in the
        // rows and is posted as before.
        const settled = path => {
            const field = fields.get(path);
            const options = field.type === 'select' && field.options.length === 1 && !field.options[0].optgroup
                ? string(field.options[0].value) : null;
            return options !== null && string(collection.defaults?.[path] ?? field.default) === options
                && rows.every(row => string(read(row, path)) === options);
        };
        const skipped = new Set(collection.columns.flatMap(column => column.paths)
            .filter(path => fields.has(path) && settled(path)));
        const columns = collection.columns
            .map(column => ({ ...column, paths: column.paths.filter(path => fields.has(path) && !skipped.has(path)) }))
            .filter(column => column.paths.length);
        const placed = new Set([...skipped, ...columns.flatMap(column => column.paths)]);
        // A field outside the columns joins the first cell, as in the generic row editor.
        const extra = collection.fields.filter(field => !placed.has(field.path));
        const grid = c['rowsColumns' + columns.length] ?? '';
        const deleted = row => collection.delete && string(row[collection.delete]) === collection.deleteValue;
        const rowLabel = (text, position) => l.rowsLabel.replace('%1', text).replace('%2', String(position + 1));

        const frame = make('div', c.rowsFrame);
        const head = make('div', c.rowsHead + ' ' + grid);
        head.setAttribute('aria-hidden', 'true');
        head.append(...columns.map(column => make('span', 'truncate', column.label)));
        const list = make('div', c.rowsList);
        list.setAttribute('role', 'group');
        const card = api.root.closest('[data-product-card]');
        const cardTitle = card?.querySelector('[data-product-card-title]');
        const groupLabel = cardTitle?.firstChild?.textContent?.trim() || collection.label || '';
        if (groupLabel) list.setAttribute('aria-label', groupLabel);
        const status = make('p', 'sr-only');
        status.setAttribute('role', 'status');

        const addIcon = () => {
            const plus = api.icon('plus');
            plus.setAttribute('class', 'size-4 shrink-0 text-muted');
            return plus;
        };
        const add = api.button(collection.add, c.rowsAdd, () => addRow());
        add.prepend(addIcon());

        // No rows: what is missing, what it is for and the action, on one line.
        const empty = make('div', c.rowsEmpty);
        const emptyIcon = make('span', c.rowsEmptyIcon);
        emptyIcon.setAttribute('aria-hidden', 'true');
        emptyIcon.append(api.icon('rows-empty'));
        const emptyText = make('div', c.rowsEmptyText);
        emptyText.append(make('p', c.rowsEmptyTitle, collection.emptyTitle || l.rowsNone));
        if (collection.empty) emptyText.append(make('p', c.rowsEmptyDesc, collection.empty));
        empty.append(emptyIcon, emptyText);
        if (!readonly) {
            const actions = make('div', c.rowsEmptyActions);
            const emptyAdd = api.button(collection.add, c.rowsEmptyButton, () => addRow());
            emptyAdd.prepend(addIcon());
            actions.append(emptyAdd);
            empty.append(actions);
        }

        frame.append(head, list, empty);
        if (!readonly) frame.append(add);
        frame.append(status);

        // The number of rows beside the card's title ("Tier prices 2"), when the card holds only this list.
        let count = null;
        if (cardTitle && api.config.collections.length === 1) {
            count = cardTitle.querySelector('[data-collection-count]') ?? make('span', c.rowsCount);
            count.dataset.collectionCount = '';
            cardTitle.append(count);
        }

        function showField(field, row) {
            return !field.showWhen || field.showWhen.values.includes(string(read(row, field.showWhen.path) ?? ''));
        }

        function fieldControl(field, row, text, position, refresh) {
            const current = read(row, field.path);
            const { input } = api.control(field, current, value => {
                write(row, field.path, value);
                refresh.forEach(update => update());
                api.sync();
            });
            if (!readonly && (current === undefined || (current === null && field.type === 'select'))) {
                if (input.value !== '') write(row, field.path, input.value);
            }
            input.className = field.type === 'select' ? c.rowsInput.replace(' tabular-nums', '') : c.rowsInput;
            input.removeAttribute('aria-describedby');
            input.setAttribute('aria-label', rowLabel(text, position));
            if (field.notice) input.title = field.notice;

            const wrapper = make('div', 'grid min-w-0 gap-1');
            const caption = make('span', c.rowsCaption, text);
            caption.setAttribute('aria-hidden', 'true');
            wrapper.append(caption);

            const prefix = field.prefix !== undefined || field.prefixes;
            if (field.type === 'input' && (prefix || field.suffix)) {
                const group = make('div', c.rowsGroup);
                const inGroup = make('span', c.rowsInGroup);
                inGroup.append(input);
                const signs = [];
                let before = null;
                if (prefix) {
                    before = make('span', c.rowsAddonBefore);
                    before.dataset.inputAddon = '';
                    before.append(make('span'));
                    group.append(before);
                    signs.push(before);
                }
                group.append(inGroup);
                if (field.suffix) {
                    const after = make('span', c.rowsAddonAfter);
                    after.dataset.inputAddon = '';
                    after.append(make('span', '', field.suffix));
                    input.classList.add('rounded-e-none');
                    group.append(after);
                    signs.push(after);
                }
                signs.forEach(sign => { sign.id = api.nextId('sign'); });
                input.setAttribute('aria-describedby', signs.map(sign => sign.id).join(' '));
                if (before) {
                    // A price wears the currency of the website its row is for.
                    refresh.push(() => {
                        const sign = field.prefixes?.[string(row.website_id)] ?? field.prefix ?? '';
                        before.firstChild.textContent = sign;
                        before.hidden = !sign;
                        input.classList.toggle('rounded-s-none', Boolean(sign));
                    });
                }
                wrapper.append(group);
            } else {
                wrapper.append(input);
            }
            refresh.push(() => {
                wrapper.hidden = !showField(field, row);
                wrapper.dataset.productConditionMet = String(!wrapper.hidden);
                input.disabled = wrapper.hidden || readonly || Boolean(field.disabled);
            });
            return wrapper;
        }

        function drawRow(row, index, position) {
            const element = make('div', c.rowsRow);
            element.dataset.collectionRow = '';
            element.dataset.productField = '';
            element.dataset.productFieldCode = collection.name;
            const cells = make('div', c.rowsCells + ' ' + grid);
            const refresh = [];
            columns.forEach((column, columnIndex) => {
                // Under 35rem the first cell takes a line, the rest go two to a line, and a last one on its own
                // takes the whole line.
                const wide = columns.length > 1 && (columnIndex === 0
                    || (columnIndex === columns.length - 1 && (columns.length - 1) % 2 === 1));
                const cell = make('div', c.rowsCell + (wide ? ' ' + c.rowsFirst : ''));
                for (const path of column.paths) {
                    const field = fields.get(path);
                    // A column with one field speaks with the column's name; a shared one (price or discount) with
                    // each field's own.
                    cell.append(fieldControl(field, row, column.paths.length > 1 ? field.label : column.label, position, refresh));
                }
                if (columnIndex === 0) {
                    extra.forEach(field => cell.append(fieldControl(field, row, field.label, position, refresh)));
                }
                cells.append(cell);
            });
            refresh.forEach(update => update());
            element.append(cells);
            if (!readonly) {
                const remove = api.button('', c.rowsRemove, () => removeRow(row, index, position));
                remove.append(api.icon('rows-remove'));
                remove.setAttribute('aria-label', collection.remove.replace('%1', String(position + 1)).trim());
                remove.dataset.adminTooltip = l.rowsRemoveTip;
                remove.dataset.collectionRemove = '';
                element.append(remove);
            }
            return element;
        }

        function render() {
            api.pickers(list, 'unmounting');
            const visible = rows.map((row, index) => index).filter(index => !deleted(rows[index]));
            list.replaceChildren(...visible.map((index, position) => drawRow(rows[index], index, position)));
            head.hidden = list.hidden = !visible.length;
            add.hidden = !visible.length;
            empty.hidden = visible.length > 0;
            if (count) {
                count.textContent = String(visible.length);
                count.hidden = !visible.length;
            }
            api.pickers(list, 'mounted');
            return visible.length;
        }

        function addRow() {
            const entry = { ...collection.defaults };
            for (const field of collection.fields) {
                if (field.default !== null && field.default !== undefined) write(entry, field.path, field.default);
            }
            rows.push(entry);
            api.orderRows(collection, rows);
            render();
            api.changed();
            list.lastElementChild?.querySelector('input:not([type="hidden"]):not(:disabled), select')?.focus();
        }

        function removeRow(row, index, position) {
            api.deleteRow(collection, row, rows, index);
            api.orderRows(collection, rows);
            const remaining = render();
            api.changed();
            status.textContent = l.rowsRemoved.replace('%1', String(position + 1));
            const next = list.children[Math.min(position, remaining - 1)];
            (next?.querySelector('[data-collection-remove]') ?? (remaining ? add : empty.querySelector('button')))?.focus();
        }

        render();
        return frame;
    }

    (window.hyvaAdminProductCollectionKinds ??= {}).list = {
        list(api, collection, rows, { readonly, parent }) {
            return supported(collection, parent) ? repeatingRows(api, collection, rows, readonly) : undefined;
        },
    };
})();
