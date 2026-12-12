/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Bundle items (product/collection/bundle.phtml). "Ship the items" choice cards drive Magento's shipment type select,
 * kept hidden. The Options card says how many options there are and what shoppers pay; under it, a card per option:
 * its name, how shoppers pick (a quiet link that opens Edit option), Add products (Manage products), edit and remove,
 * then its items in the same columns in every option: grip, default star, thumbnail, name and SKU (with Out of stock
 * or Disabled), the price (or, for a fixed-price bundle, what the item adds), default quantity and Can change. Options
 * and items reorder by their grips (drag, or Space and the arrow keys). Edit option and Add option share one dialog
 * (product/bundle-option-dialog.phtml).
 *
 * Every change goes to the option and selection rows and through api.changed(): what is posted is the generic
 * collection payload (postFields), exactly as before. A spec this script does not know (another field on an option or
 * an item) keeps the generic rendering.
 */
(() => {
    'use strict';

    const kinds = window.hyvaAdminProductCollectionKinds ??= {};
    const OPTIONS = 'bundle_options[bundle_options]';
    const OPTION_FIELDS = ['title', 'type', 'required', 'bundle_selections'];
    const ITEM_FIELDS = ['is_default', 'selection_price_value', 'selection_price_type', 'selection_qty', 'selection_can_change_qty'];
    const TYPES = { radio: 'howRadio', select: 'howSelect', checkbox: 'howCheckbox', multi: 'howMulti' };

    // A formatted price ("$1,049.00", "€ 1.049,00") as a number, read with the store's symbols.
    function priceNumber(value, format) {
        if (typeof value === 'number') return Number.isFinite(value) ? value : null;
        if (typeof value !== 'string' || value.trim() === '') return null;
        const { decimal = '.', group = ',' } = format ?? {};
        let text = group ? value.split(group).join('') : value;
        text = text.split(decimal).join('.').replace(/[^0-9.-]/g, '');
        const number = parseFloat(text);
        return Number.isFinite(number) ? number : null;
    }

    // A price in the store's pattern; whole amounts without decimals, as the design writes a range.
    function formatPrice(value, format) {
        const { pattern = '%s', decimal = '.', group = ',' } = format ?? {};
        const rounded = Math.round(value * 100) / 100;
        const [whole, fraction] = rounded.toFixed(Number.isInteger(rounded) ? 0 : 2).split('.');
        const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, group);
        return pattern.replace('%s', fraction ? grouped + decimal + fraction : grouped);
    }

    /*
     * The Edit option / Add an option dialog: one per page, moved out of the product form so its inputs are never
     * posted and never mark the form as changed. open() resolves with { title, type, required } or null.
     */
    let optionDialog = null;
    function dialog() {
        if (optionDialog) return optionDialog;
        const template = document.querySelector('template[data-bundle-option-dialog-template]');
        if (!template || typeof HTMLDialogElement === 'undefined') return null;
        const labels = window.hyvaAdminUtils.json(template, 'labels', {});
        const classes = window.hyvaAdminUtils.json(template, 'classes', {});
        const element = template.content.firstElementChild.cloneNode(true);
        document.body.append(element);
        const form = element.querySelector('[data-bundle-option-form]');
        const title = element.querySelector('[data-bundle-option-title]');
        const name = element.querySelector('[data-bundle-option-name]');
        const nameError = element.querySelector('[data-bundle-option-name-error]');
        const required = element.querySelector('[data-bundle-option-required]');
        const apply = element.querySelector('[data-bundle-option-apply]');
        const types = element.querySelector('[data-bundle-option-types]');
        let other = null;
        let pending = null;

        const radios = () => [...types.querySelectorAll('input[type="radio"]')];

        // A type Magento's four tiles do not cover (a module's input type) gets a tile of its own under Other.
        function otherTiles(options) {
            other?.remove();
            other = null;
            const known = new Set(radios().map(radio => radio.value));
            const extra = options.filter(option => !known.has(String(option.value)));
            if (!extra.length) return;
            other = document.createElement('div');
            other.className = classes.group;
            other.setAttribute('role', 'group');
            const label = document.createElement('p');
            label.className = classes.groupLabel;
            label.id = 'hyva-bundle-option-other';
            label.textContent = labels.other;
            other.setAttribute('aria-labelledby', label.id);
            const cards = document.createElement('div');
            cards.className = classes.cards;
            for (const option of extra) {
                const card = document.createElement('label');
                card.className = classes.card;
                const radio = document.createElement('input');
                radio.type = 'radio';
                radio.className = classes.input;
                radio.name = 'hyva_bundle_option_type';
                radio.value = String(option.value);
                const text = document.createElement('span');
                text.className = classes.text;
                const heading = document.createElement('span');
                heading.className = classes.title;
                heading.textContent = String(option.label ?? option.value);
                const mark = document.createElement('span');
                mark.className = classes.mark;
                mark.setAttribute('aria-hidden', 'true');
                text.append(heading);
                card.append(radio, text, mark);
                cards.append(card);
            }
            other.append(label, cards);
            types.append(other);
        }

        function close(result) {
            const resolve = pending?.resolve;
            const opener = pending?.opener;
            pending = null;
            if (element.open) element.close();
            resolve?.(result);
            if (!result && opener?.isConnected) opener.focus({ preventScroll: true });
        }

        form.addEventListener('submit', event => {
            event.preventDefault();
            const value = name.value.trim();
            nameError.hidden = Boolean(value);
            if (value) name.removeAttribute('aria-invalid');
            else name.setAttribute('aria-invalid', 'true');
            if (!value) {
                name.focus();
                return;
            }
            const type = radios().find(radio => radio.checked)?.value ?? '';
            close({ title: value, type, required: required.checked });
        });
        name.addEventListener('input', () => {
            if (name.value.trim()) {
                nameError.hidden = true;
                name.removeAttribute('aria-invalid');
            }
        });
        element.querySelectorAll('[data-bundle-option-cancel]').forEach(button => {
            button.addEventListener('click', () => close(null));
        });
        element.addEventListener('cancel', event => {
            event.preventDefault();
            close(null);
        });
        element.addEventListener('click', event => {
            if (event.target === element) close(null);
        });

        optionDialog = {
            open({ mode, option, typeOptions, opener }) {
                if (pending) close(null);
                otherTiles(typeOptions);
                const add = mode === 'add';
                title.textContent = add ? labels.add : labels.edit;
                apply.textContent = add ? labels.addApply : labels.apply;
                name.value = option.title;
                nameError.hidden = true;
                name.removeAttribute('aria-invalid');
                const available = new Set(typeOptions.map(item => String(item.value)));
                for (const radio of radios()) {
                    radio.disabled = !available.has(radio.value);
                    radio.closest('label').hidden = radio.disabled;
                    radio.checked = radio.value === option.type;
                }
                for (const group of types.querySelectorAll('[role="group"]')) {
                    group.hidden = !group.querySelector('label:not([hidden])');
                }
                if (!radios().some(radio => radio.checked)) {
                    const first = radios().find(radio => !radio.disabled);
                    if (first) first.checked = true;
                }
                required.checked = option.required;
                return new Promise(resolve => {
                    pending = { resolve, opener };
                    element.showModal();
                    name.focus();
                    if (!add) name.select();
                });
            },
        };
        return optionDialog;
    }

    function bundleOptions(api, card, collection, rows, readonly) {
        const { make, button, icon, labels, classes, string, read, write, form } = api;
        const fields = Object.fromEntries(collection.fields.map(field => [field.path, field]));
        const items = fields.bundle_selections.collection;
        const itemFields = Object.fromEntries(items.fields.map(field => [field.path, field]));
        const defaultField = itemFields.is_default;
        const canField = itemFields.selection_can_change_qty;
        const quantityField = itemFields.selection_qty;
        const priceField = itemFields.selection_price_value;
        const priceTypeField = itemFields.selection_price_type;
        const requiredField = fields.required;
        const typeField = fields.type;
        const format = items.priceFormat;
        const priceTrigger = priceField.showWhenUnchecked
            && form.querySelector('input[type="checkbox"][name="' + CSS.escape(priceField.showWhenUnchecked) + '"]');
        const fixedPrice = () => Boolean(priceTrigger && !priceTrigger.checked);
        // An item's settings follow its option's input type, as in the generic rendering (singleUnless, clearWhenParent).
        const isParent = (condition, option) => Boolean(condition?.values.includes(string(read(option, condition.path))));
        const single = option => Boolean(defaultField.singleUnless) && !isParent(defaultField.singleUnless, option);
        const several = option => isParent(canField.clearWhenParent ?? defaultField.singleUnless, option);
        const isOn = (row, field) => string(read(row, field.path)) === string(field.values.true);
        const isRequired = option => string(read(option, 'required')) === string(requiredField.values.true);

        const descriptions = [...card.querySelectorAll('[data-collection-card-desc]')];
        const headActions = card.querySelector('[data-collection-card-actions]');
        const body = card.querySelector('[data-collection-card-body]');
        const status = make('p', 'sr-only');
        status.setAttribute('role', 'status');
        const help = make('p', 'sr-only', labels.reorderHelp);
        help.id = api.nextId('help');
        const canTip = make('p', 'sr-only', labels.canChangeTip);
        canTip.id = api.nextId('can-change-tip');
        body.append(status, help, canTip);
        const error = api.root.querySelector('[data-collection-error]');
        if (error) {
            error.className = classes.error;
            card.append(error);
        }

        const optionsList = make('div', classes.options);
        const foot = make('div', classes.foot);
        const footText = make('p', classes.footText);
        const wrapper = make('div', 'contents');
        wrapper.append(optionsList, foot);
        const reorderOptions = !readonly && collection.orderKey && collection.reorder !== false;
        const optionTitle = option => string(read(option, 'title')).trim() || labels.untitled;
        const optionSorter = reorderOptions && api.reorderer({
            cards: optionsList, rows, collection, status, help, nameOf: optionTitle,
        });

        function addButton(label, className, onClick) {
            const element = button('', className, onClick);
            const plus = icon('plus');
            plus.setAttribute('class', classes.addIcon);
            element.append(plus, document.createTextNode(label));
            return element;
        }

        const headAdd = !readonly && addButton(labels.addOption, classes.addOption, () => addOption(headAdd));
        if (headAdd) {
            headAdd.dataset.bundleAddOption = '';
            headActions?.append(headAdd);
        }
        foot.append(footText);
        const footAdd = !readonly && addButton(labels.addOption, classes.addOption, () => addOption(footAdd));
        if (footAdd) foot.append(footAdd);

        const empty = make('div', 'ha-empty is-compact');
        const emptyIcon = make('span', 'ha-empty-icon');
        emptyIcon.append(icon('empty'));
        empty.append(emptyIcon, make('p', 'ha-empty-title', labels.emptyTitle), make('p', 'ha-empty-text', labels.emptyText));
        if (!readonly) {
            const actions = make('div', 'ha-empty-actions');
            const emptyAdd = addButton(labels.addOption, classes.addOption, () => addOption(emptyAdd));
            actions.append(emptyAdd);
            empty.append(actions);
        }
        body.append(empty);

        // ---- what shoppers pay ----

        function available(item) {
            return item.enabled !== false && item.inStock !== false;
        }

        // A bundle's special price is a percentage of its price; null when the page can't tell whether it applies
        // today (special price dates).
        function discount() {
            const field = name => form.elements.namedItem('product[' + name + ']');
            const special = field('special_price');
            const value = special instanceof HTMLInputElement ? special.value.trim() : '';
            if (value === '') return 1;
            const dated = ['special_from_date', 'special_to_date']
                .some(name => field(name) instanceof HTMLInputElement && field(name).value.trim() !== '');
            const percent = Number(value);
            return !dated && Number.isFinite(percent) && percent > 0 && percent <= 100 ? percent / 100 : null;
        }

        // The lowest and highest price of the bundle with its default quantities, or null when it can't be worked out
        // from what the page knows (an unknown price, a dated special price or tier prices, which depend on the
        // customer group and quantity, an option shoppers can't fill).
        function priceRange() {
            const factor = discount();
            if (factor === null || form.querySelector('input[name^="product[tier_price]["]')) {
                return null;
            }
            const fixed = fixedPrice();
            let base = 0;
            if (fixed) {
                const price = form.elements.namedItem('product[price]');
                base = price instanceof HTMLInputElement ? Number(price.value) : NaN;
                if (price?.value === '' || !Number.isFinite(base)) return null;
            }
            let low = base;
            let high = base;
            for (const option of rows) {
                const choices = (option.bundle_selections ?? []).filter(available);
                if (!choices.length) {
                    if (isRequired(option)) return null;
                    continue;
                }
                const values = choices.map(item => {
                    const quantity = Number(read(item, quantityField.path));
                    if (!Number.isFinite(quantity) || quantity <= 0) return null;
                    if (!fixed) {
                        return typeof item.priceValue === 'number' && item.specialPrice === false
                            ? item.priceValue * quantity : null;
                    }
                    const value = Number(read(item, priceField.path));
                    if (!Number.isFinite(value)) return null;
                    const percent = string(read(item, priceTypeField.path)) === '1';
                    return (percent ? base * value / 100 : value) * quantity;
                });
                if (values.some(value => value === null)) return null;
                if (isRequired(option)) low += Math.min(...values);
                high += several(option) ? values.reduce((sum, value) => sum + value, 0) : Math.max(...values);
            }
            return rows.length ? [low * factor, high * factor] : null;
        }

        function summary() {
            const count = rows.length;
            const text = count === 1 ? labels.option : labels.options.replace('%1', String(count));
            const range = count ? priceRange() : null;
            if (!range) return count ? text : labels.noOptions;
            const [low, high] = range.map(value => formatPrice(value, format));
            const pay = low === high ? labels.pay.replace('%1', low)
                : labels.payRange.replace('%1', low).replace('%2', high);
            return text + ' · ' + pay;
        }

        function refreshSummary() {
            const text = summary();
            for (const description of descriptions) {
                description.textContent = text;
                description.hidden = !rows.length;
            }
            footText.textContent = text;
            foot.hidden = rows.length < 2;
            empty.hidden = Boolean(rows.length);
            if (headAdd) headAdd.hidden = !rows.length;
        }

        // ---- an option ----

        function how(option) {
            const type = string(read(option, 'type'));
            const known = TYPES[type];
            let text = known ? labels[known] : '';
            if (!text) {
                const label = typeField.options.find(item => string(item.value) === type)?.label;
                text = label ? labels.howOther.replace('%1', label) : several(option) ? labels.howSeveral : labels.howOne;
            }
            return text;
        }

        async function editOption(option, opener, mode = 'edit') {
            const editor = dialog();
            if (!editor) return null;
            return editor.open({
                mode,
                opener,
                typeOptions: typeField.options,
                option: {
                    title: string(read(option, 'title')),
                    type: string(read(option, 'type') ?? typeField.default),
                    required: mode === 'add' ? isOn(option, requiredField) || read(option, 'required') === undefined
                        : isRequired(option),
                },
            });
        }

        function applyOption(option, result) {
            write(option, 'title', result.title);
            if (result.type) write(option, 'type', result.type);
            write(option, 'required', requiredField.values[result.required ? 'true' : 'false']);
        }

        async function edit(option, opener, focus) {
            const result = await editOption(option, opener);
            if (!result) return;
            applyOption(option, result);
            redrawOption(option, focus);
            api.changed();
            status.textContent = labels.updated.replace('%1', optionTitle(option));
        }

        async function addOption(opener) {
            const option = { ...(collection.defaults ?? {}) };
            for (const field of collection.fields) {
                if (field.type === 'collection') write(option, field.path, []);
                else if (field.default !== null && field.default !== undefined) write(option, field.path, field.default);
            }
            const result = await editOption(option, opener, 'add');
            if (!result) return;
            applyOption(option, result);
            rows.push(option);
            api.orderRows(collection, rows);
            render();
            api.changed();
            optionsList.lastElementChild?.querySelector('[data-bundle-add-products]')?.focus();
            status.textContent = labels.added.replace('%1', optionTitle(option));
        }

        function removeOption(option) {
            const index = rows.indexOf(option);
            if (index < 0) return;
            const name = optionTitle(option);
            api.deleteRow(collection, option, rows, index);
            api.orderRows(collection, rows);
            render();
            api.changed();
            const next = optionsList.children[Math.min(index, optionsList.children.length - 1)];
            (next?.querySelector('[data-bundle-remove-option]') ?? (rows.length ? headAdd : empty.querySelector('button')))
                ?.focus();
            status.textContent = labels.optionRemoved.replace('%1', name);
        }

        // Add products opens Manage products for the option; without it, the collection's product selector.
        async function manage(option, opener) {
            const selections = option.bundle_selections;
            const done = () => {
                redrawOption(option, '[data-bundle-add-products]');
                api.changed();
            };
            const selector = await api.productSelector();
            const manager = window.hyvaAdminManageProducts;
            if (!selector?.listingSource || !manager) {
                api.openPicker(items, selections, done, opener);
                return;
            }
            let result;
            try {
                result = await manager.open({
                    title: labels.manageTitle.replace('%1', optionTitle(option)),
                    rows: [...selections],
                    source: api.pickerSource(items),
                    toRow: item => {
                        const row = api.rowFromItem(items, item);
                        // Shown, never posted (postFields): where the product is edited, its state and price.
                        row.url ??= item.thumbnail_link;
                        if (item.status !== undefined) row.enabled ??= string(item.status) === '1';
                        if (item.is_in_stock !== undefined && item.is_in_stock !== null) {
                            row.inStock ??= string(item.is_in_stock) === '1';
                        }
                        row.priceValue ??= priceNumber(item.price, format);
                        return row;
                    },
                    key: row => string(row[items.identityKey ?? 'product_id']),
                    ordered: Boolean(!readonly && items.orderKey),
                    opener,
                });
            } catch {
                api.announce(labels.openFailed);
                return;
            }
            if (!result) return;
            selections.splice(0, selections.length, ...result);
            api.orderRows(items, selections);
            done();
        }

        function optionCard(option) {
            if (!Array.isArray(option.bundle_selections)) write(option, 'bundle_selections', []);
            const name = optionTitle(option);
            const entry = make('section', classes.option);
            entry.dataset.bundleOption = '';
            entry.dataset.collectionProduct = api.nextId('option');
            const titleId = api.nextId('option-title');
            entry.setAttribute('aria-labelledby', titleId);

            const head = make('div', classes.optionHead);
            // Every option and item has its grip, as in the design, even when it is the only one.
            head.append(optionSorter ? optionSorter.handle(entry, option, name)
                : make('span', classes.optionGripSpacer));
            const text = make('div', classes.optionText);
            const heading = make('h3', classes.optionTitle, name);
            heading.id = titleId;
            if (!string(read(option, 'title')).trim()) heading.classList.add(...classes.optionUntitled.split(' '));
            const required = isRequired(option) ? labels.required : labels.optional;
            const line = how(option) + ' · ' + required;
            const meta = readonly ? make('p', classes.optionMeta) : button('', classes.optionMeta,
                () => edit(option, meta, '[data-bundle-edit-meta]'));
            meta.append(icon(several(option) ? 'several' : 'one'), make('span', '', line));
            if (!readonly) {
                meta.dataset.bundleEditMeta = '';
                meta.setAttribute('aria-label', labels.editHow.replace('%1', name).replace('%2', how(option))
                    .replace('%3', required));
            }
            text.append(heading, meta);
            head.append(text);

            if (!readonly) {
                const actions = make('div', classes.optionActions);
                if (items.picker) {
                    const add = addButton(labels.addProducts, classes.addProducts, () => manage(option, add));
                    add.dataset.bundleAddProducts = '';
                    actions.append(add);
                }
                const pencil = button('', classes.icon, () => edit(option, pencil, '[data-bundle-edit]'));
                pencil.append(icon('edit'));
                pencil.setAttribute('aria-label', labels.editOptionFor.replace('%1', name));
                pencil.dataset.adminTooltip = labels.editOption;
                pencil.dataset.bundleEdit = '';
                const remove = button('', classes.removeOption, () => removeOption(option));
                remove.append(icon('trash'));
                remove.setAttribute('aria-label', labels.removeOptionFor.replace('%1', name));
                remove.dataset.adminTooltip = labels.removeOption;
                remove.dataset.bundleRemoveOption = '';
                actions.append(pencil, remove);
                head.append(actions);
            }
            entry.append(head);
            entry.append(...itemsList(option, name));
            return entry;
        }

        function redrawOption(option, focus) {
            const index = rows.indexOf(option);
            const current = optionsList.children[index];
            if (!current) {
                render();
                return;
            }
            api.pickers(current, 'unmounting');
            const next = optionCard(option);
            current.replaceWith(next);
            api.pickers(next, 'mounted');
            refreshSummary();
            if (focus) next.querySelector(focus)?.focus();
        }

        // ---- the option's items ----

        function itemsList(option, optionName) {
            const selections = option.bundle_selections;
            const one = single(option);
            const multi = several(option);
            // As the generic rendering does: one default at most where shoppers pick one item, and no quantity
            // changes where they pick several.
            if (one) {
                const first = selections.find(row => isOn(row, defaultField));
                for (const row of selections) {
                    if (row !== first) write(row, defaultField.path, defaultField.values.false);
                }
            }
            if (multi) {
                for (const row of selections) write(row, canField.path, canField.values.false);
            }
            if (!selections.length) {
                const note = make('p', classes.emptyItems, labels.noItems);
                if (!readonly && items.picker) {
                    const add = button(labels.addProducts, classes.link, () => manage(option, add));
                    note.append(add);
                }
                return [note];
            }

            const fixed = fixedPrice();
            const columns = fixed ? classes.columnsFixed : classes.columnsDynamic;
            const headLabel = (value, className = '') => {
                const label = make('span', className, value);
                label.setAttribute('aria-hidden', 'true');
                return label;
            };
            const head = make('div', classes.itemsHead + ' ' + columns);
            const canHead = make('span', classes.headCell);
            const tip = make('button', classes.tip);
            tip.type = 'button';
            tip.append(icon('info'));
            tip.setAttribute('aria-label', labels.canChangeTipButton);
            tip.dataset.adminTooltip = labels.canChangeTip;
            canHead.append(headLabel(labels.canChangeColumn), tip);
            head.append(make('span'), headLabel(labels.itemColumn),
                headLabel(fixed ? labels.addsColumn : labels.priceColumn, classes.headEnd),
                headLabel(labels.quantityColumn, classes.headEnd), canHead);

            const list = make('ol', classes.items);
            list.setAttribute('aria-label', labels.itemsIn.replace('%1', optionName));
            const itemStatus = make('p', 'sr-only');
            itemStatus.setAttribute('role', 'status');
            const reorder = !readonly && items.orderKey && items.reorder !== false;
            const sorter = reorder && api.reorderer({ cards: list, rows: selections, collection: items, status: itemStatus, help });
            const stars = new Map();

            function nameOf(row) {
                return row.name || row.sku || ('#' + row[items.identityKey ?? 'product_id']);
            }

            function refreshStar(star, row) {
                const on = isOn(row, defaultField);
                star.setAttribute('aria-pressed', String(on));
                star.dataset.adminTooltip = on ? (one ? labels.defaultOne : labels.defaultSeveral) : labels.makeDefault;
            }

            function toggleDefault(row) {
                const on = !isOn(row, defaultField);
                if (one && on) {
                    for (const other of selections) write(other, defaultField.path, defaultField.values.false);
                }
                write(row, defaultField.path, defaultField.values[on ? 'true' : 'false']);
                stars.forEach((entry, star) => refreshStar(star, entry));
                api.changed();
                itemStatus.textContent = (on ? (one ? labels.isDefault : labels.isADefault) : labels.notDefault)
                    .replace('%1', nameOf(row));
            }

            function removeItem(row) {
                const index = selections.indexOf(row);
                if (index < 0) return;
                const name = nameOf(row);
                selections.splice(index, 1);
                api.orderRows(items, selections);
                redrawOption(option);
                api.changed();
                const card = optionsList.children[rows.indexOf(option)];
                const next = card?.querySelectorAll('[data-collection-product] [data-collection-remove]')[
                    Math.min(index, selections.length - 1)];
                (next ?? card?.querySelector('[data-bundle-add-products]') ?? card?.querySelector('button'))?.focus();
                status.textContent = labels.removedFrom.replace('%1', name).replace('%2', optionName);
            }

            function identity(row, name) {
                const wrapper = make('div', classes.identity);
                const star = button('', classes.star, () => toggleDefault(row));
                star.append(icon('star'));
                star.setAttribute('aria-label', labels.defaultFor.replace('%1', name));
                star.dataset.bundleStar = '';
                star.disabled = Boolean(readonly || defaultField.disabled);
                refreshStar(star, row);
                stars.set(star, row);
                const text = make('div', classes.identityText);
                const url = typeof row.url === 'string' && /^https?:/i.test(row.url) ? row.url : '';
                const label = make(url ? 'a' : 'span', url ? classes.nameLink : classes.name, name);
                label.dataset.rowText = '';
                if (url) label.href = url;
                const sub = make('div', classes.sub);
                if (row.inStock === false) sub.append(make('span', classes.badgeWarning, labels.outOfStock));
                if (row.enabled === false) sub.append(make('span', classes.badge, labels.disabled));
                if (row.sku) sub.append(make('span', 'truncate', string(row.sku)));
                text.append(label);
                if (sub.hasChildNodes()) text.append(sub);
                const thumbnail = api.thumbnail(row.thumbnail);
                thumbnail.setAttribute('class', classes.thumbnail);
                wrapper.append(star, thumbnail, text);
                return wrapper;
            }

            // Open product and Remove, on a plate at the end of the item (ProductList::ROW_ACTIONS).
            function rowActions(row, name) {
                const plate = make('div', classes.rowActions);
                plate.setAttribute('role', 'group');
                plate.setAttribute('aria-label', labels.actionsFor.replace('%1', name));
                const url = typeof row.url === 'string' && /^https?:/i.test(row.url) ? row.url : '';
                if (url) {
                    const open = make('a', classes.action);
                    open.href = url;
                    open.append(icon('open'));
                    open.setAttribute('aria-label', labels.open.replace('%1', name));
                    open.dataset.adminTooltip = '';
                    plate.append(open);
                }
                if (!readonly) {
                    const remove = button('', classes.remove, () => removeItem(row));
                    remove.append(icon('trash'));
                    remove.setAttribute('aria-label', labels.removeFrom.replace('%1', name).replace('%2', optionName));
                    remove.dataset.adminTooltip = '';
                    remove.dataset.collectionRemove = '';
                    plate.append(remove);
                }
                return plate.childElementCount ? plate : null;
            }

            // The default quantity, can change and fixed-price controls are the generic ones (validation, integer
            // quantities, switches), relabelled for the row.
            function control(field, row, inline = true) {
                const definition = field.integerFrom
                    ? { ...field, integer: string(read(row, field.integerFrom)) !== '0' } : field;
                const result = api.control(definition, read(row, field.path), value => {
                    write(row, field.path, value);
                    api.sync();
                    refreshSummary();
                }, '', inline);
                result.input.disabled = Boolean(readonly || field.disabled);
                return result;
            }

            function priceCell(row, name) {
                if (!fixed) {
                    const price = make('span', classes.number);
                    price.dataset.rowText = '';
                    price.append(make('span', classes.cellLabel, labels.priceColumn + ' '));
                    price.append(document.createTextNode(string(row.price ?? '') || '—'));
                    return price;
                }
                const cell = make('div', classes.cell);
                const value = control(priceField, row);
                const type = control(priceTypeField, row);
                // A native select joined to the input: € (a fixed amount) or % (a percentage of the bundle's price).
                const select = type.input;
                delete select.dataset.configPicker;
                select.className = classes.priceType;
                select.setAttribute('aria-label', labels.priceTypeFor.replace('%1', name));
                const currency = (format?.pattern ?? '').replace('%s', '').trim();
                for (const option of select.options) {
                    if (option.value === '0' && currency) {
                        option.setAttribute('aria-label', option.textContent);
                        option.textContent = currency;
                    } else if (option.value === '1') {
                        option.setAttribute('aria-label', option.textContent);
                        option.textContent = labels.percent;
                    }
                }
                value.input.classList.add(...classes.priceInput.split(' '));
                value.input.setAttribute('aria-label', labels.addsFor.replace('%1', name));
                const group = make('div', classes.priceGroup);
                const box = make('span', classes.priceTypeBox);
                const chevron = icon('chevron');
                chevron.setAttribute('class', classes.priceTypeChevron);
                chevron.setAttribute('aria-hidden', 'true');
                box.append(select, chevron);
                group.append(box, value.input);
                const label = make('span', classes.cellLabel, labels.addsColumn);
                cell.append(label, group);
                return cell;
            }

            function item(row) {
                const name = nameOf(row);
                const entry = make('li', classes.item + ' ' + columns);
                entry.dataset.collectionProduct = string(row[items.identityKey ?? 'product_id']);
                entry.dataset.productField = '';
                entry.dataset.productFieldCode = items.name;
                if (row.enabled === false) entry.dataset.off = '';
                entry.append(sorter ? sorter.handle(entry, row, name) : make('span'));
                entry.append(identity(row, name), priceCell(row, name));
                const actions = rowActions(row, name);
                if (actions) entry.children[1].append(actions);

                const quantity = control(quantityField, row);
                quantity.wrapper.className = classes.rowField + ' ' + classes.cell;
                quantity.wrapper.querySelector('label').className = classes.rowLabel;
                quantity.wrapper.querySelector('label').textContent = labels.quantityColumn;
                quantity.input.setAttribute('aria-label', labels.quantityFor.replace('%1', name));
                entry.append(quantity.wrapper);

                if (multi) {
                    const cell = make('div', classes.cell);
                    cell.append(make('span', classes.cellLabel, labels.canChangeColumn));
                    const none = make('span', classes.none, '—');
                    none.tabIndex = 0;
                    none.setAttribute('aria-label', labels.canChangeNone);
                    none.dataset.adminTooltip = labels.canChangeNone;
                    cell.append(none);
                    entry.append(cell);
                } else {
                    const can = control(canField, row);
                    can.wrapper.className = classes.switchField + ' ' + classes.cell;
                    can.wrapper.querySelector('label').className = classes.rowLabel;
                    can.wrapper.querySelector('label').textContent = labels.canChangeColumn;
                    can.input.setAttribute('aria-label', labels.canChangeFor.replace('%1', name));
                    can.input.setAttribute('aria-describedby', canTip.id);
                    entry.append(can.wrapper);
                }

                return entry;
            }

            list.append(...selections.map(item));
            return [head, list, itemStatus];
        }

        function render() {
            optionSorter?.reset();
            api.pickers(optionsList, 'unmounting');
            optionsList.replaceChildren(...rows.map(optionCard));
            api.pickers(optionsList, 'mounted');
            refreshSummary();
        }

        // Price changes elsewhere on the page (the bundle's price, Dynamic price, a special price) change the summary;
        // Dynamic price also changes the columns.
        form.addEventListener('change', event => {
            if (event.target === priceTrigger) {
                render();
                return;
            }
            refreshSummary();
        });
        form.addEventListener('input', event => {
            if (/^product\[(price|special_price|special_from_date|special_to_date)\]$/.test(event.target?.name ?? '')) refreshSummary();
        });
        api.root.addEventListener('product:fields-updated', refreshSummary);
        render();
        return wrapper;
    }

    function supported(collection) {
        const fields = collection.fields?.map(field => field.path) ?? [];
        const items = collection.fields?.find(field => field.path === 'bundle_selections')?.collection;
        const itemFields = items?.fields?.map(field => field.path) ?? [];
        return collection.name === OPTIONS && fields.length === OPTION_FIELDS.length
            && OPTION_FIELDS.every(path => fields.includes(path)) && items?.linkRows
            && itemFields.length === ITEM_FIELDS.length && ITEM_FIELDS.every(path => itemFields.includes(path))
            && Array.isArray(collection.fields.find(field => field.path === 'type').options);
    }

    kinds.bundle = {
        setup(api) {
            const card = api.root.querySelector('[data-collection-card="' + CSS.escape(OPTIONS) + '"]');
            const collection = api.config.collections[0];
            if (!card || api.config.collections.length !== 1 || !supported(collection)) {
                // An unknown spec keeps the generic rendering, below the Options card.
                card?.querySelector('[data-collection-card-body]')?.append(api.target);
                api.target.classList.add('px-5', 'pb-6');
                return {};
            }
            api.root.className = 'contents';
            api.target.className = 'contents';
            return {
                ready() {
                    // The shipment type select stays the posted field; the choice cards drive it.
                    const field = api.config.fields.find(candidate => candidate.name === 'product[shipment_type]');
                    const wrapper = field && [...api.target.querySelectorAll(':scope > [data-product-field-code]')]
                        .find(element => element.dataset.productFieldCode === field.path);
                    const select = wrapper?.querySelector('select');
                    const id = card.dataset.bundleShipmentSelect;
                    const shipment = api.root.querySelector('[data-bundle-shipment]');
                    if (select && id && shipment) {
                        select.id = id;
                        wrapper.querySelector('label')?.setAttribute('for', id);
                        // In a hidden box of its own: the page's field conditions may show the field itself again.
                        const stash = api.make('div');
                        stash.hidden = true;
                        wrapper.before(stash);
                        stash.append(wrapper);
                        shipment.dispatchEvent(new CustomEvent('hyva:admin-picker:mounted', { bubbles: true }));
                    }
                    // Other fields (or the select when its cards are missing) sit at the top of the Options card.
                    const others = [...api.target.querySelectorAll(':scope > [data-product-field-code]')]
                        .filter(element => !element.hidden);
                    if (others.length) {
                        const fields = api.make('div', 'grid min-w-0 gap-4 px-5 pb-4');
                        fields.append(...others);
                        card.querySelector('header')?.after(fields);
                    }
                },
            };
        },
        list(api, collection, rows, { readonly, parent }) {
            if (parent || !supported(collection) || api.root.className !== 'contents') return null;
            const card = api.root.querySelector('[data-collection-card="' + CSS.escape(OPTIONS) + '"]');
            return card ? bundleOptions(api, card, collection, rows, readonly) : null;
        },
    };
})();
