/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The downloadable kind of product collection (links and samples). Printed by product/collection/downloadable.phtml
 * and registered before product-collections.js draws the section; see docs/form-extensions.md "Add or restyle a
 * product collection kind".
 *
 * Two sections: Files (Magento's links, what shoppers get after they pay) and Free previews (samples), which the page
 * shell prints after Files. Each opens with "On the product page" (the title above the list; for files, how shoppers
 * buy them as two choice cards), then the list in order: a grip, the file on a tile showing its type, its title, file
 * name and size, the price when files are sold separately, and how often it can be downloaded. Edit and Remove show
 * on a row's hover or focus ("⋯" on touch screens); Add file, Add preview and Edit open one dialog
 * (product/downloadable-file-dialog.phtml). Rows change in the collection's own rows and post as before.
 *
 * Magento's "Is this downloadable Product?" switch shows only where the product type does not already say so (a
 * simple or virtual product can still become downloadable). A product with weight cannot be downloadable: the switch
 * turns off and locks until the weight goes. While it is off the files and previews are hidden and not posted.
 */
(() => {
    'use strict';

    const kinds = window.hyvaAdminProductCollectionKinds ??= {};
    const states = new WeakMap();
    const LINKS = 'downloadable[link]';
    const SAMPLES = 'downloadable[sample]';
    // The row fields the list and the dialog know; a collection with others keeps the generic rows.
    const KNOWN = {
        [LINKS]: ['title', 'price', 'type', 'link_url', 'file', 'sample.type', 'sample.url', 'sample.file', 'is_shareable',
            'number_of_downloads', 'is_unlimited'],
        [SAMPLES]: ['title', 'type', 'sample_url', 'file'],
    };

    function formatSize(bytes) {
        const units = ['byte', 'kilobyte', 'megabyte', 'gigabyte'];
        let value = Number(bytes);
        if (!Number.isFinite(value) || value < 0) return '';
        let unit = 0;
        while (value >= 1024 && unit < units.length - 1) {
            value /= 1024;
            unit++;
        }
        return new Intl.NumberFormat(document.documentElement.lang || undefined, {
            style: 'unit', unit: units[unit], unitDisplay: 'short', maximumFractionDigits: unit < 2 ? 0 : 1,
        }).format(value);
    }

    function currencyFormat(code) {
        try {
            return code ? new Intl.NumberFormat(document.documentElement.lang || undefined, {
                style: 'currency', currency: code,
            }) : null;
        } catch {
            return null;
        }
    }

    function setup(api) {
        const { config, form, make, classes, labels, control, sync, root, string, read, write } = api;
        const data = config.downloadable ?? {};
        const flag = data.control;
        const typesTemplate = root.querySelector('template[data-downloadable-types]');
        const types = window.hyvaAdminUtils.json(typesTemplate, 'types', {});
        const money = currencyFormat(data.currency);
        const editor = root.closest('[data-product-editor]');
        const filesHost = root.querySelector('[data-downloadable-cards]');
        const previewsFrame = editor?.querySelector('[data-product-section][data-product-node="previews"]');
        let previewsHost = null;
        if (filesHost && previewsFrame) {
            previewsHost = make('div', classes.cards);
            previewsFrame.querySelector('[data-product-cards]')?.append(previewsHost);
            if (!previewsHost.isConnected) previewsHost = null;
        }
        const previewsLink = previewsFrame && editor.querySelector(
            '[data-product-section-link][href="#' + CSS.escape(previewsFrame.id) + '"]'
        );
        const weightField = form.elements.namedItem('product[product_has_weight]');
        const hasWeight = () => weightField ? weightField.value === '1' : Boolean(data.hasWeight);
        const state = { api, data, types, money, lists: new Map(), uploads: 0 };
        states.set(root, state);

        // A uniform card: an optional head, then its body.
        function card(title) {
            const element = make('section', classes.card);
            if (title) {
                const head = make('header', classes.cardHead);
                const heading = make('h3', classes.cardTitle, title);
                heading.id = api.nextId('card');
                element.setAttribute('aria-labelledby', heading.id);
                head.append(heading);
                element.append(head);
            }
            const body = make('div', classes.cardBody);
            element.append(body);
            return { element, body };
        }

        // The "downloadable product" switch: only where the type does not already say so, or where it is off.
        const switchCard = make('section', classes.card);
        const switchBody = make('div', classes.switchCard);
        const message = make('p', classes.help, data.weightMessage);
        const switcher = flag && control(flag, flag.value, value => {
            flag.value = value;
            refresh();
            sync();
        });
        if (switcher) switchBody.append(switcher.wrapper, message);
        switchCard.append(switchBody);

        const settings = card(labels.settings);
        const previewSettings = card(labels.settings);

        // How shoppers buy them: choice cards that drive Magento's "Links can be purchased separately" switch.
        function buyChoice(field, input) {
            const group = make('fieldset', classes.choiceGroup);
            group.append(make('legend', classes.choiceLegend, labels.buy));
            const cards = make('div', classes.choiceCards);
            const name = api.nextId('buy');
            const options = [
                ['0', labels.together, labels.togetherText, 'together'],
                ['1', labels.separately, labels.separatelyText, 'separately'],
            ];
            const radios = options.map(([value, title, text, icon]) => {
                const label = make('label', classes.choiceCard);
                const radio = make('input', classes.choiceInput);
                radio.type = 'radio';
                radio.name = name;
                radio.value = value;
                radio.id = name + '-' + value;
                // Posts nothing: Magento's switch, kept in step below, is what is posted.
                radio.setAttribute('form', 'hyva-admin-choice-cards-unposted');
                label.htmlFor = radio.id;
                const glyph = api.icon(icon);
                glyph.setAttribute('class', classes.choiceIcon);
                const words = make('span', classes.choiceText);
                const description = make('span', classes.choiceDesc, text);
                description.id = radio.id + '-desc';
                radio.setAttribute('aria-describedby', description.id);
                words.append(make('span', classes.choiceTitle, title), description);
                const mark = make('span', classes.choiceMark);
                mark.setAttribute('aria-hidden', 'true');
                const check = api.icon('check');
                check.setAttribute('class', classes.choiceMarkIcon);
                check.setAttribute('stroke-width', '3');
                mark.append(check);
                label.append(radio, glyph, words, mark);
                cards.append(label);
                radio.addEventListener('change', () => {
                    if (!radio.checked) return;
                    input.checked = string(field.values.true) === value;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                    state.lists.get(LINKS)?.refresh();
                });
                return radio;
            });
            group.append(cards);
            const show = () => {
                const separate = string(field.value) === string(field.values.true);
                radios.forEach(radio => { radio.checked = (radio.value === '1') === separate; });
                group.disabled = input.disabled;
            };
            show();
            return group;
        }

        state.soldSeparately = () => {
            const field = config.fields.find(candidate => candidate.name === 'product[links_purchased_separately]');
            return Boolean(field) && string(field.value) === string(field.values?.true ?? '1');
        };

        function refresh() {
            if (flag && hasWeight()) flag.value = '0';
            const on = !flag || flag.value === '1';
            if (switcher) {
                switcher.input.checked = flag.value === '1';
                switcher.input.disabled = Boolean(hasWeight()) || Boolean(flag.disabled);
                message.hidden = !hasWeight();
            }
            switchCard.hidden = !switcher || (Boolean(data.typed) && on && !hasWeight());
            for (const element of [settings.element, previewSettings.element, ...[...state.lists.values()].map(list => list.card)]) {
                element.hidden = !on;
            }
            if (previewsFrame && previewsHost) previewsFrame.hidden = !on;
            if (previewsLink) previewsLink.hidden = !on;
        }

        weightField?.addEventListener('change', () => {
            refresh();
            sync();
        });

        // Uploads still running when the product is saved, or files a restored draft lost, block the save.
        form.addEventListener('submit', event => {
            let problem = state.uploads ? labels.uploading : '';
            if (!problem && (!flag || flag.value === '1')) {
                for (const list of state.lists.values()) {
                    const row = list.rows.find(candidate => list.missingFor(candidate));
                    if (row) {
                        problem = labels.reselect.replace('%1', list.missingFor(row));
                        break;
                    }
                }
            }
            if (!problem) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            api.announce(problem);
            root.querySelector('[data-collection-error]')?.focus();
        }, true);

        return {
            // The switch is posted unless the product has weight and it is off (Magento then leaves it alone).
            payload(append) {
                if (flag && (!hasWeight() || flag.value === '1')) append(flag.name, flag.value);
            },
            // The lists and their fields are posted only while the product is downloadable.
            posts: () => !flag || flag.value === '1',
            ready() {
                const fieldWrapper = path => api.target.querySelector(
                    ':scope > [data-product-field-code="' + CSS.escape(path) + '"]'
                );
                const relabel = (wrapper, text, optional, placeholder) => {
                    const label = wrapper?.querySelector(':scope > label');
                    if (!label) return;
                    label.className = classes.fieldLabel;
                    label.textContent = text;
                    if (optional) label.append(' ', make('span', classes.optional, labels.optional));
                    const input = wrapper.querySelector('input');
                    if (input && placeholder) input.placeholder = placeholder;
                };
                const linksTitle = fieldWrapper('product.links_title');
                const samplesTitle = fieldWrapper('product.samples_title');
                const separately = fieldWrapper('product.links_purchased_separately');
                relabel(linksTitle, labels.linksTitle, false, data.linksTitle);
                relabel(samplesTitle, labels.samplesTitle, true, data.samplesTitle);
                if (linksTitle) settings.body.append(linksTitle);
                const separateField = config.fields.find(field => field.name === 'product[links_purchased_separately]');
                const separateInput = separately?.querySelector('input[type="checkbox"]');
                if (separately && separateField && separateInput) {
                    // Kept (and posted) out of sight: the page's dependency refresh would show the wrapper again.
                    const holder = make('div');
                    holder.hidden = true;
                    holder.append(separately);
                    settings.body.append(buyChoice(separateField, separateInput), holder);
                }
                // Any other field of the section (a module's) stays, under the settings it belongs with.
                for (const wrapper of [...api.target.querySelectorAll(':scope > [data-product-field]')]) {
                    if (wrapper !== samplesTitle) settings.body.append(wrapper);
                }
                if (samplesTitle) previewSettings.body.append(samplesTitle);

                const files = state.lists.get(LINKS)?.card;
                const previews = state.lists.get(SAMPLES)?.card;
                const host = filesHost ?? api.target;
                host.append(switchCard);
                if (settings.body.childElementCount) host.append(settings.element);
                if (files) host.append(files);
                const previewTarget = previewsHost ?? host;
                if (previewSettings.body.childElementCount) previewTarget.append(previewSettings.element);
                if (previews) previewTarget.append(previews);
                // Anything left (an unknown list drawn the generic way) stays where the section's lists go.
                if (filesHost) api.target.hidden = !api.target.childElementCount;
                api.pickers(host, 'mounted');
                refresh();
            },
        };
    }

    /*
     * One list (files or previews): the head with the count and Add, the rows in order, the empty state.
     */
    function fileList(state, collection, rows, readonly) {
        const { api } = state;
        const { make, button, icon, labels, classes, string, read, write } = api;
        const links = collection.name === LINKS;
        const fields = new Map(collection.fields.map(field => [field.path, field]));
        const missing = new WeakMap(Object.entries(collection.missingFiles ?? {}).map(([index, entries]) =>
            [rows[index], { ...entries }]));
        const deleted = row => collection.delete && string(row[collection.delete]) === collection.deleteValue;
        const filePath = row => string(read(row, 'type')) === 'url' ? null : 'file';
        // A file a restored draft lost, for the part of the row that is posted.
        const missingFor = row => {
            if (deleted(row)) return '';
            const entries = missing.get(row);
            if (!entries) return '';
            const paths = [filePath(row), links && string(read(row, 'sample.type')) !== 'url' ? 'sample.file' : null];
            return paths.filter(Boolean).map(path => entries[path]).find(Boolean) ?? '';
        };

        // Rows as the generic list leaves them once drawn: a field without a value takes its default (Magento's
        // select would show its first option, a switch its off value), so the same values are posted.
        function normalise(row) {
            if (readonly || deleted(row)) return;
            for (const field of collection.fields) {
                if (field.type === 'collection' || field.type === 'fileUploader') continue;
                const current = read(row, field.path);
                if (current !== undefined && !(current === null && field.type === 'select')) continue;
                const initial = current ?? field.default;
                let value;
                if (field.type === 'checkbox') {
                    value = field.values[string(initial) === string(field.values.true) ? 'true' : 'false'];
                } else if (field.type === 'select') {
                    if (initial === undefined || initial === null || initial === '') continue;
                    const options = [];
                    const collect = items => items.forEach(item => {
                        const group = item.optgroup || (Array.isArray(item.value) ? item.value : null);
                        if (group) collect(group);
                        else if (item.value !== undefined && !item.disabled) options.push(string(item.value));
                    });
                    collect(field.options ?? []);
                    if (!options.includes(string(initial))) continue;
                    value = string(initial);
                } else {
                    value = string(initial);
                    if (value === '') continue;
                }
                write(row, field.path, value);
            }
        }

        const kind = links ? 'files' : 'previews';
        const card = make('section', classes.card);
        card.dataset.downloadableList = kind;
        const head = make('header', classes.cardHead);
        const headText = make('div', 'grid min-w-0 gap-0.5');
        const title = make('h3', classes.cardTitle);
        title.id = api.nextId(kind + '-title');
        card.setAttribute('aria-labelledby', title.id);
        const summary = make('p', classes.cardDesc);
        headText.append(title, summary);
        const headActions = make('span', classes.cardActions);
        head.append(headText, headActions);
        const body = make('div', classes.listBody);

        const columnHead = make('div');
        columnHead.setAttribute('aria-hidden', 'true');
        const list = make('ol', classes.ordered);
        list.setAttribute('aria-labelledby', title.id);
        const status = make('p', 'sr-only');
        status.setAttribute('role', 'status');
        const help = make('p', 'sr-only', labels.reorderHelp);
        help.id = api.nextId(kind + '-help');
        const reorder = !readonly && collection.orderKey && collection.reorder !== false;
        const sorter = reorder && api.reorderer({ cards: list, rows, collection, status, help });

        const addLabel = links ? labels.addFile : labels.addPreview;
        const addButton = () => {
            const add = button('', classes.addButton, () => edit(null, add));
            const plus = icon('plus');
            plus.setAttribute('class', classes.addIcon);
            add.append(plus, document.createTextNode(addLabel));
            return add;
        };
        const headAdd = !readonly && addButton();
        if (headAdd) headActions.append(headAdd);

        const empty = make('div', 'ha-empty is-compact');
        const emptyIcon = make('span', 'ha-empty-icon');
        emptyIcon.append(icon(links ? 'empty-files' : 'empty-previews'));
        empty.append(emptyIcon, make('p', 'ha-empty-title', links ? labels.emptyFiles : labels.emptyPreviews),
            make('p', 'ha-empty-text', links ? labels.emptyFilesText : labels.emptyPreviewsText));
        if (!readonly) {
            const emptyActions = make('div', 'ha-empty-actions');
            emptyActions.append(addButton());
            empty.append(emptyActions);
        }
        body.append(columnHead, list, empty, status, help);
        card.append(head, body);

        const nameOf = row => string(row.title).trim() || labels.untitled;

        function tileFor(row) {
            const tile = make('span', classes.tile);
            tile.setAttribute('aria-hidden', 'true');
            const name = string(array(read(row, 'file'))[0]?.name);
            const isLink = string(read(row, 'type')) === 'url';
            const extension = name.includes('.') ? name.split('.').pop().toLowerCase() : '';
            const glyph = icon(isLink ? 'files/link' : state.types[extension] ?? 'files/file');
            glyph.setAttribute('class', classes.tileIcon);
            tile.append(glyph);
            return tile;
        }

        function array(value) {
            return Array.isArray(value) ? value : [];
        }

        function subItem(sub, content, glyph) {
            if (sub.childElementCount) {
                const separator = make('span', classes.separator, '·');
                separator.setAttribute('aria-hidden', 'true');
                sub.append(separator);
            }
            const item = make('span', classes.subItem);
            if (glyph) item.append(icon(glyph));
            item.append(make('span', classes.subText, content));
            sub.append(item);
        }

        function identity(row, name) {
            const wrapper = make('div', classes.identity);
            const text = make('div', classes.identityText);
            const open = button(name, classes.name, () => edit(row, open));
            open.title = name;
            open.dataset.rowText = '';
            open.dataset.downloadableOpen = '';
            if (readonly) open.disabled = true;
            const sub = make('div', classes.sub);
            const lost = missingFor(row);
            if (lost) sub.append(make('span', classes.badgeWarning, labels.missing));
            if (string(read(row, 'type')) === 'url') {
                subItem(sub, labels.fromLink);
            } else {
                const file = array(read(row, 'file'))[0];
                if (file?.name) {
                    subItem(sub, string(file.name));
                    const size = formatSize(file.size);
                    if (size) {
                        const separator = make('span', classes.separator, '·');
                        separator.setAttribute('aria-hidden', 'true');
                        sub.append(separator, make('span', 'whitespace-nowrap', size));
                    }
                } else if (!lost) {
                    subItem(sub, labels.noFile);
                }
            }
            if (links && hasSample(row)) subItem(sub, labels.sample, 'eye');
            text.append(open);
            if (sub.hasChildNodes()) text.append(sub);
            wrapper.append(tileFor(row), text);
            return wrapper;
        }

        function hasSample(row) {
            return string(read(row, 'sample.type')) === 'url'
                ? string(read(row, 'sample.url')).trim() !== ''
                : array(read(row, 'sample.file')).length > 0;
        }

        function priceText(row) {
            const value = Number(row.price);
            if (row.price === undefined || row.price === null || row.price === '' || !Number.isFinite(value)) {
                return string(row.price);
            }
            return state.money ? state.money.format(value) : string(row.price);
        }

        function downloads(row) {
            const cell = make('span', classes.cell);
            cell.dataset.rowText = '';
            cell.append(make('span', classes.cellLabel, labels.downloadsColumn + ' '));
            const unlimitedField = fields.get('is_unlimited');
            if (string(row.is_unlimited) === string(unlimitedField?.values?.true ?? '1')) {
                const value = make('span', classes.unlimited);
                value.append(icon('infinity'), document.createTextNode(labels.unlimited));
                cell.append(value);
            } else {
                const count = string(row.number_of_downloads || '0');
                cell.append(document.createTextNode(count === '1' ? labels.once : labels.times.replace('%1', count)));
            }
            return cell;
        }

        function rowActions(row, name) {
            const plate = make('div', classes.rowActions);
            plate.setAttribute('role', 'group');
            plate.setAttribute('aria-label', labels.actionsFor.replace('%1', name));
            const editLabel = links ? labels.editFile : labels.editPreview;
            const removeLabel = links ? labels.removeFile : labels.removePreview;
            const editButton = button('', classes.action, () => edit(row, editButton));
            editButton.append(icon('pencil'));
            editButton.setAttribute('aria-label', labels.edit.replace('%1', name));
            editButton.dataset.adminTooltip = editLabel;
            const removeButton = button('', classes.remove, () => removeRow(row, name));
            removeButton.append(icon('trash'));
            removeButton.setAttribute('aria-label', labels.remove.replace('%1', name));
            removeButton.dataset.adminTooltip = removeLabel;
            removeButton.dataset.collectionRemove = '';

            // Touch screens: one "⋯" menu with the same two actions.
            const moreWrap = make('span', classes.moreWrap);
            const more = make('button', classes.more);
            more.type = 'button';
            const menuId = api.nextId(kind + '-menu');
            more.setAttribute('popovertarget', menuId);
            more.setAttribute('aria-haspopup', 'menu');
            more.setAttribute('aria-expanded', 'false');
            more.setAttribute('aria-label', labels.actionsFor.replace('%1', name));
            more.dataset.gridActionsTrigger = '';
            more.append(icon('more'));
            const menu = make('div', classes.menu);
            menu.id = menuId;
            menu.setAttribute('popover', 'auto');
            menu.setAttribute('role', 'menu');
            menu.setAttribute('aria-label', labels.actionsFor.replace('%1', name));
            menu.dataset.gridActionsMenu = '';
            const menuItem = (text, glyph, className, iconClass, action) => {
                const item = button('', className, () => {
                    menu.hidePopover?.();
                    action();
                });
                item.setAttribute('role', 'menuitem');
                const svg = icon(glyph);
                svg.setAttribute('class', iconClass);
                item.append(svg, document.createTextNode(text));
                return item;
            };
            menu.append(
                menuItem(editLabel, 'pencil', classes.menuItem, classes.menuIcon, () => edit(row, more)),
                make('hr', classes.menuSeparator),
                menuItem(removeLabel, 'trash', classes.menuItemDestructive, classes.menuIconDestructive,
                    () => removeRow(row, name))
            );
            moreWrap.append(more, menu);
            plate.append(editButton, removeButton, moreWrap);
            return plate;
        }

        function item(row, index) {
            const name = nameOf(row);
            const separate = links && state.soldSeparately();
            const entry = make('li', links ? (separate ? classes.rowFilesPriced : classes.rowFiles) : classes.rowPreviews);
            // The reorderer pairs list items with rows by position; removed saved rows stay as hidden items.
            entry.dataset.collectionProduct = string(row[links ? 'link_id' : 'sample_id'] || 'new-' + index);
            entry.dataset.productField = '';
            entry.dataset.productFieldCode = collection.name;
            entry.hidden = Boolean(deleted(row));
            // Every row has its grip, as in the design (Bundle items and Grouped products do the same).
            entry.append(sorter && !entry.hidden ? sorter.handle(entry, row, name) : make('span'));
            entry.append(identity(row, name));
            if (separate) {
                const price = make('span', classes.number);
                price.dataset.rowText = '';
                price.append(make('span', classes.cellLabel, labels.priceColumn + ' '), document.createTextNode(priceText(row)));
                entry.append(price);
            }
            if (links) entry.append(downloads(row));
            if (!readonly) entry.append(rowActions(row, name));
            return entry;
        }

        function headRow() {
            const separate = links && state.soldSeparately();
            columnHead.className = links ? (separate ? classes.headFilesPriced : classes.headFiles) : classes.headPreviews;
            const cells = [make('span'), make('span', '', links ? labels.fileColumn : labels.previewColumn)];
            if (separate) cells.push(make('span', classes.headNumber, labels.priceColumn));
            if (links) cells.push(make('span', '', labels.downloadsColumn));
            cells.push(make('span'));
            columnHead.replaceChildren(...cells);
        }

        function refreshHead() {
            const count = rows.filter(row => !deleted(row)).length;
            title.textContent = count === 1 ? (links ? labels.file : labels.preview)
                : (links ? labels.files : labels.previews).replace('%1', String(count));
            summary.textContent = links ? (state.soldSeparately() ? labels.ownPrice : labels.included) : '';
            summary.hidden = !summary.textContent;
            head.hidden = !count;
            columnHead.hidden = list.hidden = !count;
            empty.hidden = Boolean(count);
        }

        function render() {
            sorter?.reset();
            headRow();
            list.replaceChildren(...rows.map(item));
            refreshHead();
        }

        function removeRow(row, name) {
            const index = rows.indexOf(row);
            if (index < 0) return;
            api.deleteRow(collection, row, rows, index);
            api.orderRows(collection, rows);
            render();
            api.changed();
            const remaining = [...list.children].filter(child => !child.hidden);
            const next = remaining.find(child => [...list.children].indexOf(child) >= index) ?? remaining.at(-1);
            (next?.querySelector('[data-downloadable-open]') ?? (remaining.length ? headAdd : empty.querySelector('button')))
                ?.focus();
            status.textContent = labels.removed.replace('%1', name);
        }

        async function edit(row, opener) {
            const dialog = window.hyvaAdminDownloadableFile;
            if (!dialog) return;
            const entry = row ?? (() => {
                const fresh = named({ ...collection.defaults });
                for (const field of collection.fields) {
                    if (field.type === 'collection') write(fresh, field.path, []);
                    else if (field.default !== null && field.default !== undefined) write(fresh, field.path, field.default);
                }
                normalise(fresh);
                return fresh;
            })();
            const before = JSON.stringify(entry);
            const applied = await dialog.open({
                state, collection, row: entry, links, isNew: !row, opener,
                missing: missing.get(entry) ?? {},
            });
            if (!applied) return;
            const name = nameOf(entry);
            if (!row) {
                rows.push(entry);
                api.orderRows(collection, rows);
            } else if (JSON.stringify(entry) === before) {
                return;
            }
            render();
            api.changed();
            const index = rows.indexOf(entry);
            const target = list.children[index]?.querySelector('[data-downloadable-open]');
            (row ? opener?.isConnected ? opener : target : target)?.focus();
            status.textContent = (row ? labels.updated : labels.added).replace('%1', name);
        }

        // The reorderer announces a row by its name. Rows post every own enumerable key, so the name is a hidden one.
        function named(row) {
            if (!Object.hasOwn(row, 'name')) {
                Object.defineProperty(row, 'name', { get: () => nameOf(row), enumerable: false, configurable: true });
            }
            return row;
        }

        rows.forEach(row => normalise(named(row)));
        const handle = { card, rows, render, refresh: render, missingFor, collection, missing };
        state.lists.set(collection.name, handle);
        // A reorder changes nothing else on the page; keep the head in step with the rows.
        api.root.addEventListener('product:fields-updated', refreshHead);
        render();
        return card;
    }

    kinds.downloadable = {
        setup,
        list(api, collection, rows, { readonly, parent }) {
            const state = states.get(api.root);
            const known = KNOWN[collection.name];
            if (parent || !state || !known || !window.hyvaAdminDownloadableFile) return null;
            const paths = collection.fields.map(field => field.path);
            // A form a module changed (another field per row) keeps the generic rows, so nothing is lost.
            if (paths.some(path => !known.includes(path)) || !paths.includes('title') || !paths.includes('file')
                || collection.delete !== 'is_delete' || collection.postFields || collection.linkRows) {
                return null;
            }
            return fileList(state, collection, rows, readonly);
        },
    };

    /*
     * The Edit file dialog (product/downloadable-file-dialog.phtml), shared by every downloadable section on the page.
     * open() resolves true once the row was changed (Apply, Add file, Add preview), false when cancelled.
     */
    const fileDialog = (() => {
        let dialog = null;
        let parts = null;
        let session = null;

        function build() {
            const template = document.querySelector('template[data-downloadable-dialog]');
            if (!template) return false;
            const content = template.content.cloneNode(true);
            dialog = content.querySelector('[data-dl-dialog]');
            const icons = Object.fromEntries([...content.querySelectorAll('template[data-dl-icon]')]
                .map(icon => [icon.dataset.dlIcon, icon.content.firstElementChild]));
            document.body.append(dialog);
            const one = selector => dialog.querySelector(selector);
            parts = {
                form: one('[data-dl-form]'),
                heading: one('[data-dl-heading]'),
                intro: one('[data-dl-intro]'),
                title: one('[data-dl-input="title"]'),
                titleHint: one('[data-dl-title-hint]'),
                sourceLabel: one('[data-dl-source-label]'),
                price: one('[data-dl-input="price"]'),
                currency: one('[data-dl-currency]'),
                downloads: one('[data-dl-input="downloads"]'),
                sharingIcon: one('[data-dl-sharing-icon]'),
                sharingText: one('[data-dl-sharing-text]'),
                apply: one('[data-dl-apply]'),
                icons,
            };
            for (const part of ['source', 'sample']) {
                parts[part] = {
                    setting: one('[data-dl-setting="' + part + '"]'),
                    filePane: one('[data-dl-pane="' + part + '-file"]'),
                    urlPane: one('[data-dl-pane="' + part + '-url"]'),
                    url: one('[data-dl-input="' + part + '-url"]'),
                    current: one('[data-dl-current="' + part + '"]'),
                    zone: one('[data-dl-zone="' + part + '"]'),
                    upload: one('[data-dl-upload="' + part + '"]'),
                    status: one('[data-dl-status="' + part + '"]'),
                    error: one('[data-dl-error="' + part + '"]'),
                };
                parts[part].upload.addEventListener('change', () => upload(part));
                one('[data-dl-replace="' + part + '"]').addEventListener('click', () => parts[part].upload.click());
                parts[part].url.addEventListener('input', () => clearError(part));
            }
            one('[data-dl-remove-sample]').addEventListener('click', () => {
                session.sample = { type: 'file', file: [], url: session.sample.url };
                session.sampleMissing = '';
                draw();
                parts.sample.upload.focus();
            });
            dialog.addEventListener('change', event => {
                const choice = event.target.closest?.('[data-dl-choice]');
                if (!choice) return;
                const value = choice.value;
                const name = choice.dataset.dlChoice;
                if (name === 'source') session.source.type = value;
                else if (name === 'sample') session.sample.type = value;
                else if (name === 'downloads') {
                    session.unlimited = value === '1';
                    if (!session.unlimited) session.focusDownloads = true;
                } else if (name === 'sharing') session.sharing = value;
                draw();
            });
            parts.title.addEventListener('input', () => clearError('title'));
            parts.price.addEventListener('input', () => clearError('price'));
            parts.downloads.addEventListener('input', () => {
                session.limit = parts.downloads.value;
                clearError('downloads');
            });
            dialog.querySelectorAll('[data-dl-cancel]').forEach(close => close.addEventListener('click', () => finish(false)));
            dialog.addEventListener('cancel', event => {
                event.preventDefault();
                finish(false);
            });
            // A click on the backdrop (outside the dialog's box) cancels.
            dialog.addEventListener('click', event => {
                if (event.target !== dialog) return;
                const box = dialog.getBoundingClientRect();
                if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top
                    || event.clientY > box.bottom) {
                    finish(false);
                }
            });
            parts.form.addEventListener('submit', event => {
                event.preventDefault();
                if (session && !session.uploading && validate()) finish(true);
            });
            return true;
        }

        function error(name) {
            return dialog.querySelector('[data-dl-error="' + name + '"]');
        }

        function showError(name, message, input) {
            const element = error(name);
            element.textContent = message;
            element.hidden = false;
            input?.setAttribute('aria-invalid', 'true');
            return input;
        }

        function clearError(name) {
            const element = error(name);
            if (element) {
                element.hidden = true;
                element.textContent = '';
            }
            const input = name === 'title' ? parts.title : name === 'price' ? parts.price
                : name === 'downloads' ? parts.downloads : parts[name]?.url;
            input?.removeAttribute('aria-invalid');
        }

        function setChoice(name, value) {
            dialog.querySelectorAll('[data-dl-choice="' + name + '"]').forEach(radio => {
                radio.checked = radio.value === value;
            });
        }

        function showFile(part, value, missingName) {
            const { current, zone, status } = parts[part];
            const file = Array.isArray(value) ? value[0] : null;
            current.hidden = !file;
            zone.hidden = Boolean(file);
            if (file) {
                const name = String(file.name ?? '');
                const extension = name.includes('.') ? name.split('.').pop().toLowerCase() : '';
                const glyph = session.state.api.icon(session.state.types[extension] ?? 'files/file');
                glyph.setAttribute('class', 'size-4');
                current.querySelector('[data-dl-tile]').replaceChildren(glyph);
                current.querySelector('[data-dl-name]').textContent = name;
                current.querySelector('[data-dl-name]').title = name;
                current.querySelector('[data-dl-size]').textContent = formatSize(file.size);
            }
            if (!session.uploading) {
                const labels = session.state.api.labels;
                status.textContent = missingName ? labels.reselectFile.replace('%1', missingName) : '';
            }
        }

        // Every part of the dialog from the session: what is shown follows the choices made in it.
        function draw() {
            const { links, state } = session;
            const labels = state.api.labels;
            for (const part of links ? ['source', 'sample'] : ['source']) {
                const value = session[part];
                setChoice(part, value.type);
                parts[part].filePane.hidden = value.type === 'url';
                parts[part].urlPane.hidden = value.type !== 'url';
                showFile(part, value.file, part === 'source' ? session.sourceMissing : session.sampleMissing);
            }
            parts.sample.setting.hidden = !links;
            dialog.querySelector('[data-dl-setting="access"]').hidden = !links;
            dialog.querySelector('[data-dl-setting="price"]').hidden = !(links && state.soldSeparately());
            if (links) {
                setChoice('downloads', session.unlimited ? '1' : '0');
                parts.downloads.disabled = session.unlimited;
                parts.downloads.value = session.unlimited ? '∞' : session.limit;
                if (session.unlimited) clearError('downloads');
                if (session.focusDownloads) {
                    session.focusDownloads = false;
                    parts.downloads.focus();
                }
                setChoice('sharing', session.sharing);
                const allowed = session.sharing === '2' ? Boolean(state.data.shareable) : session.sharing === '1';
                const glyph = (allowed ? parts.icons.allowed : parts.icons.lock)?.cloneNode(true);
                parts.sharingIcon.replaceChildren(...(glyph ? [glyph] : []));
                parts.sharingIcon.toggleAttribute('data-ok', allowed);
                if (session.sharing === '2') {
                    const strong = document.createElement('b');
                    strong.className = 'font-medium text-ink';
                    strong.textContent = allowed ? labels.shareAllowedShort : labels.shareDeniedShort;
                    const words = [strong, ' '];
                    if (state.data.shareableUrl) {
                        const link = document.createElement('a');
                        link.className = 'rounded-[2px] text-secondary underline-offset-3 hover:text-ink hover:underline';
                        link.href = state.data.shareableUrl;
                        link.target = '_blank';
                        link.rel = 'noopener';
                        link.textContent = labels.shareFollows + ' ';
                        const external = parts.icons.external?.cloneNode(true);
                        if (external) link.append(external);
                        words.push(link);
                    } else {
                        words.push(labels.shareFollowsPlain);
                    }
                    parts.sharingText.replaceChildren(...words);
                } else {
                    parts.sharingText.textContent = allowed ? labels.shareAllowed : labels.shareDenied;
                }
            }
        }

        async function upload(part) {
            const input = parts[part].upload;
            const chosen = input.files?.[0];
            if (!chosen || !session) return;
            const current = session;
            const { state, collection } = current;
            const api = state.api;
            const path = part === 'sample' ? 'sample.file' : 'file';
            const field = collection.fields.find(candidate => candidate.path === path);
            const missingName = part === 'sample' ? current.sampleMissing : current.sourceMissing;
            const draft = api.config.downloadable?.fileDraft;
            const body = new FormData();
            body.append(field.uploadField, chosen);
            body.append('form_key', api.form.elements.namedItem('form_key').value);
            if (draft) body.append(draft.field, draft.reference);
            const { status } = parts[part];
            clearError(part);
            input.disabled = true;
            current.uploading++;
            state.uploads++;
            parts.apply.disabled = true;
            status.textContent = api.labels.uploadingFile.replace('%1', chosen.name);
            try {
                const file = await window.hyvaAdminUtils.post(field.uploadUrl, body, { ajax: false, timeout: 0 }).catch(failure => {
                    if (failure.response) return failure.body ?? {};
                    throw failure;
                });
                if (file.error || !file.file || (missingName && file[draft?.field] !== true)) {
                    throw new Error(file?.error || 'Upload failed');
                }
                if (draft && file[draft.field] === true) api.config.markers[draft.field] = draft.reference;
                if (session === current) {
                    current[part].file = [{ file: file.file, name: file.name, size: file.size, status: 'new' }];
                    if (part === 'sample') current.sampleMissing = '';
                    else current.sourceMissing = '';
                    current.uploaded.add(path);
                    status.textContent = '';
                    draw();
                    parts[part].current.querySelector('[data-dl-replace]')?.focus();
                }
            } catch (failure) {
                if (session === current) {
                    status.textContent = '';
                    const message = typeof failure?.message === 'string' && failure.message !== 'Upload failed'
                        ? failure.message : api.labels.uploadFailed;
                    showError(part, missingName ? message + ' ' + api.labels.reselectFile.replace('%1', missingName) : message);
                }
            } finally {
                input.disabled = false;
                input.value = '';
                current.uploading--;
                state.uploads--;
                if (session === current) parts.apply.disabled = current.uploading > 0;
            }
        }

        function validate() {
            const { links, state } = session;
            const labels = state.api.labels;
            let first = null;
            const fail = (name, message, input) => {
                const target = showError(name, message, input);
                first ??= target ?? error(name);
            };
            if (!parts.title.value.trim()) fail('title', labels.titleRequired, parts.title);
            const source = session.source;
            if (source.type === 'url') {
                const url = parts.source.url;
                if (!url.value.trim()) fail('source', labels.urlRequired, url);
                else if (!url.checkValidity()) fail('source', labels.urlInvalid, url);
            } else if (!Array.isArray(source.file) || !source.file.length) {
                fail('source', session.sourceMissing ? labels.reselectFile.replace('%1', session.sourceMissing)
                    : labels.fileRequired, parts.source.upload);
            }
            if (links) {
                if (session.sample.type === 'url') {
                    const url = parts.sample.url;
                    if (url.value.trim() && !url.checkValidity()) fail('sample', labels.urlInvalid, url);
                } else if (session.sampleMissing && !(session.sample.file ?? []).length) {
                    fail('sample', labels.reselectFile.replace('%1', session.sampleMissing), parts.sample.upload);
                }
                if (state.soldSeparately()) {
                    const price = parts.price.value.trim();
                    if (price !== '' && (!Number.isFinite(Number(price)) || Number(price) < 0)) {
                        fail('price', labels.priceInvalid, parts.price);
                    }
                }
                if (!session.unlimited && !/^[0-9]+$/.test(parts.downloads.value.trim())) {
                    fail('downloads', labels.downloadsInvalid, parts.downloads);
                }
            }
            if (first) {
                first.focus?.();
                return false;
            }
            return true;
        }

        // Apply: the dialog's values go into the row, as the generic fields would have written them.
        function commit() {
            const { row, links, state, collection } = session;
            const { write, read, string } = state.api;
            const fields = new Map(collection.fields.map(field => [field.path, field]));
            const files = path => Array.isArray(read(row, path)) ? read(row, path) : [];
            // Only what the dialog changed is written, so Apply without changes leaves the row as it was.
            const title = parts.title.value.trim();
            if (title !== string(row.title).trim()) write(row, 'title', title);
            write(row, 'type', session.source.type);
            const urlKey = links ? 'link_url' : 'sample_url';
            if (session.source.type === 'url') {
                const url = parts.source.url.value.trim();
                if (url !== string(read(row, urlKey)).trim()) write(row, urlKey, url);
            } else if (session.uploaded.has('file') || files('file').length !== session.source.file.length) {
                write(row, 'file', session.source.file);
            }
            if (!links) return;
            write(row, 'sample.type', session.sample.type);
            if (session.sample.type === 'url') {
                const url = parts.sample.url.value.trim();
                if (url !== string(read(row, 'sample.url')).trim()) write(row, 'sample.url', url);
            } else if (session.uploaded.has('sample.file') || files('sample.file').length !== session.sample.file.length) {
                write(row, 'sample.file', session.sample.file);
            }
            if (state.soldSeparately() && parts.price.value.trim() !== string(row.price).trim()) {
                write(row, 'price', parts.price.value.trim());
            }
            const unlimited = fields.get('is_unlimited')?.values ?? { true: '1', false: '0' };
            write(row, 'is_unlimited', string(unlimited[session.unlimited ? 'true' : 'false']));
            if (!session.unlimited) write(row, 'number_of_downloads', parts.downloads.value.trim());
            write(row, 'is_shareable', session.sharing);
        }

        function finish(applied) {
            if (!session) return;
            const current = session;
            if (applied) {
                commit();
                // A file chosen again settles what a restored draft lost.
                for (const path of current.uploaded) delete current.missing[path];
                if (current.source.type === 'url') delete current.missing.file;
                if (current.sample.type === 'url' || !(current.sample.file ?? []).length) delete current.missing['sample.file'];
            }
            session = null;
            dialog.close();
            current.resolve(applied);
            const opener = current.opener;
            if (opener?.isConnected && !applied) opener.focus();
        }

        return {
            open({ state, collection, row, links, isNew, opener, missing }) {
                if (!dialog && !build()) return Promise.resolve(false);
                if (session) finish(false);
                const { read, string, labels } = state.api;
                const unlimitedField = collection.fields.find(field => field.path === 'is_unlimited');
                const sampleFile = read(row, 'sample.file');
                return new Promise(resolve => {
                    session = {
                        state, collection, row, links, opener, resolve, missing,
                        uploading: 0,
                        uploaded: new Set(),
                        source: {
                            type: string(read(row, 'type')) === 'url' ? 'url' : 'file',
                            file: Array.isArray(read(row, 'file')) ? [...read(row, 'file')] : [],
                        },
                        sample: {
                            type: string(read(row, 'sample.type')) === 'url' ? 'url' : 'file',
                            file: Array.isArray(sampleFile) ? [...sampleFile] : [],
                        },
                        sourceMissing: missing.file ?? '',
                        sampleMissing: missing['sample.file'] ?? '',
                        // A new file starts unlimited, as Magento counts 0 downloads.
                        unlimited: isNew || string(read(row, 'is_unlimited')) === string(unlimitedField?.values?.true ?? '1'),
                        limit: string(read(row, 'number_of_downloads') ?? ''),
                        sharing: ['0', '1', '2'].includes(string(read(row, 'is_shareable')))
                            ? string(read(row, 'is_shareable')) : '2',
                    };
                    if (session.limit === '0' && (session.unlimited || isNew)) session.limit = '';
                    const kind = links ? 'File' : 'Preview';
                    parts.heading.textContent = labels[(isNew ? 'add' : 'edit') + kind + 'Heading'];
                    parts.intro.textContent = labels[(links ? 'file' : 'preview') + 'Intro'];
                    parts.titleHint.textContent = labels[(links ? 'file' : 'preview') + 'TitleHint'];
                    parts.title.placeholder = labels[(links ? 'file' : 'preview') + 'TitlePlaceholder'];
                    parts.sourceLabel.textContent = links ? labels.fileColumn : labels.previewColumn;
                    parts.source.url.setAttribute('aria-label', links ? labels.fileLink : labels.previewLink);
                    parts.sample.url.setAttribute('aria-label', labels.sampleLink);
                    parts.apply.textContent = isNew ? (links ? labels.addFile : labels.addPreview) : labels.apply;
                    parts.apply.disabled = false;
                    parts.title.value = string(row.title);
                    parts.source.url.value = string(read(row, links ? 'link_url' : 'sample_url'));
                    parts.sample.url.value = string(read(row, 'sample.url'));
                    parts.price.value = string(row.price);
                    const symbol = state.money?.formatToParts(0).find(part => part.type === 'currency')?.value ?? '';
                    parts.currency.textContent = symbol;
                    parts.currency.hidden = !symbol;
                    parts.price.classList.toggle('rounded-s-none', Boolean(symbol));
                    for (const name of ['title', 'source', 'sample', 'price', 'downloads']) clearError(name);
                    for (const part of ['source', 'sample']) parts[part].status.textContent = '';
                    draw();
                    dialog.showModal();
                    parts.title.focus();
                });
            },
        };
    })();

    window.hyvaAdminDownloadableFile = fileDialog;
})();
