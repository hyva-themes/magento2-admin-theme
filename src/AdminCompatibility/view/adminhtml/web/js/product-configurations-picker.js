/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * "Add Products Manually" and a row's "Choose another product" (a part of product-configurations.js): existing
 * products with a value for every configurable option, chosen in the shared product selector (product-selector.js,
 * loaded on first use), join the table as variants, or take a variant's place.
 */
(() => {
    'use strict';

    const ns = window.hyvaAdminConfigurable;
    const selectorUrl = document.currentScript?.src ? new URL('product-selector.js', document.currentScript.src) : null;

    ns.table.picker = t => {
        const { rows, picker, pickerOpen, pickerConfig, attributeCodes, summary, state: s } = t;
        if (!picker) return;
        let replacing;
        let trigger = pickerOpen;

        function currentKeys() {
            return new Set(t.visibleRows().filter(row => row !== replacing)
                .map(row => t.variationKey(ns.values(row.dataset.variationAttributes))));
        }

        // A product the selector lists, as a matrix row; null when it lacks a valid value for an option.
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
            const edit = window.hyvaAdminUtils.webUrl(item.thumbnail_link, location.origin);
            if (edit?.origin === location.origin && edit.pathname.includes('/catalog/product/edit/')) {
                t.variantLinks.set(String(id), edit.href);
            }
            return {
                key: t.variationKey(fields),
                row: {
                    id, name: item.name, sku: item.sku, status: item.status, qty: item.qty,
                    price: item.price_number, price_string: item.price, weight: item.weight,
                    price_currency: item.price_currency, thumbnail_image: item.thumbnail_src,
                    attributes, canEdit: 0, newProduct: 0,
                    variationKey: ns.key(fields),
                    configurable_attribute: JSON.stringify(fields),
                },
            };
        }

        function staged() {
            t.refreshRows();
            t.showSummary(true, t.visibleRows().length);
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
            const matching = row && ns.values(row.dataset.variationAttributes);
            const occupied = currentKeys();
            const params = new URLSearchParams({ 'sorting[field]': 'entity_id', 'sorting[direction]': 'asc' });
            const excluded = t.visibleRows().filter(item => item.dataset.variationId)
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
                include: item => Boolean(candidate(item)) && (!matching || keyOf(item) === t.variationKey(matching)),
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
                    s.removed.delete(String(variant.id));
                } else {
                    s.added.set(variant.id, variant);
                    rows.append(t.renderVariation(variant));
                }
            }
            staged();
            trigger?.focus({ preventScroll: true });
        }

        function replaceVariant(variant) {
            const id = Number(replacing.dataset.variationId);
            const pending = s.added.get(id);
            let row = rows.querySelector('[data-variation-id="' + variant.id + '"]');
            if (row) {
                s.removed.delete(String(variant.id));
            } else {
                variant.replaces = pending ? pending.replaces : id;
                s.added.set(variant.id, variant);
                row = t.renderVariation(variant);
                replacing.after(row);
            }
            if (pending) {
                s.statuses.delete(String(id));
                s.added.delete(id);
                replacing.remove();
            } else {
                s.removed.add(String(id));
            }
            staged();
            trigger = row.querySelector('[data-variation-more]');
            trigger?.focus({ preventScroll: true });
        }

        pickerOpen.addEventListener('click', () => openPicker(pickerOpen));
        rows.addEventListener('click', event => {
            const button = event.target.closest('[data-variation-replace]');
            if (pickerOpen.hidden || !button || button.disabled) return;
            openPicker(t.closeMenu(button), button.closest('[data-variation-id]'));
        });
    };
})();
