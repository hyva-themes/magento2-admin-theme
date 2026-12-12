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
 *
 * This file owns the wizard's context, its state, the chosen options and values, the steps and the dialog. Its parts
 * (window.hyvaAdminConfigurable.wizard, loaded before it) add the rest to the context:
 * - product-configurable-options.js: steps one and two (find, choose and create options and values)
 * - product-configurable-defaults.js: step three's price, quantity and sources
 * - product-configurable-images.js: step three's images and each new variant's image in Review
 * - product-configurable-review.js: Review, the attribute set question and Apply
 *
 * The wizard talks to the Variants table (product-configurations.js) only through events on the widget:
 * `hyva:admin-product:configurations-state` reads the variants it shows, `hyva:admin-product:generate-configurations`
 * stages the result, and the table's `product:variants-updated` and `hyva:admin-product:sources-pending` update the
 * open button.
 */
(() => {
    'use strict';

    const ns = window.hyvaAdminConfigurable;
    const { json, fill } = window.hyvaAdminUtils;
    const steps = ['options', 'values', 'bulk', 'review'];
    const isSaved = row => row.id != null && row.id !== '' && !Number(row.newProduct);

    for (const dialog of document.querySelectorAll('[data-generation-dialog]')) {
        const widget = dialog.closest('[data-product-configurations]');
        const form = widget.closest('form');
        const config = json(dialog, 'generationDialog');
        if (!config) continue;
        const field = name => dialog.querySelector('[data-generation-' + name + ']');
        const open = widget.querySelector('[data-generation-open]');
        const inventory = config.inventory;
        const expansion = config.expansion;
        const edit = config.edit;
        const retained = expansion?.retained ?? [];

        /**
         * The wizard's context, shared with its parts. `text` holds the dialog's translated labels (its data
         * attributes); `state` is everything that changes while the wizard is used:
         * - step: the step shown; selected: the options and values Next last accepted (see selection())
         * - current, order, currency (edit): the variants the table showed when the wizard opened, the order the
         *   options were chosen in, and the currency of their prices
         * - plan (edit): which current variants Review keeps, removes or rebuilds (see classify())
         * - generated, generatedViews: the new variants' rows and their Review rows
         * - defaults, groupValues, bulkSources, sourcesByOption: step three's price, quantity and sources
         * - images, imagesByOption, sharedSet, imageAttribute, rowImageViews, uploading: step three's images
         * - applied: what the last Apply staged, so that opening the wizard again starts from it
         */
        const w = {
            dialog, widget, form, config, field, open, inventory, expansion, edit, retained, isSaved,
            text: dialog.dataset,
            retainedKeys: new Set(retained.map(row => row.key)),
            rowFields: inventory ? ['sku', 'price'] : ['sku', 'price', 'qty'],
            bulkFields: inventory ? ['price'] : ['price', 'qty'],
            numberFormat: json(widget, 'numberFormat', {}),
            dimensions: [...dialog.querySelectorAll('[data-generation-dimension]')],
            attributeChoices: [...dialog.querySelectorAll('[data-generation-attribute]')],
            panels: { options: field('attributes'), values: field('choices'), bulk: field('bulk'), review: field('review') },
            buttons: {
                next: field('next'), preview: field('preview'), apply: field('apply'), back: field('back'),
                clear: field('clear'), close: field('close'), cancel: field('cancel'),
            },
            state: {
                step: 'options', selected: [], current: [], order: [], currency: '', plan: null,
                generated: [], generatedViews: [], defaults: {}, groupValues: {}, bulkSources: new Map(),
                sourcesByOption: new Map(), images: new Map(), imagesByOption: new Map(), sharedSet: undefined,
                imageAttribute: '', rowImageViews: [], uploading: false, applied: null,
            },
        };
        const s = w.state;
        const { panels, buttons, text, dimensions, attributeChoices } = w;
        const error = field('error');
        const createLabel = open.textContent.trim();

        Object.assign(w, {
            message(value = '') {
                error.textContent = value;
                error.hidden = !value;
            },
            productValue: name => form.elements.namedItem('product[' + name + ']')?.value ?? '',
            // New variations weigh what the product weighs, as in Magento's wizard; without a weight they are virtual.
            productWeight() {
                const input = form.elements.namedItem('product[weight]');
                return input instanceof HTMLInputElement && !input.disabled ? input.value : '';
            },
            /*
             * POSTs to an admin URL of this site, as an AJAX request unless `ajax` is false. Magento's endpoints the
             * wizard calls answer JSON, or (the attribute save) a page reached by a redirect.
             */
            request(url, body, { timeout = 20000, redirect = 'error', ajax = true, headers = {} } = {}) {
                const endpoint = new URL(url, location.href);
                if (endpoint.origin !== location.origin || endpoint.username || endpoint.password) throw new Error();
                return fetch(endpoint, {
                    method: 'POST', body, mode: 'same-origin', credentials: 'same-origin', redirect,
                    headers: { ...(ajax ? { 'X-Requested-With': 'XMLHttpRequest' } : {}), ...headers },
                    ...(timeout ? { signal: AbortSignal.timeout(timeout) } : {}),
                });
            },
            number: (value, options) => ns.number(value, w.numberFormat.locale, options),
            money(value, symbol = s.currency) {
                const amount = w.number(value, { minimumFractionDigits: 2 });
                return amount ? symbol + amount : '—';
            },
            showStep,
            chosenAttributes,
            showChosenDimensions,
            selection,
            combinations,
            variantsOf,
            variantKey,
            classify,
            checkSelection,
            updateButton,
        });

        function updateButton() {
            if (!edit) open.textContent = s.applied ? open.dataset.editLabel : createLabel;
            open.disabled = w.productValue('attribute_set_id') !== String(config.attributeSet)
                || widget.hasAttribute('data-sources-pending')
                || !edit && !expansion && !s.applied && widget.dataset.hasVariants === '1';
        }

        // Four steps: Options, Values, Price (quantity, sources, images), Review.
        function showStep(name) {
            s.step = name;
            const index = steps.indexOf(name);
            for (const [step, panel] of Object.entries(panels)) panel.hidden = step !== name;
            buttons.next.hidden = !['options', 'values'].includes(name);
            buttons.preview.hidden = name !== 'bulk';
            buttons.apply.hidden = name !== 'review';
            buttons.back.disabled = name === 'options' || s.uploading;
            buttons.clear.hidden = edit || name !== 'options' || !s.applied;
            const stepText = field('step');
            stepText.textContent = fill(stepText.dataset.label, index + 1, steps.length);
            for (const label of dialog.querySelectorAll('[data-generation-step-label]')) {
                const position = steps.indexOf(label.dataset.generationStepLabel);
                if (position === index) label.setAttribute('aria-current', 'step');
                else label.removeAttribute('aria-current');
                label.toggleAttribute('data-done', position < index);
            }
            w.message();
            for (const panel of Object.values(panels)) panel.scrollTop = 0;
            if (name === 'review') {
                w.refreshSetPanel();
                field('count').focus();
            } else if (name === 'bulk') {
                field('bulk-lead').textContent = w.bulkText();
                w.renderGroupedDefaults();
                w.renderImageOptions();
                [...panels.bulk.querySelectorAll('input, select')].find(input => !input.disabled && input.checkVisibility())?.focus();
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

        // The chosen options with their chosen values, in the order Magento's wizard keeps: the options already in use
        // first, then the others in the order they were chosen.
        function selection() {
            const chosen = chosenAttributes();
            const position = id => {
                const index = s.order.indexOf(id);
                return index === -1 ? s.order.length + dimensions.findIndex(group => group.dataset.id === id) : index;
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

        function combinations(attributes = selection()) {
            return attributes.length ? attributes.reduce((count, attribute) => count * attribute.options.length, 1) : 0;
        }

        function variantsOf(attributes) {
            return attributes.reduce((matrix, attribute) =>
                matrix.flatMap(group => attribute.options.map(option => [...group, { attribute, option }])), [[]]);
        }

        function variantKey(variant) {
            return variant.map(({ option }) => option.value).sort().join('-');
        }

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
            for (const row of s.current) {
                const values = ns.values(row.configurable_attribute);
                const match = attributes.length > 0 && Object.keys(values).sort().join(',') === codes && keys.has(ns.key(values));
                if (!isSaved(row)) {
                    if (match) pending.set(ns.key(values), row);
                } else if (match) kept.push(row);
                else removed.push(row);
            }
            const keptKeys = new Set(kept.map(row => ns.key(ns.values(row.configurable_attribute))));
            return { kept, removed, pending, keptKeys, added: attributes.length ? keys.size - keptKeys.size : 0 };
        }

        function checkSelection() {
            const empty = dimensions.find(group => !group.hidden
                && !group.querySelector('[data-generation-option]:checked'));
            if (empty) {
                w.message(text.optionEmptyError.replace('%1', () => empty.dataset.label));
                return false;
            }
            s.selected = selection();
            if (!s.selected.length) {
                w.message(text.emptyError);
                return false;
            }
            const count = combinations(s.selected);
            if (expansion && count <= retained.length) {
                w.message(text.expansionEmpty);
                return false;
            }
            const added = edit ? classify(s.selected).added : count - (expansion ? retained.length : 0);
            if (added > config.variantLimit) {
                w.message(text.limitError.replace('%1', config.variantLimit));
                return false;
            }
            if (!w.productValue('name').trim() || !w.productValue('sku').trim()) {
                w.message(text.parentError);
                return false;
            }
            return true;
        }

        // Edit: the variants the page shows now, with their pending changes, from the Variants table's script.
        function readCurrent() {
            const state = { rows: null, attributes: [] };
            widget.dispatchEvent(new CustomEvent('hyva:admin-product:configurations-state', { detail: state }));
            return state;
        }

        for (const part of Object.values(ns.wizard)) part(w);

        open.addEventListener('click', () => {
            let state = null;
            const { applied } = s;
            if (edit) {
                state = readCurrent();
                if (!Array.isArray(state.rows)) {
                    // The table holds a variant this wizard cannot account for: Magento's own wizard edits it.
                    widget.querySelector('[data-configurations-open]')?.click();
                    return;
                }
                // After an Apply the table shows its result; the variants it removed still count as removed.
                const shown = new Set(state.rows.filter(isSaved).map(row => String(row.id)));
                s.current = [
                    ...state.rows,
                    ...(applied ? s.current.filter(row => isSaved(row) && !shown.has(String(row.id))) : []),
                ];
                s.currency = s.current.find(row => typeof row.price_currency === 'string')?.price_currency ?? '';
            }
            s.generated = applied?.rows ?? [];
            const first = s.current.find(isSaved);
            s.defaults = applied?.defaults ?? {
                price: edit ? ns.plain(first?.price) : w.productValue('price'),
                qty: edit ? ns.plain(first?.qty) : '',
                modes: {},
            };
            let previous = new Map(applied?.selected.map(({ id, options }) => [id, options.map(option => option.value)]));
            s.order = applied ? applied.selected.map(({ id }) => id) : [];
            if (edit && !applied) {
                // The options of the current variants, in the order the page posts them, with the values they use.
                const known = new Set(attributeChoices.map(input => input.value));
                const ids = state.attributes.map(String).filter(id => known.has(id));
                s.order = ids.length ? ids : attributeChoices.filter(input => input.hasAttribute('data-current')).map(input => input.value);
                previous = new Map(s.order.map(id => {
                    const code = dimensions.find(group => group.dataset.id === id)?.dataset.code;
                    return [id, [...new Set(s.current.map(row => ns.values(row.configurable_attribute)[code])
                        .filter(value => value != null).map(String))]];
                }));
            }
            for (const input of attributeChoices) input.checked = input.disabled || previous.has(input.value);
            showChosenDimensions();
            for (const group of dimensions) w.resetDimension(group, previous.get(group.dataset.id) ?? []);
            const name = w.productValue('name').trim();
            const count = edit ? s.current.length : retained.length;
            const kept = count ? ns.count(count, { one: text.variantOne, many: text.variantMany }) : '';
            field('description').textContent = name && kept
                ? text.description.replace('%1', () => name).replace('%2', kept) : name || kept;
            s.selected = selection();
            w.updateCounts();
            w.resetDefaults();
            w.resetImages(applied);
            w.resetReview();
            dialog.showModal();
            showStep('options');
        });
        buttons.next.addEventListener('click', () => {
            if (s.step === 'options') {
                if (!chosenAttributes().size) {
                    w.message(text.attributesError);
                    attributeChoices[0]?.focus();
                    return;
                }
                showStep('values');
                return;
            }
            if (!checkSelection()) return;
            showStep('bulk');
        });
        buttons.back.addEventListener('click', () => {
            if (s.step === 'review') s.generated = w.readRows();
            showStep(steps[Math.max(0, steps.indexOf(s.step) - 1)]);
        });
        buttons.clear.addEventListener('click', () => {
            if (w.stage({}, 0)) dialog.close();
            else w.message(text.applyError);
        });
        buttons.close.addEventListener('click', () => dialog.close());
        buttons.cancel.addEventListener('click', () => { if (!s.uploading) dialog.close(); });
        dialog.addEventListener('cancel', event => { if (s.uploading) event.preventDefault(); });
        dialog.addEventListener('close', () => open.focus({ preventScroll: true }));
        ns.isolate(dialog, 'input:not([data-generation-new-value])');
        widget.addEventListener('product:variants-updated', () => {
            s.applied = null;
            updateButton();
        });
        widget.addEventListener('hyva:admin-product:sources-pending', updateButton);
        form.addEventListener('product:attribute-set-updated', updateButton);
        updateButton();
    }
})();
