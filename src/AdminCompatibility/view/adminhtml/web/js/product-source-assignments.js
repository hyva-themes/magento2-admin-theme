/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    function identity(element, name, code, enabled, labels) {
        element.querySelector('[data-source-name]').textContent = name;
        element.querySelector('[data-source-code]').textContent = code;
        const badge = element.querySelector('[data-source-enabled]');
        badge.textContent = enabled ? labels.enabled : labels.disabled;
        badge.dataset.enabled = String(enabled);
    }

    function createSourcePicker(root, config, labels, { isAssigned, select }) {
        const dialog = root.querySelector('[data-source-picker]');
        const template = root.querySelector('[data-product-source-picker-result]');
        const search = dialog.querySelector('[data-source-picker-search]');
        const status = dialog.querySelector('[data-source-picker-status]');
        const results = dialog.querySelector('[data-source-picker-results]');
        const previous = dialog.querySelector('[data-source-picker-previous]');
        const next = dialog.querySelector('[data-source-picker-next]');
        const confirm = dialog.querySelector('[data-source-picker-confirm]');
        const selected = new Map();
        const pageSize = 12;
        let request, timeout, page = 1;

        function selection(item) {
            const button = template.content.firstElementChild.cloneNode(true);
            const code = item.source_code;
            const enabled = item.enabled === true || Number(item.enabled) === 1;
            identity(button, item.name, code, enabled, labels);
            button.setAttribute('aria-pressed', String(selected.has(code)));
            button.addEventListener('click', () => {
                if (selected.has(code)) selected.delete(code);
                else selected.set(code, { name: item.name, enabled, code });
                button.setAttribute('aria-pressed', String(selected.has(code)));
                confirm.disabled = selected.size === 0;
            });
            return button;
        }

        async function load() {
            request?.abort();
            request = new AbortController();
            const { signal } = request;
            status.textContent = labels.loading;
            results.replaceChildren();
            previous.disabled = next.disabled = true;
            try {
                const url = new URL(config.url, location.href);
                if (url.origin !== location.origin) throw new Error('Unexpected source listing origin.');
                url.searchParams.set('namespace', config.namespace);
                url.searchParams.set('isAjax', 'true');
                url.searchParams.set('paging[current]', page);
                url.searchParams.set('paging[pageSize]', pageSize);
                if (config.enabledOnly) url.searchParams.set('filters[enabled]', '1');
                if (search.value.trim()) url.searchParams.set('filters[name]', search.value.trim());
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    cache: 'no-store', mode: 'same-origin', redirect: 'error', signal,
                });
                const json = await response.json();
                if (signal.aborted) return;
                if (!response.ok || !Array.isArray(json.items)) throw new Error('Source listing unavailable.');
                const available = json.items.filter(item => typeof item.source_code === 'string'
                    && !isAssigned(item.source_code) && typeof item.name === 'string'
                    && (!config.enabledOnly || item.enabled === true || Number(item.enabled) === 1));
                results.append(...available.map(selection));
                status.textContent = available.length ? '' : labels.noResults;
                previous.disabled = page <= 1;
                next.disabled = page * pageSize >= Number(json.totalRecords);
            } catch {
                if (!signal.aborted) status.textContent = labels.failed;
            }
        }

        confirm.addEventListener('click', () => {
            dialog.close();
            select([...selected.values()]);
        });
        search.addEventListener('input', () => {
            clearTimeout(timeout);
            page = 1;
            timeout = setTimeout(load, 200);
        });
        search.addEventListener('keydown', event => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            clearTimeout(timeout);
            page = 1;
            load();
        });
        dialog.querySelector('[data-source-picker-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => {
            if (dialog.open) return;
            request?.abort();
            clearTimeout(timeout);
        });
        previous.addEventListener('click', () => { page--; load(); });
        next.addEventListener('click', () => { page++; load(); });

        return () => {
            clearTimeout(timeout);
            page = 1;
            search.value = '';
            selected.clear();
            confirm.disabled = true;
            dialog.showModal();
            search.focus();
            load();
        };
    }

    window.hyvaAdminInventorySourcePicker = createSourcePicker;

    for (const root of document.querySelectorAll('[data-product-source-assignments]')) {
        const recipe = JSON.parse(root.dataset.productSourceAssignments);
        const form = root.closest('form');
        if (!form) continue;

        const payload = root.querySelector('[data-source-assignments-payload]');
        const list = root.querySelector('[data-source-assignments-list]');
        const empty = root.querySelector('[data-source-assignments-empty]');
        const rowTemplate = root.querySelector('[data-product-source-row]');
        const open = root.querySelector('[data-source-picker-open]');
        const manage = form.querySelector('#product_advanced_inventory_manage_stock');
        const decimal = form.querySelector('#product_advanced_inventory_is_qty_decimal');
        const rows = new Map();
        let sequence = 0;
        const changes = () => root.dispatchEvent(new CustomEvent('product:fields-updated', { bubbles: true }));
        const pickerRow = (row, remove) => row.dispatchEvent(new CustomEvent('hyva-admin-config-rows-changed', {
            bubbles: true, detail: { row, remove },
        }));

        function sync() {
            const fragment = document.createDocumentFragment();
            [...rows.values()].forEach(({ data }, index) => {
                for (const [key, value] of Object.entries(data.values)) {
                    const control = document.createElement('input');
                    control.type = 'hidden';
                    control.name = recipe.prefix + '[' + index + '][' + key + ']';
                    control.value = value;
                    fragment.append(control);
                }
            });
            payload.replaceChildren(fragment);
            empty.hidden = rows.size > 0;
            empty.dataset.productConditionMet = String(!empty.hidden);
        }

        function refresh({ data, controls }) {
            const managing = manage ? manage.value === '1' : recipe.manageStock;
            const decimalQty = decimal ? decimal.value === '1' : recipe.decimal;
            for (const control of controls) {
                const attribute = control.dataset.sourceValue;
                control.disabled = !managing || attribute === 'notify_stock_qty'
                    && data.values.notify_stock_qty_use_default === '1';
                if (attribute === 'quantity') {
                    control.step = decimalQty ? 'any' : '1';
                    control.max = decimalQty && Number(recipe.maximum) === 99999999 ? '99999999.9999' : recipe.maximum;
                }
                if (control.type === 'checkbox') control.checked = data.values[attribute] === '1';
                else control.value = data.values[attribute];
            }
        }

        function append(data) {
            const code = data.values.source_code;
            const card = rowTemplate.content.firstElementChild.cloneNode(true);
            card.dataset.productSourceCode = code;
            identity(card, data.name, code, data.enabled, recipe.labels);
            const controls = [...card.querySelectorAll('[data-source-value]')];
            const entry = { data, controls };
            rows.set(code, entry);
            refresh(entry);
            for (const control of controls) {
                if (control.matches('[data-config-picker]')) control.id = 'product-source-status-' + (++sequence);
                control.addEventListener(control.tagName === 'SELECT' ? 'change' : 'input', () => {
                    const key = control.dataset.sourceValue;
                    data.values[key] = control.type === 'checkbox' ? String(Number(control.checked)) : control.value;
                    if (key === 'notify_stock_qty_use_default') {
                        if (control.checked) data.values.notify_stock_qty = String(recipe.defaultThreshold);
                        refresh(entry);
                    }
                    sync();
                    changes();
                });
            }
            const remove = card.querySelector('[data-source-remove]');
            remove.setAttribute('aria-label', recipe.labels.unassign.replace('%1', data.name));
            remove.addEventListener('click', () => {
                const sibling = card.nextElementSibling || card.previousElementSibling;
                rows.delete(code);
                pickerRow(card, true);
                card.remove();
                sync();
                changes();
                (sibling?.querySelector('[data-source-remove]') ?? open ?? empty).focus();
                root.dispatchEvent(new Event('input', { bubbles: true }));
            });
            list.append(card);
            pickerRow(card, false);
        }

        for (const data of recipe.rows) append(data);
        for (const field of [manage, decimal]) {
            field?.addEventListener('change', () => {
                rows.forEach(refresh);
                changes();
            });
        }
        sync();
        changes();
        if (!open) continue;

        const openPicker = createSourcePicker(root, recipe.picker, recipe.labels, {
            isAssigned: code => rows.has(code),
            select(sources) {
                for (const { name, enabled, code } of sources) {
                    const values = { source_code: code, status: recipe.status[0].value, quantity: '0' };
                    if (recipe.notification) {
                        values.notify_stock_qty = String(recipe.defaultThreshold);
                        values.notify_stock_qty_use_default = '1';
                    }
                    append({ name, enabled, values });
                }
                sync();
                changes();
                root.dispatchEvent(new Event('input', { bubbles: true }));
            },
        });
        open.hidden = false;
        open.addEventListener('click', openPicker);
    }
})();
