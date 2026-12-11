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
        const table = widget.querySelector('[data-configurations-table]');
        const empty = widget.querySelector('[data-configurations-empty]');
        const countText = widget.querySelector('[data-configurations-count]');
        const countLabels = JSON.parse(widget.dataset.countLabels ?? '{}');
        const variantLabels = JSON.parse(widget.dataset.variantLabels ?? '{}');
        const swatches = JSON.parse(widget.dataset.variantSwatches ?? '{}');
        const numberFormat = JSON.parse(widget.dataset.numberFormat ?? '{}');
        const head = widget.querySelector('[data-configurations-head]');
        const overview = widget.querySelector('[data-configurations-options]');
        const template = name => widget.querySelector('template[data-configurations-' + name + ']').content.firstElementChild;
        let columns = [...head.querySelectorAll('[data-option-column]')]
            .map(cell => ({ code: cell.dataset.optionColumn, label: cell.textContent.trim() }));
        let menuCount = 0;
        const bulkOpen = widget.querySelector('[data-variation-bulk-open]');
        const bulkDialog = widget.querySelector('[data-variation-bulk-dialog]');
        // The head's "⋯" menu (Edit all n, Add variants): a dialog opened from it gives the focus back to "⋯", as its
        // item is out of sight once the menu has closed.
        const more = widget.querySelector('[data-variants-more]');
        const moreMenu = more && document.getElementById(more.getAttribute('popovertarget'));
        let openedFromMenu = false;
        moreMenu?.addEventListener('click', ({ target }) => {
            openedFromMenu = Boolean(target.closest('[role="menuitem"]'));
            if (openedFromMenu) queueMicrotask(() => moreMenu.matches(':popover-open') && moreMenu.hidePopover());
        });
        document.addEventListener('close', ({ target }) => {
            if (!openedFromMenu || !(target instanceof HTMLDialogElement)) return;
            openedFromMenu = false;
            setTimeout(() => {
                const active = document.activeElement;
                if (!active || active === document.body || moreMenu.contains(active)) more.focus({ preventScroll: true });
            });
        }, true);
        const initialRows = [...rows.children];
        const initialInputs = [...inputs.children];
        const expansionControls = new Map();
        let expansionPending = false;
        const rowTemplate = template('row');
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
        // Each row's variation as Magento's matrix holds it, for the native Edit configurations wizard.
        const variationData = new WeakMap();
        const savedMatrix = new Map(JSON.parse(widget.dataset.configurationsMatrix ?? '[]').map(row => [String(row.id), row]));
        for (const row of rows.children) {
            const variation = savedMatrix.get(row.dataset.variationId) ?? added.get(Number(row.dataset.variationId));
            if (variation) variationData.set(row, variation);
        }
        const dialogTitle = dialog.querySelector('[data-configurations-dialog-description]');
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
        // Status, price and quantity changes of a rejected save come back staged: the save kept none of them.
        const variantDraft = JSON.parse(widget.dataset.variantDraft ?? 'null');
        for (const [id, status] of Object.entries(variantDraft?.statuses ?? {})) {
            if ([1, 2].includes(status)) statuses.set(id, status);
        }
        for (const [id, values] of Object.entries(variantDraft?.values ?? {})) {
            if (valueEditors[id]) valueEdits.set(id, values);
        }
        for (const row of rows.children) {
            if (statuses.has(row.dataset.variationId)) paintStatus(row);
            if (valueEdits.has(row.dataset.variationId)) paintValues(row);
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
            if (widget.hasAttribute('data-sources-pending') !== Boolean(sourceDraft)) {
                widget.toggleAttribute('data-sources-pending', Boolean(sourceDraft));
                widget.dispatchEvent(new CustomEvent('hyva:admin-product:sources-pending'));
            }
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
                paintStatus(row);
            }
            paintOverview();
            hasVariants = [...rows.children].some(row => !row.hidden);
            table.hidden = !hasVariants;
            if (empty) empty.hidden = hasVariants;
            showCount();
            announceRemoval();
            syncPrice();
            widget.dispatchEvent(new CustomEvent('product:variants-updated', { bubbles: true }));
            inputs.dispatchEvent(new Event('change', { bubbles: true }));
            syncSourceControls();
        }

        // A row's "⋯" menu: the item closes the menu; focus goes back to the row's trigger unless a dialog opens.
        function closeMenu(item) {
            const menu = item.closest('[popover]');
            if (menu?.matches(':popover-open')) menu.hidePopover();
            return menu?.closest('[data-variation-id]')?.querySelector('[data-variation-more]');
        }

        rows.addEventListener('click', event => {
            const button = event.target.closest('[data-variation-toggle]');
            if (!button || button.disabled) return;
            const row = button.closest('[data-variation-id]');
            const status = currentStatus(row) === 2 ? 1 : 2;
            if (Number(row.dataset.variationStatus) === status) statuses.delete(row.dataset.variationId);
            else statuses.set(row.dataset.variationId, status);
            closeMenu(button)?.focus({ preventScroll: true });
            refreshRows();
        });

        rows.addEventListener('click', event => {
            const button = event.target.closest('[data-variation-remove]');
            if (!button || button.disabled) return;
            closeMenu(button);
            const row = button.closest('[data-variation-id]');
            removed.add(row.dataset.variationId);
            refreshRows();
            removals.querySelector('[data-variation-undo]').focus();
        });

        rows.addEventListener('click', event => {
            if (event.target.closest('[data-variation-open]')) closeMenu(event.target);
        });

        function currentStatus(row) {
            return statuses.get(row.dataset.variationId) ?? Number(row.dataset.variationStatus);
        }

        // Only what's off shows: a Disabled badge (or New for a variant that is not saved yet) and a toned-down row.
        function paintStatus(row, isNew = row.dataset.variationNew === '1') {
            const status = currentStatus(row);
            const state = row.querySelector('[data-variation-state]');
            const labels = JSON.parse(state.dataset.labels);
            const key = isNew ? 'new' : status === 2 ? 'disabled' : '';
            state.textContent = labels[key] ?? '';
            state.className = key === 'new' ? state.dataset.info : state.dataset.neutral;
            state.hidden = !key;
            row.toggleAttribute('data-off', status === 2 && !isNew);
            const toggle = row.querySelector('[data-variation-toggle]');
            if (toggle) {
                toggle.querySelector('[data-variation-disable]').hidden = status === 2;
                toggle.querySelector('[data-variation-enable]').hidden = status !== 2;
            }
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

        function formatWeight(value) {
            const number = formatNumber(value);
            return number && numberFormat.weightUnit ? number + ' ' + numberFormat.weightUnit : number;
        }

        function pill(label, value) {
            const item = template('pill').cloneNode(true);
            const swatch = swatches[value];
            item.querySelector('[data-pill-label]').textContent = label;
            const color = item.querySelector('[data-pill-color]');
            const image = item.querySelector('[data-pill-image]');
            color.hidden = !/^#[0-9a-f]{3,8}$/i.test(swatch?.color ?? '');
            if (!color.hidden) color.querySelector('circle').setAttribute('fill', swatch.color);
            image.hidden = typeof swatch?.image !== 'string';
            if (!image.hidden) image.src = swatch.image;
            return item;
        }

        function rowValues(row) {
            try {
                const values = JSON.parse(row.dataset.variationAttributes || '{}');
                return values && typeof values === 'object' ? values : {};
            } catch {
                return {};
            }
        }

        // Each option with the values its visible variants use, as pills, above the table.
        function paintOverview() {
            if (!overview) return;
            const visible = [...rows.children].filter(row => !row.hidden);
            const options = columns.map(({ code, label }) => {
                const order = Object.keys(variantLabels[code] ?? {});
                const used = [...new Set(visible.map(row => rowValues(row)[code]).filter(value => value != null)
                    .map(String))];
                used.sort((a, b) => (order.indexOf(a) + 1 || Infinity) - (order.indexOf(b) + 1 || Infinity));
                if (!used.length) return null;
                const item = template('option').cloneNode(true);
                item.dataset.configurationsOption = code;
                item.firstElementChild.textContent = label;
                item.lastElementChild.replaceChildren(...used.map(value => pill(optionLabel(code, value) ?? value, value)));
                return item;
            }).filter(Boolean);
            overview.replaceChildren(...options);
            overview.hidden = !options.length;
        }

        // One column per option. Labels come from the table, the generator, the picker or Magento's "Color: Navy".
        function columnsFor(matrix) {
            const first = matrix.find(row => typeof row.configurable_attribute === 'string');
            let values = {};
            try {
                values = JSON.parse(first?.configurable_attribute ?? '{}') ?? {};
            } catch {
                values = {};
            }
            const text = String(first?.attributes ?? '').split(', ').map(part => part.split(': ')[0]);
            return Object.keys(values).map((code, index) => ({
                code,
                label: columns.find(column => column.code === code)?.label
                    ?? widget.querySelector('[data-generation-dimension][data-code="' + CSS.escape(code) + '"]')?.dataset.label
                    ?? pickerConfig?.attributes[code]?.label ?? text[index] ?? code,
            }));
        }

        function setColumns(next) {
            if (JSON.stringify(next) === JSON.stringify(columns)) return;
            columns = next;
            head.querySelectorAll('[data-option-column]').forEach(cell => cell.remove());
            const price = head.querySelector('[data-price-column]');
            for (const { code, label } of columns) {
                const cell = template('option-head').cloneNode(true);
                cell.dataset.optionColumn = code;
                cell.textContent = label;
                price.before(cell);
            }
        }

        function paintOptions(row) {
            row.querySelectorAll('[data-variation-option]').forEach(cell => cell.remove());
            const values = rowValues(row);
            const price = row.querySelector('[data-variation-price]');
            for (const { code } of columns) {
                const cell = template('option-cell').cloneNode(true);
                cell.dataset.variationOption = code;
                if (values[code] != null) cell.append(pill(optionLabel(code, String(values[code])) ?? String(values[code]), String(values[code])));
                price.before(cell);
            }
        }

        function paintValues(row) {
            const id = row.dataset.variationId;
            const pending = valueEdits.get(id);
            const price = row.querySelector('[data-variation-price]');
            const quantity = row.querySelector('[data-variation-qty]');
            price.dataset.savedText ??= price.textContent;
            quantity.dataset.savedText ??= quantity.textContent;
            price.textContent = pending?.price === undefined ? price.dataset.savedText
                : valueEditors[id].currency + formatNumber(pending.price, { minimumFractionDigits: 2 });
            quantity.textContent = pending?.qty === undefined ? quantity.dataset.savedText : pending.qty;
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
                sourceDialog.querySelector('[data-variation-source-name]').textContent = rowName(currentRow);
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
                trigger = closeMenu(button);
                editingId = row.dataset.variationId;
                const pending = valueEdits.get(editingId);
                valueDialog.querySelector('[data-variation-values-name]').textContent = rowName(row);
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
                paintValues(rows.querySelector('[data-variation-id="' + CSS.escape(editingId) + '"]'));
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

        // "Edit all": the same staged status and price or quantity edits as each row's own controls, for every linked
        // variation at once. Rows the configuration editor changed keep their values; Magento's Save applies the rest.
        function bulkRows() {
            return [...rows.children].filter(row => !row.hidden && row.querySelector('[data-variation-actions]')?.hidden === false);
        }

        function valueRows() {
            return bulkRows().filter(row => valueEditors[row.dataset.variationId]
                && row.querySelector('[data-variation-values-open]')?.hidden === false);
        }

        if (bulkDialog) {
            const fields = [...bulkDialog.querySelectorAll('[data-variation-bulk]')];
            const description = bulkDialog.querySelector('[data-variation-bulk-description]');
            const skipped = bulkDialog.querySelector('[data-variation-bulk-skipped]');
            const close = () => bulkDialog.close();

            bulkOpen.addEventListener('click', () => {
                const count = bulkRows().length;
                if (!count || bulkDialog.open) return;
                const unchanged = fields.some(field => field.dataset.variationBulk !== 'status') ? count - valueRows().length : 0;
                description.textContent = description.dataset.label.replace('%1', count);
                skipped.textContent = skipped.dataset.label.replace('%1', unchanged);
                skipped.hidden = !unchanged;
                for (const field of fields) {
                    field.value = '';
                    field.removeAttribute('aria-invalid');
                }
                bulkDialog.showModal();
                fields[0].focus({ preventScroll: true });
            });
            bulkDialog.querySelectorAll('[data-variation-bulk-close]').forEach(button => button.addEventListener('click', close));
            bulkDialog.querySelector('[data-variation-bulk-apply]').addEventListener('click', () => {
                if (fields.some(field => !field.reportValidity())) return;
                const values = Object.fromEntries(fields.filter(field => field.value !== '')
                    .map(field => [field.dataset.variationBulk, field.value]));
                if (!Object.keys(values).length) {
                    close();
                    return;
                }
                const { status, ...amounts } = values;
                if (Object.keys(amounts).length) {
                    for (const row of valueRows()) {
                        const id = row.dataset.variationId;
                        const original = valueEditors[id];
                        const pending = { ...valueEdits.get(id) };
                        for (const [name, value] of Object.entries(amounts)) {
                            if (!Object.hasOwn(original, name)) continue;
                            if (Number(original[name]) === Number(value)) delete pending[name];
                            else pending[name] = value;
                        }
                        if (Object.keys(pending).length) valueEdits.set(id, pending);
                        else valueEdits.delete(id);
                        paintValues(row);
                    }
                }
                if (status) {
                    for (const row of bulkRows()) {
                        if (row.dataset.variationStatus === status) statuses.delete(row.dataset.variationId);
                        else statuses.set(row.dataset.variationId, Number(status));
                    }
                }
                refreshRows();
                summary.textContent = bulkDialog.dataset.applied.replace('%1', bulkRows().length);
                summary.hidden = false;
                close();
            });
            bulkDialog.addEventListener('close', () => bulkOpen.focus({ preventScroll: true }));
            bulkDialog.addEventListener('input', event => event.stopPropagation());
            bulkDialog.addEventListener('change', event => event.stopPropagation());
            bulkDialog.addEventListener('keydown', event => {
                if (event.key === 'Enter' && event.target.matches('input')) {
                    event.preventDefault();
                    bulkDialog.querySelector('[data-variation-bulk-apply]').click();
                }
            });
        }
        showCount();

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
            row?.querySelector('[data-variation-more]')?.focus();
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
            return applyFields(fields, matrix, count, expansion);
        }

        // Stages a configurations change: its fields replace the hidden inputs and its variations the table's rows.
        function applyFields(fields, matrix, count, expansion = false) {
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
            if (!expansion) setColumns(columnsFor(matrix));
            rows.replaceChildren(...(expansion ? [...initialRows, ...matrix.filter(row => row.newProduct).map(renderVariation)]
                : matrix.map(renderVariation)));
            refreshRows();
            if (expansion && !expansionPending) {
                expansionPending = true;
                for (const control of [open, pickerOpen, bulkOpen, ...rows.querySelectorAll(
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

        // A configurations change the server rejected comes back staged, as it was when the product was saved.
        if (widget.dataset.configurationsDraft) {
            try {
                const { fields, count } = JSON.parse(widget.dataset.configurationsDraft);
                const pair = fields.find(([name]) => name === 'configurable-matrix-serialized');
                const matrix = JSON.parse(pair?.[1] ?? '[]');
                if (Array.isArray(matrix) && Array.isArray(fields)) applyFields(fields, matrix, count);
            } catch {
                status(message.dataset.error);
            }
        }

        widget.addEventListener('hyva:admin-product:generate-configurations', event => {
            const { data, count, expansion } = event.detail;
            if (!accept(data, count, expansion)) event.preventDefault();
        });

        // The native Edit configurations wizard starts from what the table shows: the visible variations as Magento's
        // matrix rows, with their pending status and price or quantity changes, and the options the page posts. A row
        // without its matrix data leaves rows null, so the wizard hands over to Magento's.
        widget.addEventListener('hyva:admin-product:configurations-state', ({ detail }) => {
            const visible = [...rows.children].filter(row => !row.hidden);
            const matrix = visible.map(row => {
                const variation = variationData.get(row);
                if (!variation) return null;
                const id = row.dataset.variationId;
                const status = currentStatus(row);
                return { ...variation, ...valueEdits.get(id), ...(Number.isFinite(status) ? { status } : {}) };
            });
            detail.rows = matrix.includes(null) ? null : matrix;
            detail.attributes = [...inputs.querySelectorAll('input')].filter(input => /^attributes\[[0-9]+\]$/.test(input.name))
                .map(input => input.value);
        });

        function optionLabel(code, value) {
            const generated = widget.querySelector('[data-generation-dimension][data-code="' + CSS.escape(code)
                + '"] [data-generation-option][value="' + CSS.escape(value) + '"]');
            return variantLabels[code]?.[value] ?? pickerConfig?.attributes[code]?.options[value]
                ?? generated?.dataset.generationOption;
        }

        // "Navy · M" from the variation's attribute values; Magento's "Color: Navy, Size: M" when a label is unknown.
        function variantLabel(variation) {
            let values = {};
            try {
                values = JSON.parse(variation.configurable_attribute ?? '{}') ?? {};
            } catch {
                values = {};
            }
            const parts = Object.entries(values).map(([code, value]) => optionLabel(code, String(value)));
            return parts.length && parts.every(Boolean) ? parts.join(' · ') : (variation.attributes ?? '');
        }

        function rowName(row) {
            return row.querySelector('[data-variation-name]').textContent.trim();
        }

        function showCount() {
            const visible = [...rows.children].filter(row => !row.hidden);
            if (countText) {
                countText.hidden = !visible.length;
                countText.textContent = visible.length === 1 ? countLabels.one : countLabels.many.replace('%1', visible.length);
            }
            if (bulkOpen) {
                const editable = bulkRows().length;
                bulkOpen.hidden = !editable;
                bulkOpen.textContent = bulkOpen.dataset.label.replace('%1', editable);
            }
            // The head's "⋯" shows while it has an action to offer.
            if (moreMenu) more.hidden = ![...moreMenu.children].some(item => !item.hidden);
        }

        function renderVariation(variation) {
            const row = rowTemplate.cloneNode(true);
            variationData.set(row, variation);
            const name = variation.name ?? '';
            for (const [key, value] of Object.entries({
                name, sku: variation.sku, qty: variation.qty ?? '—',
                // Magento's matrix writes "$100.000000" into price_string: the table shows "$100.00".
                price: variation.price !== '' && variation.price != null && Number.isFinite(Number(variation.price))
                    ? (variation.price_currency ?? '') + formatNumber(variation.price, { minimumFractionDigits: 2 })
                    : '—',
                weight: formatWeight(variation.weight),
            })) {
                const text = row.querySelector('[data-variation-' + key + ']');
                text.textContent = value ?? '';
                if (key === 'sku') text.title = text.textContent;
            }
            row.querySelector('[data-variation-name]').title = variation.attributes ?? '';
            row.dataset.variationId = variation.id ?? '';
            row.dataset.variationStatus = variation.status ?? '';
            row.dataset.variationAttributes = variation.configurable_attribute ?? '{}';
            row.dataset.variationNew = variation.newProduct ? '1' : '0';
            row.removeAttribute('data-off-page');
            paintOptions(row);
            showSourceQuantities(row, variation.quantity_per_source);
            const more = row.querySelector('[data-variation-more]');
            const menu = row.querySelector('[data-grid-actions-menu]');
            menu.id = 'hyva-variation-menu-' + (/^[1-9][0-9]*$/.test(row.dataset.variationId)
                ? row.dataset.variationId : 'new-' + ++menuCount);
            more.setAttribute('popovertarget', menu.id);
            more.setAttribute('aria-label', more.dataset.label.replace('%1', () => name));
            menu.setAttribute('aria-label', menu.dataset.label.replace('%1', () => name));
            const link = variantLinks.get(row.dataset.variationId);
            const open = row.querySelector('[data-variation-open]');
            if (link) {
                const anchor = row.querySelector('[data-variation-link]');
                anchor.href = open.href = link;
                anchor.textContent = name;
                anchor.title = variation.attributes ?? '';
                anchor.hidden = open.hidden = false;
                row.querySelector('[data-variation-name]').hidden = true;
            }
            const status = Number(variation.status);
            const actions = row.querySelector('[data-variation-actions]');
            const hasActions = Boolean(actions && !variation.newProduct && /^[1-9][0-9]*$/.test(row.dataset.variationId)
                && [1, 2].includes(status));
            if (hasActions) {
                actions.querySelector('[data-variation-open-separator]').hidden = !link;
                const editValues = actions.querySelector('[data-variation-values-open]');
                if (editValues && valueEditors[row.dataset.variationId] && !variation.was_changed) {
                    editValues.hidden = false;
                    paintValues(row);
                }
                actions.hidden = false;
            }
            more.hidden = !link && !hasActions;
            paintStatus(row, Boolean(variation.newProduct));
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
            // "Add Products Manually" opens the shared product selector (product-selector.js), loaded on first use.
            const selectorUrl = document.currentScript?.src ? new URL('product-selector.js', document.currentScript.src) : null;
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

            async function openPicker(button, row = null) {
                trigger = button;
                replacing = row;
                if (!window.hyvaAdminProductSelector && selectorUrl) {
                    await import(selectorUrl).catch(() => null);
                }
                const selector = window.hyvaAdminProductSelector;
                if (!selector) {
                    summary.textContent = picker.dataset.error;
                    summary.hidden = false;
                    return;
                }
                const matching = row && JSON.parse(row.dataset.variationAttributes);
                const occupied = currentKeys();
                const params = new URLSearchParams({ 'sorting[field]': 'entity_id', 'sorting[direction]': 'asc' });
                const excluded = [...rows.children].filter(item => !item.hidden && item.dataset.variationId)
                    .map(item => item.dataset.variationId).concat(String(pickerConfig.productId));
                params.set('filters_modifier[entity_id][condition_type]', 'nin');
                excluded.forEach((id, index) => params.set('filters_modifier[entity_id][value][' + index + ']', id));
                attributeCodes.forEach((code, index) => {
                    params.set('attributes_codes[' + index + ']', code);
                    params.set('filters_modifier[' + code + '][condition_type]', matching ? 'eq' : 'notnull');
                    if (matching) {
                        params.set('filters_modifier[' + code + '][value]', matching[code]);
                        params.set('filters[' + code + ']', matching[code]);
                    }
                });
                const keyOf = item => candidate(item)?.key;
                const chosen = await selector.open({
                    title: row ? picker.dataset.replaceTitle : picker.dataset.title,
                    confirmLabel: row ? picker.dataset.replaceApply : picker.dataset.apply,
                    multiple: !row,
                    source: { url: pickerConfig.url, namespace: pickerConfig.namespace, params },
                    filters: ['status'],
                    // Only products that carry a valid value for every configurable attribute can be variations.
                    include: item => Boolean(candidate(item)) && (!matching || keyOf(item) === variationKey(matching)),
                    unavailable: (item, selection) => {
                        const key = keyOf(item);
                        return occupied.has(key) || selection.some(other => keyOf(other) === key) ? picker.dataset.duplicate : '';
                    },
                    opener: button,
                });
                const picked = (chosen ?? []).map(candidate).filter(Boolean);
                if (!picked.length) return;
                if (replacing) {
                    replaceVariant(picked[0].row);
                    return;
                }
                const existing = new Set([...rows.children].map(item => item.dataset.variationId));
                for (const { row: variant } of picked) {
                    if (existing.has(String(variant.id))) {
                        removed.delete(String(variant.id));
                    } else {
                        added.set(variant.id, variant);
                        rows.append(renderVariation(variant));
                    }
                }
                refreshRows();
                showSummary(true, [...rows.children].filter(item => !item.hidden).length);
                trigger?.focus({ preventScroll: true });
            }

            pickerOpen.addEventListener('click', () => openPicker(pickerOpen));
            rows.addEventListener('click', event => {
                const button = event.target.closest('[data-variation-replace]');
                if (pickerOpen.hidden || !button || button.disabled) return;
                openPicker(closeMenu(button), button.closest('[data-variation-id]'));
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
                trigger = row.querySelector('[data-variation-more]');
                trigger?.focus({ preventScroll: true });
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
            const count = [...rows.children].filter(row => !row.hidden).length;
            const productName = form.elements.namedItem('product[name]')?.value?.trim() ?? '';
            const counted = count ? (count === 1 ? countLabels.one : countLabels.many.replace('%1', count)) : '';
            dialogTitle.textContent = productName && counted
                ? widget.dataset.dialogDescription.replace('%1', () => productName).replace('%2', counted)
                : productName || counted;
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
