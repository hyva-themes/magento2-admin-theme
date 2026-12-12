/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The four-step variation wizard: Options, Values, Price (quantity, sources, images), Review.
 *
 * It creates the variations of a new product (or of a simple product it converts), adds variations to a saved one on
 * multi-source sites (expansion: the options are locked) and, on a saved Configurable product, edits them as Magento's
 * own wizard does (edit): options and values can be added and removed, Review says which variants are kept, new or
 * removed, and Apply stages the same fields Magento's wizard posts. Nothing is saved until the product is.
 */
(() => {
    const sharedImageMode = '*';

    for (const dialog of document.querySelectorAll('[data-generation-dialog]')) {
        const widget = dialog.closest('[data-product-configurations]');
        const form = widget.closest('form');
        const config = window.hyvaAdminUtils.json(dialog, 'generationDialog');
        if (!config) continue;
        const inventory = config.inventory;
        const expansion = config.expansion;
        const edit = config.edit;
        const retained = expansion?.retained ?? [];
        const retainedKeys = new Set(retained.map(row => row.key));
        const rowFields = inventory ? ['sku', 'price'] : ['sku', 'price', 'qty'];
        const bulkFields = inventory ? ['price'] : ['price', 'qty'];
        const numberFormat = window.hyvaAdminUtils.json(widget, 'numberFormat', {});
        const field = name => dialog.querySelector('[data-generation-' + name + ']');
        const open = widget.querySelector('[data-generation-open]');
        const createLabel = open.textContent.trim();
        const dimensions = [...dialog.querySelectorAll('[data-generation-dimension]')];
        const attributeChoices = [...dialog.querySelectorAll('[data-generation-attribute]')];
        const attributesPanel = field('attributes');
        const choices = field('choices');
        const stepText = field('step');
        const cancel = field('cancel');
        const description = field('description');
        const bulkLead = field('bulk-lead');
        const steps = ['options', 'values', 'bulk', 'review'];
        const bulkPanel = field('bulk');
        const review = field('review');
        const next = field('next');
        const total = field('total');
        const preview = field('preview');
        const apply = field('apply');
        const back = field('back');
        const clear = field('clear');
        const error = field('error');
        const rows = field('rows');
        const head = field('head');
        const priceHead = field('price-head');
        const rowTemplate = field('row').content.firstElementChild;
        const optionHead = field('option-head').content.firstElementChild;
        const optionCell = field('option-cell').content.firstElementChild;
        const currencyAddon = field('currency');
        const sourceTemplate = field('source-row')?.content.firstElementChild;
        const sourceMode = field('source-mode');
        const sourceAll = field('source-all');
        const sourceGroups = field('source-groups');
        const sourceGroupTemplate = field('source-group')?.content.firstElementChild;
        const imageGroup = field('image-group');
        const imageModes = [...dialog.querySelectorAll('[data-generation-image-mode]')];
        const imageSelect = field('image-attribute');
        const imagePick = field('image-pick');
        const imagePer = field('image-per');
        const imageOptions = field('image-options');
        const sharedPanel = field('shared-images');
        const sharedEditor = field('image-set');
        const imageSetTemplate = sharedEditor?.cloneNode(true);
        const imageOptionTemplate = field('image-option')?.content.firstElementChild;
        const sharedImageTemplate = field('shared-image')?.content.firstElementChild;
        const emptyImageSet = { files: new Map(), roles: {} };
        const controls = Object.fromEntries(bulkFields.map(name => [name, field(name)]));
        const groupOption = field('group-option')?.content.firstElementChild;
        const groups = {};
        for (const group of dialog.querySelectorAll('[data-generation-group]')) {
            const name = group.dataset.generationGroup;
            if (!bulkFields.includes(name)) continue;
            groups[name] = {
                radios: [...group.querySelectorAll('[data-generation-mode]')],
                panels: Object.fromEntries([...group.querySelectorAll('[data-generation-mode-panel]')]
                    .map(panel => [panel.dataset.generationModePanel, panel])),
                mode: group.querySelector('[data-generation-group-mode]'),
                pick: group.querySelector('[data-generation-group-pick]'),
                values: group.querySelector('[data-generation-group-values]'),
                perLabel: group.querySelector('[data-generation-per-label]'),
            };
        }
        const groupedFields = Object.keys(groups);
        const productValue = name => form.elements.namedItem('product[' + name + ']')?.value ?? '';
        const sameSet = () => productValue('attribute_set_id') === String(config.attributeSet);
        // New variations weigh what the product weighs, as in Magento's wizard; without a weight they are virtual.
        const productWeight = () => {
            const input = form.elements.namedItem('product[weight]');
            return input instanceof HTMLInputElement && !input.disabled ? input.value : '';
        };
        let applied = null;
        let generated = [];
        let generatedViews = [];
        let selected = [];
        let defaults = {};
        let groupValues = {};
        let images = new Map();
        let imagesByOption = new Map();
        let sharedSet = emptyImageSet;
        let imageAttribute = '';
        let rowImageViews = [];
        let uploading = false;
        let bulkSources = new Map();
        let sourcesByOption = new Map();
        let activeSources;
        let openSourcePicker;
        // Edit: the variants on the page when the wizard opened (Magento matrix rows) and the order options were chosen in.
        let current = [];
        let order = [];
        let plan = null;
        let currency = '';

        function message(text = '') {
            error.textContent = text;
            error.hidden = !text;
        }

        function updateButton() {
            if (!edit) open.textContent = applied ? open.dataset.editLabel : createLabel;
            open.disabled = !sameSet() || widget.hasAttribute('data-sources-pending')
                || !edit && !expansion && !applied && widget.dataset.hasVariants === '1';
        }

        function formatNumber(value, options = {}) {
            const number = Number(value);
            if (value === '' || value == null || !Number.isFinite(number)) return '';
            try {
                return new Intl.NumberFormat(numberFormat.locale || undefined, { maximumFractionDigits: 4, ...options })
                    .format(number);
            } catch {
                return String(number);
            }
        }

        function money(value, symbol = currency) {
            const number = formatNumber(value, { minimumFractionDigits: 2 });
            return number ? symbol + number : '—';
        }

        // A plain number for an input: Magento's "100.000000" becomes "100".
        function plain(value) {
            const number = Number(value);
            return value === '' || value == null || !Number.isFinite(number) ? '' : String(number);
        }

        function parseValues(json) {
            const values = window.hyvaAdminUtils.parse(json, {}, 'configurable values');
            return values && typeof values === 'object' ? values : {};
        }

        // Magento's variation key: the value IDs, sorted as text, joined with "-".
        const keyOf = values => Object.values(values).map(String).sort().join('-');
        const isSaved = row => row.id != null && row.id !== '' && !Number(row.newProduct);

        let step = 'options';

        // Four steps: Options, Values, Price (quantity, sources, images), Review.
        function showStep(name) {
            step = name;
            const index = steps.indexOf(name);
            attributesPanel.hidden = name !== 'options';
            choices.hidden = name !== 'values';
            bulkPanel.hidden = name !== 'bulk';
            review.hidden = name !== 'review';
            next.hidden = !['options', 'values'].includes(name);
            preview.hidden = name !== 'bulk';
            apply.hidden = name !== 'review';
            back.disabled = name === 'options' || uploading;
            clear.hidden = edit || name !== 'options' || !applied;
            stepText.textContent = stepText.dataset.label.replace('%1', index + 1).replace('%2', steps.length);
            for (const label of dialog.querySelectorAll('[data-generation-step-label]')) {
                const position = steps.indexOf(label.dataset.generationStepLabel);
                if (position === index) label.setAttribute('aria-current', 'step');
                else label.removeAttribute('aria-current');
                label.toggleAttribute('data-done', position < index);
            }
            message();
            for (const panel of [attributesPanel, choices, bulkPanel, review]) panel.scrollTop = 0;
            if (name === 'review') {
                refreshSetPanel();
                field('count').focus();
            }
            else if (name === 'bulk') {
                bulkLead.textContent = bulkText();
                renderGroupedDefaults();
                renderImageOptions();
                [...bulkPanel.querySelectorAll('input, select')].find(input => !input.disabled && input.checkVisibility())?.focus();
            } else if (name === 'values') {
                dimensions.find(group => !group.hidden)?.querySelector('[data-generation-search]').focus();
            } else {
                (attributeChoices.find(input => !input.disabled) ?? dialog.querySelector('h3')).focus();
            }
        }

        function bulkText() {
            if (!edit) {
                return expansion && retained.length ? dialog.dataset.bulkKept.replace('%1', retained.length) : dialog.dataset.bulkNew;
            }
            const { kept, added } = classify();
            const made = !added ? dialog.dataset.bulkNone
                : added === 1 ? dialog.dataset.bulkAddedOne : dialog.dataset.bulkAdded.replace('%1', added);
            const stay = !kept.length ? (added ? dialog.dataset.bulkRebuilt : '')
                : kept.length === 1 ? dialog.dataset.bulkKeptOne : dialog.dataset.bulkKeptMany.replace('%1', kept.length);
            return (made + ' ' + stay).trim();
        }

        // Only the options chosen in the first step offer their values.
        function chosenAttributes() {
            return new Set(attributeChoices.filter(input => input.checked).map(input => input.value));
        }

        function showChosenDimensions() {
            const chosen = chosenAttributes();
            for (const group of dimensions) group.hidden = !chosen.has(group.dataset.id);
        }

        function combinations(attributes = selection()) {
            return attributes.length ? attributes.reduce((count, attribute) => count * attribute.options.length, 1) : 0;
        }

        function variantsOf(attributes) {
            return attributes.reduce((matrix, attribute) =>
                matrix.flatMap(group => attribute.options.map(option => [...group, { attribute, option }])), [[]]);
        }

        const variantKey = variant => variant.map(({ option }) => option.value).sort().join('-');

        /*
         * Edit: which of the current variants the chosen values keep, which they remove and how many they add. A
         * variant is kept when it has exactly the chosen options and its values are all chosen, as Magento matches
         * variations by their key; adding or removing an option therefore rebuilds every variant.
         */
        function classify(attributes = selection()) {
            const codes = attributes.map(attribute => attribute.code).sort().join(',');
            const keys = new Set(variantsOf(attributes).map(variantKey));
            const kept = [];
            const removed = [];
            const pending = new Map();
            for (const row of current) {
                const values = parseValues(row.configurable_attribute);
                const match = attributes.length > 0 && Object.keys(values).sort().join(',') === codes && keys.has(keyOf(values));
                if (!isSaved(row)) {
                    if (match) pending.set(keyOf(values), row);
                } else if (match) kept.push(row);
                else removed.push(row);
            }
            const keptKeys = new Set(kept.map(row => keyOf(parseValues(row.configurable_attribute))));
            return { kept, removed, pending, keptKeys, added: attributes.length ? keys.size - keptKeys.size : 0 };
        }

        function updateCounts() {
            for (const group of dimensions) {
                const options = [...group.querySelectorAll('[data-generation-option]')];
                const checked = options.filter(input => input.checked).length;
                group.querySelector('[data-generation-selected]').textContent = dialog.dataset.selectedLabel
                    .replace('%1', checked).replace('%2', options.length);
            }
            const count = combinations();
            const added = edit ? classify().added : count - (expansion ? retained.length : 0);
            total.textContent = !count ? dialog.dataset.totalNone
                : expansion || edit ? dialog.dataset.totalNew.replace('%1', count).replace('%2', Math.max(added, 0))
                    : count === 1 ? dialog.dataset.totalOne : dialog.dataset.totalLabel.replace('%1', count);
            total.dataset.tone = added > config.variantLimit ? 'danger' : added > config.variantWarning ? 'warning' : '';
            if (added > config.variantWarning && added <= config.variantLimit) {
                total.textContent = dialog.dataset.warningLabel.replace('%1', count);
            }
            // Each option's head counts its chosen values; the total shows only when it nears or passes the limit.
            total.hidden = !total.dataset.tone;
        }

        function filterOptions(group) {
            const query = group.querySelector('[data-generation-search]').value.trim().toLocaleLowerCase();
            const chosenOnly = group.querySelector('[data-generation-show="chosen"]').getAttribute('aria-pressed') === 'true';
            let visible = 0;
            for (const input of group.querySelectorAll('[data-generation-option]')) {
                const match = (!query || input.dataset.generationOption.toLocaleLowerCase().includes(query))
                    && (!chosenOnly || input.checked);
                input.closest('label').hidden = !match;
                visible += Number(match);
            }
            group.querySelector('[data-generation-no-match]').hidden = visible > 0;
        }

        function changedSelection() {
            updateCounts();
            renderInventory();
        }

        // Step two's controls for one option's values (search, All or Chosen, Select all, Clear, a new value).
        function bindDimension(group) {
            const show = [...group.querySelectorAll('[data-generation-show]')];
            for (const button of show) {
                button.addEventListener('click', () => {
                    for (const item of show) item.setAttribute('aria-pressed', String(item === button));
                    filterOptions(group);
                });
            }
            const search = group.querySelector('[data-generation-search]');
            search.addEventListener('input', () => filterOptions(group));
            search.addEventListener('keydown', event => {
                if (event.key === 'Escape' && search.value) {
                    event.preventDefault();
                    event.stopPropagation();
                    search.value = '';
                    filterOptions(group);
                }
            });
            const setVisible = checked => {
                for (const input of group.querySelectorAll('[data-generation-option]:not(:disabled)')) {
                    if (!input.closest('label').hidden) input.checked = checked;
                }
                changedSelection();
            };
            group.querySelector('[data-generation-select-all]').addEventListener('click', () => setVisible(true));
            group.querySelector('[data-generation-clear-values]').addEventListener('click', () => setVisible(false));
            const create = group.querySelector('[data-generation-create]');
            if (create) bindCreateValue(group, create);
        }
        dimensions.forEach(bindDimension);

        // "Create New Value" as in Magento's wizard: the value is saved on the attribute right away and selected here.
        function bindCreateValue(group, create) {
            const input = create.querySelector('[data-generation-new-value]');
            const add = create.querySelector('[data-generation-create-value]');
            const status = create.querySelector('[data-generation-create-status]');
            const options = group.querySelector('[data-generation-options]');
            const template = field('new-option').content.firstElementChild;
            const submit = async () => {
                const label = input.value.trim();
                if (!label || add.disabled) return;
                const exists = [...group.querySelectorAll('[data-generation-option]')]
                    .some(option => option.dataset.generationOption.trim().toLocaleLowerCase() === label.toLocaleLowerCase());
                if (exists) {
                    status.textContent = dialog.dataset.valueExists.replace('%1', () => group.dataset.label);
                    input.setAttribute('aria-invalid', 'true');
                    input.focus();
                    return;
                }
                input.removeAttribute('aria-invalid');
                add.disabled = input.disabled = true;
                status.textContent = dialog.dataset.valueSaving;
                try {
                    const endpoint = new URL(config.optionUrl, location.href);
                    if (endpoint.origin !== location.origin) throw new Error();
                    // What Magento's wizard posts for a new value: a temporary id the response answers with.
                    const temporary = Math.random().toString(36).slice(2, 9).toUpperCase().padEnd(7, '0');
                    const body = new URLSearchParams([
                        ['options[0][value]', '0'],
                        ['options[0][label]', label],
                        ['options[0][id]', temporary],
                        ['options[0][attribute_id]', group.dataset.id],
                        ['options[0][is_new]', 'true'],
                        ['form_key', form.elements.namedItem('form_key').value],
                    ]);
                    const response = await fetch(endpoint, {
                        method: 'POST', body, mode: 'same-origin', redirect: 'error',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: AbortSignal.timeout(20000),
                    });
                    const result = response.ok ? await response.json() : null;
                    const value = String(result?.[temporary] ?? '');
                    if (!/^[1-9][0-9]*$/.test(value)) {
                        throw new Error(typeof result?.message === 'string' ? result.message : '');
                    }
                    const item = template.cloneNode(true);
                    const checkbox = item.querySelector('input');
                    checkbox.value = value;
                    checkbox.dataset.generationOption = label;
                    item.querySelector('span').textContent = label;
                    options.append(item);
                    input.value = '';
                    group.querySelector('[data-generation-search]').value = '';
                    filterOptions(group);
                    changedSelection();
                    status.textContent = dialog.dataset.valueAdded.replace('%1', () => label).replace('%2', () => group.dataset.label);
                } catch (error) {
                    status.textContent = error?.message || dialog.dataset.valueError;
                } finally {
                    add.disabled = input.disabled = false;
                    input.focus();
                }
            };
            add.addEventListener('click', submit);
            input.addEventListener('keydown', event => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                submit();
            });
        }

        // "New option": Magento's "Create New Attribute". The attribute is posted to Magento's popup validate and save
        // as its popup form posts it; the page Magento then opens hands it back (catalog/product/addAttribute), and it
        // joins step one, chosen, with its values in step two, outside the attribute set until applied.
        const attributeDialog = field('attribute-dialog');
        if (attributeDialog && config.newAttribute) {
            const labels = window.hyvaAdminUtils.json(attributeDialog, 'labels', {});
            const nameInput = attributeDialog.querySelector('[data-generation-attribute-label]');
            const valuesInput = attributeDialog.querySelector('[data-generation-attribute-values]');
            const errorText = attributeDialog.querySelector('[data-generation-attribute-error]');
            const statusText = attributeDialog.querySelector('[data-generation-attribute-status]');
            const createButton = attributeDialog.querySelector('[data-generation-attribute-create]');
            const rowTemplate = field('attribute-template');
            const groupTemplate = field('dimension-template');
            const rowList = attributesPanel.querySelector('[data-generation-attribute-row]')?.parentElement;
            const placeholder = '\uE000';
            let busy = false;

            const fill = (root, attribute) => {
                const walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT);
                for (let node = walker.currentNode; node; node = walker.nextNode()) {
                    if (node.nodeType === Node.TEXT_NODE) {
                        if (node.data.includes(placeholder)) node.data = node.data.replaceAll(placeholder, attribute.label);
                        continue;
                    }
                    for (const attr of [...node.attributes]) {
                        let value = attr.value.replaceAll(placeholder, attribute.label);
                        if (attr.name === 'id' || attr.name === 'aria-labelledby') value = value.replace(/-0$/, '-' + attribute.id);
                        if (value !== attr.value) attr.value = value;
                    }
                }
            };
            const countText = count => count === 0 ? labels.none : count === 1 ? labels.one : labels.many.replace('%1', count);
            const formFields = label => {
                // The fields Magento's popup posts for a new dropdown with one value for all store views.
                const body = new URLSearchParams();
                body.append('form_key', form.elements.namedItem('form_key').value);
                const values = valuesInput.value.split('\n').map(value => value.trim()).filter(Boolean);
                body.append('serialized_options', JSON.stringify(values.map((value, index) => {
                    // Encoded as the popup's form serialisation encodes it (spaces as %20).
                    const option = [[`option[order][option_${index}]`, String(index + 1)], [`option[value][option_${index}][0]`, value],
                        ...config.newAttribute.stores.filter(Boolean).map(store => [`option[value][option_${index}][${store}]`, '']),
                        [`option[delete][option_${index}]`, '']];
                    return option.map(pair => pair.map(encodeURIComponent).join('=')).join('&');
                })));
                body.append('frontend_label[0]', label);
                for (const [name, value] of [
                    ['frontend_input', 'select'], ['is_required', '0'], ['update_product_preview_image', '0'],
                    ['use_product_image_for_swatch', '0'], ['visual_swatch_validation', ''],
                    ['visual_swatch_validation_unique', ''], ['reset_is-default_option', ''], ['text_swatch_validation', ''],
                    ['text_swatch_validation_unique', ''], ['reset_is-default_option', ''],
                    ['dropdown_attribute_validation', ''], ['dropdown_attribute_validation_unique', ''],
                    ['reset_is-default_option', ''], ['attribute_code', ''], ['is_global', '1'], ['default_value_text', ''],
                    ['default_value_yesno', '0'], ['default_value_date', ''], ['default_value_datetime', ''],
                    ['default_value_textarea', ''], ['is_unique', '0'], ['is_used_in_grid', '1'], ['is_visible_in_grid', '1'],
                    ['is_filterable_in_grid', '1'],
                ]) body.append(name, value);
                for (const store of config.newAttribute.stores) {
                    if (store) body.append(`frontend_label[${store}]`, '');
                }
                for (const [name, value] of [
                    ['is_searchable', '0'], ['is_comparable', '0'], ['is_filterable', '0'], ['is_filterable_in_search', '0'],
                    ['position', ''], ['is_used_for_promo_rules', '0'], ['is_html_allowed_on_front', '1'],
                    ['is_visible_on_front', '0'], ['used_in_product_listing', '0'], ['used_for_sort_by', '0'],
                ]) body.append(name, value);
                return { body, values };
            };
            const post = (url, body) => {
                const endpoint = new URL(url, location.href);
                if (endpoint.origin !== location.origin) throw new Error();
                return fetch(endpoint, {
                    method: 'POST', body, mode: 'same-origin', credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: AbortSignal.timeout(30000),
                });
            };
            const textOf = html => {
                const doc = new DOMParser().parseFromString(String(html ?? ''), 'text/html');
                return doc.body.textContent.replace(/\s+/g, ' ').trim();
            };
            const addAttribute = attribute => {
                const row = rowTemplate.content.firstElementChild.cloneNode(true);
                const group = groupTemplate.content.firstElementChild.cloneNode(true);
                fill(row, attribute);
                fill(group, attribute);
                const checkbox = row.querySelector('[data-generation-attribute]');
                checkbox.value = String(attribute.id);
                checkbox.checked = true;
                row.dataset.label = attribute.label + ' ' + attribute.code;
                row.querySelector('[data-generation-value-count]').textContent = countText(attribute.options.length);
                Object.assign(group.dataset, { id: String(attribute.id), code: attribute.code, label: attribute.label });
                const options = group.querySelector('[data-generation-options]');
                const optionTemplate = field('new-option').content.firstElementChild;
                for (const { value, label } of attribute.options) {
                    const item = optionTemplate.cloneNode(true);
                    const input = item.querySelector('input');
                    input.value = String(value);
                    input.dataset.generationOption = label;
                    item.querySelector('span').textContent = label;
                    options.append(item);
                }
                rowList.append(row);
                choices.insertBefore(group, total);
                attributeChoices.push(checkbox);
                dimensions.push(group);
                bindDimension(group);
                order = order.filter(id => id !== checkbox.value);
                order.push(checkbox.value);
                filterAttributes();
                showChosenDimensions();
                changedSelection();
                return checkbox;
            };
            const close = () => {
                if (!busy) attributeDialog.close();
            };
            field('new-attribute').addEventListener('click', () => {
                nameInput.value = valuesInput.value = '';
                errorText.textContent = statusText.textContent = '';
                nameInput.removeAttribute('aria-invalid');
                attributeDialog.showModal();
                nameInput.focus();
            });
            for (const button of attributeDialog.querySelectorAll('[data-generation-attribute-cancel]')) {
                button.addEventListener('click', close);
            }
            attributeDialog.addEventListener('cancel', event => {
                event.preventDefault();
                close();
            });
            attributeDialog.addEventListener('keydown', event => event.stopPropagation());
            nameInput.addEventListener('keydown', event => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                createButton.click();
            });
            createButton.addEventListener('click', async () => {
                if (busy) return;
                const label = nameInput.value.trim();
                nameInput.setCustomValidity(label ? '' : nameInput.validationMessage || ' ');
                if (!label) {
                    nameInput.value = '';
                    nameInput.reportValidity();
                    return;
                }
                const { body, values } = formFields(label);
                const seen = new Set();
                const twice = values.find(value => seen.size === seen.add(value.toLocaleLowerCase()).size);
                if (twice) {
                    errorText.textContent = labels.duplicate.replace('%1', () => twice);
                    valuesInput.focus();
                    return;
                }
                busy = true;
                createButton.disabled = true;
                errorText.textContent = '';
                statusText.textContent = labels.saving;
                try {
                    const validation = await post(config.newAttribute.validate, body).then(response => response.json());
                    if (validation?.error) {
                        throw new Error(textOf(validation.html_message ?? validation.message) || labels.failed);
                    }
                    const response = await post(config.newAttribute.save, body);
                    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                    const data = page.querySelector('[data-hyva-admin-attribute-created]')?.dataset.hyvaAdminAttributeCreated;
                    if (!data) {
                        throw new Error(textOf(page.querySelector('.message-error, [data-ui-id*="message-error"]')?.innerHTML)
                            || labels.failed);
                    }
                    const created = JSON.parse(data).attribute ?? {};
                    const attribute = {
                        id: Number(created.id), code: String(created.code ?? ''), label: String(created.label ?? label),
                        options: (Array.isArray(created.options) ? created.options : [])
                            .filter(option => /^[1-9][0-9]*$/.test(String(option?.value ?? '')))
                            .map(option => ({ value: String(option.value), label: String(option.label ?? '') })),
                    };
                    if (!Number.isInteger(attribute.id) || attribute.id < 1 || !/^[a-z][a-z0-9_]*$/i.test(attribute.code)) {
                        throw new Error(labels.notUsable.replace('%1', () => label));
                    }
                    const checkbox = addAttribute(attribute);
                    busy = false;
                    attributeDialog.close();
                    checkbox.focus();
                } catch (error) {
                    errorText.textContent = error?.message || labels.failed;
                } finally {
                    busy = false;
                    createButton.disabled = false;
                    statusText.textContent = '';
                }
            });
        }

        function checkSelection() {
            const empty = dimensions.find(group => !group.hidden
                && !group.querySelector('[data-generation-option]:checked'));
            if (empty) {
                message(dialog.dataset.optionEmptyError.replace('%1', () => empty.dataset.label));
                return false;
            }
            selected = selection();
            if (!selected.length) {
                message(dialog.dataset.emptyError);
                return false;
            }
            const count = combinations(selected);
            if (expansion && count <= retained.length) {
                message(dialog.dataset.expansionEmpty);
                return false;
            }
            const added = edit ? classify(selected).added : count - (expansion ? retained.length : 0);
            if (added > config.variantLimit) {
                message(dialog.dataset.limitError.replace('%1', config.variantLimit));
                return false;
            }
            const name = productValue('name');
            const sku = productValue('sku');
            if (!name.trim() || !sku.trim()) {
                message(dialog.dataset.parentError);
                return false;
            }
            return true;
        }

        function readRows() {
            return generated.map((row, index) => {
                const fields = generatedViews[index];
                if (!fields) return row;
                const current = {
                    ...row,
                    ...Object.fromEntries(rowFields.map(name => [
                        name, fields.querySelector('[data-generation-value="' + name + '"]').value,
                    ])),
                };
                if (row.quantity_per_source) {
                    const inputs = fields.querySelectorAll('[data-generation-source-quantities] input');
                    current.quantity_per_source = row.quantity_per_source.map((source, position) => ({
                        ...source, quantity_per_source: String(inputs[position].valueAsNumber),
                    }));
                }
                return current;
            });
        }

        function sourceRow(source) {
            const row = sourceTemplate.cloneNode(true);
            row.querySelector('span').textContent = source.source;
            row.querySelector('input').value = source.quantity_per_source;
            return row;
        }

        function renderSourceDefaults(panel, sources) {
            const empty = panel.querySelector('[data-generation-source-empty]');
            const button = panel.querySelector('[data-generation-source-open]');
            if (empty) empty.hidden = sources.size > 0;
            panel.querySelector('[data-generation-source-defaults]').replaceChildren(...[...sources.values()].map(source => {
                const row = sourceRow(source);
                const input = row.querySelector('input');
                input.addEventListener('input', () => { source.quantity_per_source = input.value; });
                const remove = row.querySelector('[data-generation-source-remove]');
                remove.hidden = false;
                remove.setAttribute('aria-label', remove.dataset.label.replace('%1', () => source.source));
                remove.addEventListener('click', () => {
                    sources.delete(source.source_code);
                    row.remove();
                    if (empty) empty.hidden = sources.size > 0;
                    button.focus();
                });
                return row;
            }));
        }

        function pickSources(panel, sources) {
            activeSources = { panel, sources };
            openSourcePicker ??= window.hyvaAdminInventorySourcePicker(
                dialog, inventory.picker, JSON.parse(field('inventory').dataset.labels), {
                    isAssigned: code => activeSources.sources.has(code),
                    select(items) {
                        for (const { code, name } of items) {
                            activeSources.sources.set(code, { source_code: code, source: name, quantity_per_source: '0' });
                        }
                        renderSourceDefaults(activeSources.panel, activeSources.sources);
                    },
                }
            );
            openSourcePicker();
        }

        function renderInventory(attributeCode = sourceMode?.value) {
            if (!sourceMode) {
                if (sourceAll) renderSourceDefaults(sourceAll, bulkSources);
                return;
            }
            const attributes = selection();
            const grouped = attributes.find(attribute => attribute.code === attributeCode);
            sourceMode.replaceChildren(sourceMode.options[0], ...attributes.map(attribute => new Option(attribute.label, attribute.code)));
            sourceMode.value = grouped?.code ?? '';
            sourceMode.closest('label').hidden = !attributes.length;
            sourceAll.hidden = Boolean(grouped);
            sourceGroups.hidden = !grouped;
            sourceGroups.replaceChildren(...(grouped?.options ?? []).map(option => {
                const panel = sourceGroupTemplate.cloneNode(true);
                panel.querySelector('[data-generation-source-option]').textContent = option.label;
                if (!sourcesByOption.has(option.value)) sourcesByOption.set(option.value, new Map());
                const sources = sourcesByOption.get(option.value);
                panel.querySelector('[data-generation-source-open]').addEventListener('click', () => pickSources(panel, sources));
                renderSourceDefaults(panel, sources);
                return panel;
            }));
            if (!grouped) renderSourceDefaults(sourceAll, bulkSources);
        }

        function restoreSources(sources = []) {
            return new Map(sources.map(source => [source.source_code, { ...source }]));
        }

        function sourceValues(sources) {
            return [...sources.values()].map(source => ({
                ...source, quantity_per_source: String(Number(source.quantity_per_source)),
            }));
        }

        function sourcesFor(preset, attributes) {
            return (preset.sourceAttribute ? preset.sourcesByOption[attributes[preset.sourceAttribute]] : preset.sources) ?? [];
        }

        sourceMode?.addEventListener('change', () => renderInventory());
        sourceAll?.querySelector('[data-generation-source-open]').addEventListener('click', () => {
            pickSources(sourceAll, bulkSources);
        });

        // The chosen options with their chosen values, in the order Magento's wizard keeps: the options already in use
        // first, then the others in the order they were chosen.
        function selection() {
            const chosen = chosenAttributes();
            const position = id => {
                const index = order.indexOf(id);
                return index === -1 ? order.length + dimensions.findIndex(group => group.dataset.id === id) : index;
            };
            return dimensions.filter(group => chosen.has(group.dataset.id))
                .sort((a, b) => position(a.dataset.id) - position(b.dataset.id))
                .map(group => ({
                    ...group.dataset,
                    options: [...group.querySelectorAll('[data-generation-option]:checked')].map(input => ({
                        value: input.value,
                        label: input.dataset.generationOption,
                    })),
                })).filter(attribute => attribute.options.length);
        }

        const checkedMode = radios => radios.find(radio => radio.checked)?.value ?? radios[0]?.value ?? '';

        function perLabel(element, attributes) {
            if (!element) return;
            const name = attributes.length === 1 ? attributes[0].label : dialog.dataset.perOption;
            element.textContent = element.dataset.generationPerLabel.replace('%1', () => name);
        }

        // Step three for price and quantity: one value for every new variant, one per value of an option, or later.
        function renderGroupedDefaults() {
            const attributes = selection();
            for (const name of groupedFields) {
                const { radios, panels, mode, pick, values, perLabel: label } = groups[name];
                const chosen = checkedMode(radios);
                const code = attributes.find(item => item.code === mode.value)?.code ?? attributes[0]?.code ?? '';
                const attribute = attributes.find(item => item.code === code);
                perLabel(label, attributes);
                mode.replaceChildren(...attributes.map(item => new Option(item.label, item.code)));
                mode.value = code;
                pick.hidden = attributes.length < 2;
                for (const [key, panel] of Object.entries(panels)) panel.hidden = key !== chosen;
                controls[name].disabled = chosen !== 'single';
                values.replaceChildren(...(chosen === 'option' ? attribute?.options ?? [] : []).map(option => {
                    const item = groupOption.cloneNode(true);
                    item.querySelector('span').textContent = option.label;
                    const input = item.querySelector('input');
                    input.value = groupValues[name][option.value] ?? '';
                    input.addEventListener('input', () => { groupValues[name][option.value] = input.value; });
                    return item;
                }));
            }
        }

        function defaultValue(preset, name, attributes) {
            const mode = preset.modes?.[name] ?? 'single';
            if (mode === 'later') return '';
            if (mode === 'option') {
                const rule = preset.groups?.[name];
                return rule?.values[attributes[rule.code]] ?? '';
            }
            return preset[name] ?? '';
        }

        function stage(data, count) {
            return widget.dispatchEvent(new CustomEvent('hyva:admin-product:generate-configurations', {
                detail: { data, count, expansion: Boolean(expansion) },
                cancelable: true,
            }));
        }

        function variationImage(row) {
            const shared = imageAttribute === sharedImageMode;
            const option = imageAttribute && !shared ? JSON.parse(row.configurable_attribute)[imageAttribute] : null;
            const set = shared ? sharedSet : imagesByOption.get(option);
            const grouped = set?.files.get(set.roles.thumbnail) ?? set?.files.values().next().value;
            const overridden = images.has(row.variationKey);
            return {
                attachment: overridden ? images.get(row.variationKey) : grouped,
                set: overridden ? null : set,
                inherited: grouped && !overridden,
                canRestore: grouped && overridden,
                shared,
            };
        }

        // Images for the new variants: the same set for all, one set per value of an option, or later (per variant).
        function renderImageOptions() {
            if (!imageGroup) return;
            const attributes = selected.length ? selected : selection();
            const shared = imageAttribute === sharedImageMode;
            // imageAttribute is '' (later), '*' (the same set for all) or the code of the option the sets follow.
            const attribute = !shared && imageAttribute
                ? attributes.find(item => item.code === imageAttribute) ?? attributes[0] : null;
            if (!shared) imageAttribute = attribute?.code ?? '';
            const mode = shared ? sharedImageMode : attribute ? 'option' : '';
            for (const radio of imageModes) {
                radio.checked = radio.value === mode;
                perLabel(radio.closest('label').querySelector('[data-generation-per-label]'), attributes);
            }
            imageSelect.replaceChildren(...attributes.map(item => new Option(item.label, item.code)));
            imageSelect.value = attribute?.code ?? '';
            imagePick.hidden = attributes.length < 2;
            sharedPanel.hidden = imageAttribute !== sharedImageMode;
            imagePer.hidden = !attribute;
            imageOptions.replaceChildren(...(attribute?.options ?? []).map(({ value, label }) => {
                const container = imageOptionTemplate.cloneNode(true);
                container.querySelector('[data-generation-image-label]').textContent = label;
                container.dataset.option = value;
                const editor = imageSetTemplate.cloneNode(true);
                container.append(editor);
                bindImageSet(editor, () => imagesByOption.get(value), set => imagesByOption.set(value, set))();
                return container;
            }));
        }

        function bindImageSet(editor, read, write) {
            const list = editor.querySelector('[data-generation-shared-files]');
            const roles = editor.querySelector('[data-generation-shared-roles]');
            const controls = [...roles.querySelectorAll('[data-generation-shared-role]')];
            const refresh = () => {
                const set = read() ?? emptyImageSet;
                const attachments = [...set.files.values()];
                list.hidden = roles.hidden = !attachments.length;
                list.replaceChildren(...attachments.map(attachment => {
                    const item = sharedImageTemplate.cloneNode(true);
                    const button = item.querySelector('button');
                    item.querySelector('img').src = attachment.url;
                    item.querySelector('span').textContent = attachment.name;
                    button.setAttribute('aria-label', dialog.dataset.sharedImageRemove.replace('%1', () => attachment.name));
                    button.addEventListener('click', () => {
                        if (uploading) return;
                        const current = read();
                        const files = new Map(current.files);
                        files.delete(attachment.file);
                        const assigned = Object.fromEntries(Object.entries(current.roles).filter(([, file]) => file !== attachment.file));
                        write({ files, roles: assigned });
                        update();
                        editor.querySelector('[data-generation-choose-image]').focus({ preventScroll: true });
                    });
                    return item;
                }));
                for (const input of controls) {
                    input.replaceChildren(input.options[0], ...attachments.map(image => new Option(image.name, image.file)));
                    input.value = set.roles[input.dataset.generationSharedRole] ?? '';
                }
            };
            const update = () => {
                refresh();
                rowImageViews.forEach(refreshRow => refreshRow());
            };
            bindImageUpload(editor, attachment => {
                const set = read() ?? emptyImageSet;
                const files = new Map(set.files);
                files.set(attachment.file, attachment);
                const assigned = set.files.size ? set.roles : Object.fromEntries(config.media.roles.map(role => [role, attachment.file]));
                write({ files, roles: assigned });
            }, update);
            for (const input of controls) {
                input.addEventListener('change', () => {
                    const set = read();
                    const assigned = { ...set.roles };
                    const role = input.dataset.generationSharedRole;
                    if (input.value) assigned[role] = input.value;
                    else delete assigned[role];
                    write({ files: set.files, roles: assigned });
                    rowImageViews.forEach(refreshRow => refreshRow());
                });
            }
            return refresh;
        }
        const refreshSharedSet = sharedEditor && bindImageSet(sharedEditor, () => sharedSet, set => { sharedSet = set; });

        function bindImage(container, read, write, restore) {
            const image = container.querySelector('[data-generation-thumbnail]');
            const choose = container.querySelector('[data-generation-choose-image]');
            const remove = container.querySelector('[data-generation-remove-image]');
            const useGroup = container.querySelector('[data-generation-restore-image]');
            const status = container.querySelector('[data-generation-image-status]');
            const restoreLabel = useGroup?.textContent.trim();
            const refresh = () => {
                const { attachment, inherited, canRestore, shared } = read();
                image.hidden = remove.hidden = !attachment;
                if (useGroup) {
                    useGroup.hidden = !canRestore;
                    useGroup.textContent = shared ? dialog.dataset.sharedImageRestore : restoreLabel;
                }
                if (attachment) image.src = attachment.url;
                else image.removeAttribute('src');
                status.textContent = attachment?.name ?? '';
                if (inherited) {
                    status.textContent = shared ? dialog.dataset.sharedImageLabel
                        : dialog.dataset.groupImageLabel.replace('%1', () => attachment.name);
                }
            };
            remove.addEventListener('click', () => {
                if (uploading) return;
                write(null);
                refresh();
                choose.focus({ preventScroll: true });
            });
            useGroup?.addEventListener('click', () => {
                if (uploading || !restore) return;
                restore();
                refresh();
                choose.focus({ preventScroll: true });
            });
            bindImageUpload(container, write, refresh);
            refresh();
            return refresh;
        }

        function bindImageUpload(container, write, refresh) {
            const choose = container.querySelector('[data-generation-choose-image]');
            const input = container.querySelector('[data-generation-image]');
            const status = container.querySelector('[data-generation-image-status]');
            choose.addEventListener('click', () => { if (!uploading) input.click(); });
            input.addEventListener('change', async () => {
                const files = [...input.files];
                input.value = '';
                if (uploading || !files.length) return;
                uploading = apply.disabled = back.disabled = preview.disabled = field('close').disabled = true;
                for (const radio of imageModes) radio.disabled = true;
                if (imageSelect) imageSelect.disabled = true;
                status.textContent = dialog.dataset.uploadLabel;
                try {
                    for (const file of files) write(await uploadImage(file));
                    status.textContent = '';
                    refresh();
                } catch {
                    refresh();
                    status.textContent = dialog.dataset.uploadError;
                } finally {
                    uploading = apply.disabled = back.disabled = preview.disabled = field('close').disabled = false;
                    for (const radio of imageModes) radio.disabled = false;
                    if (imageSelect) imageSelect.disabled = false;
                }
            });
        }

        async function uploadImage(file) {
            const endpoint = new URL(config.media.url, location.href);
            if (endpoint.origin !== location.origin || endpoint.username || endpoint.password) throw new Error();
            const body = new FormData();
            body.set('form_key', form.elements.namedItem('form_key').value);
            body.set('hyva_admin_variation_media', config.media.reference);
            body.set('image', file);
            const response = await fetch(endpoint, {
                method: 'POST', body, mode: 'same-origin', redirect: 'error', signal: AbortSignal.timeout(20000),
            });
            if (!response.ok) throw new Error();
            const result = await response.json();
            if (result.error || typeof result.file !== 'string' || typeof result.url !== 'string'
                || !/^\/[a-z0-9_-]\/[a-z0-9_-]\/[a-z0-9_-][a-z0-9_-][a-z0-9_.-]*\.(jpe?g|gif|png|webp|avif)\.tmp$/i.test(result.file)
            ) throw new Error();
            const url = new URL(result.url, location.href);
            if (!['http:', 'https:'].includes(url.protocol) || url.username || url.password
                || !decodeURIComponent(url.pathname).endsWith('/tmp/catalog/product' + result.file.slice(0, -4))
            ) throw new Error();
            return { file: result.file, url: url.href, name: file.name };
        }

        function readBulk(groupedSources) {
            return {
                ...Object.fromEntries(bulkFields.map(key => [key, controls[key].value])),
                modes: Object.fromEntries(groupedFields.map(name => [name, checkedMode(groups[name].radios)])),
                sources: sourceValues(bulkSources),
                sourceAttribute: groupedSources?.code ?? '',
                sourcesByOption: Object.fromEntries((groupedSources?.options ?? []).map(option =>
                    [option.value, sourceValues(sourcesByOption.get(option.value))])),
                groups: Object.fromEntries(groupedFields.map(name => [name, {
                    code: groups[name].mode.value, values: { ...groupValues[name] },
                }])),
            };
        }

        // A new variation as Magento's wizard writes it into the matrix (edit), or as this wizard always has (create,
        // expansion: the multi-source proof checks those fields).
        function newRow(variant, index, bulk, previous) {
            const name = productValue('name');
            const sku = productValue('sku');
            const suffix = variant.map(({ option }) => '-' + option.label).join('');
            const variationKey = variantKey(variant);
            const attributes = Object.fromEntries(variant.map(({ attribute, option }) => [attribute.code, option.value]));
            const label = variant.map(({ attribute, option }) => attribute.label + ': ' + option.label).join(', ');
            const price = defaultValue(bulk, 'price', attributes);
            const qty = defaultValue(bulk, 'qty', attributes);
            const sameDefault = key => previous && defaultValue(defaults, key, attributes) === defaultValue(bulk, key, attributes);
            if (edit) {
                const rowPrice = sameDefault('price') ? previous.price : price;
                return {
                    id: null,
                    name: name + suffix,
                    sku: previous?.sku ?? sku + suffix,
                    status: 1,
                    price: rowPrice,
                    price_currency: currency,
                    price_string: currency + rowPrice,
                    weight: productWeight(),
                    qty: sameDefault('qty') ? previous.qty : qty,
                    variationKey,
                    configurable_attribute: JSON.stringify(attributes),
                    media_gallery: { images: {} },
                    attributes: label,
                    was_changed: true,
                    canEdit: 1,
                    newProduct: 1,
                };
            }
            const previousSources = new Map(Array.isArray(previous?.quantity_per_source)
                ? previous.quantity_per_source.map(source => [source.source_code, source.quantity_per_source])
                : []);
            const previousDefaults = new Map(sourcesFor(defaults, attributes).map(source => [source.source_code, source.quantity_per_source]));
            const sources = sourcesFor(bulk, attributes).map(source => ({
                ...source,
                quantity_per_source: source.quantity_per_source === previousDefaults.get(source.source_code)
                    ? previousSources.get(source.source_code) ?? source.quantity_per_source : source.quantity_per_source,
            }));
            return {
                id: null,
                newProduct: 1,
                status: 1,
                was_changed: true,
                record_id: index,
                variationKey,
                name: name + suffix,
                sku: previous?.sku ?? sku + suffix,
                price: sameDefault('price') ? previous.price : price,
                ...(!inventory ? { qty: sameDefault('qty') ? previous.qty : qty } : {}),
                ...(inventory ? { quantity_per_source: sources.length ? sources : '' } : {}),
                weight: productWeight(),
                configurable_attribute: JSON.stringify(attributes),
                attributes: label,
            };
        }

        function prepareReview() {
            if (!checkSelection()) {
                const text = error.textContent;
                showStep('values');
                message(text);
                return;
            }
            const sku = productValue('sku');
            const groupedSources = selected.find(attribute => attribute.code === sourceMode?.value);
            const missing = groupedSources?.options.findIndex(option => !sourcesByOption.get(option.value)?.size) ?? -1;
            if (missing >= 0) {
                message(dialog.dataset.sourceGroupError.replace('%1', () => groupedSources.options[missing].label));
                sourceGroups.children[missing].querySelector('[data-generation-source-open]').focus();
                return;
            }
            const sourcePanel = groupedSources ? sourceGroups : sourceAll;
            const inputs = [
                ...Object.values(controls).filter(input => !input.disabled),
                ...bulkPanel.querySelectorAll('[data-generation-group-values] input'),
                ...(sourcePanel?.querySelectorAll('[data-generation-source-defaults] input') ?? []),
            ];
            if (inputs.some(input => !input.reportValidity())) return;

            const bulk = readBulk(groupedSources);
            plan = edit ? classify(selected) : null;
            const prior = new Map([...(plan?.pending ?? new Map()), ...generated.map(row => [row.variationKey, row])]);
            const skip = plan?.keptKeys ?? retainedKeys;
            generated = variantsOf(selected).filter(variant => !skip.has(variantKey(variant)))
                .map((variant, index) => newRow(variant, index, bulk, prior.get(variantKey(variant))));
            defaults = bulk;
            rowImageViews = [];
            renderImageOptions();
            refreshSharedSet?.();
            renderReview();
            field('sku-pattern').textContent = generated.length
                ? dialog.dataset.skuPattern.replace('%1', () => sku + selected.map(attribute => '-' + attribute.label).join('')) : '';
            showStep('review');
        }

        function optionText(attribute, value) {
            return attribute.options.find(option => option.value === String(value))?.label
                ?? [...dimensions.find(group => group.dataset.code === attribute.code)?.querySelectorAll('[data-generation-option]') ?? []]
                    .find(input => input.value === String(value))?.dataset.generationOption ?? String(value ?? '');
        }

        // Review: every variant with what happens to it. Kept and removed ones read as they are; new ones can still be
        // changed (SKU, price, quantity, image).
        function renderReview() {
            head.querySelectorAll('[data-generation-option-column]').forEach(cell => cell.remove());
            const columns = edit && plan.removed.length && !plan.kept.length
                ? [...selected, ...removedColumns()] : selected;
            for (const attribute of columns) {
                const cell = optionHead.cloneNode(true);
                cell.dataset.generationOptionColumn = attribute.code;
                cell.textContent = attribute.label;
                priceHead.before(cell);
            }
            generatedViews = [];
            const view = (data, change) => {
                const row = rowTemplate.cloneNode(true);
                const values = parseValues(data.configurable_attribute);
                const isNew = change === 'new';
                row.querySelector('[data-generation-label]').textContent = data.name ?? '';
                row.querySelector('[data-generation-label]').title = data.attributes ?? '';
                const skuText = row.querySelector('[data-generation-sku-text]');
                skuText.textContent = data.sku ?? '';
                skuText.hidden = isNew;
                const badge = row.querySelector('[data-generation-change]');
                if (badge) {
                    badge.className = badge.dataset[change];
                    badge.textContent = JSON.parse(badge.dataset.labels)[change];
                }
                row.toggleAttribute('data-off', change === 'removed');
                const price = row.querySelector('[data-generation-price-cell]');
                for (const attribute of columns) {
                    const cell = optionCell.cloneNode(true);
                    cell.textContent = values[attribute.code] != null ? optionText(attribute, values[attribute.code]) : '';
                    price.before(cell);
                }
                row.querySelector('[data-generation-price-text]').textContent = isNew ? '' : money(data.price, data.price_currency ?? currency);
                const qtyText = row.querySelector('[data-generation-qty-text]');
                if (qtyText) qtyText.textContent = isNew ? '' : formatNumber(data.qty) || '—';
                const still = row.querySelector('[data-generation-still]');
                const media = row.querySelector('[data-generation-media]');
                if (!isNew || !media) {
                    media?.remove();
                    still.hidden = false;
                    const image = still.querySelector('img');
                    try {
                        const url = new URL(data.thumbnail_image ?? '', location.href);
                        if (typeof data.thumbnail_image === 'string' && ['http:', 'https:'].includes(url.protocol)) {
                            image.src = url.href;
                            image.hidden = false;
                        }
                    } catch {
                        image.hidden = true;
                    }
                }
                if (!isNew) return row;
                const heading = data.name || data.attributes;
                for (const name of rowFields) {
                    const input = row.querySelector('[data-generation-value="' + name + '"]');
                    input.hidden = false;
                    input.value = name === 'sku' ? data.sku : plain(data[name]) || data[name] || '';
                    input.setAttribute('aria-label', input.dataset.label.replace('%1', () => heading));
                }
                if (data.quantity_per_source) {
                    row.querySelector('[data-generation-source-quantities]').replaceChildren(...data.quantity_per_source.map(sourceRow));
                }
                if (media) {
                    const choose = media.querySelector('[data-generation-choose-image]');
                    choose.setAttribute('aria-label', choose.dataset.label.replace('%1', () => heading));
                    rowImageViews.push(bindImage(media, () => variationImage(data),
                        attachment => images.set(data.variationKey, attachment), () => images.delete(data.variationKey)));
                }
                generatedViews.push(row);
                return row;
            };
            rows.replaceChildren(
                ...(plan?.kept ?? []).map(row => view(row, 'kept')),
                ...generated.map(row => view(row, 'new')),
                ...(plan?.removed ?? []).map(row => view(row, 'removed'))
            );
            const count = field('count');
            if (edit) {
                const totalCount = plan.kept.length + generated.length;
                const text = !totalCount ? dialog.dataset.reviewNone : totalCount === 1 ? dialog.dataset.reviewOne : dialog.dataset.reviewLabel;
                count.textContent = text.replace('%1', totalCount).replace('%2', plan.kept.length)
                    .replace('%3', generated.length).replace('%4', plan.removed.length);
            } else {
                count.textContent = generated.length === 1 ? dialog.dataset.countOne
                    : dialog.dataset.countLabel.replace('%1', generated.length);
            }
            const kept = field('retained');
            kept.textContent = edit ? (plan.removed.length ? dialog.dataset.removedLabel : '')
                : dialog.dataset.retainedLabel.replace('%1', retained.length);
            kept.hidden = edit ? !plan.removed.length : !retained.length;
        }

        // When every variant is rebuilt, the removed ones still show the options they had.
        function removedColumns() {
            const codes = new Set(selected.map(attribute => attribute.code));
            const columns = new Map();
            for (const row of plan.removed) {
                for (const code of Object.keys(parseValues(row.configurable_attribute))) {
                    if (codes.has(code) || columns.has(code)) continue;
                    const group = dimensions.find(item => item.dataset.code === code);
                    columns.set(code, { code, label: group?.dataset.label ?? code, options: [] });
                }
            }
            return [...columns.values()];
        }

        function applyVariations(attributeSet = config.attributeSet) {
            if (config.conversionProof && [...new FormData(form).keys()].some(name => name.startsWith('product[options]['))) {
                message(dialog.dataset.optionsError);
                return;
            }
            const shared = imageAttribute === sharedImageMode;
            if (shared && (!sharedSet.files.size || (config.media.roles.includes('thumbnail') && !sharedSet.roles.thumbnail))) {
                generated = readRows();
                showStep('bulk');
                message(dialog.dataset.sharedImageError);
                (sharedSet.files.size ? sharedPanel.querySelector('[data-generation-shared-role="thumbnail"]')
                    : sharedPanel.querySelector('[data-generation-choose-image]')).focus();
                return;
            }
            const attribute = selected.find(item => item.code === imageAttribute);
            const missing = attribute?.options.find(({ value }) => {
                const set = imagesByOption.get(value);
                return !set?.files.size || (!set.roles.image && !set.roles.thumbnail);
            });
            if (missing) {
                generated = readRows();
                showStep('bulk');
                message(dialog.dataset.groupImageError.replace('%1', () => missing.label));
                const panel = imageOptions.querySelector('[data-option="' + missing.value + '"]');
                const selector = imagesByOption.get(missing.value)?.files.size
                    ? '[data-generation-shared-role="thumbnail"], [data-generation-shared-role="image"]'
                    : '[data-generation-choose-image]';
                panel.querySelector(selector)?.focus();
                return;
            }
            const matrix = readRows();
            // A new SKU may not repeat the product's, another new one's or one of a current variant (kept or removed).
            const taken = [productValue('sku'), ...retained.map(row => row.sku), ...current.filter(isSaved).map(row => row.sku)];
            const skus = new Set(taken.map(sku => String(sku ?? '').toLowerCase()));
            for (const [index, row] of matrix.entries()) {
                const sku = row.sku.trim().toLowerCase();
                const invalid = !sku || row.sku !== row.sku.trim() || [...row.sku].length > config.skuLimit;
                if (invalid || skus.has(sku)) {
                    message(invalid ? dialog.dataset.invalidSkuError : dialog.dataset.skuError);
                    generatedViews[index].querySelector('[data-generation-value="sku"]').focus();
                    return;
                }
                skus.add(sku);
            }
            if (generatedViews.flatMap(row => [...row.querySelectorAll('input')]).some(input => !input.reportValidity())) return;

            let hasImages = false;
            for (const row of matrix) {
                const { attachment, set } = variationImage(row);
                if (!attachment) continue;
                hasImages = true;
                const attachments = set ? [...set.files.values()] : [attachment];
                const roles = set?.roles ?? Object.fromEntries(config.media.roles.map(role => [role, attachment.file]));
                Object.assign(row, roles);
                row.thumbnail_image = attachment.url;
                row.media_gallery = {
                    images: Object.fromEntries(attachments.map(({ file }, index) => [
                        index, { file, position: String(index + 1), disabled: 0, label: '' },
                    ])),
                };
            }

            const variants = Object.fromEntries(selected.map(({ id, code, label, options }, position) => [
                id,
                {
                    attribute_id: id,
                    code,
                    label,
                    position,
                    ...expansion?.fields[id],
                    values: Object.fromEntries(options.map(({ value }) => [value, { include: '1', value_index: value }])),
                },
            ]));
            // Edit: what Magento's wizard posts. The variants kept are listed in full and marked changed, as Magento
            // does; the removed ones are left out, which unlinks them and keeps their products.
            const linked = edit ? plan.kept.map(row => ({
                ...row,
                status: Number.isFinite(Number(row.status)) ? Number(row.status) : row.status,
                price_string: (row.price_currency ?? '') + row.price,
                media_gallery: row.media_gallery ?? { images: {} },
                was_changed: true,
                canEdit: 1,
                newProduct: 0,
            }))
                : retained.map(({ id }) => ({ id, newProduct: 0, was_changed: false }));
            const data = {
                attributes: selected.map(attribute => attribute.id),
                affect_configurable_product_attributes: '1',
                'new-variations-attribute-set-id': attributeSet,
                'associated_product_ids_serialized': JSON.stringify(edit ? plan.kept.map(row => row.id) : retained.map(({ id }) => id)),
                'configurable-matrix-serialized': JSON.stringify([...linked, ...matrix]),
                'product[configurable_attributes_data]': variants,
            };
            if (config.conversionProof) data.hyva_admin_configurable_conversion = config.conversionProof;
            if (inventory) data.hyva_admin_generated_variation_sources = inventory.proof;
            if (hasImages) data.hyva_admin_variation_media = config.media.reference;
            if (!stage(data, linked.length + matrix.length)) {
                message(expansion ? dialog.dataset.expansionConflict : dialog.dataset.applyError);
                return;
            }
            applied = {
                rows: matrix, selected, defaults, imageAttribute,
                images: new Map(images), imagesByOption: new Map(imagesByOption),
                sharedSet,
            };
            updateButton();
            dialog.close();
        }

        // Edit: the variants the page shows now, with their pending changes, from the Variants table's script.
        function readCurrent() {
            const state = { rows: null, attributes: [] };
            widget.dispatchEvent(new CustomEvent('hyva:admin-product:configurations-state', { detail: state }));
            return state;
        }

        open.addEventListener('click', () => {
            let state = null;
            if (edit) {
                state = readCurrent();
                if (!Array.isArray(state.rows)) {
                    // The table holds a variant this wizard cannot account for: Magento's own wizard edits it.
                    widget.querySelector('[data-configurations-open]')?.click();
                    return;
                }
                // After an Apply the table shows its result; the variants it removed still count as removed.
                const shown = new Set(state.rows.filter(isSaved).map(row => String(row.id)));
                current = [
                    ...state.rows,
                    ...(applied ? current.filter(row => isSaved(row) && !shown.has(String(row.id))) : []),
                ];
                currency = current.find(row => typeof row.price_currency === 'string')?.price_currency ?? '';
            }
            generated = applied?.rows ?? [];
            images = new Map(applied?.images);
            imagesByOption = new Map(applied?.imagesByOption);
            sharedSet = applied?.sharedSet ?? emptyImageSet;
            imageAttribute = applied?.imageAttribute ?? '';
            const first = current.find(isSaved);
            defaults = applied?.defaults ?? {
                price: edit ? plain(first?.price) : productValue('price'),
                qty: edit ? plain(first?.qty) : '',
                modes: {},
            };
            groupValues = Object.fromEntries(groupedFields.map(name => [name, { ...defaults.groups?.[name]?.values }]));
            bulkSources = restoreSources(defaults.sources);
            sourcesByOption = new Map(Object.entries(defaults.sourcesByOption ?? {}).map(
                ([value, sources]) => [value, restoreSources(sources)]
            ));
            let previous = new Map(applied?.selected.map(({ id, options }) => [id, options.map(option => option.value)]));
            order = applied ? applied.selected.map(({ id }) => id) : [];
            if (edit && !applied) {
                // The options of the current variants, in the order the page posts them, with the values they use.
                const known = new Set(attributeChoices.map(input => input.value));
                const ids = state.attributes.map(String).filter(id => known.has(id));
                order = ids.length ? ids : attributeChoices.filter(input => input.hasAttribute('data-current')).map(input => input.value);
                previous = new Map(order.map(id => {
                    const code = dimensions.find(group => group.dataset.id === id)?.dataset.code;
                    return [id, [...new Set(current.map(row => parseValues(row.configurable_attribute)[code])
                        .filter(value => value != null).map(String))]];
                }));
            }
            for (const input of attributeChoices) input.checked = input.disabled || previous.has(input.value);
            showChosenDimensions();
            for (const group of dimensions) {
                const values = previous.get(group.dataset.id) ?? [];
                group.querySelector('[data-generation-search]').value = '';
                for (const button of group.querySelectorAll('[data-generation-show]')) {
                    button.setAttribute('aria-pressed', String(button.dataset.generationShow === 'all'));
                }
                for (const input of group.querySelectorAll('[data-generation-option]')) {
                    input.checked = input.disabled || values.includes(input.value);
                }
                filterOptions(group);
            }
            const name = productValue('name').trim();
            const count = edit ? current.length : retained.length;
            const kept = count === 1 ? dialog.dataset.variantOne : count ? dialog.dataset.variantMany.replace('%1', count) : '';
            description.textContent = name && kept
                ? dialog.dataset.description.replace('%1', () => name).replace('%2', kept) : name || kept;
            selected = selection();
            updateCounts();
            for (const name of bulkFields) controls[name].value = defaults[name] ?? '';
            for (const name of groupedFields) {
                const mode = defaults.modes?.[name] ?? 'single';
                for (const radio of groups[name].radios) radio.checked = radio.value === mode;
                groups[name].mode.value = defaults.groups?.[name]?.code ?? '';
            }
            if (currencyAddon) {
                currencyAddon.textContent = currency;
                currencyAddon.hidden = !currency;
                controls.price.toggleAttribute('data-addon', Boolean(currency));
            }
            for (const radio of imageModes) {
                radio.checked = radio.value === (imageAttribute === sharedImageMode ? sharedImageMode : imageAttribute ? 'option' : '');
            }
            renderInventory(defaults.sourceAttribute);
            rows.replaceChildren();
            generatedViews = [];
            dialog.showModal();
            showStep('options');
        });
        attributesPanel.addEventListener('change', event => {
            const input = event.target.closest('[data-generation-attribute]');
            if (!input) return;
            order = order.filter(id => id !== input.value);
            if (input.checked) order.push(input.value);
            showChosenDimensions();
            changedSelection();
        });
        choices.addEventListener('change', event => {
            if (event.target.matches('[data-generation-option]')) changedSelection();
        });
        bulkPanel.addEventListener('change', event => {
            if (event.target.matches('[data-generation-mode], [data-generation-group-mode]')) {
                renderGroupedDefaults();
                const panel = event.target.closest('[data-generation-group]')
                    ?.querySelector('[data-generation-mode-panel]:not([hidden])');
                if (event.target.matches('[data-generation-mode]')) {
                    panel?.querySelector('input:not(:disabled), select')?.focus({ preventScroll: true });
                }
            }
        });
        next.addEventListener('click', () => {
            if (step === 'options') {
                if (!chosenAttributes().size) {
                    message(dialog.dataset.attributesError);
                    attributeChoices[0]?.focus();
                    return;
                }
                showStep('values');
                return;
            }
            if (!checkSelection()) return;
            showStep('bulk');
        });
        for (const radio of imageModes) {
            radio.addEventListener('change', () => {
                imageAttribute = radio.value === 'option' ? imageSelect.value || selected[0]?.code || '' : radio.value;
                renderImageOptions();
                rowImageViews.forEach(refresh => refresh());
            });
        }
        imageSelect?.addEventListener('change', () => {
            imageAttribute = imageSelect.value;
            renderImageOptions();
            rowImageViews.forEach(refresh => refresh());
        });
        preview.addEventListener('click', prepareReview);
        apply.addEventListener('click', applyWithSet);

        // Edit: options outside the product's attribute set. Step one finds them by name; Review asks which attribute
        // set gets them, as Magento's "Choose Affected Attribute Set" does on Save, and posts what Magento posts.
        const attributeSearch = field('attribute-search');
        const attributeFound = field('attribute-found');
        const attributeNone = field('attribute-none');
        const setPanel = field('set');
        const setModes = [...dialog.querySelectorAll('[data-generation-set-mode]')];
        const setName = field('set-name');
        const setExisting = field('set-existing');
        let createdSet = null;

        function filterAttributes() {
            if (!attributeSearch) return;
            const query = attributeSearch.value.trim().toLocaleLowerCase();
            let shown = 0;
            for (const row of dialog.querySelectorAll('[data-generation-attribute-row]')) {
                const input = row.querySelector('[data-generation-attribute]');
                row.hidden = Boolean(query) && !input.checked && !row.dataset.label.toLocaleLowerCase().includes(query);
                if (!row.hidden) shown++;
            }
            attributeFound.textContent = attributeFound.dataset.label.replace('%1', shown).replace('%2', attributeChoices.length);
            attributeNone.hidden = shown > 0;
        }
        attributeSearch?.addEventListener('input', filterAttributes);
        attributeSearch?.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
        filterAttributes();

        function outsideChosen() {
            return attributeChoices.filter(input => input.checked && input.hasAttribute('data-outside'));
        }

        function setMode() {
            return setModes.find(radio => radio.checked)?.value ?? 'current';
        }

        function refreshSetPanel() {
            if (!setPanel) return;
            const outside = outsideChosen();
            setPanel.hidden = !outside.length;
            const names = field('set-options');
            names.textContent = names.dataset.label.replace('%1', outside.map(input => input.dataset.name).join(', '))
                .replace('%2', edit.setName);
            for (const panel of setPanel.querySelectorAll('[data-generation-set-panel]')) {
                panel.hidden = panel.dataset.generationSetPanel !== setMode();
            }
        }
        for (const radio of setModes) {
            radio.addEventListener('change', () => {
                refreshSetPanel();
                setPanel.querySelector('[data-generation-set-panel]:not([hidden]) input, [data-generation-set-panel]:not([hidden]) select')
                    ?.focus();
            });
        }
        setName?.addEventListener('input', () => setName.setCustomValidity(''));
        setExisting?.addEventListener('change', () => setExisting.setCustomValidity(''));

        // Magento's chooser creates a new set before the product is saved (catalog/product_set/save, as its wizard
        // posts it); Apply does the same, once per name.
        async function createSet(name) {
            if (createdSet?.name === name) return createdSet.id;
            const body = new URLSearchParams({
                form_key: window.hyvaAdminUtils.formKey(form),
                gotoEdit: '1',
                attribute_set_name: name,
                skeleton_set: String(config.attributeSet),
                return_session_messages_only: '1',
            });
            const response = await fetch(edit.createSetUrl, {
                method: 'POST', body, credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            });
            const result = await response.json();
            const id = Number(result?.id);
            if (!response.ok || result?.error || !Number.isInteger(id) || id < 1) {
                // An inert template: a detached element would still load the markup's images and run their handlers.
                const text = document.createElement('template');
                text.innerHTML = String(result?.messages ?? '');
                throw new Error(text.content.textContent.trim() || dialog.dataset.applyError);
            }
            createdSet = { name, id };
            return id;
        }

        async function applyWithSet() {
            if (!setPanel || setPanel.hidden || !outsideChosen().length) {
                applyVariations();
                return;
            }
            const mode = setMode();
            if (mode === 'existing') {
                setExisting.setCustomValidity(setExisting.value ? '' : dialog.dataset.setRequired);
                if (!setExisting.reportValidity()) return;
                applyVariations(Number(setExisting.value));
                return;
            }
            if (mode !== 'new') {
                applyVariations();
                return;
            }
            const name = setName.value.trim();
            setName.setCustomValidity(name ? '' : dialog.dataset.setNameRequired);
            if (!setName.reportValidity()) return;
            apply.disabled = true;
            try {
                applyVariations(await createSet(name));
            } catch (problem) {
                setName.setCustomValidity(problem.message);
                setName.reportValidity();
                message(problem.message);
            } finally {
                apply.disabled = false;
            }
        }
        back.addEventListener('click', () => {
            if (step === 'review') generated = readRows();
            showStep(steps[Math.max(0, steps.indexOf(step) - 1)]);
        });
        clear.addEventListener('click', () => {
            if (stage({}, 0)) dialog.close();
            else message(dialog.dataset.applyError);
        });
        field('close').addEventListener('click', () => dialog.close());
        cancel.addEventListener('click', () => { if (!uploading) dialog.close(); });
        dialog.addEventListener('cancel', event => { if (uploading) event.preventDefault(); });
        dialog.addEventListener('close', () => open.focus({ preventScroll: true }));
        dialog.addEventListener('keydown', event => {
            if (event.key === 'Enter' && event.target.matches('input:not([data-generation-new-value])')) event.preventDefault();
        });
        dialog.addEventListener('input', event => event.stopPropagation());
        dialog.addEventListener('change', event => event.stopPropagation());
        widget.addEventListener('product:variants-updated', () => {
            applied = null;
            updateButton();
        });
        widget.addEventListener('hyva:admin-product:sources-pending', updateButton);
        form.addEventListener('product:attribute-set-updated', updateButton);
        updateButton();
    }
})();
