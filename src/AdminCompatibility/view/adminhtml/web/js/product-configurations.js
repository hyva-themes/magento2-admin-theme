/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The Variants card of a product ([data-product-configurations]): the table of variants and every change staged on
 * it until the product is saved. Nothing is saved here; the product form posts the hidden inputs this script keeps
 * ([data-configurations-inputs]) and adds the row changes when it builds its form data.
 *
 * This file owns the card's context and state, the row changes (disable, remove, undo), staging a whole
 * configurations change (from the variation wizard or Magento's own) and what the form posts. Its parts
 * (window.hyvaAdminConfigurable.table, loaded before it) add the rest:
 * - product-configurations-rows.js: drawing the rows, option columns and pills, the counts
 * - product-configurations-editors.js: the price and quantity, source quantity and Edit all dialogs
 * - product-configurations-picker.js: Add products manually and Choose another product
 * - product-configurations-magento.js: Magento's variation wizard in a frame
 *
 * Events on the card: it listens for `hyva:admin-product:generate-configurations` (detail: data, count, expansion;
 * cancelled when the change cannot be staged) and answers `hyva:admin-product:configurations-state` (it fills
 * detail.rows and detail.attributes); it dispatches `product:variants-updated` (bubbles) after the rows changed and
 * `hyva:admin-product:sources-pending` when a source quantity change starts or stops being pending.
 */
(() => {
    'use strict';

    const ns = window.hyvaAdminConfigurable;
    const { json } = window.hyvaAdminUtils;
    const draftKeys = [
        'attributes', 'affect_configurable_product_attributes', 'configurable-matrix-serialized',
        'associated_product_ids_serialized', 'new-variations-attribute-set-id', 'configurations',
        'product[configurable_attributes_data]', 'hyva_admin_configurable_conversion', 'hyva_admin_variation_media',
        'hyva_admin_generated_variation_sources'
    ];
    const matrixKey = 'configurable-matrix-serialized';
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
        const rows = widget.querySelector('[data-configurations-rows]');
        const inputs = widget.querySelector('[data-configurations-inputs]');
        const summary = widget.querySelector('[data-configurations-summary]');
        const removals = widget.querySelector('[data-variation-removals]');
        const pickerOpen = widget.querySelector('[data-variation-picker-open]');
        const picker = widget.querySelector('[data-variation-picker]');
        const pickerConfig = picker && JSON.parse(picker.dataset.config);
        const added = new Map(json(widget, 'addedVariations', []).map(row => [Number(row.id), row]));
        const savedMatrix = new Map(json(widget, 'configurationsMatrix', []).map(row => [String(row.id), row]));

        /**
         * The card's context, shared with its parts. `text` holds the card's translated labels (its data
         * attributes); `state` is everything staged until the product is saved:
         * - removed (ids), statuses (id => 1 or 2), valueEdits (id => { price, qty }): the rows' own changes
         * - added (id => matrix row): products added by Add products manually or Choose another product
         * - sourceDraft, draftAdditions: a pending source quantity change of one variant
         * - wizardApplied, expansionPending: a configurations change is staged (expansion: variants added to the
         *   current ones, which locks the rows until it is undone)
         * - columns: the option columns shown; hasVariants: whether a row is visible
         */
        const t = {
            widget, form, rows, inputs, summary, removals, picker, pickerOpen, pickerConfig,
            text: widget.dataset,
            table: widget.querySelector('[data-configurations-table]'),
            head: widget.querySelector('[data-configurations-head]'),
            open: widget.querySelector('[data-configurations-open]'),
            bulkOpen: widget.querySelector('[data-variation-bulk-open]'),
            template: name => widget.querySelector('template[data-configurations-' + name + ']').content.firstElementChild,
            countLabels: json(widget, 'countLabels', {}),
            valueEditors: json(widget, 'variantValueEditors', {}),
            sourceEditors: json(widget, 'variantSourceEditors', {}),
            attributeCodes: pickerConfig ? Object.keys(pickerConfig.attributes).sort() : [],
            // Each row's edit link, and its variation as Magento's matrix holds it (for the native wizard).
            variantLinks: new Map([...rows.children].map(row =>
                [row.dataset.variationId, row.querySelector('[data-variation-link]').getAttribute('href')])),
            variationData: new WeakMap(),
            state: {
                columns: [], removed: new Set([...rows.children].filter(row => row.hidden).map(row => row.dataset.variationId)),
                statuses: new Map(), valueEdits: new Map(), added,
                sourceDraft: json(widget, 'variantSourceDraft', null), draftAdditions: json(widget, 'variantSourceAdditions', []),
                wizardApplied: false, expansionPending: false, hasVariants: false,
            },
        };
        const s = t.state;
        const { valueEditors } = t;
        const initialRows = [...rows.children];
        const initialInputs = [...inputs.children];
        const initialPickerHidden = pickerOpen?.hidden;
        const expansionControls = new Map();
        s.columns = [...t.head.querySelectorAll('[data-option-column]')]
            .map(cell => ({ code: cell.dataset.optionColumn, label: cell.textContent.trim() }));
        for (const row of rows.children) {
            const variation = savedMatrix.get(row.dataset.variationId) ?? added.get(Number(row.dataset.variationId));
            if (variation) t.variationData.set(row, variation);
        }

        // A configurable product's own price is set on its variations: the field is off while it has any.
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

        Object.assign(t, {
            visibleRows: () => [...rows.children].filter(row => !row.hidden),
            // The rows "Edit all" changes: visible, with their own actions.
            editableRows: () => t.visibleRows().filter(row => row.querySelector('[data-variation-actions]')?.hidden === false),
            variationKey: values => JSON.stringify(t.attributeCodes.map(code => String(values[code] ?? ''))),
            currentStatus: row => s.statuses.get(row.dataset.variationId) ?? Number(row.dataset.variationStatus),
            // A row's "⋯" menu: the item closes the menu; focus goes back to the row's trigger unless a dialog opens.
            closeMenu(item) {
                const menu = item.closest('[popover]');
                if (menu?.matches(':popover-open')) menu.hidePopover();
                return menu?.closest('[data-variation-id]')?.querySelector('[data-variation-more]');
            },
            changed: () => inputs.dispatchEvent(new Event('change', { bubbles: true })),
            status(value) {
                const message = widget.querySelector('[data-configurations-status]');
                message.textContent = value;
                message.hidden = !value;
            },
            showSummary(visible, count) {
                summary.hidden = !visible;
                summary.textContent = widget.dataset.selectedMessage.replace('%1', count);
            },
            refreshRows,
            syncSourceControls,
            accept,
        });

        function syncPrice() {
            widget.dataset.hasVariants = s.hasVariants ? '1' : '0';
            if (conversionNotice) {
                const converting = s.hasVariants && Boolean(form.elements.namedItem('hyva_admin_configurable_conversion'));
                conversionNotice.hidden = !converting;
                form.toggleAttribute('data-product-conversion-pending', converting);
                if (parentSet) parentSet.disabled = converting;
            }
            if (priceHint) {
                priceHint.hidden = !s.hasVariants;
                const description = [priceDescription, s.hasVariants ? priceHint.id : ''].filter(Boolean).join(' ');
                if (description) price.setAttribute('aria-describedby', description);
                else price.removeAttribute('aria-describedby');
            }
            if (!price || initialPriceDisabled) return;
            price.disabled = s.hasVariants;
            price.required = !s.hasVariants && initialPriceRequired;
        }

        // A pending source quantity change, or a staged expansion, locks the changes that would conflict with it.
        function syncSourceControls() {
            if (!widget.querySelector('[data-variation-source-dialog]')) return;
            widget.querySelector('[data-variation-source-pending]').hidden = !s.sourceDraft;
            if (widget.hasAttribute('data-sources-pending') !== Boolean(s.sourceDraft)) {
                widget.toggleAttribute('data-sources-pending', Boolean(s.sourceDraft));
                widget.dispatchEvent(new CustomEvent('hyva:admin-product:sources-pending'));
            }
            for (const control of [t.open, pickerOpen, ...rows.querySelectorAll('[data-variation-remove], [data-variation-replace]')]) {
                if (control) control.disabled = Boolean(s.sourceDraft) || s.expansionPending;
            }
            for (const button of rows.querySelectorAll('[data-variation-source-edit]')) {
                const id = Number(button.closest('[data-variation-id]').dataset.variationId);
                button.disabled = s.wizardApplied || Boolean(s.removed.size || added.size || (s.sourceDraft && s.sourceDraft.id !== id));
            }
        }

        function announceRemoval() {
            if (!removals) return;
            removals.hidden = !s.removed.size;
            const transition = weight?.value === '0' ? widget.dataset.variantVirtualLabel : widget.dataset.variantSimpleLabel;
            removals.querySelector('[data-variation-removed]').textContent = s.hasVariants
                ? widget.dataset.variantRemovedLabel.replace('%1', s.removed.size)
                : transition;
        }

        function refreshRows() {
            for (const row of rows.children) {
                row.hidden = s.removed.has(row.dataset.variationId);
                const replace = row.querySelector('[data-variation-replace]');
                if (replace) replace.hidden = pickerOpen?.hidden ?? true;
                t.paintStatus(row);
            }
            t.paintOverview();
            s.hasVariants = [...rows.children].some(row => !row.hidden);
            t.table.hidden = !s.hasVariants;
            const empty = widget.querySelector('[data-configurations-empty]');
            if (empty) empty.hidden = s.hasVariants;
            t.showCount();
            announceRemoval();
            syncPrice();
            widget.dispatchEvent(new CustomEvent('product:variants-updated', { bubbles: true }));
            t.changed();
            syncSourceControls();
        }

        // A configurations change from a wizard: false when it cannot be staged (the change is invalid, conflicts
        // with what is staged, or the form would post more fields than PHP accepts).
        function accept(data, count, expansion = false) {
            if (!data || typeof data !== 'object' || !Number.isSafeInteger(count) || count < 0) return false;
            if (expansion && !count) {
                if (!s.expansionPending) return false;
                inputs.replaceChildren(...initialInputs);
                rows.replaceChildren(...initialRows);
                for (const [control, disabled] of expansionControls) control.disabled = disabled;
                expansionControls.clear();
                s.expansionPending = s.wizardApplied = false;
                if (pickerOpen) pickerOpen.hidden = initialPickerHidden;
                refreshRows();
                t.showSummary(false, 0);
                return true;
            }
            if (expansion && !s.expansionPending && (s.wizardApplied || s.sourceDraft || s.removed.size || s.statuses.size
                || added.size || s.valueEdits.size) || !expansion && s.expansionPending) return false;
            const fields = [];
            let matrix;
            try {
                matrix = JSON.parse(data[matrixKey] ?? '[]');
                if (!Array.isArray(matrix)) throw new Error('Invalid configuration matrix');
                if (matrix.some(row => row.hyvaAdminStatusOnly)) {
                    data = { ...data, [matrixKey]: JSON.stringify(matrix.map(({ hyvaAdminStatusOnly, ...row }) =>
                        hyvaAdminStatusOnly && !row.was_changed ? statusDraft(row.id, row.status) : row)) };
                }
                for (const key of draftKeys) flatten(fields, key, data[key]);
            } catch {
                t.status(widget.querySelector('[data-configurations-status]').dataset.error);
                return false;
            }
            const limit = Number(widget.dataset.inputLimit);
            const current = [...new FormData(form).keys()].filter(name => !isDraftKey(name)).length;
            if (limit > 0 && current + fields.length + 3 > limit) {
                t.status(widget.dataset.limitMessage);
                return false;
            }
            return applyFields(fields, matrix, count, expansion);
        }

        // Stages a configurations change: its fields replace the hidden inputs and its variations the table's rows.
        function applyFields(fields, matrix, count, expansion = false) {
            inputs.replaceChildren(...fields.map(([name, value]) => Object.assign(document.createElement('input'), {
                type: 'hidden', name, value,
            })));
            if (pickerOpen) {
                const attributes = fields.filter(([name]) => /^attributes\[[0-9]+\]$/.test(name)).map(([, value]) => Number(value));
                const expected = Object.values(pickerConfig.attributes).map(({ id }) => id);
                pickerOpen.hidden = attributes.length !== expected.length
                    || expected.some(id => !attributes.includes(id)) || matrix.some(row => row.newProduct);
            }
            s.removed.clear();
            s.statuses.clear();
            added.clear();
            const unchanged = new Set(matrix.filter(row => !row.was_changed).map(row => String(row.id)));
            for (const id of s.valueEdits.keys()) if (!unchanged.has(id)) s.valueEdits.delete(id);
            s.wizardApplied = true;
            if (!expansion) t.setColumns(t.columnsFor(matrix));
            rows.replaceChildren(...(expansion ? [...initialRows, ...matrix.filter(row => row.newProduct).map(t.renderVariation)]
                : matrix.map(t.renderVariation)));
            refreshRows();
            if (expansion && !s.expansionPending) {
                s.expansionPending = true;
                for (const control of [t.open, pickerOpen, t.bulkOpen, ...rows.querySelectorAll(
                    '[data-variation-toggle], [data-variation-remove], [data-variation-replace], [data-variation-values-open]'
                )].filter(Boolean)) {
                    expansionControls.set(control, control.disabled);
                    control.disabled = true;
                }
            }
            t.showSummary(fields.length > 0, count);
            return true;
        }

        // What the form posts: the staged rows' changes merged into Magento's matrix, as its own form posts them.
        form.addEventListener('formdata', event => {
            const data = event.formData;
            if (s.sourceDraft) data.set(widget.dataset.variantSourceField, JSON.stringify(s.sourceDraft));
            if (price && s.hasVariants) data.set(price.name, '');
            if (form.hasAttribute('data-product-conversion-pending')) {
                data.delete('product[quantity_and_stock_status][qty]');
            }
            if (!s.removed.size && !s.statuses.size && !added.size && !s.valueEdits.size) return;
            if (!s.hasVariants) {
                for (const name of [...data.keys()]) {
                    if (name === 'attributes' || name.startsWith('attributes[')) data.delete(name);
                }
                data.set(matrixKey, '[]');
                data.set('associated_product_ids_serialized', '[]');
                return;
            }

            const ids = JSON.parse(data.get('associated_product_ids_serialized') ?? '[]');
            const selectable = new Map([...ids, ...added.keys()].map(id => [String(id), id]));
            const associated = [...rows.children].map(row => selectable.get(row.dataset.variationId))
                .filter(id => id !== undefined && !s.removed.has(String(id)));
            const pending = associated.map(id => added.get(Number(id))).filter(Boolean)
                .map(row => row.replaces
                    ? [row.id, JSON.parse(row.configurable_attribute), row.replaces]
                    : [row.id, JSON.parse(row.configurable_attribute)]);
            if (pending.length) data.set(additionsField, JSON.stringify(pending));
            const matrix = JSON.parse(data.get(matrixKey) ?? '[]').filter(row => !s.removed.has(String(row.id)));
            const valueProofs = {};
            for (const id of associated) {
                const variantId = String(id);
                const status = s.statuses.get(variantId);
                const values = s.valueEdits.get(variantId);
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
            data.set(matrixKey, JSON.stringify(matrix));
            data.set('associated_product_ids_serialized', JSON.stringify(associated));
        });

        // The head's "⋯" menu (Edit all n, Add variants): a dialog opened from it gives the focus back to "⋯", as its
        // item is out of sight once the menu has closed.
        const more = widget.querySelector('[data-variants-more]');
        const moreMenu = more && document.getElementById(more.getAttribute('popovertarget'));
        Object.assign(t, { more, moreMenu });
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

        rows.addEventListener('click', event => {
            const button = event.target.closest('[data-variation-toggle]');
            if (!button || button.disabled) return;
            const row = button.closest('[data-variation-id]');
            const status = t.currentStatus(row) === 2 ? 1 : 2;
            if (Number(row.dataset.variationStatus) === status) s.statuses.delete(row.dataset.variationId);
            else s.statuses.set(row.dataset.variationId, status);
            t.closeMenu(button)?.focus({ preventScroll: true });
            refreshRows();
        });
        rows.addEventListener('click', event => {
            const button = event.target.closest('[data-variation-remove]');
            if (!button || button.disabled) return;
            t.closeMenu(button);
            const row = button.closest('[data-variation-id]');
            s.removed.add(row.dataset.variationId);
            refreshRows();
            removals.querySelector('[data-variation-undo]').focus();
        });
        rows.addEventListener('click', event => {
            if (event.target.closest('[data-variation-open]')) t.closeMenu(event.target);
        });
        for (const part of Object.values(ns.table)) part(t);

        // Status, price and quantity changes of a rejected save come back staged: the save kept none of them.
        const variantDraft = json(widget, 'variantDraft', null);
        for (const [id, status] of Object.entries(variantDraft?.statuses ?? {})) {
            if ([1, 2].includes(status)) s.statuses.set(id, status);
        }
        for (const [id, values] of Object.entries(variantDraft?.values ?? {})) {
            if (valueEditors[id]) s.valueEdits.set(id, values);
        }
        for (const row of rows.children) {
            if (s.statuses.has(row.dataset.variationId)) t.paintStatus(row);
            if (s.valueEdits.has(row.dataset.variationId)) t.paintValues(row);
        }
        s.hasVariants = rows.childElementCount > s.removed.size;
        for (const details of rows.querySelectorAll('[data-variation-source-values]')) {
            t.showSourceQuantities(details.closest('[data-variation-id]'), JSON.parse(details.dataset.variationSourceValues));
        }
        syncPrice();
        syncSourceControls();
        announceRemoval();
        t.showCount();

        // Undo removals: the removed rows come back, and products added in their place go.
        removals?.querySelector('[data-variation-undo]').addEventListener('click', () => {
            const isRemoved = row => s.removed.has(row.dataset.variationId);
            const row = [...rows.children].find(isRemoved);
            const originalKeys = new Set([...rows.children].filter(item => isRemoved(item) && !added.has(Number(item.dataset.variationId)))
                .map(item => t.variationKey(ns.values(item.dataset.variationAttributes))));
            for (const [id, variant] of added) {
                if (!originalKeys.has(t.variationKey(ns.values(variant.configurable_attribute)))) continue;
                s.statuses.delete(String(id));
                added.delete(id);
                rows.querySelector('[data-variation-id="' + id + '"]')?.remove();
            }
            s.removed.clear();
            refreshRows();
            row?.querySelector('[data-variation-more]')?.focus();
        });
        weight?.addEventListener?.('change', announceRemoval);

        // A configurations change the server rejected comes back staged, as it was when the product was saved.
        if (widget.dataset.configurationsDraft) {
            try {
                const { fields, count } = JSON.parse(widget.dataset.configurationsDraft);
                const pair = fields.find(([name]) => name === matrixKey);
                const matrix = JSON.parse(pair?.[1] ?? '[]');
                if (Array.isArray(matrix) && Array.isArray(fields)) applyFields(fields, matrix, count);
            } catch {
                t.status(widget.querySelector('[data-configurations-status]').dataset.error);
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
            const matrix = t.visibleRows().map(row => {
                const variation = t.variationData.get(row);
                if (!variation) return null;
                const status = t.currentStatus(row);
                return { ...variation, ...s.valueEdits.get(row.dataset.variationId), ...(Number.isFinite(status) ? { status } : {}) };
            });
            detail.rows = matrix.includes(null) ? null : matrix;
            detail.attributes = [...inputs.querySelectorAll('input')].filter(input => /^attributes\[[0-9]+\]$/.test(input.name))
                .map(input => input.value);
        });
    }
})();
