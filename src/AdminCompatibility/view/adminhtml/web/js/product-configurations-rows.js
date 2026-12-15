/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Drawing the Variants table (a part of product-configurations.js): a row for a variation as Magento's matrix holds it,
 * a row's status badge, staged price and quantity, option pills and source quantities, the option columns, the options
 * overview above the table and the variant counts.
 *
 * Adds to the card's context: renderVariation(variation), paintStatus(row, isNew), paintValues(row),
 * paintOverview(), showSourceQuantities(row, values), columnsFor(matrix), setColumns(columns), showCount(),
 * rowName(row).
 */
(() => {
    'use strict';

    const ns = window.hyvaAdminConfigurable;
    const { json } = window.hyvaAdminUtils;

    ns.table.rows = t => {
        const { widget, rows, template, valueEditors, sourceEditors, pickerConfig, state: s } = t;
        const variantLabels = json(widget, 'variantLabels', {});
        const swatches = json(widget, 'variantSwatches', {});
        const numberFormat = json(widget, 'numberFormat', {});
        const sourceTemplate = widget.querySelector('[data-variation-source-template]');
        const rowTemplate = template('row');
        const number = (value, options) => ns.number(value, numberFormat.locale, options);
        const weight = value => [number(value), number(value) && numberFormat.weightUnit].filter(Boolean).join(' ');
        let menuCount = 0;

        Object.assign(t, {
            renderVariation, paintStatus, paintValues, paintOverview, showSourceQuantities, columnsFor, setColumns,
            showCount, rowName: row => row.querySelector('[data-variation-name]').textContent.trim(),
        });

        // A value's label: from the table, the picker or the wizard's options.
        function optionLabel(code, value) {
            const generated = widget.querySelector('[data-generation-dimension][data-code="' + CSS.escape(code)
                + '"] [data-generation-option][value="' + CSS.escape(value) + '"]');
            return variantLabels[code]?.[value] ?? pickerConfig?.attributes[code]?.options[value]
                ?? generated?.dataset.generationOption;
        }

        // A value as a quiet pill, with its swatch (a colour or a small image) when Magento has one.
        function pill(code, value) {
            const item = template('pill').cloneNode(true);
            const swatch = swatches[value];
            item.querySelector('[data-pill-label]').textContent = optionLabel(code, value) ?? value;
            const color = item.querySelector('[data-pill-color]');
            const image = item.querySelector('[data-pill-image]');
            color.hidden = !/^#[0-9a-f]{3,8}$/i.test(swatch?.color ?? '');
            if (!color.hidden) color.querySelector('circle').setAttribute('fill', swatch.color);
            image.hidden = typeof swatch?.image !== 'string';
            if (!image.hidden) image.src = swatch.image;
            return item;
        }

        // Only what's off shows: a Disabled badge (or New for a variant that is not saved yet) and a toned-down row.
        function paintStatus(row, isNew = row.dataset.variationNew === '1') {
            const status = t.currentStatus(row);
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

        // A staged price or quantity replaces the saved one in the row.
        function paintValues(row) {
            const id = row.dataset.variationId;
            const pending = s.valueEdits.get(id);
            const price = row.querySelector('[data-variation-price]');
            const quantity = row.querySelector('[data-variation-qty]');
            price.dataset.savedText ??= price.textContent;
            quantity.dataset.savedText ??= quantity.textContent;
            price.textContent = pending?.price === undefined ? price.dataset.savedText
                : valueEditors[id].currency + number(pending.price, { minimumFractionDigits: 2 });
            quantity.textContent = pending?.qty === undefined ? quantity.dataset.savedText : pending.qty;
        }

        // Each option with the values its visible variants use, as pills, above the table.
        function paintOverview() {
            const overview = widget.querySelector('[data-configurations-options]');
            if (!overview) return;
            const visible = t.visibleRows();
            const options = s.columns.map(({ code, label }) => {
                const order = Object.keys(variantLabels[code] ?? {});
                const used = [...new Set(visible.map(row => ns.values(row.dataset.variationAttributes)[code])
                    .filter(value => value != null).map(String))];
                used.sort((a, b) => (order.indexOf(a) + 1 || Infinity) - (order.indexOf(b) + 1 || Infinity));
                if (!used.length) return null;
                const item = template('option').cloneNode(true);
                item.dataset.configurationsOption = code;
                item.firstElementChild.textContent = label;
                item.lastElementChild.replaceChildren(...used.map(value => pill(code, value)));
                return item;
            }).filter(Boolean);
            overview.replaceChildren(...options);
            overview.hidden = !options.length;
        }

        // One column per option. Labels come from the table, the generator, the picker or Magento's "Color: Navy".
        function columnsFor(matrix) {
            const first = matrix.find(row => typeof row.configurable_attribute === 'string');
            const text = String(first?.attributes ?? '').split(', ').map(part => part.split(': ')[0]);
            return Object.keys(ns.values(first?.configurable_attribute)).map((code, index) => ({
                code,
                label: s.columns.find(column => column.code === code)?.label
                    ?? widget.querySelector('[data-generation-dimension][data-code="' + CSS.escape(code) + '"]')?.dataset.label
                    ?? pickerConfig?.attributes[code]?.label ?? text[index] ?? code,
            }));
        }

        function setColumns(next) {
            if (JSON.stringify(next) === JSON.stringify(s.columns)) return;
            s.columns = next;
            ns.columns(t.head.querySelector('[data-price-column]'), template('option-head'), s.columns, 'data-option-column');
        }

        function paintOptions(row) {
            row.querySelectorAll('[data-variation-option]').forEach(cell => cell.remove());
            const values = ns.values(row.dataset.variationAttributes);
            const price = row.querySelector('[data-variation-price]');
            for (const { code } of s.columns) {
                const cell = template('option-cell').cloneNode(true);
                cell.dataset.variationOption = code;
                if (values[code] != null) cell.append(pill(code, String(values[code])));
                price.before(cell);
            }
        }

        // A source's quantities in the row, with the pending change of the variant being edited.
        function showSourceQuantities(row, values) {
            const details = sourceTemplate && row.querySelector('[data-variation-sources]');
            if (!details || !Array.isArray(values)) return;
            const { sourceDraft } = s;
            const isPending = sourceDraft?.id === Number(row.dataset.variationId);
            const items = [...values, ...(isPending ? s.draftAdditions : [])].flatMap(value => {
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

        function showCount() {
            const visible = t.visibleRows().length;
            const countText = widget.querySelector('[data-configurations-count]');
            if (countText) {
                countText.hidden = !visible;
                countText.textContent = ns.count(visible, t.countLabels);
            }
            if (t.bulkOpen) {
                const editable = t.editableRows().length;
                t.bulkOpen.hidden = !editable;
                t.bulkOpen.textContent = t.bulkOpen.dataset.label.replace('%1', editable);
            }
            // The head's "⋯" shows while it has an action to offer.
            if (t.moreMenu) t.more.hidden = ![...t.moreMenu.children].some(item => !item.hidden);
        }

        function renderVariation(variation) {
            const row = rowTemplate.cloneNode(true);
            t.variationData.set(row, variation);
            const name = variation.name ?? '';
            for (const [key, value] of Object.entries({
                name, sku: variation.sku, qty: variation.qty ?? '—',
                // Magento's matrix writes "$100.000000" into price_string: the table shows "$100.00".
                price: variation.price !== '' && variation.price != null && Number.isFinite(Number(variation.price))
                    ? (variation.price_currency ?? '') + number(variation.price, { minimumFractionDigits: 2 })
                    : '—',
                weight: weight(variation.weight),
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
            const link = t.variantLinks.get(row.dataset.variationId);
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
            ns.image(row.querySelector('[data-variation-image]'), variation.thumbnail_image);
            return row;
        }
    };
})();
