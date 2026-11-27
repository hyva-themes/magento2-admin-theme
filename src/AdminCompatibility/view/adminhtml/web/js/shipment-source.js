/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const form = document.querySelector('[data-shipment-source]');
    if (!form) return;

    const data = JSON.parse(form.dataset.shipmentSource);
    const bundleAware = form.querySelector('[data-source-bundle-aware]');
    const select = form.querySelector('[data-source-select]');
    const algorithm = form.querySelector('[data-source-algorithm]');
    const recommend = form.querySelector('[data-source-recommend]');
    const proceed = form.querySelector('[data-source-proceed]');
    const error = form.querySelector('[data-source-error]');
    const status = form.querySelector('[data-source-status]');
    const items = data.items.map(item => {
        const row = form.querySelector(`[data-source-item="${Number(item.orderItemId)}"]`);
        return {
            ...item,
            control: row.querySelector('[data-source-quantity]'),
            availability: row.querySelector('[data-source-availability]'),
        };
    });
    let busy = false;

    function message(element, content = '') {
        element.textContent = content;
        element.hidden = !content;
    }

    const selected = item => item.sources.find(source => source.sourceCode === select.value);
    const limit = (item, source) => Math.max(0, item.isManageStock
        ? Math.min(Number(source.qtyAvailable), Number(item.qtyToShip))
        : Number(item.qtyToShip));
    const canProceed = () => !!select.value && items.some(item => !item.control.disabled && item.control.valueAsNumber > 0);

    function syncControls() {
        proceed.disabled = busy || !canProceed();
        select.disabled = busy;
        if (algorithm) algorithm.disabled = recommend.disabled = busy;
        if (busy) form.setAttribute('aria-busy', 'true');
        else form.removeAttribute('aria-busy');
    }

    function renderItems() {
        for (const item of items) {
            const source = selected(item);
            const max = source ? limit(item, source) : 0;
            item.control.disabled = !source || max === 0;
            item.control.max = max;
            item.control.value = source ? Math.min(Math.max(0, Number(source.qtyToDeduct)), max) : '';
            item.availability.replaceChildren(...item.sources.map(entry => {
                const row = document.createElement('li');
                const name = document.createElement('span');
                name.textContent = entry.sourceName;
                const qty = document.createElement('span');
                qty.className = 'tabular-nums';
                qty.textContent = entry.qtyAvailable;
                row.className = 'flex flex-wrap items-baseline gap-2 wrap-anywhere';
                row.append(name, qty);
                return row;
            }));
        }
        syncControls();
    }

    for (const item of items) {
        item.control.addEventListener('input', () => {
            const source = selected(item);
            if (source) source.qtyToDeduct = item.control.valueAsNumber || 0;
            message(error);
            syncControls();
        });
    }
    select.addEventListener('change', () => {
        message(error);
        renderItems();
    });

    async function request(url, body) {
        const response = await fetch(url, {
            method: 'POST',
            body,
            mode: 'same-origin',
            redirect: 'error',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        });
        if (!response.ok) throw new Error('Source selection request failed');
        return response.json();
    }

    function applyBundleRecommendations(result) {
        const recommendation = (id, source) => (result[id] ?? [])
            .filter(row => row.sourceCode === source).reduce((total, row) => total + Number(row.qtyToDeduct), 0);
        for (const item of items) {
            for (const source of item.sources) {
                if (item.components) {
                    const suggested = item.components.map(component => Math.floor(
                        recommendation(component.orderItemId, source.sourceCode) / Number(component.perBundle) + 1e-9
                    ));
                    source.qtyToDeduct = Math.min(limit(item, source), ...suggested);
                } else {
                    source.qtyToDeduct = Math.min(limit(item, source), recommendation(item.orderItemId, source.sourceCode));
                }
            }
        }
    }

    recommend?.addEventListener('click', async () => {
        if (busy) return;
        const params = new URLSearchParams(new FormData(form));
        const previous = select.value;
        params.set('algorithmCode', algorithm.value);
        params.set('orderId', data.order_id);
        const requested = items.flatMap(item => item.components ? item.components.map(component => ({
            orderItemId: component.orderItemId,
            sku: component.sku,
            qtyToShip: Number(item.qtyToShip) * Number(component.perBundle),
        })) : [item]);
        requested.forEach((item, index) => {
            params.set(`requestData[${index}][orderItem]`, item.orderItemId);
            params.set(`requestData[${index}][sku]`, item.sku);
            params.set(`requestData[${index}][qty]`, item.qtyToShip);
        });
        busy = true;
        syncControls();
        message(error);
        message(status);
        try {
            const result = await request(form.dataset.recommendUrl, params);
            if (!Array.isArray(result.sourceCodes) || (!bundleAware && !items.every(item => Array.isArray(result[item.orderItemId])))) {
                throw new Error('Source selection response is incomplete');
            }
            if (bundleAware) {
                applyBundleRecommendations(result);
            } else {
                items.forEach(item => { item.sources = result[item.orderItemId]; });
                select.replaceChildren(select.options[0], ...result.sourceCodes.map(source => new Option(source.label, source.value)));
                select.value = result.sourceCodes.length === 1 ? result.sourceCodes[0].value : previous;
                if (select.selectedIndex < 0) select.selectedIndex = 0;
            }
            select.dispatchEvent(new Event('change', { bubbles: true }));
            message(status, form.dataset.recommendSuccess);
        } catch {
            message(error, form.dataset.recommendError);
        } finally {
            busy = false;
            syncControls();
        }
    });

    function payload() {
        const params = new URLSearchParams(new FormData(form));
        const submitted = bundleAware ? items.filter(item => selected(item) && item.control.valueAsNumber > 0) : items;
        submitted.forEach((item, index) => {
            const name = `items[${index}]`;
            for (const key of ['orderItemId', 'sku', 'product', 'qtyToShip', 'isManageStock']) {
                params.set(`${name}[${key}]`, key === 'isManageStock' ? Number(item[key]) : item[key]);
            }
            const sources = bundleAware ? [selected(item)] : item.sources;
            sources.forEach((source, sourceIndex) => {
                const sourceName = `${name}[sources][${sourceIndex}]`;
                for (const key of ['sourceCode', 'sourceName', 'qtyAvailable', 'qtyToDeduct']) {
                    const value = key === 'qtyToDeduct' && selected(item) === source
                        ? (item.control.valueAsNumber || 0) : source[key];
                    params.set(`${sourceName}[${key}]`, value);
                }
            });
        });
        return params;
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || !canProceed() || !form.reportValidity()) return;
        const params = payload();
        const inputLimit = Number(form.dataset.inputLimit);
        if (inputLimit > 0 && params.size > inputLimit) {
            message(error, form.dataset.inputLimitError);
            return;
        }
        busy = true;
        syncControls();
        message(error);
        try {
            const result = await request(form.dataset.validateUrl, params);
            if (result.error !== false) {
                message(error, Array.isArray(result.messages) ? result.messages.join(' ') : form.dataset.error);
            } else {
                const controls = document.createDocumentFragment();
                for (const [name, value] of params) {
                    if (!name.startsWith('items[')) continue;
                    const input = document.createElement('input');
                    Object.assign(input, { type: 'hidden', name, value });
                    controls.append(input);
                }
                form.append(controls);
                select.disabled = false;
                HTMLFormElement.prototype.submit.call(form);
                return;
            }
        } catch {
            message(error, form.dataset.error);
        }
        busy = false;
        syncControls();
    });

    addEventListener('pageshow', event => {
        if (!event.persisted) return;
        form.querySelectorAll('input[type="hidden"][name^="items["]').forEach(input => input.remove());
        busy = false;
        renderItems();
    });
    renderItems();
})();
