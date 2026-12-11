/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const sharedImageMode = '*';

    for (const dialog of document.querySelectorAll('[data-generation-dialog]')) {
        const widget = dialog.closest('[data-product-configurations]');
        const form = widget.closest('form');
        const config = JSON.parse(dialog.dataset.generationDialog);
        const inventory = config.inventory;
        const expansion = config.expansion;
        const retained = expansion?.retained ?? [];
        const retainedKeys = new Set(retained.map(row => row.key));
        const rowFields = inventory ? ['sku', 'price'] : ['sku', 'price', 'qty'];
        const bulkFields = inventory ? ['price', 'weight'] : ['price', 'qty', 'weight'];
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
        const rowTemplate = field('row').content.firstElementChild;
        const sourceTemplate = field('source-row')?.content.firstElementChild;
        const sourceMode = field('source-mode');
        const sourceAll = field('source-all');
        const sourceGroups = field('source-groups');
        const sourceGroupTemplate = field('source-group')?.content.firstElementChild;
        const imageGroup = field('image-group');
        const imageMode = field('image-attribute');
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
            const mode = group.querySelector('[data-generation-group-mode]');
            const values = group.querySelector('[data-generation-group-values]');
            if (groupOption && ['price', 'qty'].includes(name) && mode && values) groups[name] = { mode, values };
        }
        const groupedFields = Object.keys(groups);
        const productValue = name => form.elements.namedItem('product[' + name + ']')?.value ?? '';
        const sameSet = () => productValue('attribute_set_id') === String(config.attributeSet);
        let applied = null;
        let generated = [];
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

        function message(text = '') {
            error.textContent = text;
            error.hidden = !text;
        }

        function updateButton() {
            open.textContent = applied ? open.dataset.editLabel : createLabel;
            open.disabled = !sameSet() || !expansion && !applied && widget.dataset.hasVariants === '1';
        }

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
            clear.hidden = name !== 'options' || !applied;
            stepText.textContent = stepText.dataset.label.replace('%1', index + 1).replace('%2', steps.length);
            for (const label of dialog.querySelectorAll('[data-generation-step-label]')) {
                const position = steps.indexOf(label.dataset.generationStepLabel);
                if (position === index) label.setAttribute('aria-current', 'step');
                else label.removeAttribute('aria-current');
                label.toggleAttribute('data-done', position < index);
            }
            message();
            for (const panel of [attributesPanel, choices, bulkPanel, review]) panel.scrollTop = 0;
            if (name === 'review') field('count').focus();
            else if (name === 'bulk') {
                bulkLead.textContent = expansion && retained.length
                    ? dialog.dataset.bulkKept.replace('%1', retained.length) : dialog.dataset.bulkNew;
                renderImageOptions();
                [...bulkPanel.querySelectorAll('input, select')].find(input => !input.disabled && input.checkVisibility())?.focus();
            } else if (name === 'values') {
                dimensions.find(group => !group.hidden)?.querySelector('[data-generation-search]').focus();
            } else {
                (attributeChoices.find(input => !input.disabled) ?? dialog.querySelector('h3')).focus();
            }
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

        function updateCounts() {
            for (const group of dimensions) {
                const options = [...group.querySelectorAll('[data-generation-option]')];
                const checked = options.filter(input => input.checked).length;
                group.querySelector('[data-generation-selected]').textContent = dialog.dataset.selectedLabel
                    .replace('%1', checked).replace('%2', options.length);
            }
            const count = combinations();
            const added = count - (expansion ? retained.length : 0);
            total.textContent = !count ? dialog.dataset.totalNone
                : expansion ? dialog.dataset.totalNew.replace('%1', count).replace('%2', Math.max(added, 0))
                    : count === 1 ? dialog.dataset.totalOne : dialog.dataset.totalLabel.replace('%1', count);
            total.dataset.tone = added > config.variantLimit ? 'danger' : added > config.variantWarning ? 'warning' : '';
            if (added > config.variantWarning && added <= config.variantLimit) {
                total.textContent = dialog.dataset.warningLabel.replace('%1', count);
            }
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
            renderGroupedDefaults();
            renderInventory();
        }

        for (const group of dimensions) {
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
                    const body = new URLSearchParams({
                        form_key: form.elements.namedItem('form_key').value,
                        'options[0][label]': label,
                        'options[0][is_new]': '1',
                        'options[0][attribute_id]': group.dataset.id,
                        'options[0][id]': 'hyva_new',
                    });
                    const response = await fetch(endpoint, {
                        method: 'POST', body, mode: 'same-origin', redirect: 'error',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: AbortSignal.timeout(20000),
                    });
                    const result = response.ok ? await response.json() : null;
                    const value = String(result?.hyva_new ?? '');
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

        function checkSelection() {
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
            if (count - (expansion ? retained.length : 0) > config.variantLimit) {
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
                const fields = rows.children[index];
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

        function selection() {
            const chosen = chosenAttributes();
            return dimensions.filter(group => chosen.has(group.dataset.id)).map(group => ({
                ...group.dataset,
                options: [...group.querySelectorAll('[data-generation-option]:checked')].map(input => ({
                    value: input.value,
                    label: input.dataset.generationOption,
                })),
            })).filter(attribute => attribute.options.length);
        }

        function renderGroupedDefaults(rules = {}) {
            const attributes = selection();
            for (const name of groupedFields) {
                const { mode, values } = groups[name];
                const attribute = attributes.find(item => item.code === (rules[name]?.code ?? mode.value));
                mode.replaceChildren(mode.options[0], ...attributes.map(item => new Option(item.label, item.code)));
                mode.value = attribute?.code ?? '';
                mode.closest('label').hidden = !attributes.length;
                controls[name].disabled = !!attribute;
                controls[name].closest('label').hidden = !!attribute;
                values.hidden = !attribute;
                values.replaceChildren(...(attribute?.options ?? []).map(option => {
                    const label = groupOption.cloneNode(true);
                    label.querySelector('span').textContent = option.label;
                    const input = label.querySelector('input');
                    input.value = groupValues[name][option.value] ?? '';
                    input.addEventListener('input', () => { groupValues[name][option.value] = input.value; });
                    return label;
                }));
            }
        }

        function defaultValue(preset, name, attributes) {
            const rule = preset.groups?.[name];
            return rule?.code ? rule.values[attributes[rule.code]] : preset[name];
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

        function renderImageOptions() {
            if (!imageMode || !imageOptions) return;

            const attribute = selected.find(item => item.code === imageAttribute);
            const shared = imageAttribute === sharedImageMode;
            if (!shared) imageAttribute = attribute?.code ?? '';
            const baseOptions = [...imageMode.options].filter(item => !item.value || item.value === sharedImageMode);
            imageMode.replaceChildren(...baseOptions, ...selected.map(item => new Option(item.label, item.code)));
            imageMode.value = imageAttribute;
            if (sharedPanel) sharedPanel.hidden = !shared;
            imageOptions.hidden = !attribute;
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
                if (imageMode) imageMode.disabled = true;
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
                    if (imageMode) imageMode.disabled = false;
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

        function prepareReview() {
            if (!checkSelection()) {
                const text = error.textContent;
                showStep('values');
                message(text);
                return;
            }
            const name = productValue('name');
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
                ...Object.values(controls), ...bulkPanel.querySelectorAll('[data-generation-group-values] input'),
                ...(sourcePanel?.querySelectorAll('[data-generation-source-defaults] input') ?? []),
            ];
            if (inputs.some(input => !input.reportValidity())) return;

            const bulk = {
                ...Object.fromEntries(bulkFields.map(key => [key, controls[key].value])),
                sources: sourceValues(bulkSources),
                sourceAttribute: groupedSources?.code ?? '',
                sourcesByOption: Object.fromEntries((groupedSources?.options ?? []).map(option =>
                    [option.value, sourceValues(sourcesByOption.get(option.value))])),
                groups: Object.fromEntries(groupedFields.map(name => [name, {
                    code: groups[name].mode.value, values: { ...groupValues[name] },
                }])),
            };
            const prior = new Map(generated.map(row => [row.variationKey, row]));
            const variants = selected.reduce((matrix, attribute) =>
                matrix.flatMap(group => attribute.options.map(option => [...group, { attribute, option }])), [[]]);
            const keyFor = variant => variant.map(({ option }) => option.value).sort().join('-');
            generated = variants.filter(variant => !retainedKeys.has(keyFor(variant))).map((variant, index) => {
                const suffix = variant.map(({ option }) => '-' + option.label).join('');
                const variationKey = keyFor(variant);
                const previous = prior.get(variationKey);
                const attributes = Object.fromEntries(variant.map(({ attribute, option }) => [attribute.code, option.value]));
                const price = defaultValue(bulk, 'price', attributes);
                const qty = defaultValue(bulk, 'qty', attributes);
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
                    price: previous && defaultValue(defaults, 'price', attributes) === price ? previous.price : price,
                    ...(!inventory ? { qty: previous && defaultValue(defaults, 'qty', attributes) === qty ? previous.qty : qty } : {}),
                    ...(inventory ? { quantity_per_source: sources.length ? sources : '' } : {}),
                    weight: bulk.weight,
                    configurable_attribute: JSON.stringify(attributes),
                    attributes: variant.map(({ attribute, option }) => attribute.label + ': ' + option.label).join(', '),
                };
            });
            defaults = bulk;
            rowImageViews = [];
            renderImageOptions();
            refreshSharedSet?.();
            rows.replaceChildren(...generated.map(variant => {
                const row = rowTemplate.cloneNode(true);
                const values = JSON.parse(variant.configurable_attribute);
                const label = selected.map(attribute => attribute.options.find(option => option.value === values[attribute.code])?.label)
                    .filter(Boolean).join(' · ');
                const heading = row.querySelector('[data-generation-label]');
                heading.textContent = label || variant.attributes;
                heading.title = variant.attributes;
                for (const name of rowFields) {
                    const input = row.querySelector('[data-generation-value="' + name + '"]');
                    input.value = variant[name];
                    input.setAttribute('aria-label', input.dataset.label.replace('%1', () => heading.textContent));
                }
                if (variant.quantity_per_source) {
                    row.querySelector('[data-generation-source-quantities]').replaceChildren(...variant.quantity_per_source.map(sourceRow));
                }
                const media = row.querySelector('[data-generation-media]');
                if (media) {
                    const key = variant.variationKey;
                    rowImageViews.push(bindImage(media, () => variationImage(variant),
                        attachment => images.set(key, attachment), () => images.delete(key)));
                }
                return row;
            }));
            field('count').textContent = generated.length === 1 ? dialog.dataset.countOne
                : dialog.dataset.countLabel.replace('%1', generated.length);
            const kept = field('retained');
            kept.textContent = dialog.dataset.retainedLabel.replace('%1', retained.length);
            kept.hidden = !retained.length;
            field('sku-pattern').textContent = generated.length
                ? dialog.dataset.skuPattern.replace('%1', () => sku + selected.map(attribute => '-' + attribute.label).join('')) : '';
            showStep('review');
        }

        function applyVariations() {
            if (config.conversionProof && [...new FormData(form).keys()].some(name => name.startsWith('product[options]['))) {
                message(dialog.dataset.optionsError);
                return;
            }
            const shared = imageAttribute === sharedImageMode;
            if (shared && (!sharedSet.files.size || (config.media.roles.includes('thumbnail') && !sharedSet.roles.thumbnail))) {
                generated = readRows();
                showStep('bulk');
                message(dialog.dataset.sharedImageError);
                imageGroup.open = true;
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
                imageGroup.open = true;
                const panel = imageOptions.querySelector('[data-option="' + missing.value + '"]');
                const selector = imagesByOption.get(missing.value)?.files.size
                    ? '[data-generation-shared-role="thumbnail"], [data-generation-shared-role="image"]'
                    : '[data-generation-choose-image]';
                panel.querySelector(selector)?.focus();
                return;
            }
            const matrix = readRows();
            const skus = new Set([productValue('sku'), ...retained.map(row => row.sku)].map(sku => sku.toLowerCase()));
            for (const [index, row] of matrix.entries()) {
                const sku = row.sku.trim().toLowerCase();
                const invalid = !sku || row.sku !== row.sku.trim() || [...row.sku].length > config.skuLimit;
                if (invalid || skus.has(sku)) {
                    message(invalid ? dialog.dataset.invalidSkuError : dialog.dataset.skuError);
                    rows.children[index].querySelector('[data-generation-value="sku"]').focus();
                    return;
                }
                skus.add(sku);
            }
            if ([...rows.querySelectorAll('input')].some(input => !input.reportValidity())) return;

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
            const linked = retained.map(({ id }) => ({ id, newProduct: 0, was_changed: false }));
            const data = {
                attributes: selected.map(attribute => attribute.id),
                affect_configurable_product_attributes: '1',
                'new-variations-attribute-set-id': config.attributeSet,
                'associated_product_ids_serialized': JSON.stringify(retained.map(({ id }) => id)),
                'configurable-matrix-serialized': JSON.stringify([...linked, ...matrix]),
                'product[configurable_attributes_data]': variants,
            };
            if (config.conversionProof) data.hyva_admin_configurable_conversion = config.conversionProof;
            if (inventory) data.hyva_admin_generated_variation_sources = inventory.proof;
            if (hasImages) data.hyva_admin_variation_media = config.media.reference;
            if (!stage(data, matrix.length)) {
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

        open.addEventListener('click', () => {
            generated = applied?.rows ?? [];
            images = new Map(applied?.images);
            imagesByOption = new Map(applied?.imagesByOption);
            sharedSet = applied?.sharedSet ?? emptyImageSet;
            imageAttribute = applied?.imageAttribute ?? '';
            if (imageGroup) imageGroup.open = Boolean(imageAttribute);
            defaults = applied?.defaults ?? { price: productValue('price'), qty: '', weight: productValue('weight') };
            groupValues = Object.fromEntries(groupedFields.map(name => [name, { ...defaults.groups?.[name]?.values }]));
            bulkSources = restoreSources(defaults.sources);
            sourcesByOption = new Map(Object.entries(defaults.sourcesByOption ?? {}).map(
                ([value, sources]) => [value, restoreSources(sources)]
            ));
            const previous = new Map(applied?.selected.map(({ id, options }) => [id, options.map(option => option.value)]));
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
            const kept = retained.length === 1 ? dialog.dataset.variantOne
                : retained.length ? dialog.dataset.variantMany.replace('%1', retained.length) : '';
            description.textContent = name && kept
                ? dialog.dataset.description.replace('%1', () => name).replace('%2', kept) : name || kept;
            updateCounts();
            for (const name of bulkFields) controls[name].value = defaults[name];
            for (const name of groupedFields) groups[name].mode.value = '';
            renderGroupedDefaults(defaults.groups);
            renderInventory(defaults.sourceAttribute);
            rows.replaceChildren();
            dialog.showModal();
            showStep('options');
        });
        attributesPanel.addEventListener('change', event => {
            if (!event.target.matches('[data-generation-attribute]')) return;
            showChosenDimensions();
            changedSelection();
        });
        choices.addEventListener('change', event => {
            if (event.target.matches('[data-generation-option]')) changedSelection();
        });
        bulkPanel.addEventListener('change', event => {
            if (event.target.matches('[data-generation-group-mode]')) renderGroupedDefaults();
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
        imageMode?.addEventListener('change', () => {
            imageAttribute = imageMode.value;
            renderImageOptions();
            rowImageViews.forEach(refresh => refresh());
        });
        preview.addEventListener('click', prepareReview);
        apply.addEventListener('click', applyVariations);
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
        form.addEventListener('product:attribute-set-updated', updateButton);
        updateButton();
    }
})();
