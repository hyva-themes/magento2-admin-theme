/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Product link lists without settings per row (product/collection/related.phtml): related products, up-sells,
 * cross-sells, Linked Products and a module's link lists. Fills the card the partial prints for each list: its count,
 * the products (thumbnail, the name as a quiet link, remove: neutral at rest, red on hover) and the Add field
 * (ui-add-product-field.js). A list longer than SHOWN shows its first products and offers all of them, in order, in
 * Manage products (ui-manage-products.js). A list that checks storefront reachability or shows link attributes
 * (Linked Products) keeps the generic rows, restyled, in its card. Posted rows are the generic ones (id, position).
 */
(() => {
    'use strict';

    const kinds = window.hyvaAdminProductCollectionKinds ??= {};
    const SHOWN = 10;

    function relatedList(api, card, collection, rows, readonly) {
        const { make, button, icon, labels, classes, string } = api;
        const cardLabels = window.hyvaAdminUtils.json(card, 'cardLabels', {});
        const identityKey = collection.identityKey ?? 'id';
        const body = card.querySelector('[data-collection-card-body]');
        const counter = card.querySelector('[data-collection-card-count]');
        const countText = card.querySelector('[data-collection-card-count-text]');

        const list = make('ul', classes.related);
        if (cardLabels.title) list.setAttribute('aria-label', cardLabels.title);
        const empty = make('p', classes.emptyText, cardLabels.empty);
        const more = button('', classes.more, () => manage(more));
        const status = make('p', 'sr-only');
        status.setAttribute('role', 'status');
        const fieldSlot = make('div', 'flex min-w-0');
        body.append(list, empty, more, fieldSlot, status);
        let field = null;
        let canManage = false;
        let selector = null;

        const nameOf = row => row.name || row.sku || ('#' + row[identityKey]);
        const productId = string(collection.picker?.product ?? '');

        function refreshHead() {
            const count = rows.length;
            if (counter) counter.textContent = String(count);
            if (countText) {
                countText.textContent = count === 1 ? labels.product
                    : count ? labels.products.replace('%1', String(count)) : labels.noProducts;
            }
        }

        function item(row) {
            const name = nameOf(row);
            const entry = make('li', classes.relatedItem);
            entry.dataset.collectionProduct = string(row[identityKey]);
            entry.dataset.productField = '';
            entry.dataset.productFieldCode = collection.name;
            const text = make('span', classes.identityText);
            const url = typeof row.url === 'string' && /^https?:/i.test(row.url) ? row.url : '';
            const label = make(url ? 'a' : 'span', url ? classes.nameLink : classes.name, name);
            if (url) label.href = url;
            label.title = name;
            text.append(label);
            const sub = make('span', classes.sub);
            if (row.inStock === false) sub.append(make('span', classes.badgeWarning, labels.outOfStock));
            if (row.enabled === false) sub.append(make('span', classes.badge, labels.disabled));
            if (sub.hasChildNodes()) text.append(sub);
            entry.append(api.thumbnail(row.thumbnail), text);
            if (!readonly) {
                const remove = button('', classes.remove, () => {
                    const index = rows.indexOf(row);
                    if (index < 0) return;
                    rows.splice(index, 1);
                    api.orderRows(collection, rows);
                    render();
                    api.changed();
                    const next = list.children[Math.min(index, list.children.length - 1)];
                    (next?.querySelector('[data-collection-remove]') ?? field?.input)?.focus();
                    status.textContent = labels.removed.replace('%1', name);
                });
                remove.append(icon('remove'));
                remove.setAttribute('aria-label', labels.removeProduct.replace('%1', name));
                remove.dataset.adminTooltip = '';
                remove.dataset.collectionRemove = '';
                entry.append(remove);
            }
            return entry;
        }

        function render() {
            list.replaceChildren(...rows.slice(0, SHOWN).map(item));
            list.hidden = !rows.length;
            // With the add field under it, an empty list needs no words of its own (the design's Cross-sells 0).
            empty.hidden = rows.length > 0 || Boolean(field);
            more.hidden = rows.length <= SHOWN || !canManage;
            more.textContent = labels.showAll.replace('%1', String(rows.length));
            refreshHead();
            field?.refresh();
        }

        function add(listingItem) {
            rows.push(api.rowFromItem(collection, listingItem));
            api.orderRows(collection, rows);
            render();
            api.changed();
            status.textContent = labels.addedProduct.replace('%1', listingItem.name || listingItem.sku);
        }

        // The whole list, in order, with adding, pasting and removing: Manage products.
        async function manage(opener) {
            const dialog = window.hyvaAdminManageProducts;
            if (!selector || !dialog) return;
            const productName = api.form.elements.namedItem('product[name]')?.value?.trim();
            let result;
            try {
                result = await dialog.open({
                    title: productName && cardLabels.title
                        ? labels.manageTitle.replace('%1', cardLabels.title).replace('%2', productName)
                        : cardLabels.title || labels.manage,
                    rows: [...rows],
                    source: api.pickerSource(collection),
                    toRow: listingItem => api.rowFromItem(collection, listingItem),
                    include: listingItem => Number(listingItem.entity_id) > 0 && string(listingItem.entity_id) !== productId,
                    key: row => string(row[identityKey]),
                    ordered: Boolean(collection.orderKey),
                    opener,
                });
            } catch {
                api.announce(labels.openFailed);
                return;
            }
            if (!result) return;
            rows.splice(0, rows.length, ...result);
            api.orderRows(collection, rows);
            render();
            api.changed();
        }

        render();
        if (!readonly && collection.picker) {
            // The Add field and Manage products read the picker's listing through the product selector.
            api.productSelector().then(loaded => {
                selector = loaded?.listingSource ? loaded : null;
                const factory = window.hyvaAdminAddProductField;
                if (!selector || !factory) {
                    // Without them, the product selector adds products as before.
                    const choose = button(collection.picker.label, classes.button, () => api.openPicker(collection, rows, () => {
                        render();
                        api.changed();
                    }, choose));
                    fieldSlot.append(choose);
                    return;
                }
                field = factory.create({
                    label: cardLabels.add,
                    source: selector.listingSource(api.pickerSource(collection)),
                    include: listingItem => Number(listingItem.entity_id) > 0 && string(listingItem.entity_id) !== productId,
                    isAdded: listingItem => rows.some(row => string(row[identityKey]) === string(listingItem.entity_id)),
                    onAdd: add,
                    more: window.hyvaAdminManageProducts ? { label: labels.pasteHint, onClick: () => manage(field.input) } : null,
                    lead: 'plus',
                });
                fieldSlot.append(field.element);
                canManage = Boolean(window.hyvaAdminManageProducts);
                render();
            });
        }
        return card;
    }

    // Linked Products and module lists that check storefront reachability or show link attributes: the generic rows,
    // restyled by the kind's classes, in the card.
    function genericInCard(api, card, collection, rows, parentReadonly) {
        const body = card.querySelector('[data-collection-card-body]');
        const countText = card.querySelector('[data-collection-card-count-text]');
        const counter = card.querySelector('[data-collection-card-count]');
        body.append(api.genericList({ ...collection, label: '', description: '' }, rows, parentReadonly));
        const refresh = () => {
            const count = rows.length;
            if (counter) counter.textContent = String(count);
            if (countText) {
                countText.textContent = count === 1 ? api.labels.product
                    : count ? api.labels.products.replace('%1', String(count)) : api.labels.noProducts;
            }
        };
        api.root.addEventListener('product:fields-updated', refresh);
        return card;
    }

    kinds.related = {
        setup(api) {
            api.target.className = api.classes.cards;
            // A section with fields of its own (Linked Products: its link attributes) holds this template in its own
            // card; the lists then sit in that card's body without padding of their own.
            if (api.root.closest('[data-product-template]:not([data-product-card])')) {
                for (const card of api.root.querySelectorAll('[data-section-card]')) {
                    card.querySelector('header')?.setAttribute('class', api.classes.nestedHead);
                    card.querySelector('[data-collection-card-body]')?.setAttribute('class', api.classes.nestedBody);
                }
            }
            return {};
        },
        list(api, collection, rows, { readonly, parentReadonly, parent }) {
            if (parent || !collection.linkRows) return null;
            const card = api.root.querySelector('[data-collection-card="' + CSS.escape(collection.name) + '"]');
            if (!card) return null;
            return collection.reachability || collection.linkAttributes
                ? genericInCard(api, card, collection, rows, parentReadonly)
                : relatedList(api, card, collection, rows, readonly);
        },
    };
})();
