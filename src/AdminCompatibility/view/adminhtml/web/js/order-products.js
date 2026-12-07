/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const editor = document.querySelector('[data-order-products]');
    if (!editor) return;

    const status = editor.querySelector('[data-order-products-status]');
    const formSelector = '[data-order-product-operation]';
    const activitySelector = '[data-order-customer-activity]';
    const couponSelector = '[data-order-coupon]';
    const couponInput = 'input[type="text"][name="coupon_code"], input[type="text"][name="giftcard_code"]';
    const quantitySelector = '[data-order-item] [data-order-quantity]';
    const currencyForm = editor.querySelector('[data-order-currency]');
    const currencySelect = currencyForm?.elements.namedItem('currency_id');
    const batchSelection = editor.querySelector('[data-order-selection]');
    const selectionForm = batchSelection?.querySelector('[data-order-selection-form]');
    const selectionList = batchSelection?.querySelector('[data-order-selection-list]');
    const selectionRow = batchSelection?.querySelector('[data-order-selection-row]');
    const selectionTitle = batchSelection?.querySelector('[data-order-selection-title]');
    const configuredSelector = '[data-order-configure-selection]';
    const picked = new Map();
    let pending = false;

    const edited = input => Number(input.value) !== Number(input.defaultValue);
    const quantityInputs = () => [...editor.querySelectorAll(quantitySelector)];
    const itemFor = input => input.closest('[data-order-item]').dataset.orderItem;

    const setQuantityButton = () => {
        const button = editor.querySelector('[data-order-quantity-batch] button[type="submit"]');
        if (button) button.disabled = pending || !quantityInputs().some(edited);
    };

    const setControls = () => {
        for (const button of document.querySelectorAll(formSelector + ' button[type="submit"]')) {
            button.disabled = pending || Boolean(currencySelect && button.form === currencyForm
                && currencySelect.value === currencyForm.dataset.orderCurrency)
                || (button.form === selectionForm && (!picked.size || [...picked.values()].some(row => row.review)))
                || picked.has(button.form.dataset.orderProductId);
        }
        for (const input of quantityInputs()) input.disabled = pending;
        if (batchSelection) {
            for (const input of document.querySelectorAll('[data-order-select-product]')) {
                input.disabled = pending;
            }
            for (const input of selectionList.querySelectorAll('input, button')) {
                input.disabled = pending || input.hidden;
            }
            for (const link of document.querySelectorAll(configuredSelector)) {
                if (pending) link.setAttribute('aria-disabled', 'true');
                else link.removeAttribute('aria-disabled');
            }
        }
        setQuantityButton();
    };

    function announce(message, error = false) {
        status.textContent = message;
        status.classList.toggle('text-danger', error);
        status.classList.toggle('text-muted', !error);
    }

    function syncGridSelection() {
        for (const checkbox of document.querySelectorAll('[data-order-select-product]')) {
            const row = picked.get(checkbox.form.dataset.orderProductId);
            checkbox.checked = Boolean(row);
            if (row) checkbox.form.elements.namedItem('qty').value = row.qty;
        }
        for (const badge of document.querySelectorAll('[data-order-configured-selection]')) {
            badge.hidden = !picked.has(badge.dataset.orderConfiguredSelection);
        }
    }

    function renderSelection() {
        const rows = [];
        for (const [id, row] of picked) {
            const node = selectionRow.content.firstElementChild.cloneNode(true);
            node.dataset.orderSelectionItem = id;
            node.querySelector('[data-order-selection-name]').textContent = row.name;
            node.querySelector('[data-order-selection-sku]').textContent = row.sku;
            node.querySelector('[data-order-selection-summary]').textContent = row.summary || '';
            node.querySelector('[data-order-selection-review]').hidden = !row.review;
            const input = node.querySelector('[data-order-selection-qty]');
            input.hidden = row.quantityEditable === false;
            input.value = row.qty;
            node.querySelector('[data-order-selection-edit]').hidden = !row.fields;
            for (const control of node.querySelectorAll('[data-label]')) {
                control.setAttribute('aria-label', control.dataset.label.replace('%1', () => row.name));
            }
            rows.push(node);
        }
        selectionList.replaceChildren(...rows);
        selectionList.hidden = !rows.length;
        batchSelection.querySelector('[data-order-selection-empty]').hidden = Boolean(rows.length);
        batchSelection.querySelector('[data-order-selection-count]').textContent = rows.length
            ? batchSelection.dataset.countLabel.replace('%1', () => String(rows.length)) : '';
        syncGridSelection();
        setControls();
    }

    function canSelect(id) {
        if (picked.has(id) || picked.size < Number(batchSelection.dataset.limit)) return true;
        announce(batchSelection.dataset.limitMessage, true);
        return false;
    }

    function editConfiguration(trigger, id) {
        const row = picked.get(id);
        editor.dispatchEvent(new CustomEvent('hyva:admin-order-selection:configure', {
            detail: { ...row, id, trigger },
        }));
    }

    function batchData() {
        const data = new FormData(selectionForm);
        data.set('revision', editor.dataset.orderBatchRevision);
        for (const [id, row] of picked) {
            const key = `items[${id}]`;
            data.set(`${key}[qty]`, row.qty);
            if (!row.fields) continue;
            data.set(`${key}[mode]`, 'configured');
            for (const [name, value] of row.fields) {
                if (['form_key', 'hyva_admin_order_quote', 'operation', 'item_id', 'qty'].includes(name)) continue;
                if (value instanceof File) {
                    data.append(`item_${id}_${name}`, value);
                    data.append(`${key}[files][]`, name);
                } else {
                    const [field] = name.split('[', 1);
                    data.append(`${key}[configuration][${field}]${name.slice(field.length)}`, value);
                }
            }
        }
        return data;
    }

    function applyBatchReceipt(response, submitted) {
        if ([409, 422].includes(response.status)) return true;
        const headers = ['X-Hyva-Admin-Batch-Added', 'X-Hyva-Admin-Batch-Review'];
        const [added, review] = headers.map(name => response.headers.get(name)?.split(',').filter(Boolean));
        if (!added || !review || new Set([...added, ...review]).size !== added.length + review.length
            || [...added, ...review].some(id => !submitted.has(id))) {
            return false;
        }
        for (const id of added) picked.delete(id);
        markBatchForReview(review);
        return true;
    }

    function markBatchForReview(ids) {
        for (const id of ids) {
            const row = picked.get(id);
            if (row) row.review = true;
        }
        renderSelection();
    }

    function confirmActivity(form) {
        const dialog = editor.querySelector('[data-order-activity-dialog]');
        if (!dialog || dialog.open) return Promise.resolve(false);
        const operation = form.elements.namedItem('operation')?.value;
        const action = operation === 'customer_activity_return' ? 'return'
            : (operation === 'customer_activity_move' ? 'move' : 'remove');
        const button = dialog.querySelector('[data-order-activity-confirm-submit]');
        dialog.querySelector('#hyva-activity-confirm-title').textContent = dialog.dataset[action + 'Title'];
        dialog.querySelector('#hyva-activity-confirm-message').textContent = form.dataset.orderActivityConfirm;
        button.textContent = dialog.dataset[action + 'Label'];
        button.toggleAttribute('data-removal', action === 'remove');
        button.className = action === 'remove' ? button.dataset.destructiveClass : button.dataset.neutralClass;
        dialog.returnValue = '';
        return new Promise(resolve => {
            dialog.addEventListener('close', () => resolve(dialog.returnValue === 'confirm'), { once: true });
            dialog.showModal();
        });
    }

    function refreshActivity(next) {
        const previous = editor.querySelector(activitySelector);
        const activity = next.querySelector(activitySelector);
        if (previous && activity) {
            activity.open = previous.open;
            for (const group of previous.querySelectorAll('[data-order-activity-group][open]')) {
                const key = CSS.escape(group.dataset.orderActivityGroup);
                const replacement = activity.querySelector(`[data-order-activity-group="${key}"]`);
                if (replacement) replacement.open = true;
            }
            previous.replaceWith(activity);
        } else if (activity) {
            status.after(activity);
        } else {
            previous?.remove();
        }
        return activity;
    }

    document.addEventListener('hyva:admin-grid:updated', () => {
        syncGridSelection();
        setControls();
    });
    if (batchSelection) {
        document.addEventListener('change', ({ target }) => {
            if (!target.matches('[data-order-select-product]') || pending) return;
            const form = target.form;
            const { orderProductId: id, orderProductName: name, orderProductSku: sku } = form.dataset;
            const qty = form.elements.namedItem('qty');
            if (!target.checked) picked.delete(id);
            else if (canSelect(id) && qty.reportValidity()) picked.set(id, { name, sku, qty: qty.value });
            renderSelection();
        });
        document.addEventListener('input', ({ target }) => {
            if (!target.matches('input[name="qty"]')) return;
            const id = target.form?.dataset.orderProductId;
            const row = picked.get(id);
            if (!row) return;
            row.qty = target.value;
            selectionList.querySelector(`[data-order-selection-item="${CSS.escape(id)}"] [data-order-selection-qty]`).value = row.qty;
        });
        selectionList.addEventListener('input', ({ target }) => {
            if (!target.matches('[data-order-selection-qty]')) return;
            const id = target.closest('[data-order-selection-item]').dataset.orderSelectionItem;
            picked.get(id).qty = target.value;
            syncGridSelection();
        });
        selectionList.addEventListener('click', ({ target }) => {
            const button = target.closest('[data-order-selection-edit], [data-order-selection-remove]');
            if (!button || pending) return;
            const item = button.closest('[data-order-selection-item]');
            const id = item.dataset.orderSelectionItem;
            if (button.matches('[data-order-selection-edit]')) {
                editConfiguration(button, id);
                return;
            }
            const adjacent = item.nextElementSibling || item.previousElementSibling;
            picked.delete(id);
            renderSelection();
            const replacement = adjacent && selectionList.querySelector(
                `[data-order-selection-item="${CSS.escape(adjacent.dataset.orderSelectionItem)}"] [data-order-selection-remove]`
            );
            (replacement || selectionTitle).focus();
        });
        document.addEventListener('click', event => {
            const link = event.target.closest(configuredSelector);
            if (!link || event.defaultPrevented || event.button || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
            const id = link.dataset.orderProductId;
            if (pending || !canSelect(id)) event.preventDefault();
            else if (picked.get(id)?.fields) {
                event.preventDefault();
                editConfiguration(link, id);
            }
        }, true);
        editor.addEventListener('hyva:admin-order-selection:configured', ({ detail }) => {
            const id = String(detail.id);
            if (pending || !canSelect(id)) return;
            const source = document.querySelector(`${configuredSelector}[data-order-product-id="${CSS.escape(id)}"]`);
            const configureUrl = detail.configureUrl || picked.get(id)?.configureUrl || source?.href;
            const { fields, name, sku, summary, quantityEditable } = detail;
            picked.set(id, { fields, name, sku, summary, quantityEditable, configureUrl, qty: fields.get('qty'), review: picked.get(id)?.review });
            renderSelection();
        });
    }
    currencySelect?.addEventListener('change', setControls);
    editor.addEventListener('input', event => {
        if (event.target.matches(couponInput)) event.target.removeAttribute('aria-invalid');
        if (event.target.matches(quantitySelector)) setQuantityButton();
    });
    document.addEventListener('submit', async event => {
        const form = event.target.closest(formSelector);
        if (!form) return;
        event.preventDefault();
        if (pending) return;
        if (form.dataset.orderActivityConfirm && !(await confirmActivity(form))) return;
        if (pending || !form.isConnected) return;

        const productBatch = form === selectionForm;
        if (productBatch && (!picked.size || [...picked.values()].some(row => row.review))) return;
        if (picked.has(form.dataset.orderProductId)) return;
        const data = productBatch ? batchData() : new URLSearchParams(new FormData(form));
        data.set('form_key', editor.dataset.formKey);
        data.set('hyva_admin_order_quote', editor.dataset.quoteToken);
        const operation = data.get('operation');
        const batchOperation = operation === 'update_quantities';
        const edits = new Map(quantityInputs().filter(edited).map(input => [
            itemFor(input), { input, previous: input.defaultValue, qty: input.value },
        ]));
        const submitted = new Set(productBatch ? picked.keys() : operation === 'update' ? [data.get('item_id')] : []);
        if (productBatch) data.set('count', String(submitted.size));
        if (batchOperation) {
            if (!edits.size) return;
            data.set('count', String(edits.size));
            for (const [id, change] of edits) {
                if (!change.input.reportValidity()) return;
                data.set(`quantities[${id}][previous]`, change.previous);
                data.set(`quantities[${id}][qty]`, change.qty);
                submitted.add(id);
            }
        }
        const currencyOperation = operation === 'set_currency';
        if (currencyOperation && (!currencySelect || currencySelect.value === currencyForm.dataset.orderCurrency)) return;
        const couponOperation = ['apply_coupon', 'remove_coupon', 'apply_gift_card', 'remove_gift_card'].includes(operation);
        const codeField = operation?.endsWith('_gift_card') ? 'giftcard_code' : 'coupon_code';
        const activityOperation = operation?.startsWith('customer_activity_');
        const moveOperation = ['customer_activity_move', 'customer_activity_return'].includes(operation);
        const itemId = CSS.escape(data.get('item_id') || '');
        pending = true;
        setControls();
        announce(editor.dataset.workingMessage);

        let composerError = '';
        let focus;
        let reloading = false;
        let batchAcknowledged = !productBatch;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: data,
                cache: 'no-store',
                mode: 'same-origin',
                redirect: 'error',
            });
            if (productBatch) {
                batchAcknowledged = applyBatchReceipt(response, submitted);
                if (!batchAcknowledged) markBatchForReview(submitted);
            }
            const result = await response.json();
            const rendered = response.ok && typeof result.message === 'string';
            if (!rendered) {
                composerError = typeof result.error === 'string' ? result.error : '';
                if ((!batchOperation && !productBatch) || !composerError) throw new Error('Rendered quote update was unavailable');
            }

            const parser = new DOMParser();
            const messages = rendered ? parser.parseFromString(result.message, 'text/html') : null;
            const error = messages?.querySelector('.message-error, .message-warning, .error');
            composerError ||= error?.textContent.trim() || '';
            if (productBatch && picked.size) {
                composerError ||= [...picked.values()].some(row => row.review)
                    ? batchSelection.dataset.reviewMessage : batchSelection.dataset.unaddedMessage;
            }
            // Magento lists SKUs it could not add in its own error grid: reload so the page shows the result.
            if ((currencyOperation || operation === 'add_by_sku') && !composerError) {
                reloading = true;
                location.reload();
                return;
            }
            const success = couponOperation ? messages?.querySelector('.message-success, .success')?.textContent.trim() : '';
            const page = await fetch(location.href, { cache: 'no-store', mode: 'same-origin', redirect: 'error' });
            if (!page.ok) throw new Error('Quote refresh failed');

            const next = parser.parseFromString(await page.text(), 'text/html').querySelector('[data-order-products]');
            if (!next || next.dataset.quoteToken !== editor.dataset.quoteToken) {
                if (productBatch) throw new Error('Order draft changed');
                reloading = true;
                location.reload();
                return;
            }
            editor.dataset.orderBatchRevision = next.dataset.orderBatchRevision;

            const selection = next.querySelector('[data-order-quote-items]');
            const unconfirmed = batchOperation ? new Set(submitted) : null;
            let quantityFocus;
            for (const input of selection.querySelectorAll(quantitySelector)) {
                const id = itemFor(input);
                const change = edits.get(id);
                if (!change) continue;
                const accepted = Number(input.defaultValue) === Number(change.qty);
                if (unconfirmed?.has(id)) {
                    if (accepted) unconfirmed.delete(id);
                    else quantityFocus ??= input;
                }
                if (input.defaultValue === change.previous && (!submitted.has(id) || composerError || unconfirmed?.has(id))) {
                    input.value = change.qty;
                }
            }
            if (unconfirmed?.size) composerError ||= editor.dataset.quantityMessage;
            for (const tiers of editor.querySelectorAll('[data-order-tier-prices][open]')) {
                const id = CSS.escape(tiers.closest('[data-order-item]').dataset.orderItem);
                const replacement = selection.querySelector(`[data-order-item="${id}"] [data-order-tier-prices]`);
                if (replacement) replacement.open = true;
            }
            editor.querySelector('[data-order-quote-items]').replaceWith(selection);
            editor.querySelector('[data-order-products-next]').replaceWith(next.querySelector('[data-order-products-next]'));
            const coupon = next.querySelector(couponSelector);
            if (coupon) editor.querySelector(couponSelector)?.replaceWith(coupon);
            const activity = refreshActivity(next);
            const remainingItem = moveOperation && selection.querySelector(`[data-order-item="${itemId}"]`);
            const remainingQty = remainingItem ? remainingItem.querySelector('input[name="qty"]') : null;
            const expectedQty = Number(form.dataset.orderActivityRemaining);
            if (moveOperation && (expectedQty ? Number(remainingQty?.defaultValue) !== expectedQty : remainingItem)) {
                composerError ||= form.dataset.orderActivityFailed;
            }
            announce(composerError || success || form.dataset.orderActivitySuccess || editor.dataset.successMessage, Boolean(composerError));
            if (currencyOperation) {
                focus = currencySelect;
            } else if (couponOperation && coupon) {
                const input = coupon.querySelector(`input[type="text"][name="${codeField}"]`);
                if (operation.startsWith('apply_') && composerError && input) {
                    input.value = data.get(codeField);
                    input.setAttribute('aria-invalid', 'true');
                }
                focus = input || coupon.querySelector('h2');
            } else if (moveOperation) {
                focus = remainingItem?.querySelector('[data-order-move] > summary') || remainingQty || selection.querySelector('h2');
            } else if (activityOperation) {
                const key = CSS.escape(data.get('activity_group'));
                const group = activity?.querySelector(`[data-order-activity-group="${key}"]`);
                const button = group?.querySelector(`[data-order-activity-item="${itemId}"] button[type="submit"]`);
                focus = (operation === 'customer_activity_add' && button) || group?.querySelector('summary')
                    || activity?.querySelector('summary') || selection.querySelector('h2');
            } else if (operation === 'set_price' || operation === 'clear_price' || operation === 'set_discount') {
                const control = operation === 'set_discount' ? '[data-order-discount]' : '[data-order-price-summary]';
                focus = selection.querySelector(`[data-order-item="${itemId}"] ${control}`) || selection.querySelector('h2');
            } else if (productBatch) {
                focus = composerError ? selectionTitle : selection.querySelector('h2');
            } else if (operation !== 'add') {
                focus = quantityFocus || selection.querySelector('h2');
            }
        } catch {
            if (!batchAcknowledged) {
                markBatchForReview(submitted);
                composerError ||= batchSelection.dataset.reviewMessage;
            }
            announce(composerError || editor.dataset.errorMessage, true);
            if (currencyOperation) focus = currencySelect;
            else if (couponOperation) focus = form.querySelector(`input[type="text"][name="${codeField}"]`);
            else if (productBatch) focus = selectionTitle;
            else if (activityOperation || batchOperation) focus = form.querySelector('button[type="submit"]');
        } finally {
            if (!reloading) {
                pending = false;
                if (currencyOperation) {
                    currencySelect.value = currencyForm.dataset.orderCurrency;
                    currencySelect.dispatchEvent(new Event('change', { bubbles: true }));
                }
                setControls();
            }
        }
        focus?.focus({ preventScroll: !(batchOperation && composerError) });
    });
    setControls();
})();
