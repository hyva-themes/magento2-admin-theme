/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Grouped products (product/collection/grouped.phtml): fills the card the partial prints. Its head says how many
 * products there are and the "Starting at" price shoppers see, the cheapest enabled product in stock; the list shows
 * each product with its price and default quantity, in order: drag a grip, or press Space on it and use the arrow
 * keys. Open product and Remove show on a row's hover or focus, and always on touch screens. The posted rows are the
 * generic ones (id, position, qty); see product-collections.js.
 */
(() => {
    'use strict';

    const kinds = window.hyvaAdminProductCollectionKinds ??= {};

    function priceValue(value, format) {
        if (typeof value === 'number') return Number.isFinite(value) ? value : null;
        if (typeof value !== 'string') return null;
        const { decimal = '.', group = ',' } = format ?? {};
        let text = group ? value.split(group).join('') : value;
        text = text.split(decimal).join('.').replace(/[^0-9.-]/g, '');
        const number = parseFloat(text);
        return Number.isFinite(number) ? number : null;
    }

    function groupedList(api, card, collection, rows, readonly) {
        const { make, button, icon, labels, classes, string, read, write } = api;
        const identityKey = collection.identityKey ?? 'id';
        const field = collection.fields.find(candidate => candidate.path === 'qty') ?? collection.fields[0];
        const title = card.querySelector('[data-collection-card-title]');
        const summary = card.querySelector('[data-collection-card-desc]');
        const headActions = card.querySelector('[data-collection-card-actions]');
        const header = headActions?.closest('header');
        const body = card.querySelector('[data-collection-card-body]');
        // Once the section frame prints the section's sentence, the card leaves it out.
        const frame = card.closest('[data-product-section]');
        if (frame?.querySelector('[data-product-section-title] ~ p')) card.querySelector('[data-collection-lead]')?.remove();

        const tip = make('p', '', labels.quantityTip);
        tip.id = api.nextId('quantity-tip');
        tip.hidden = true;

        const head = make('div', classes.orderedHead);
        const headLabel = text => {
            const label = make('span', '', text);
            label.setAttribute('aria-hidden', 'true');
            return label;
        };
        const quantityHead = make('span', classes.headCell);
        const tipButton = make('button', classes.tip);
        tipButton.type = 'button';
        tipButton.append(icon('info'));
        tipButton.setAttribute('aria-label', labels.quantityTipButton);
        tipButton.dataset.adminTooltip = labels.quantityTip;
        quantityHead.append(headLabel(labels.quantityColumn), tipButton);
        const priceHead = headLabel(labels.priceColumn);
        priceHead.className = classes.headNumber;
        head.append(make('span'), headLabel(labels.productColumn), priceHead, quantityHead, make('span'));

        const list = make('ol', classes.ordered);
        if (title?.id) list.setAttribute('aria-labelledby', title.id);
        const status = make('p', 'sr-only');
        status.setAttribute('role', 'status');
        const help = make('p', 'sr-only', labels.reorderHelp);
        help.id = api.nextId('help');

        const reorder = !readonly && collection.orderKey && collection.reorder !== false;
        const sorter = reorder && api.reorderer({ cards: list, rows, collection, status, help });

        // Add products opens Manage products (add, paste SKUs, order, remove, then Done); without it, the selector.
        async function manage(opener, focusAfter) {
            const done = () => {
                render();
                api.changed();
                status.textContent = '';
                focusAfter()?.focus();
            };
            const selector = await api.productSelector();
            const dialog = window.hyvaAdminManageProducts;
            if (!selector?.listingSource || !dialog) {
                api.openPicker(collection, rows, done, opener);
                return;
            }
            const productName = api.form.elements.namedItem('product[name]')?.value?.trim();
            let result;
            try {
                result = await dialog.open({
                    title: productName ? labels.manageTitle.replace('%1', productName) : labels.manageTitleNone,
                    rows: [...rows],
                    source: api.pickerSource(collection),
                    toRow: listingItem => api.rowFromItem(collection, listingItem),
                    key: row => string(row[identityKey]),
                    ordered: Boolean(reorder),
                    opener,
                });
            } catch {
                api.announce(labels.openFailed);
                return;
            }
            if (!result) return;
            rows.splice(0, rows.length, ...result);
            api.orderRows(collection, rows);
            done();
        }

        const addButton = (className, focusAfter) => {
            const add = button('', className, () => manage(add, focusAfter));
            const plus = icon('plus');
            plus.setAttribute('class', classes.addIcon);
            add.append(plus, document.createTextNode(labels.add));
            return add;
        };
        const canAdd = !readonly && collection.picker;
        const headAdd = canAdd && addButton(classes.addButton, () => headAdd);

        const empty = make('div', 'ha-empty is-compact');
        const emptyIcon = make('span', 'ha-empty-icon');
        emptyIcon.append(icon('empty'));
        empty.append(emptyIcon, make('p', 'ha-empty-title', labels.emptyTitle), make('p', 'ha-empty-text', labels.emptyText));
        if (canAdd) {
            const emptyActions = make('div', 'ha-empty-actions');
            // After adding from the empty state the head's button takes focus: the empty state is gone.
            emptyActions.append(addButton(classes.addButton, () => headAdd));
            empty.append(emptyActions);
        }
        if (headAdd) headActions?.append(headAdd);
        body.append(head, list, empty, status, help, tip);

        function nameOf(row) {
            return row.name || row.sku || ('#' + row[identityKey]);
        }

        function identity(row, name) {
            const wrapper = make('div', classes.identity);
            const text = make('div', classes.identityText);
            const url = typeof row.url === 'string' && /^https?:/i.test(row.url) ? row.url : '';
            const label = make(url ? 'a' : 'span', url ? classes.nameLink : classes.name, name);
            label.dataset.rowText = '';
            if (url) label.href = url;
            label.title = name;
            const sub = make('div', classes.sub);
            if (row.inStock === false) sub.append(make('span', classes.badgeWarning, labels.outOfStock));
            if (row.enabled === false) sub.append(make('span', classes.badge, labels.disabled));
            if (row.sku) {
                const sku = make('span', 'truncate', string(row.sku));
                sub.append(sku);
            }
            text.append(label);
            if (sub.hasChildNodes()) text.append(sub);
            wrapper.append(api.thumbnail(row.thumbnail), text);
            return wrapper;
        }

        function rowActions(row, name, url) {
            const plate = make('div', classes.rowActions);
            plate.setAttribute('role', 'group');
            plate.setAttribute('aria-label', labels.actionsFor.replace('%1', name));
            if (url) {
                const open = make('a', classes.action);
                open.href = url;
                open.append(icon('open'));
                open.setAttribute('aria-label', labels.open.replace('%1', name));
                open.dataset.adminTooltip = '';
                plate.append(open);
            }
            if (!readonly) {
                const remove = button('', classes.remove, () => removeRow(row, name));
                remove.append(icon('remove'));
                remove.setAttribute('aria-label', labels.removeProduct.replace('%1', name));
                remove.dataset.adminTooltip = '';
                remove.dataset.collectionRemove = '';
                plate.append(remove);
            }
            return plate.childElementCount ? plate : null;
        }

        function removeRow(row, name) {
            const index = rows.indexOf(row);
            if (index < 0) return;
            rows.splice(index, 1);
            api.orderRows(collection, rows);
            render();
            api.changed();
            const next = list.children[Math.min(index, rows.length - 1)];
            (next?.querySelector('[data-collection-remove]') ?? (rows.length ? headAdd : empty.querySelector('button')))?.focus();
            status.textContent = labels.removed.replace('%1', name);
        }

        function item(row) {
            const name = nameOf(row);
            const url = typeof row.url === 'string' && /^https?:/i.test(row.url) ? row.url : '';
            const entry = make('li', classes.orderedRow);
            entry.dataset.collectionProduct = string(row[identityKey]);
            entry.dataset.productField = '';
            entry.dataset.productFieldCode = collection.name;
            if (row.enabled === false) entry.dataset.off = '';
            entry.append(sorter && rows.length > 1 ? sorter.handle(entry, row, name) : make('span'));
            entry.append(identity(row, name));

            const price = make('span', classes.number);
            price.dataset.rowText = '';
            price.append(make('span', classes.priceLabel, labels.priceColumn + ' '));
            price.append(document.createTextNode(string(row.price ?? '')));
            entry.append(price);

            if (field) {
                const { wrapper, input } = api.control(field, read(row, field.path), value => {
                    write(row, field.path, value);
                    api.sync();
                }, '', true);
                wrapper.classList.add(...classes.cell.split(' '));
                wrapper.querySelector('label').textContent = labels.quantityColumn;
                input.setAttribute('aria-label', labels.quantityFor.replace('%1', name));
                input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), tip.id].filter(Boolean).join(' '));
                input.disabled = Boolean(readonly || field.disabled);
                entry.append(wrapper);
            }
            const plate = rowActions(row, name, url);
            if (plate) entry.append(plate);
            return entry;
        }

        function refreshHead() {
            const count = rows.length;
            if (title) {
                title.textContent = count === 1 ? labels.product
                    : count ? labels.products.replace('%1', String(count)) : labels.noProducts;
            }
            let cheapest = null;
            for (const row of rows) {
                if (row.enabled === false || row.inStock === false) continue;
                const value = typeof row.priceValue === 'number' ? row.priceValue : priceValue(row.price, collection.priceFormat);
                if (value !== null && (cheapest === null || value < cheapest.value)) cheapest = { value, row };
            }
            if (summary) {
                summary.textContent = !count ? ''
                    : cheapest ? labels.startingAt.replace('%1', string(cheapest.row.price)) : labels.nothingToBuy;
                summary.hidden = !summary.textContent;
            }
            // The empty state says it all: no head over it.
            if (header) header.hidden = !count;
            head.hidden = list.hidden = !count;
            empty.hidden = Boolean(count);
        }

        function render() {
            sorter?.reset();
            api.pickers(list, 'unmounting');
            list.replaceChildren(...rows.map(item));
            api.pickers(list, 'mounted');
            refreshHead();
        }

        // A reorder or a removal changes the order shown nowhere else; keep the head in step with the rows.
        api.root.addEventListener('product:fields-updated', refreshHead);
        render();
        return card;
    }

    kinds.grouped = {
        setup(api) {
            api.target.className = api.classes.cards;
            return {};
        },
        list(api, collection, rows, { readonly, parent }) {
            if (parent || !collection.linkRows) return null;
            const card = api.root.querySelector('[data-collection-card="' + CSS.escape(collection.name) + '"]');
            return card ? groupedList(api, card, collection, rows, readonly) : null;
        },
    };
})();
