/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Manage products (templates/ui/manage-products.phtml): the products of a list in one dialog.
 *
 *   const rows = await window.hyvaAdminManageProducts.open({
 *       title: 'Products in Trio Candlesticks',
 *       rows,                                  // the list now: [{ id, name, sku, thumbnail, price, enabled, inStock }]
 *       source: { url, namespace, params },    // a product listing, as for the product selector
 *       toRow: item => ({ id: item.entity_id, name: item.name, … }), // a listing item as a row of the list
 *       opener,                                // focus returns here
 *       ordered: true,                         // rows have an order the merchant sets (drag or keyboard)
 *   });
 *
 * It resolves with the rows in their new order (the same objects for the rows that stay, toRow()'s for the added
 * ones), or null when cancelled. Search adds by name or SKU; Paste SKUs adds a list (the listing's
 * hyva_product_skus filter); the views show the enabled, disabled or out of stock rows. Nothing changes the page
 * until Done.
 */
(() => {
    'use strict';

    if (window.hyvaAdminManageProducts) return;

    const string = value => value === null || value === undefined ? '' : String(value);
    const format = (text, ...values) => values.reduce((result, value, index) => result.replace('%' + (index + 1), value), text);
    const RESULTS = 8;
    let active = null;

    function make(tag, className = '', text = '') {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text) element.textContent = text;
        return element;
    }

    function open(options = {}) {
        if (active) return Promise.resolve(null);
        const template = document.querySelector('template[data-manage-products]');
        const selector = window.hyvaAdminProductSelector;
        if (!template || !selector?.listingSource) return Promise.reject(new Error('Manage products is not on this page'));

        const labels = { ...JSON.parse(template.dataset.labels), ...(options.labels ?? {}) };
        const classes = JSON.parse(template.dataset.classes);
        const maxSkus = Number(template.dataset.maxSkus) || 200;
        const icons = new Map([...template.content.querySelectorAll('template[data-manage-icon]')]
            .map(icon => [icon.dataset.manageIcon, icon.content.firstElementChild]));
        const icon = name => icons.get(name)?.cloneNode(true) ?? make('span');
        const source = selector.listingSource(options.source ?? {});
        const key = options.key ?? (row => string(row?.id));
        const itemKey = item => string(item?.entity_id);
        const include = options.include ?? (item => Number(item.entity_id) > 0);
        const toRow = options.toRow ?? (item => ({
            id: string(item.entity_id), name: item.name, sku: item.sku, thumbnail: item.thumbnail_src, price: item.price,
            url: item.thumbnail_link, enabled: string(item.status) === '1',
            inStock: item.is_in_stock === undefined || item.is_in_stock === null ? null : string(item.is_in_stock) === '1',
        }));
        const ordered = options.ordered !== false;

        // The dialog's own copy of the list; the page's rows change only on Done.
        const entries = (options.rows ?? []).map(row => ({ key: key(row), row }));
        const inList = () => new Set(entries.map(entry => entry.key));
        let view = 'all';

        const dialog = template.content.querySelector('[data-manage-dialog]').cloneNode(true);
        const find = name => dialog.querySelector('[data-manage-' + name + ']');
        const title = find('title');
        const summary = find('summary');
        const search = find('search');
        const results = find('results');
        const optionList = find('options');
        const resultsState = find('results-state');
        const resultsCount = find('results-count');
        const pasteToggle = find('paste-toggle');
        const paste = find('paste');
        const pasteInput = find('paste-input');
        const pasteSummary = find('paste-summary');
        const pasteAdd = find('paste-add');
        const list = find('list');
        const frame = find('frame');
        const empty = find('empty');
        const status = find('status');
        const count = find('count');
        const orderNote = find('order-note');
        const viewButtons = [...dialog.querySelectorAll('[data-manage-view]')];
        title.textContent = options.title ?? '';

        const countText = total => total === 1 ? labels.product : total ? format(labels.products, total) : labels.noProducts;
        const nameOf = row => string(row.name) || string(row.sku) || ('#' + string(row.id));
        const matches = (row, name) => name === 'all' || (name === 'enabled' && row.enabled !== false)
            || (name === 'disabled' && row.enabled === false) || (name === 'out' && row.inStock === false);

        function thumbnail(url, className) {
            const preview = make('span', className);
            preview.setAttribute('aria-hidden', 'true');
            const placeholder = icon('image');
            preview.append(placeholder);
            let address;
            try {
                address = url ? new URL(url, location.href) : null;
            } catch {
                address = null;
            }
            if (address && /^https?:$/.test(address.protocol)) {
                const image = make('img', classes.image);
                image.alt = '';
                image.loading = 'lazy';
                image.draggable = false;
                image.addEventListener('load', () => placeholder.remove());
                image.addEventListener('error', () => image.remove());
                image.src = address.href;
                preview.append(image);
            }
            return preview;
        }

        function badges(row, container) {
            if (row.inStock === false) container.append(make('span', classes.badgeWarning, labels.outOfStock));
            if (row.enabled === false) container.append(make('span', classes.badge, labels.disabled));
        }

        // The list ----------------------------------------------------------------------------------------------

        function item(entry, index) {
            const { row } = entry;
            const name = nameOf(row);
            const element = make('li', classes.item);
            element.dataset.sortableItem = name;
            element.dataset.manageKey = entry.key;
            const start = make('span', classes.start);
            if (ordered) {
                const grip = make('button', classes.handle);
                grip.type = 'button';
                grip.dataset.sortableHandle = '';
                grip.setAttribute('aria-label', format(labels.move, name, index + 1));
                grip.setAttribute('aria-describedby', 'hyva-manage-products-order-help');
                grip.disabled = view !== 'all';
                grip.append(icon('grip'));
                const position = make('span', classes.position, String(index + 1));
                position.dataset.sortablePosition = '';
                start.append(grip, position);
            }
            const identity = make('span', classes.identity);
            const text = make('span', classes.identityText);
            text.append(make('span', classes.name, name));
            const sub = make('span', classes.sub);
            badges(row, sub);
            if (row.sku) sub.append(make('span', 'truncate', string(row.sku)));
            if (sub.hasChildNodes()) text.append(sub);
            identity.append(thumbnail(row.thumbnail, classes.thumbSmall), text);
            const price = make('span', classes.price, string(row.price));
            const remove = make('button', classes.remove);
            remove.type = 'button';
            remove.dataset.manageRemove = '';
            remove.dataset.adminTooltip = '';
            remove.setAttribute('aria-label', format(labels.remove, name));
            remove.append(icon('remove'));
            remove.addEventListener('click', () => {
                const position = entries.indexOf(entry);
                entries.splice(position, 1);
                render();
                const rows = [...list.children].filter(child => !child.hidden);
                (rows[Math.min(position, rows.length - 1)]?.querySelector('[data-manage-remove]') ?? search).focus();
                status.textContent = format(labels.removed, name);
            });
            element.hidden = !matches(row, view);
            element.append(start, identity, price, remove);
            return element;
        }

        function render() {
            list.replaceChildren(...entries.map(item));
            const total = entries.length;
            const text = countText(total);
            summary.textContent = format(labels.summary, text);
            count.textContent = text;
            for (const button of viewButtons) {
                const name = button.dataset.manageView;
                const amount = entries.filter(entry => matches(entry.row, name)).length;
                button.querySelector('[data-manage-view-count]').textContent = String(amount);
                // A view shows when it would show something other than every row.
                button.hidden = name !== 'all' && name !== view && (amount === 0 || amount === total);
                button.setAttribute('aria-pressed', String(name === view));
            }
            const visible = entries.filter(entry => matches(entry.row, view)).length;
            frame.hidden = !visible;
            empty.hidden = Boolean(visible);
            find('empty-text').hidden = Boolean(total);
            find('empty-title').textContent = total ? labels.viewEmpty : find('empty-title').dataset.text;
            orderNote.hidden = !ordered || view === 'all' || total < 2;
            frame.dispatchEvent(new CustomEvent('hyva:admin-sortable:mount', { bubbles: true }));
        }
        find('empty-title').dataset.text = find('empty-title').textContent.trim();

        list.addEventListener('hyva:admin-sortable:moved', event => {
            const { from, to } = event.detail ?? {};
            if (!Number.isInteger(from) || !Number.isInteger(to)) return;
            entries.splice(to, 0, entries.splice(from, 1)[0]);
        });

        for (const button of viewButtons) {
            button.addEventListener('click', () => {
                view = button.dataset.manageView;
                render();
            });
        }

        function add(items) {
            const present = inList();
            const added = [];
            for (const listingItem of items) {
                const id = itemKey(listingItem);
                if (!id || present.has(id) || !include(listingItem)) continue;
                const row = toRow(listingItem);
                entries.push({ key: key(row), row });
                present.add(id);
                added.push(row);
            }
            if (!added.length) return 0;
            if (view !== 'all' && !added.every(row => matches(row, view))) view = 'all';
            render();
            list.lastElementChild?.scrollIntoView({ block: 'nearest' });
            status.textContent = added.length === 1 ? format(labels.addedProduct, nameOf(added[0]))
                : format(labels.addedProducts, added.length);
            return added.length;
        }

        // Add by name or SKU ------------------------------------------------------------------------------------

        let searchRequest = null;
        let searchTimer = 0;
        let found = [];
        let activeIndex = -1;

        function highlight(text, query) {
            const fragment = document.createDocumentFragment();
            const lower = text.toLocaleLowerCase();
            const needle = query.toLocaleLowerCase();
            const index = needle ? lower.indexOf(needle) : -1;
            if (index < 0) {
                fragment.append(text);
                return fragment;
            }
            fragment.append(text.slice(0, index), make('mark', '', text.slice(index, index + needle.length)),
                text.slice(index + needle.length));
            return fragment;
        }

        function showResults(show) {
            results.hidden = !show;
            search.setAttribute('aria-expanded', String(show));
            if (!show) {
                activeIndex = -1;
                search.removeAttribute('aria-activedescendant');
            }
        }

        function setActive(index) {
            const options = [...optionList.children];
            activeIndex = options.length ? (index + options.length) % options.length : -1;
            options.forEach((option, position) => {
                option.toggleAttribute('data-active', position === activeIndex);
                option.setAttribute('aria-selected', String(position === activeIndex));
            });
            const current = options[activeIndex];
            if (current) {
                search.setAttribute('aria-activedescendant', current.id);
                current.scrollIntoView({ block: 'nearest' });
            } else {
                search.removeAttribute('aria-activedescendant');
            }
        }

        function drawResults(query, total) {
            const present = inList();
            optionList.replaceChildren(...found.map((listingItem, index) => {
                const added = present.has(itemKey(listingItem));
                const option = make('li', classes.option);
                option.id = 'hyva-manage-products-option-' + index;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                if (added) option.setAttribute('aria-disabled', 'true');
                const text = make('span', classes.optionText);
                const name = make('span', classes.optionName);
                name.append(highlight(string(listingItem.name) || string(listingItem.sku), query));
                const sub = make('span', classes.optionSub);
                sub.append(highlight(string(listingItem.sku), query));
                if (listingItem.price !== undefined && listingItem.price !== null && listingItem.price !== '') {
                    sub.append(' · ' + string(listingItem.price));
                }
                text.append(name, sub);
                const state = make('span', classes.optionAdd);
                if (added) {
                    state.textContent = labels.added;
                    state.classList.remove('opacity-0');
                    state.classList.add('text-muted');
                } else {
                    state.append(icon('plus'), labels.add);
                }
                option.append(thumbnail(listingItem.thumbnail_src, classes.thumb), text, state);
                option.addEventListener('pointerdown', event => event.preventDefault());
                option.addEventListener('pointermove', () => {
                    if (activeIndex !== index) setActive(index);
                });
                option.addEventListener('click', () => choose(index));
                return option;
            }));
            resultsState.hidden = found.length > 0;
            resultsState.textContent = found.length ? '' : format(labels.noResults, query);
            resultsCount.textContent = total > found.length ? format(labels.resultsMore, found.length, total)
                : format(labels.resultsCount, total);
            setActive(found.length ? Math.max(0, found.findIndex(entry => !present.has(itemKey(entry)))) : -1);
        }

        async function lookUp() {
            const query = search.value.trim();
            searchRequest?.abort();
            if (!query) {
                showResults(false);
                return;
            }
            const request = new AbortController();
            searchRequest = request;
            resultsCount.textContent = labels.searching;
            showResults(true);
            try {
                const { items, total } = await source({ search: query, filters: {}, page: 1, pageSize: RESULTS,
                    signal: request.signal });
                if (request.signal.aborted) return;
                found = items.filter(include);
                drawResults(query, Math.max(total - (items.length - found.length), found.length));
            } catch {
                if (request.signal.aborted) return;
                found = [];
                optionList.replaceChildren();
                resultsState.hidden = false;
                resultsState.textContent = labels.searchFailed;
                resultsCount.textContent = '';
            }
        }

        function choose(index) {
            const listingItem = found[index];
            if (!listingItem || inList().has(itemKey(listingItem))) return;
            add([listingItem]);
            drawResults(search.value.trim(), found.length);
            setActive(index);
            search.focus();
        }

        search.addEventListener('input', () => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(lookUp, 200);
        });
        search.addEventListener('focus', () => {
            if (search.value.trim() && found.length) showResults(true);
        });
        search.addEventListener('blur', () => setTimeout(() => {
            if (!results.contains(document.activeElement) && document.activeElement !== search) showResults(false);
        }));
        search.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (results.hidden) {
                    if (search.value.trim()) showResults(true);
                    return;
                }
                setActive(activeIndex + (event.key === 'ArrowDown' ? 1 : -1));
            } else if (event.key === 'Enter') {
                event.preventDefault();
                if (!results.hidden && activeIndex >= 0) choose(activeIndex);
            } else if (event.key === 'Escape' && !results.hidden) {
                // Escape closes the results first, then the dialog.
                event.preventDefault();
                event.stopPropagation();
                showResults(false);
            }
        });
        find('paste-hint').addEventListener('click', () => {
            showResults(false);
            togglePaste(true);
        });

        // Paste SKUs --------------------------------------------------------------------------------------------

        let pasteRequest = null;
        let pasteTimer = 0;
        let pasteFound = [];

        function togglePaste(show) {
            paste.hidden = !show;
            pasteToggle.setAttribute('aria-expanded', String(show));
            if (show) {
                pasteInput.focus();
            } else {
                pasteRequest?.abort();
            }
        }

        function summaryLine(iconName, text, codes = []) {
            const line = make('li', classes.pasteLine);
            const content = make('span', 'grid gap-1');
            content.append(make('span', '', text));
            if (codes.length) {
                const missing = make('span', classes.pasteMissing);
                missing.append(...codes.map(code => make('code', classes.code, code)));
                content.append(missing);
            }
            const mark = icon(iconName);
            mark.classList.add('mt-0.5', 'size-4', 'flex-none');
            line.append(mark, content);
            return line;
        }

        function setPasteButton(amount) {
            pasteAdd.disabled = !amount;
            pasteAdd.textContent = amount === 1 ? labels.pasteAddOne : amount ? format(labels.pasteAdd, amount) : labels.pasteAddNone;
        }

        async function checkPaste() {
            pasteRequest?.abort();
            const skus = [...new Set(pasteInput.value.split(/[\n\r,;\t]+/).map(sku => sku.trim()).filter(Boolean))];
            pasteFound = [];
            setPasteButton(0);
            if (!skus.length) {
                pasteSummary.replaceChildren();
                return;
            }
            if (skus.length > maxSkus) {
                pasteSummary.replaceChildren(summaryLine('missing', format(labels.pasteTooMany, maxSkus)));
                return;
            }
            const request = new AbortController();
            pasteRequest = request;
            pasteSummary.replaceChildren(make('li', '', labels.pasteChecking));
            let items;
            try {
                ({ items } = await source({ search: '', filters: { skus: skus.join('\n') }, page: 1, pageSize: maxSkus,
                    signal: request.signal }));
            } catch {
                if (!request.signal.aborted) pasteSummary.replaceChildren(summaryLine('missing', labels.searchFailed));
                return;
            }
            if (request.signal.aborted) return;
            // SKUs compare as Magento stores them: case-insensitively.
            const bySku = new Map(items.filter(include).map(listingItem => [string(listingItem.sku).toLocaleLowerCase(), listingItem]));
            const present = inList();
            const missing = [];
            let already = 0;
            for (const sku of skus) {
                const listingItem = bySku.get(sku.toLocaleLowerCase());
                if (!listingItem) missing.push(sku);
                else if (present.has(itemKey(listingItem))) already++;
                else if (!pasteFound.includes(listingItem)) pasteFound.push(listingItem);
            }
            const lines = [];
            if (pasteFound.length || already) lines.push(summaryLine('ok', format(labels.pasteFound, pasteFound.length + already)));
            if (already) lines.push(summaryLine('ok', format(labels.pasteAlready, already)));
            if (missing.length) lines.push(summaryLine('missing', format(labels.pasteMissing, missing.length), missing));
            pasteSummary.replaceChildren(...lines);
            setPasteButton(pasteFound.length);
        }

        pasteToggle.addEventListener('click', () => togglePaste(paste.hidden));
        pasteInput.addEventListener('input', () => {
            clearTimeout(pasteTimer);
            pasteTimer = setTimeout(checkPaste, 300);
        });
        pasteInput.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                togglePaste(false);
                pasteToggle.focus();
            }
        });
        find('paste-cancel').addEventListener('click', () => {
            togglePaste(false);
            pasteToggle.focus();
        });
        pasteAdd.addEventListener('click', () => {
            add(pasteFound);
            pasteInput.value = '';
            pasteSummary.replaceChildren();
            setPasteButton(0);
            togglePaste(false);
            pasteToggle.focus();
        });

        // Open and close ----------------------------------------------------------------------------------------

        let result = null;
        dialog.querySelectorAll('[data-manage-cancel]').forEach(button => button.addEventListener('click', () => dialog.close()));
        find('done').addEventListener('click', () => {
            result = entries.map(entry => entry.row);
            dialog.close();
        });
        dialog.addEventListener('click', event => {
            if (!paste.hidden && !paste.contains(event.target) && !pasteToggle.contains(event.target)) togglePaste(false);
        });

        return new Promise(resolve => {
            dialog.addEventListener('close', () => {
                searchRequest?.abort();
                pasteRequest?.abort();
                clearTimeout(searchTimer);
                clearTimeout(pasteTimer);
                dialog.remove();
                active = null;
                if (options.opener instanceof HTMLElement && options.opener.isConnected) {
                    options.opener.focus({ preventScroll: true });
                }
                resolve(result);
            }, { once: true });
            active = dialog;
            document.body.append(dialog);
            render();
            dialog.showModal();
            search.focus();
        });
    }

    window.hyvaAdminManageProducts = {
        open,
        close: () => active?.close(),
        get isOpen() { return active !== null; },
    };
})();
