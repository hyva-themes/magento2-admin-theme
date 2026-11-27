/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const panel = document.querySelector('[data-shipment-packaging]');
    const trigger = panel?.querySelector('[data-packaging-open]');
    const dialog = document.querySelector('[data-packaging-dialog]');
    const returnUrl = dialog?.dataset.packagingReturnUrl;
    const draft = returnUrl ? document.querySelector('[data-sales-draft="shipment"]') : null;
    const draftLabel = draft?.querySelector('[data-draft-package-label]');
    if (!dialog || (!trigger && !draftLabel)) return;
    const form = dialog.querySelector('[data-packaging-form]');
    const list = dialog.querySelector('[data-package-list]');
    const template = dialog.querySelector('[data-package-template]');
    const error = dialog.querySelector('[data-packaging-error]');
    const submit = form.querySelector('button[type="submit"]');
    const config = JSON.parse(form.dataset.packagingConfig);
    const messages = JSON.parse(form.dataset.packagingMessages);
    const items = Object.entries(config.items);
    let targets = Object.fromEntries(items.map(([id, item]) => [id, item.qty]));
    let draftData = null;
    let opener = trigger;
    let pending = false;
    let locked = false;

    const param = (pack, key) => pack.querySelector(`[data-package-param="${key}"]`);
    const value = (pack, key) => param(pack, key)?.value ?? '';
    const quantity = row => row.querySelector('[data-package-qty]');
    const customs = row => row.querySelector('[data-package-customs]');

    function showError(message) {
        error.textContent = message;
        error.hidden = false;
    }

    function draftError(message) {
        draft?.dispatchEvent(new CustomEvent('hyva:admin-shipment:package-error', { detail: message }));
    }

    function updateDimensions(pack) {
        const container = value(pack, 'container');
        const fixed = config.customizable.length > 0 && !config.customizable.includes(container);
        const size = param(pack, 'size');
        const girth = param(pack, 'girth');
        const enabled = input => !fixed && (input !== girth || config.girthContainers.includes(container));
        if (size) {
            size.disabled = !config.sizeContainers.includes(container);
            if (size.disabled) size.value = '';
            else if (!size.value) size.selectedIndex = 0;
        }
        const dimensions = Array.from(pack.querySelectorAll('[data-package-dimension]'));
        const required = config.requiresDimensions || dimensions.some(input => enabled(input) && input.value !== '');
        for (const input of dimensions) {
            input.disabled = !enabled(input);
            input.required = !input.disabled && required;
            if (input.disabled) input.value = '';
        }
        const other = param(pack, 'content_type_other');
        if (other) {
            const enabled = value(pack, 'content_type') === 'OTHER';
            other.disabled = !enabled;
            other.closest('[data-package-other-label]').hidden = !enabled;
            if (!enabled) other.value = '';
        }
        for (const input of [param(pack, 'weight'), ...dimensions]) {
            input.setCustomValidity(input.value !== '' && Number(input.value) <= 0 ? messages.positive : '');
        }
    }

    function recalculate(pack) {
        let weight = 0;
        let customsValue = 0;
        for (const row of pack.querySelectorAll('[data-package-item]')) {
            const qty = Number(quantity(row).value) || 0;
            weight += (Number(config.items[row.dataset.packageItem].weight) || 0) * qty;
            customsValue += (Number(customs(row).value) || 0) * qty;
        }
        param(pack, 'weight').value = weight ? String(Number(weight.toFixed(4))) : '';
        param(pack, 'customs_value').value = customsValue ? customsValue.toFixed(2) : '';
        updateDimensions(pack);
    }

    function renumber() {
        Array.from(list.children).forEach((pack, index) => {
            pack.querySelector('[data-package-number]').textContent = messages.number.replace('%1', () => index + 1);
            pack.querySelector('[data-package-remove]').disabled = list.children.length === 1;
        });
    }

    function addPackage() {
        const pack = template.content.firstElementChild.cloneNode(true);
        if (draft) {
            for (const row of pack.querySelectorAll('[data-package-item]')) {
                const qty = targets[row.dataset.packageItem];
                if (!qty) {
                    row.remove();
                    continue;
                }
                quantity(row).max = qty;
                row.querySelector('[data-package-target-qty]').textContent = messages.selected.replace('%1', () => qty);
            }
        }
        list.append(pack);
        updateDimensions(pack);
        renumber();
        return pack;
    }

    function fillRemaining(pack) {
        for (const row of pack.querySelectorAll('[data-package-item]')) {
            const id = row.dataset.packageItem;
            const elsewhere = Array.from(list.children).filter(other => other !== pack)
                .map(other => Number(quantity(other.querySelector(`[data-package-item="${id}"]`)).value) || 0)
                .reduce((sum, qty) => sum + qty, 0);
            quantity(row).value = String(Number(Math.max(0, targets[id] - elsewhere).toFixed(8)));
        }
        recalculate(pack);
    }

    function recoverPackages() {
        const packages = config.recoveredPackages ?? [];
        const totals = {};
        for (const { items } of packages) {
            for (const [id, item] of Object.entries(items)) totals[id] = (totals[id] ?? 0) + Number(item.qty);
        }
        const restoreItems = Object.keys(totals).every(id => Object.hasOwn(targets, id))
            && Object.entries(targets).every(([id, qty]) => Math.abs(qty - (totals[id] ?? 0)) < 0.00000001);

        for (const { params, items } of packages) {
            const pack = addPackage();
            const set = (key, value) => {
                const input = param(pack, key);
                if (input && !input.disabled && value !== undefined
                    && (!(input instanceof HTMLSelectElement) || [...input.options].some(option => option.value === value))
                ) input.value = value;
            };
            set('container', params.container);
            set('content_type', params.content_type);
            updateDimensions(pack);
            for (const name of ['size', 'length', 'width', 'height', 'girth', 'delivery_confirmation', 'content_type_other']) {
                set(name, params[name]);
            }
            const units = config.unitPairs.findIndex(([weight, dimension]) =>
                weight === params.weight_units && dimension === params.dimension_units);
            if (units !== -1) pack.querySelector('[data-package-units]').value = String(units);

            if (restoreItems) {
                for (const row of pack.querySelectorAll('[data-package-item]')) {
                    const item = items[row.dataset.packageItem];
                    if (!item) continue;
                    quantity(row).value = item.qty;
                    customs(row).value = item.customs_value;
                }
                recalculate(pack);
                set('weight', params.weight);
                set('customs_value', params.customs_value);
            }
            updateDimensions(pack);
        }
        if (!list.children.length) addPackage();
    }

    function payload() {
        const totals = Object.fromEntries(items.map(([id]) => [id, 0]));
        const data = new URLSearchParams(draftData ?? new FormData(form));
        if (config.retry?.length) data.set(...config.retry);
        const packages = Array.from(list.children);
        for (const [index, pack] of packages.entries()) {
            const prefix = `packages[${index + 1}]`;
            const [weightUnits, dimensionUnits] = config.unitPairs[Number(pack.querySelector('[data-package-units]').value)];
            const params = {
                container: value(pack, 'container'), weight: Number(value(pack, 'weight')),
                customs_value: Number(value(pack, 'customs_value')) || 0,
                length: value(pack, 'length'), width: value(pack, 'width'), height: value(pack, 'height'),
                weight_units: weightUnits, dimension_units: dimensionUnits,
                content_type: value(pack, 'content_type'), content_type_other: value(pack, 'content_type_other'),
            };
            if (param(pack, 'delivery_confirmation')) params.delivery_confirmation = value(pack, 'delivery_confirmation');
            const size = value(pack, 'size');
            const girth = value(pack, 'girth');
            if (size) params.size = size;
            if (girth) {
                params.girth = girth;
                params.girth_dimension_units = dimensionUnits;
            }
            for (const [key, val] of Object.entries(params)) data.append(`${prefix}[params][${key}]`, val);

            let hasItems = false;
            for (const row of pack.querySelectorAll('[data-package-item]')) {
                const qty = Number(quantity(row).value);
                if (qty === 0) continue;
                const id = row.dataset.packageItem;
                const { name, price, weight, product_id, order_item_id } = config.items[id];
                const packed = { qty, customs_value: Number(customs(row).value) || 0, name, price, weight, product_id, order_item_id };
                for (const [key, val] of Object.entries(packed)) data.append(`${prefix}[items][${id}][${key}]`, val);
                totals[id] += qty;
                hasItems = true;
            }
            if (!hasItems) return showError(messages.empty);
        }
        const mismatch = items.find(([id]) => Math.abs(totals[id] - targets[id]) > 0.00000001);
        if (mismatch) return showError(messages.quantity.replace('%1', () => mismatch[1].name));
        if (config.inputLimit > 0 && data.size > config.inputLimit) return showError(messages.limit);
        return data;
    }

    trigger?.addEventListener('click', () => {
        if (!list.children.length) addPackage();
        dialog.showModal();
    });
    draft?.addEventListener('hyva:admin-shipment:pack', ({ detail }) => {
        if (locked || dialog.open) return;
        const data = new URLSearchParams(new FormData(draft));
        const selected = {};
        for (const [id, item] of items) {
            const qty = Number(data.getAll(`shipment[items][${id}]`).at(-1));
            if (!Number.isFinite(qty) || qty < 0 || qty > item.qty || (!item.decimal && !Number.isInteger(qty))) {
                draftError(messages.maximum.replace('%1', () => item.name).replace('%2', () => item.qty));
                draft.elements.namedItem(`shipment[items][${id}]`)?.focus?.();
                return;
            }
            selected[id] = qty;
        }
        draftData = data;
        targets = selected;
        opener = detail.trigger;
        error.hidden = true;
        draftError('');
        list.replaceChildren();
        recoverPackages();
        dialog.showModal();
    });
    dialog.addEventListener('cancel', event => {
        if (pending) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        if (draftLabel && !locked) draftLabel.checked = false;
        const focus = locked && draft ? draft.querySelector('[data-draft-error]') : opener;
        focus?.focus({ preventScroll: true });
    });

    form.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button || pending) return;
        const pack = button.closest('[data-package]');
        if (button.matches('[data-packaging-close]')) dialog.close();
        if (button.matches('[data-package-add]')) addPackage().querySelector('[data-pack-remaining]').focus();
        if (button.matches('[data-package-remove]')) {
            pack.remove();
            renumber();
            form.querySelector('[data-package-add]').focus();
        }
        if (button.matches('[data-pack-remaining]')) fillRemaining(pack);
    });
    form.addEventListener('input', event => {
        const pack = event.target.closest('[data-package]');
        if (!pack) return;
        if (event.target.matches('[data-package-qty], [data-package-customs]')) recalculate(pack);
        else updateDimensions(pack);
        if (!locked) error.hidden = true;
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (locked || !dialog.open) return;
        if (event.submitter !== submit) return;
        for (const pack of list.children) updateDimensions(pack);
        if (!form.reportValidity()) return;

        error.hidden = true;
        const data = payload();
        if (!data) return;
        pending = locked = submit.disabled = true;
        draft?.dispatchEvent(new Event('hyva:admin-shipment:package-submitted'));
        form.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: data, mode: 'same-origin', redirect: 'error',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok || !response.headers.get('Content-Type')?.includes('application/json')) throw new Error();
            const result = await response.json();
            if (draft && typeof result.retryUrl === 'string') {
                const retry = new URL(result.retryUrl, location.href);
                if (retry.origin !== location.origin) throw new Error();
                location.assign(retry.href);
                return;
            }
            if (result.ok === true && !result.error) {
                if (returnUrl) location.assign(returnUrl);
                else location.reload();
                return;
            }
            if (!result.error || typeof result.message !== 'string') throw new Error();
            showError(`${result.message} ${messages.uncertain}`);
        } catch {
            showError(messages.uncertain);
        } finally {
            pending = false;
            form.removeAttribute('aria-busy');
            if (!error.hidden) draftError(error.textContent);
        }
    });
    if (trigger) trigger.hidden = false;
    if (draftLabel) {
        draftLabel.disabled = false;
        draftLabel.closest('[data-draft-package-option]').hidden = false;
    }
})();
