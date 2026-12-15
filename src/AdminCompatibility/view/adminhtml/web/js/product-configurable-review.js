/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Review and Apply in the variation wizard (a part of product-configurable-generation.js): the new variants' rows as
 * Magento's wizard writes them into its matrix, the Review table (every variant with what happens to it; new ones can
 * still be changed), the attribute set question for options outside the product's set, and Apply, which stages the
 * fields Magento's wizard posts through the table's `hyva:admin-product:generate-configurations` event.
 *
 * Adds to the wizard's context: resetReview(), readRows(), refreshSetPanel(), stage(data, count).
 */
(() => {
    'use strict';

    const ns = window.hyvaAdminConfigurable;

    ns.wizard.review = w => {
        const { dialog, widget, form, field, config, text, edit, expansion, inventory, retained, buttons, state: s } = w;
        const rows = field('rows');
        const priceHead = field('price-head');
        const rowTemplate = field('row').content.firstElementChild;
        const optionHead = field('option-head').content.firstElementChild;
        const optionCell = field('option-cell').content.firstElementChild;
        const setPanel = field('set');
        const setModes = [...dialog.querySelectorAll('[data-generation-set-mode]')];
        const setName = field('set-name');
        const setExisting = field('set-existing');
        let createdSet = null;

        Object.assign(w, { resetReview, readRows, refreshSetPanel, stage });

        function resetReview() {
            rows.replaceChildren();
            s.generatedViews = [];
        }

        function stage(data, count) {
            return widget.dispatchEvent(new CustomEvent('hyva:admin-product:generate-configurations', {
                detail: { data, count, expansion: Boolean(expansion) },
                cancelable: true,
            }));
        }

        // A new variation as Magento's wizard writes it into the matrix (edit), or as this wizard always has (create,
        // expansion: the multi-source proof checks those fields).
        function newRow(variant, index, bulk, previous) {
            const name = w.productValue('name');
            const sku = w.productValue('sku');
            const suffix = variant.map(({ option }) => '-' + option.label).join('');
            const variationKey = w.variantKey(variant);
            const attributes = Object.fromEntries(variant.map(({ attribute, option }) => [attribute.code, option.value]));
            const label = variant.map(({ attribute, option }) => attribute.label + ': ' + option.label).join(', ');
            const value = key => previous && w.defaultValue(s.defaults, key, attributes) === w.defaultValue(bulk, key, attributes)
                ? previous[key] : w.defaultValue(bulk, key, attributes);
            if (edit) {
                const price = value('price');
                return {
                    id: null,
                    name: name + suffix,
                    sku: previous?.sku ?? sku + suffix,
                    status: 1,
                    price,
                    price_currency: s.currency,
                    price_string: s.currency + price,
                    weight: w.productWeight(),
                    qty: value('qty'),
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
            const previousDefaults = new Map(w.sourcesFor(s.defaults, attributes).map(source => [source.source_code, source.quantity_per_source]));
            const sources = w.sourcesFor(bulk, attributes).map(source => ({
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
                price: value('price'),
                ...(!inventory ? { qty: value('qty') } : {}),
                ...(inventory ? { quantity_per_source: sources.length ? sources : '' } : {}),
                weight: w.productWeight(),
                configurable_attribute: JSON.stringify(attributes),
                attributes: label,
            };
        }

        function prepareReview() {
            if (!w.checkSelection()) {
                const problem = field('error').textContent;
                w.showStep('values');
                w.message(problem);
                return;
            }
            const bulk = w.readDefaults();
            if (!bulk) return;
            const { selected } = s;
            s.plan = edit ? w.classify(selected) : null;
            const prior = new Map([...(s.plan?.pending ?? new Map()), ...s.generated.map(row => [row.variationKey, row])]);
            const skip = s.plan?.keptKeys ?? w.retainedKeys;
            s.generated = w.variantsOf(selected).filter(variant => !skip.has(w.variantKey(variant)))
                .map((variant, index) => newRow(variant, index, bulk, prior.get(w.variantKey(variant))));
            s.defaults = bulk;
            w.prepareImages();
            renderReview();
            field('sku-pattern').textContent = s.generated.length
                ? text.skuPattern.replace('%1', () => w.productValue('sku') + selected.map(attribute => '-' + attribute.label).join('')) : '';
            w.showStep('review');
        }

        function optionText(attribute, value) {
            return attribute.options.find(option => option.value === String(value))?.label
                ?? [...w.dimensions.find(group => group.dataset.code === attribute.code)?.querySelectorAll('[data-generation-option]') ?? []]
                    .find(input => input.value === String(value))?.dataset.generationOption ?? String(value ?? '');
        }

        // When every variant is rebuilt, the removed ones still show the options they had.
        function removedColumns() {
            const codes = new Set(s.selected.map(attribute => attribute.code));
            const columns = new Map();
            for (const row of s.plan.removed) {
                for (const code of Object.keys(ns.values(row.configurable_attribute))) {
                    if (codes.has(code) || columns.has(code)) continue;
                    const group = w.dimensions.find(item => item.dataset.code === code);
                    columns.set(code, { code, label: group?.dataset.label ?? code, options: [] });
                }
            }
            return [...columns.values()];
        }

        // One Review row: a kept or removed variant reads as it is; a new one has fields (SKU, price, quantity, image).
        function reviewRow(data, change, columns) {
            const row = rowTemplate.cloneNode(true);
            const values = ns.values(data.configurable_attribute);
            const isNew = change === 'new';
            const label = row.querySelector('[data-generation-label]');
            label.textContent = data.name ?? '';
            label.title = data.attributes ?? '';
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
            row.querySelector('[data-generation-price-text]').textContent = isNew ? '' : w.money(data.price, data.price_currency ?? s.currency);
            const qtyText = row.querySelector('[data-generation-qty-text]');
            if (qtyText) qtyText.textContent = isNew ? '' : w.number(data.qty) || '—';
            const still = row.querySelector('[data-generation-still]');
            const media = row.querySelector('[data-generation-media]');
            if (!isNew || !media) {
                media?.remove();
                still.hidden = false;
                ns.image(still.querySelector('img'), data.thumbnail_image);
            }
            if (!isNew) return row;
            const heading = data.name || data.attributes;
            for (const name of w.rowFields) {
                const input = row.querySelector('[data-generation-value="' + name + '"]');
                input.hidden = false;
                input.value = name === 'sku' ? data.sku : ns.plain(data[name]) || data[name] || '';
                input.setAttribute('aria-label', input.dataset.label.replace('%1', () => heading));
            }
            if (data.quantity_per_source) {
                row.querySelector('[data-generation-source-quantities]').replaceChildren(...data.quantity_per_source.map(w.sourceRow));
            }
            if (media) w.bindRowImage(media, data, heading);
            s.generatedViews.push(row);
            return row;
        }

        function renderReview() {
            const { plan } = s;
            const columns = edit && plan.removed.length && !plan.kept.length
                ? [...s.selected, ...removedColumns()] : s.selected;
            ns.columns(priceHead, optionHead, columns, 'data-generation-option-column');
            s.generatedViews = [];
            rows.replaceChildren(
                ...(plan?.kept ?? []).map(row => reviewRow(row, 'kept', columns)),
                ...s.generated.map(row => reviewRow(row, 'new', columns)),
                ...(plan?.removed ?? []).map(row => reviewRow(row, 'removed', columns))
            );
            const count = field('count');
            if (edit) {
                const total = plan.kept.length + s.generated.length;
                const label = !total ? text.reviewNone : total === 1 ? text.reviewOne : text.reviewLabel;
                count.textContent = label.replace('%1', total).replace('%2', plan.kept.length)
                    .replace('%3', s.generated.length).replace('%4', plan.removed.length);
            } else {
                count.textContent = ns.count(s.generated.length, { one: text.countOne, many: text.countLabel });
            }
            const kept = field('retained');
            kept.textContent = edit ? (plan.removed.length ? text.removedLabel : '')
                : text.retainedLabel.replace('%1', retained.length);
            kept.hidden = edit ? !plan.removed.length : !retained.length;
        }

        // The new variants with what Review's fields say now.
        function readRows() {
            return s.generated.map((row, index) => {
                const fields = s.generatedViews[index];
                if (!fields) return row;
                const current = {
                    ...row,
                    ...Object.fromEntries(w.rowFields.map(name => [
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

        function applyVariations(attributeSet = config.attributeSet) {
            if (config.conversionProof && [...new FormData(form).keys()].some(name => name.startsWith('product[options]['))) {
                w.message(text.optionsError);
                return;
            }
            if (!w.checkImages()) return;
            const matrix = readRows();
            // A new SKU may not repeat the product's, another new one's or one of a current variant (kept or removed).
            const taken = [w.productValue('sku'), ...retained.map(row => row.sku), ...s.current.filter(w.isSaved).map(row => row.sku)];
            const skus = new Set(taken.map(sku => String(sku ?? '').toLowerCase()));
            for (const [index, row] of matrix.entries()) {
                const sku = row.sku.trim().toLowerCase();
                const invalid = !sku || row.sku !== row.sku.trim() || [...row.sku].length > config.skuLimit;
                if (invalid || skus.has(sku)) {
                    w.message(invalid ? text.invalidSkuError : text.skuError);
                    s.generatedViews[index].querySelector('[data-generation-value="sku"]').focus();
                    return;
                }
                skus.add(sku);
            }
            if (s.generatedViews.flatMap(row => [...row.querySelectorAll('input')]).some(input => !input.reportValidity())) return;
            const hasImages = w.applyImages(matrix);
            const { selected, plan } = s;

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
                w.message(expansion ? text.expansionConflict : text.applyError);
                return;
            }
            s.applied = {
                rows: matrix, selected, defaults: s.defaults, imageAttribute: s.imageAttribute,
                images: new Map(s.images), imagesByOption: new Map(s.imagesByOption),
                sharedSet: s.sharedSet,
            };
            w.updateButton();
            dialog.close();
        }

        // Edit: options outside the product's attribute set. Review asks which attribute set gets them, as Magento's
        // "Choose Affected Attribute Set" does on Save, and posts what Magento posts.
        const outsideChosen = () => w.attributeChoices.filter(input => input.checked && input.hasAttribute('data-outside'));
        const setMode = () => setModes.find(radio => radio.checked)?.value ?? 'current';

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
            const response = await w.request(edit.createSetUrl, body, {
                timeout: 0, redirect: 'follow', headers: { Accept: 'application/json' },
            });
            const result = await response.json();
            const id = Number(result?.id);
            if (!response.ok || result?.error || !Number.isInteger(id) || id < 1) {
                // An inert template: a detached element would still load the markup's images and run their handlers.
                const messages = document.createElement('template');
                messages.innerHTML = String(result?.messages ?? '');
                throw new Error(messages.content.textContent.trim() || text.applyError);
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
                setExisting.setCustomValidity(setExisting.value ? '' : text.setRequired);
                if (!setExisting.reportValidity()) return;
                applyVariations(Number(setExisting.value));
                return;
            }
            if (mode !== 'new') {
                applyVariations();
                return;
            }
            const name = setName.value.trim();
            setName.setCustomValidity(name ? '' : text.setNameRequired);
            if (!setName.reportValidity()) return;
            buttons.apply.disabled = true;
            try {
                applyVariations(await createSet(name));
            } catch (problem) {
                setName.setCustomValidity(problem.message);
                setName.reportValidity();
                w.message(problem.message);
            } finally {
                buttons.apply.disabled = false;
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
        buttons.preview.addEventListener('click', prepareReview);
        buttons.apply.addEventListener('click', applyWithSet);
    };
})();
