/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const origin = window.location.origin;
    const editableDefaults = ['name', 'sku', 'price', 'weight', 'quantity_and_stock_status.qty'];
    const draftKeys = [
        'attributes', 'affect_configurable_product_attributes', 'configurable-matrix-serialized',
        'associated_product_ids_serialized', 'new-variations-attribute-set-id', 'configurations',
        'product[configurable_attributes_data]', 'hyva_admin_configurable_conversion', 'hyva_admin_variation_media',
        'hyva_admin_generated_variation_sources'
    ];

    const isDraftKey = name => draftKeys.some(key => name === key || name.startsWith(key + '['));
    const statusDraft = (id, status) => ({ id, status, newProduct: 0, was_changed: true });
    const additionsField = 'hyva_admin_configurable_additions';

    function flatten(inputs, name, value) {
        if (value !== null && typeof value === 'object') {
            for (const [key, item] of Object.entries(value)) {
                if (!/^[a-z0-9_]+$/i.test(key)) throw new Error('Invalid configuration field');
                flatten(inputs, name + '[' + key + ']', item);
            }
        } else if (value != null) {
            inputs.push([name, typeof value === 'boolean' ? String(Number(value)) : String(value)]);
        }
    }

    for (const widget of document.querySelectorAll('[data-product-configurations]')) {
        const form = widget.closest('form');
        if (!form) continue;
        const open = widget.querySelector('[data-configurations-open]');
        const dialog = widget.querySelector('[data-configurations-dialog]');
        const frame = widget.querySelector('[data-configurations-frame]');
        const apply = widget.querySelector('[data-configurations-apply]');
        const message = widget.querySelector('[data-configurations-status]');
        const summary = widget.querySelector('[data-configurations-summary]');
        const inputs = widget.querySelector('[data-configurations-inputs]');
        const rows = widget.querySelector('[data-configurations-rows]');
        const initialRows = [...rows.children];
        const initialInputs = [...inputs.children];
        const expansionControls = new Map();
        let expansionPending = false;
        const template = widget.querySelector('[data-configurations-row]');
        const sourceTemplate = widget.querySelector('[data-variation-source-template]');
        const sourceDialog = widget.querySelector('[data-variation-source-dialog]');
        const sourceEditors = JSON.parse(widget.dataset.variantSourceEditors ?? '{}');
        let sourceDraft = JSON.parse(widget.dataset.variantSourceDraft ?? 'null');
        let draftAdditions = JSON.parse(widget.dataset.variantSourceAdditions ?? '[]');
        let wizardApplied = false;
        const removals = widget.querySelector('[data-variation-removals]');
        const removed = new Set([...rows.children].filter(row => row.hidden).map(row => row.dataset.variationId));
        const statuses = new Map();
        const valueEditors = JSON.parse(widget.dataset.variantValueEditors ?? '{}');
        const valueEdits = new Map();
        const valueDialog = widget.querySelector('[data-variation-values-dialog]');
        const added = new Map(JSON.parse(widget.dataset.addedVariations ?? '[]').map(row => [Number(row.id), row]));
        const picker = widget.querySelector('[data-variation-picker]');
        const pickerOpen = widget.querySelector('[data-variation-picker-open]');
        const initialPickerHidden = pickerOpen?.hidden;
        const pickerConfig = picker && JSON.parse(picker.dataset.config);
        const attributeCodes = pickerConfig ? Object.keys(pickerConfig.attributes).sort() : [];
        const variantLinks = new Map([...rows.children].map(row =>
            [row.dataset.variationId, row.querySelector('[data-variation-link]').getAttribute('href')]));
        const weight = form.elements.namedItem('product[product_has_weight]');
        const editablePrice = form.elements.namedItem('product[price]');
        const conversionNotice = widget.querySelector('[data-configurations-conversion-notice]');
        const parentSet = conversionNotice && form.closest('[data-product-editor]').querySelector('[data-product-attribute-set]');
        const price = (widget.dataset.configurableProduct === '1' || conversionNotice) && editablePrice instanceof HTMLInputElement
            ? editablePrice : null;
        const initialPriceDisabled = price?.disabled;
        const initialPriceRequired = price?.required;
        const priceDescription = price?.getAttribute('aria-describedby');
        const priceHint = price && document.createElement('p');
        if (priceHint) {
            priceHint.className = 'text-xs text-muted';
            priceHint.id = price.id + '-variation-hint';
            priceHint.textContent = widget.dataset.variantPriceLabel;
            price.closest('[data-product-field]')?.append(priceHint);
        }
        let hasVariants = rows.childElementCount > removed.size;
        let ready = false;
        let timer;

        function showSourceQuantities(row, values) {
            const details = sourceTemplate && row.querySelector('[data-variation-sources]');
            if (!details || !Array.isArray(values)) return;
            const isPending = sourceDraft?.id === Number(row.dataset.variationId);
            const items = [...values, ...(isPending ? draftAdditions : [])].flatMap(value => {
                if (isPending && sourceDraft.removals?.includes(value?.source_code)) return [];
                const name = value?.source;
                const quantity = (isPending && Object.hasOwn(sourceDraft.changes, value?.source_code))
                    ? sourceDraft.changes[value.source_code] : value?.quantity_per_source;
                if (typeof name !== 'string' || !name || !['number', 'string'].includes(typeof quantity)
                    || quantity === '' || !Number.isFinite(Number(quantity))) return [];
                const item = sourceTemplate.content.firstElementChild.cloneNode(true);
                item.querySelector('dt').textContent = name;
                item.querySelector('dd').textContent = quantity;
                return [item];
            });
            details.querySelector('[data-variation-source-list]').replaceChildren(...items);
            const canEdit = Boolean(sourceEditors[row.dataset.variationId]);
            details.hidden = items.length === 0 && !canEdit;
            const empty = details.querySelector('[data-variation-source-empty]');
            if (empty) empty.hidden = items.length > 0;
            const edit = details.querySelector('[data-variation-source-edit]');
            if (edit) edit.hidden = !canEdit;
        }

        for (const details of rows.querySelectorAll('[data-variation-source-values]')) {
            showSourceQuantities(details.closest('[data-variation-id]'), JSON.parse(details.dataset.variationSourceValues));
        }

        function syncPrice() {
            widget.dataset.hasVariants = hasVariants ? '1' : '0';
            if (conversionNotice) {
                const converting = hasVariants && Boolean(form.elements.namedItem('hyva_admin_configurable_conversion'));
                conversionNotice.hidden = !converting;
                form.toggleAttribute('data-product-conversion-pending', converting);
                if (parentSet) parentSet.disabled = converting;
            }
            if (priceHint) {
                priceHint.hidden = !hasVariants;
                const description = [priceDescription, hasVariants ? priceHint.id : ''].filter(Boolean).join(' ');
                if (description) price.setAttribute('aria-describedby', description);
                else price.removeAttribute('aria-describedby');
            }
            if (!price || initialPriceDisabled) return;
            price.disabled = hasVariants;
            price.required = !hasVariants && initialPriceRequired;
        }
        function syncSourceControls() {
            if (!sourceDialog) return;
            widget.querySelector('[data-variation-source-pending]').hidden = !sourceDraft;
            for (const control of [open, pickerOpen, ...rows.querySelectorAll('[data-variation-remove], [data-variation-replace]')]) {
                if (control) control.disabled = Boolean(sourceDraft) || expansionPending;
            }
            for (const button of rows.querySelectorAll('[data-variation-source-edit]')) {
                const id = Number(button.closest('[data-variation-id]').dataset.variationId);
                button.disabled = wizardApplied || Boolean(removed.size || added.size || (sourceDraft && sourceDraft.id !== id));
            }
        }

        syncPrice();
        syncSourceControls();
        form.addEventListener('formdata', event => {
            const data = event.formData;
            if (sourceDraft) data.set(widget.dataset.variantSourceField, JSON.stringify(sourceDraft));
            if (price && hasVariants) data.set(price.name, '');
            if (form.hasAttribute('data-product-conversion-pending')) {
                data.delete('product[quantity_and_stock_status][qty]');
            }
            if (!removed.size && !statuses.size && !added.size && !valueEdits.size) return;
            const key = 'configurable-matrix-serialized';
            if (!hasVariants) {
                for (const name of [...data.keys()]) {
                    if (name === 'attributes' || name.startsWith('attributes[')) data.delete(name);
                }
                data.set(key, '[]');
                data.set('associated_product_ids_serialized', '[]');
                return;
            }

            const ids = JSON.parse(data.get('associated_product_ids_serialized') ?? '[]');
            const selectable = new Map([...ids, ...added.keys()].map(id => [String(id), id]));
            const associated = [...rows.children].map(row => selectable.get(row.dataset.variationId))
                .filter(id => id !== undefined && !removed.has(String(id)));
            const pending = associated.map(id => added.get(Number(id))).filter(Boolean)
                .map(row => row.replaces
                    ? [row.id, JSON.parse(row.configurable_attribute), row.replaces]
                    : [row.id, JSON.parse(row.configurable_attribute)]);
            if (pending.length) data.set(additionsField, JSON.stringify(pending));
            const matrix = JSON.parse(data.get(key) ?? '[]').filter(row => !removed.has(String(row.id)));
            const valueProofs = {};
            for (const id of associated) {
                const variantId = String(id);
                const status = statuses.get(variantId);
                const values = valueEdits.get(variantId);
                if (status === undefined && !values) continue;
                const index = matrix.findIndex(row => String(row.id) === String(id));
                const current = matrix[index]?.was_changed ? matrix[index] : {};
                const row = { ...current, id, newProduct: 0, was_changed: true, ...values };
                if (status !== undefined) row.status = status;
                if (values) valueProofs[id] = valueEditors[id].proof;
                if (index === -1) matrix.push(row);
                else matrix[index] = row;
            }
            if (Object.keys(valueProofs).length) data.set('hyva_admin_configurable_values', JSON.stringify(valueProofs));
            data.set(key, JSON.stringify(matrix));
            data.set('associated_product_ids_serialized', JSON.stringify(associated));
        });

        function announceRemoval() {
            if (!removals) return;
            removals.hidden = !removed.size;
            const transition = weight?.value === '0' ? widget.dataset.variantVirtualLabel : widget.dataset.variantSimpleLabel;
            removals.querySelector('[data-variation-removed]').textContent = hasVariants
                ? widget.dataset.variantRemovedLabel.replace('%1', removed.size)
                : transition;
        }
        announceRemoval();

        function refreshRows() {
            for (const row of rows.children) {
                row.hidden = removed.has(row.dataset.variationId);
                const replace = row.querySelector('[data-variation-replace]');
                if (replace) replace.hidden = pickerOpen?.hidden ?? true;
            }
            hasVariants = [...rows.children].some(row => !row.hidden);
            rows.hidden = !hasVariants;
            announceRemoval();
            syncPrice();
            widget.dispatchEvent(new CustomEvent('product:variants-updated', { bubbles: true }));
            inputs.dispatchEvent(new Event('change', { bubbles: true }));
            syncSourceControls();
        }

        rows.addEventListener('change', event => {
            if (!event.target.matches('[data-variation-toggle]')) return;
            const row = event.target.closest('[data-variation-id]');
            const status = event.target.checked ? 1 : 2;
            if (Number(row.dataset.variationStatus) === status) statuses.delete(row.dataset.variationId);
            else statuses.set(row.dataset.variationId, status);
            refreshRows();
        });

        rows.addEventListener('click', event => {
            const button = event.target.closest('[data-variation-remove]');
            if (!button) return;
            const row = button.closest('[data-variation-id]');
            removed.add(row.dataset.variationId);
            refreshRows();
            removals.querySelector('[data-variation-undo]').focus();
        });

        function paintValues(row) {
            const id = row.dataset.variationId;
            const pending = valueEdits.get(id);
            const price = row.querySelector('[data-variation-price]');
            const quantity = row.querySelector('[data-variation-qty]');
            price.dataset.savedText ??= price.textContent;
            quantity.dataset.savedText ??= quantity.textContent;
            price.textContent = pending?.price === undefined ? price.dataset.savedText : valueEditors[id].currency + pending.price;
            quantity.textContent = pending?.qty === undefined ? quantity.dataset.savedText
                : widget.dataset.qtyLabel.replace('%1', pending.qty);
        }

        if (sourceDialog) {
            const controls = sourceDialog.querySelector('[data-variation-source-controls]');
            const inputTemplate = widget.querySelector('[data-variation-source-input]');
            const pickerButton = sourceDialog.querySelector('[data-variation-source-picker-open]');
            const minimum = sourceDialog.querySelector('[data-variation-source-minimum]');
            let openPicker;
            let trigger;
            let currentRow;
            let additions = [];
            let removals = new Set();

            function updateRemovalButtons() {
                if (!minimum) return;
                const last = controls.querySelectorAll('input:not(:disabled)').length === 1;
                let protectedSource = false;
                for (const button of controls.querySelectorAll('[data-variation-dismiss-source]')) {
                    button.disabled = last && (button.hasAttribute('data-saved-source') || removals.size > 0);
                    protectedSource ||= !button.hidden && button.disabled;
                }
                minimum.hidden = !protectedSource;
            }

            function sourceField(source, quantity, assigned = true) {
                const field = inputTemplate.content.firstElementChild.cloneNode(true);
                field.querySelector('[data-variation-source-label]').textContent = source.source;
                const input = field.querySelector('input');
                const code = source.source_code;
                input.dataset.sourceCode = code;
                input.dataset.savedQuantity = assigned ? source.quantity_per_source : '';
                input.value = quantity;
                if (!pickerButton) return field;

                const remove = field.querySelector('[data-variation-dismiss-source]');
                remove.toggleAttribute('data-saved-source', assigned);
                const undo = field.querySelector('[data-variation-undo-source]');
                const note = field.querySelector('[data-variation-source-removal-note]');
                function showRemoval() {
                    input.disabled = removals.has(code);
                    remove.hidden = input.disabled;
                    undo.hidden = note.hidden = !input.disabled;
                }
                remove.setAttribute('aria-label', (assigned ? remove.dataset.savedLabel : remove.dataset.label)
                    .replace('%1', () => source.source));
                undo.setAttribute('aria-label', undo.dataset.label.replace('%1', () => source.source));
                remove.addEventListener('click', () => {
                    if (assigned) {
                        removals.add(code);
                        showRemoval();
                        undo.focus();
                    } else {
                        additions = additions.filter(row => row.source_code !== code);
                        field.remove();
                        pickerButton.focus();
                    }
                    updateRemovalButtons();
                });
                undo.addEventListener('click', () => {
                    removals.delete(code);
                    showRemoval();
                    updateRemovalButtons();
                    remove.focus();
                });
                showRemoval();
                return field;
            }

            function showSources(useDraft) {
                const id = Number(currentRow.dataset.variationId);
                const pending = useDraft && sourceDraft?.id === id;
                additions = pending ? [...draftAdditions] : [];
                removals = new Set(pending ? sourceDraft.removals : []);
                controls.replaceChildren(
                    ...sourceEditors[id].rows.map(source => sourceField(source,
                        (pending ? sourceDraft.changes[source.source_code] : undefined) ?? source.quantity_per_source)),
                    ...additions.map(source => sourceField(source, source.quantity_per_source, false))
                );
                updateRemovalButtons();
                (controls.querySelector('input:not(:disabled)') ?? pickerButton)?.focus({ preventScroll: true });
            }

            pickerButton?.addEventListener('click', () => {
                openPicker ??= window.hyvaAdminInventorySourcePicker(
                    widget, JSON.parse(widget.dataset.variantSourcePicker), JSON.parse(widget.dataset.variantSourcePickerLabels), {
                        isAssigned(code) {
                            const id = Number(currentRow.dataset.variationId);
                            return sourceEditors[id].rows.some(row => row.source_code === code)
                                || additions.some(row => row.source_code === code);
                        },
                        select(results) {
                            const next = results.map(({code, name}) => ({source_code: code, source: name, quantity_per_source: 0}));
                            additions.push(...next);
                            const fields = next.map(source => sourceField(source, 0, false));
                            controls.append(...fields);
                            updateRemovalButtons();
                            fields[0]?.querySelector('input')?.focus();
                        },
                    }
                );
                openPicker();
            });

            rows.addEventListener('click', event => {
                const button = event.target.closest('[data-variation-source-edit]');
                if (!button || button.disabled || sourceDialog.open) return;
                trigger = button;
                currentRow = button.closest('[data-variation-id]');
                sourceDialog.querySelector('[data-variation-source-name]').textContent =
                    currentRow.querySelector('[data-variation-name]').textContent.trim();
                sourceDialog.showModal();
                showSources(true);
            });
            sourceDialog.querySelector('[data-variation-source-reset]').addEventListener('click', () => showSources(false));
            sourceDialog.querySelector('[data-variation-source-cancel]').addEventListener('click', () => sourceDialog.close());
            sourceDialog.querySelector('[data-variation-source-apply]').addEventListener('click', () => {
                const fields = [...controls.querySelectorAll('input:not(:disabled)')];
                const changed = fields.filter(input => input.dataset.savedQuantity !== ''
                    && input.valueAsNumber !== Number(input.dataset.savedQuantity));
                const assigned = fields.filter(input => input.dataset.savedQuantity === '');
                if ([...changed, ...assigned].some(input => !input.reportValidity())) return;
                const id = Number(currentRow.dataset.variationId);
                const editor = sourceEditors[id];
                const changes = Object.fromEntries(changed.map(input => [input.dataset.sourceCode, input.valueAsNumber]));
                const assignments = Object.fromEntries(assigned.map(input => [input.dataset.sourceCode, input.valueAsNumber]));
                sourceDraft = changed.length || assigned.length || removals.size ? { id, proof: editor.proof, changes } : null;
                if (assigned.length) sourceDraft.assignments = assignments;
                if (removals.size) sourceDraft.removals = [...removals];
                draftAdditions = additions.map(source => ({
                    ...source, quantity_per_source: assignments[source.source_code],
                }));
                showSourceQuantities(currentRow, editor.rows);
                syncSourceControls();
                inputs.dispatchEvent(new Event('change', { bubbles: true }));
                sourceDialog.close();
            });
            sourceDialog.addEventListener('close', () => {
                if (sourceDialog.open) return;
                controls.replaceChildren();
                trigger?.focus({ preventScroll: true });
            });
            sourceDialog.addEventListener('input', event => event.stopPropagation());
            sourceDialog.addEventListener('change', event => event.stopPropagation());
            sourceDialog.addEventListener('keydown', event => {
                if (event.key === 'Enter' && event.target.matches('input')) event.preventDefault();
            });
        }

        if (valueDialog) {
            const controls = [...valueDialog.querySelectorAll('[data-variation-value]')];
            let trigger;
            let editingId;
            rows.addEventListener('click', event => {
                const button = event.target.closest('[data-variation-values-open]');
                const row = button?.closest('[data-variation-id]');
                const original = row && valueEditors[row.dataset.variationId];
                if (!original || valueDialog.open) return;
                trigger = button;
                editingId = row.dataset.variationId;
                const pending = valueEdits.get(editingId);
                valueDialog.querySelector('[data-variation-values-name]').textContent = row.querySelector('[data-variation-name]').textContent.trim();
                for (const input of controls) {
                    const name = input.dataset.variationValue;
                    input.disabled = false;
                    input.value = pending?.[name] ?? original[name];
                }
                valueDialog.showModal();
                controls[0].focus({ preventScroll: true });
            });
            valueDialog.querySelector('[data-variation-values-reset]').addEventListener('click', () => {
                for (const input of controls) input.value = valueEditors[editingId][input.dataset.variationValue];
                controls[0].focus({ preventScroll: true });
            });
            valueDialog.querySelector('[data-variation-values-apply]').addEventListener('click', () => {
                if (controls.some(input => !input.reportValidity())) return;
                const original = valueEditors[editingId];
                const pending = Object.fromEntries(controls.filter(input => Number(original[input.dataset.variationValue]) !== input.valueAsNumber)
                    .map(input => [input.dataset.variationValue, input.value]));
                if (Object.keys(pending).length) valueEdits.set(editingId, pending);
                else valueEdits.delete(editingId);
                paintValues(trigger.closest('[data-variation-id]'));
                inputs.dispatchEvent(new Event('change', { bubbles: true }));
                valueDialog.close();
            });
            valueDialog.querySelector('[data-variation-values-close]').addEventListener('click', () => valueDialog.close());
            valueDialog.addEventListener('close', () => {
                if (valueDialog.open) return;
                for (const input of controls) input.disabled = true;
                trigger?.focus({ preventScroll: true });
            });
            valueDialog.addEventListener('input', event => event.stopPropagation());
            valueDialog.addEventListener('change', event => event.stopPropagation());
            valueDialog.addEventListener('keydown', event => {
                if (event.key === 'Enter' && event.target.matches('input')) event.preventDefault();
            });
        }

        removals?.querySelector('[data-variation-undo]').addEventListener('click', () => {
            const row = [...rows.children].find(row => removed.has(row.dataset.variationId));
            const originalKeys = new Set([...rows.children].filter(row => removed.has(row.dataset.variationId)
                && !added.has(Number(row.dataset.variationId))).map(row =>
                variationKey(JSON.parse(row.dataset.variationAttributes))
            ));
            for (const [id, variant] of added) {
                if (!originalKeys.has(variationKey(JSON.parse(variant.configurable_attribute)))) continue;
                statuses.delete(String(id));
                added.delete(id);
                rows.querySelector('[data-variation-id="' + id + '"]')?.remove();
            }
            removed.clear();
            refreshRows();
            row?.querySelector('[data-variation-remove]').focus();
        });
        weight?.addEventListener?.('change', announceRemoval);

        function status(text) {
            message.textContent = text;
            message.hidden = !text;
        }

        function send(type, data = {}) {
            frame.contentWindow.postMessage({ ...data, type }, origin);
        }

        function defaults() {
            const values = {};
            for (const key of editableDefaults) {
                const name = key.split('.').map(part => '[' + part + ']').join('');
                const input = form.elements.namedItem('product' + name);
                if (input && !input.disabled) values[key] = input.value;
            }
            send('hyva:configurations:defaults', { values, rowActions: {
                removed: [...removed], statuses: Object.fromEntries(statuses),
                added: [...added.values()],
            } });
        }

        function onTimeout() {
            status(message.dataset.error);
            apply.disabled = !ready;
        }

        function accept(data, count, expansion = false) {
            if (!data || typeof data !== 'object' || !Number.isSafeInteger(count) || count < 0) return false;
            if (expansion && !count) {
                if (!expansionPending) return false;
                inputs.replaceChildren(...initialInputs);
                rows.replaceChildren(...initialRows);
                for (const [control, disabled] of expansionControls) control.disabled = disabled;
                expansionControls.clear();
                expansionPending = wizardApplied = false;
                if (pickerOpen) pickerOpen.hidden = initialPickerHidden;
                refreshRows();
                showSummary(false, 0);
                return true;
            }
            if (expansion && !expansionPending && (wizardApplied || sourceDraft || removed.size || statuses.size
                || added.size || valueEdits.size) || !expansion && expansionPending) return false;
            const fields = [];
            let matrix;
            try {
                const matrixKey = 'configurable-matrix-serialized';
                matrix = JSON.parse(data[matrixKey] ?? '[]');
                if (!Array.isArray(matrix)) throw new Error('Invalid configuration matrix');
                if (matrix.some(row => row.hyvaAdminStatusOnly)) {
                    data = { ...data, [matrixKey]: JSON.stringify(matrix.map(({ hyvaAdminStatusOnly, ...row }) =>
                        hyvaAdminStatusOnly && !row.was_changed ? statusDraft(row.id, row.status) : row)) };
                }
                for (const key of draftKeys) flatten(fields, key, data[key]);
            } catch {
                status(message.dataset.error);
                return false;
            }
            const limit = Number(widget.dataset.inputLimit);
            const current = [...new FormData(form).keys()].filter(name => !isDraftKey(name)).length;
            if (limit > 0 && current + fields.length + 3 > limit) {
                status(widget.dataset.limitMessage);
                return false;
            }
            const hidden = fields.map(([name, value]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                return input;
            });
            inputs.replaceChildren(...hidden);
            if (pickerOpen) {
                const attributes = fields.filter(([name]) => /^attributes\[[0-9]+\]$/.test(name)).map(([, value]) => Number(value));
                const expected = Object.values(pickerConfig.attributes).map(({ id }) => id);
                pickerOpen.hidden = attributes.length !== expected.length
                    || expected.some(id => !attributes.includes(id)) || matrix.some(row => row.newProduct);
            }
            removed.clear();
            statuses.clear();
            added.clear();
            const unchanged = new Set(matrix.filter(row => !row.was_changed).map(row => String(row.id)));
            for (const id of valueEdits.keys()) if (!unchanged.has(id)) valueEdits.delete(id);
            wizardApplied = true;
            rows.replaceChildren(...(expansion ? [...initialRows, ...matrix.filter(row => row.newProduct).map(renderVariation)]
                : matrix.map(renderVariation)));
            refreshRows();
            if (expansion && !expansionPending) {
                expansionPending = true;
                for (const control of [open, pickerOpen, ...rows.querySelectorAll(
                    '[data-variation-toggle], [data-variation-remove], [data-variation-replace], [data-variation-values-open]'
                )].filter(Boolean)) {
                    expansionControls.set(control, control.disabled);
                    control.disabled = true;
                }
            }
            showSummary(fields.length > 0, count);
            return true;
        }

        function showSummary(visible, count) {
            summary.hidden = !visible;
            summary.textContent = widget.dataset.selectedMessage.replace('%1', count);
        }

        widget.addEventListener('hyva:admin-product:generate-configurations', event => {
            const { data, count, expansion } = event.detail;
            if (!accept(data, count, expansion)) event.preventDefault();
        });

        function renderVariation(variation) {
            const row = template.content.firstElementChild.cloneNode(true);
            const entries = {
                name: variation.name,
                sku: variation.sku,
                attributes: variation.attributes,
                price: variation.price_string ?? variation.price,
                qty: widget.dataset.qtyLabel.replace('%1', variation.qty ?? '—'),
            };
            for (const [key, value] of Object.entries(entries)) {
                const text = row.querySelector('[data-variation-' + key + ']');
                text.textContent = value ?? '';
                if (['name', 'sku', 'attributes'].includes(key)) text.title = text.textContent;
            }
            row.dataset.variationId = variation.id ?? '';
            row.dataset.variationStatus = variation.status ?? '';
            row.dataset.variationAttributes = variation.configurable_attribute ?? '{}';
            showSourceQuantities(row, variation.quantity_per_source);
            const link = variantLinks.get(row.dataset.variationId);
            if (link) {
                const anchor = row.querySelector('[data-variation-link]');
                anchor.href = link;
                anchor.textContent = entries.name ?? '';
                anchor.title = anchor.textContent;
                anchor.hidden = false;
                row.querySelector('[data-variation-name]').hidden = true;
            }
            const actions = row.querySelector('[data-variation-actions]');
            if (actions && !variation.newProduct && /^[1-9][0-9]*$/.test(row.dataset.variationId)
                && [1, 2].includes(Number(variation.status))) {
                const toggle = actions.querySelector('[data-variation-toggle]');
                toggle.checked = Number(variation.status) === 1;
                toggle.setAttribute('aria-label', widget.dataset.variantToggleLabel.replace('%1', entries.name ?? ''));
                actions.querySelector('[data-variation-remove]').setAttribute('aria-label',
                    widget.dataset.variantRemoveLabel.replace('%1', entries.name ?? ''));
                actions.querySelector('[data-variation-replace]')?.setAttribute('aria-label',
                    widget.dataset.variantReplaceLabel.replace('%1', entries.name ?? ''));
                const editValues = actions.querySelector('[data-variation-values-open]');
                if (editValues && valueEditors[row.dataset.variationId] && !variation.was_changed) {
                    editValues.hidden = false;
                    editValues.setAttribute('aria-label', widget.dataset.variantValueLabel.replace('%1', () => entries.name ?? ''));
                    paintValues(row);
                }
                actions.hidden = false;
            }
            if (typeof variation.thumbnail_image === 'string') {
                const image = row.querySelector('[data-variation-image]');
                try {
                    const url = new URL(variation.thumbnail_image, window.location.href);
                    if (['http:', 'https:'].includes(url.protocol)) {
                        image.src = url.href;
                        image.hidden = false;
                    }
                } catch {
                    image.hidden = true;
                }
            }
            return row;
        }

        function variationKey(values) {
            return JSON.stringify(attributeCodes.map(code => String(values[code] ?? '')));
        }

        if (picker) {
            const query = picker.querySelector('[data-variation-picker-query]');
            const field = picker.querySelector('[data-variation-picker-field]');
            const options = picker.querySelector('[data-variation-picker-items]');
            const optionTemplate = picker.querySelector('[data-variation-picker-template]');
            const detail = picker.querySelector('[data-variation-picker-status]');
            const previous = picker.querySelector('[data-variation-picker-prev]');
            const next = picker.querySelector('[data-variation-picker-next]');
            const add = picker.querySelector('[data-variation-picker-apply]');
            const heading = picker.querySelector('h3');
            const addTitle = heading.textContent;
            const addLabel = add.textContent.trim();
            const selected = new Map();
            const pageSize = 12;
            let currentPage = 1;
            let listed = [];
            let controller;
            let searchTimer;
            let replacing;
            let trigger = pickerOpen;

            function currentKeys() {
                return new Set([...rows.children].filter(row => !row.hidden && row !== replacing).map(row =>
                    variationKey(JSON.parse(row.dataset.variationAttributes))
                ));
            }

            function candidate(item) {
                const id = Number(item.entity_id);
                const fields = Object.fromEntries(attributeCodes.map(code => [code, String(item[code] ?? '')]));
                if (!Number.isSafeInteger(id) || id < 1 || typeof item.name !== 'string' || typeof item.sku !== 'string'
                    || attributeCodes.some(code => !Object.hasOwn(pickerConfig.attributes[code].options, fields[code]))) {
                    return null;
                }
                const attributes = attributeCodes.map(code => {
                    const attribute = pickerConfig.attributes[code];
                    return attribute.label + ': ' + attribute.options[fields[code]];
                }).join(', ');
                if (typeof item.thumbnail_link === 'string') {
                    try {
                        const edit = new URL(item.thumbnail_link, origin);
                        if (edit.origin === origin && edit.pathname.includes('/catalog/product/edit/')) {
                            variantLinks.set(String(id), edit.href);
                        }
                    } catch {
                        // The selected product remains usable without its optional edit link.
                    }
                }
                return {
                    key: variationKey(fields),
                    row: {
                        id, name: item.name, sku: item.sku, status: item.status, qty: item.qty,
                        price: item.price_number, price_string: item.price, weight: item.weight,
                        price_currency: item.price_currency, thumbnail_image: item.thumbnail_src,
                        attributes, canEdit: 0, newProduct: 0,
                        variationKey: Object.values(fields).sort().join('-'),
                        configurable_attribute: JSON.stringify(fields),
                    },
                };
            }

            function renderOptions() {
                const occupied = currentKeys();
                const chosen = new Set([...selected.values()].map(item => item.key));
                options.replaceChildren(...listed.map(item => {
                    const row = optionTemplate.content.firstElementChild.cloneNode(true);
                    const box = row.querySelector('input');
                    if (replacing) box.type = 'radio';
                    const conflict = occupied.has(item.key) || (!selected.has(item.row.id) && chosen.has(item.key));
                    row.dataset.variationPickerId = String(item.row.id);
                    box.checked = selected.has(item.row.id);
                    box.disabled = conflict;
                    row.querySelector('[data-candidate-name]').textContent = item.row.name;
                    row.querySelector('[data-candidate-detail]').textContent = [item.row.sku, item.row.attributes].join(' · ');
                    const conflictMessage = row.querySelector('[data-candidate-conflict]');
                    conflictMessage.hidden = !conflict;
                    conflictMessage.textContent = conflict ? picker.dataset.duplicate : '';
                    const preview = row.querySelector('img');
                    if (typeof item.row.thumbnail_image === 'string' && /^https?:\/\//.test(item.row.thumbnail_image)) {
                        preview.src = item.row.thumbnail_image;
                        preview.hidden = false;
                    }
                    box.addEventListener('change', () => {
                        if (replacing) selected.clear();
                        if (box.checked) selected.set(item.row.id, item);
                        else selected.delete(item.row.id);
                        renderOptions();
                        options.querySelector('[data-variation-picker-id="' + item.row.id + '"] input')?.focus();
                    });
                    return row;
                }));
                detail.textContent = selected.size ? picker.dataset.selected.replace('%1', selected.size)
                    : listed.length ? '' : picker.dataset.empty;
                add.disabled = selected.size === 0;
            }

            async function loadOptions() {
                controller?.abort();
                const request = new AbortController();
                controller = request;
                detail.textContent = picker.dataset.loading;
                const body = new URLSearchParams({
                    form_key: form.elements.namedItem('form_key').value,
                    namespace: pickerConfig.namespace,
                    'sorting[field]': 'entity_id',
                    'sorting[direction]': 'asc',
                    'paging[current]': currentPage,
                    'paging[pageSize]': pageSize,
                });
                const term = query.value.trim();
                if (term) body.set('filters[' + field.value + ']', term);
                const excluded = [...rows.children].filter(row => !row.hidden && row.dataset.variationId)
                    .map(row => row.dataset.variationId).concat(String(pickerConfig.productId));
                body.set('filters_modifier[entity_id][condition_type]', 'nin');
                excluded.forEach((id, index) => body.set('filters_modifier[entity_id][value][' + index + ']', id));
                const matching = replacing && JSON.parse(replacing.dataset.variationAttributes);
                attributeCodes.forEach((code, index) => {
                    body.set('attributes_codes[' + index + ']', code);
                    body.set('filters_modifier[' + code + '][condition_type]', matching ? 'eq' : 'notnull');
                    if (matching) {
                        body.set('filters_modifier[' + code + '][value]', matching[code]);
                        body.set('filters[' + code + ']', matching[code]);
                    }
                });
                try {
                    const response = await fetch(pickerConfig.url, {
                        method: 'POST', body,
                        cache: 'no-store', mode: 'same-origin', redirect: 'error', signal: request.signal,
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (!response.ok) throw new Error('Listing unavailable');
                    const data = await response.json();
                    if (request.signal.aborted) return;
                    listed = data.items.map(candidate).filter(item => item
                        && (!matching || item.key === variationKey(matching)));
                    renderOptions();
                    previous.disabled = currentPage <= 1;
                    next.disabled = currentPage * pageSize >= Number(data.totalRecords);
                } catch {
                    if (!request.signal.aborted) detail.textContent = picker.dataset.error;
                }
            }

            function searchOptions() {
                clearTimeout(searchTimer);
                currentPage = 1;
                void loadOptions();
            }

            function openPicker(button, row = null) {
                trigger = button;
                replacing = row;
                heading.textContent = row ? picker.dataset.replaceTitle : addTitle;
                add.textContent = row ? picker.dataset.replaceApply : addLabel;
                selected.clear();
                listed = [];
                options.replaceChildren();
                previous.disabled = next.disabled = add.disabled = true;
                picker.showModal();
                searchOptions();
            }

            pickerOpen.addEventListener('click', () => openPicker(pickerOpen));
            rows.addEventListener('click', event => {
                const button = event.target.closest('[data-variation-replace]');
                if (pickerOpen.hidden || !button) return;
                openPicker(button, button.closest('[data-variation-id]'));
            });
            picker.querySelector('[data-variation-picker-close]').addEventListener('click', () => picker.close());
            picker.addEventListener('close', () => {
                clearTimeout(searchTimer);
                controller?.abort();
                trigger?.focus({ preventScroll: true });
            });
            query.addEventListener('input', () => {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(searchOptions, 220);
            });
            query.addEventListener('keydown', event => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    searchOptions();
                }
            });
            field.addEventListener('change', searchOptions);
            previous.addEventListener('click', () => { currentPage--; void loadOptions(); });
            next.addEventListener('click', () => { currentPage++; void loadOptions(); });
            add.addEventListener('click', () => {
                if (replacing) {
                    replaceVariant([...selected.values()][0].row);
                    return;
                }
                const existing = new Set([...rows.children].map(row => row.dataset.variationId));
                for (const { row } of selected.values()) {
                    if (existing.has(String(row.id))) {
                        removed.delete(String(row.id));
                    } else {
                        added.set(row.id, row);
                        rows.append(renderVariation(row));
                    }
                }
                refreshRows();
                showSummary(true, [...rows.children].filter(row => !row.hidden).length);
                picker.close();
            });

            function replaceVariant(variant) {
                const id = Number(replacing.dataset.variationId);
                const pending = added.get(id);
                let row = rows.querySelector('[data-variation-id="' + variant.id + '"]');
                if (row) {
                    removed.delete(String(variant.id));
                } else {
                    variant.replaces = pending ? pending.replaces : id;
                    added.set(variant.id, variant);
                    row = renderVariation(variant);
                    replacing.after(row);
                }
                if (pending) {
                    statuses.delete(String(id));
                    added.delete(id);
                    replacing.remove();
                } else {
                    removed.add(String(id));
                }
                refreshRows();
                showSummary(true, [...rows.children].filter(item => !item.hidden).length);
                trigger = row.querySelector('[data-variation-replace]');
                picker.close();
            }
        }

        window.addEventListener('message', event => {
            if (!dialog.open || event.origin !== origin || event.source !== frame.contentWindow) return;
            const { type, draft, count } = event.data ?? {};
            switch (type) {
                case 'hyva:configurations:ready':
                    ready = true;
                    clearTimeout(timer);
                    status('');
                    frame.hidden = false;
                    apply.disabled = false;
                    defaults();
                    break;
                case 'hyva:configurations:active':
                    clearTimeout(timer);
                    status(message.dataset.active);
                    apply.disabled = false;
                    break;
                case 'hyva:configurations:attribute-set':
                    clearTimeout(timer);
                    status(message.dataset.attributeSet);
                    apply.disabled = false;
                    break;
                case 'hyva:configurations:failed':
                    clearTimeout(timer);
                    onTimeout();
                    break;
                case 'hyva:configurations:output':
                    clearTimeout(timer);
                    apply.disabled = false;
                    if (accept(draft, count)) {
                        send('hyva:configurations:commit-row-actions');
                        dialog.close();
                    }
                    break;
            }
        });

        open.addEventListener('click', () => {
            dialog.showModal();
            status(ready ? '' : message.dataset.loading);
            if (ready) {
                defaults();
            } else {
                frame.src = open.dataset.url;
                timer = setTimeout(onTimeout, 25000);
            }
        });

        apply.addEventListener('click', () => {
            apply.disabled = true;
            timer = setTimeout(onTimeout, 10000);
            send('hyva:configurations:apply');
        });

        widget.querySelectorAll('[data-configurations-close]').forEach(button =>
            button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('close', () => {
            clearTimeout(timer);
            apply.disabled = !ready;
            if (ready) send('hyva:configurations:discard-row-actions');
            else frame.removeAttribute('src');
        });
    }
})();
