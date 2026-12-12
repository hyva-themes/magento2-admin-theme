/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Adobe Commerce Visual Merchandiser in the native category editor (category/merchandiser.phtml).
 *
 * Every order change goes to Magento's merchandiser/position/save under the page's position cache key, then the list
 * is read back in the order Magento's merchandiser collection gives it. The category form posts the cache key, and
 * Magento's save observer applies the cached positions. Smart category rules post as Magento's rule editor stores them.
 *
 * Every change sends the whole order, so nothing can be changed until the current order has been read: a change made
 * from an unread list would replace the category's products with only the ones it names.
 *
 * Magento's page posts the merchandiser's fields only once Products in Category has been opened, so a save that did
 * not touch the merchandiser leaves its attributes (automatic sorting) as they are. The section here is always open:
 * it posts them once something in it changed, or when the form comes back from a rejected save with them.
 */
(() => {
    'use strict';

    const root = document.querySelector('[data-category-merchandiser]');
    if (!root) return;

    const utils = window.hyvaAdminUtils;
    const config = utils.json(root, 'categoryMerchandiser');
    if (!config) return;
    const labels = config.labels;
    const form = root.closest('form');
    const find = selector => root.querySelector(selector);
    const format = utils.fill;
    const positionsInput = find('[data-merchandiser-positions]');
    const rulesInput = find('[data-merchandiser-rules]');
    const smart = find('[data-merchandiser-smart]');
    const rulePanel = find('[data-merchandiser-rule-panel]');
    const manual = find('[data-merchandiser-manual]');
    const status = find('[data-merchandiser-status]');
    const retry = find('[data-merchandiser-retry]');
    const addButton = find('[data-merchandiser-add]');
    const skuOpen = find('[data-merchandiser-sku-open]');
    const sortButton = find('[data-merchandiser-sort]');
    const grid = find('[data-merchandiser-grid]');
    const rows = find('[data-merchandiser-rows]');
    const tiles = find('[data-merchandiser-tiles]');
    const rowTemplate = find('[data-merchandiser-row]');
    const tileTemplate = find('[data-merchandiser-tile]');
    const limitSelect = find('[data-merchandiser-limit]');
    const pagination = find('[data-merchandiser-pagination]');
    const pageLabel = find('[data-merchandiser-page-label]');
    const previous = find('[data-merchandiser-page="previous"]');
    const next = find('[data-merchandiser-page="next"]');
    const sortOrder = find('[data-merchandiser-sort-order]');
    const views = [...root.querySelectorAll('[data-merchandiser-view]')];
    let order = [];
    let items = [];
    let page = 1;
    let pages = 1;
    let view = 'grid';
    let reading = null;
    let saving = null;
    let dragged = null;
    // Whether `order` is the order Magento holds for this page's cache key.
    let loaded = false;
    // The message of a failed read or write, shown until the next successful read.
    let failure = '';

    const editable = () => loaded && !smart?.checked && !saving;
    // The form's inputs this section owns, and whether the merchant worked in it (paging and the view do not count).
    const fieldNames = new Set([...root.querySelectorAll('[name]')].map(element => element.name));
    let touched = root.hasAttribute('data-merchandiser-touched');
    root.addEventListener('input', event => {
        if (event.target !== limitSelect) touched = true;
    });
    root.addEventListener('change', event => {
        if (event.target !== limitSelect) touched = true;
    });
    form.addEventListener('formdata', event => {
        if (touched) return;
        for (const name of fieldNames) event.formData.delete(name);
    });

    function post(url, data, signal) {
        const body = new URLSearchParams({ form_key: utils.formKey(form), isAjax: 'true', ...data });
        return fetch(url, {
            method: 'POST', body, signal, credentials: 'same-origin', redirect: 'error',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).then(response => {
            if (!response.ok) throw new Error(response.statusText);
            return response.json();
        });
    }

    function positionMap(ids) {
        return Object.fromEntries(ids.map((id, index) => [String(id), index]));
    }

    function render() {
        const start = (page - 1) * Number(limitSelect.value);
        const template = view === 'tile' ? tileTemplate : rowTemplate;
        const elements = items.map((item, index) => {
            const element = template.content.firstElementChild.cloneNode(true);
            element.dataset.merchandiserId = String(item.id);
            for (const cell of element.querySelectorAll('[data-merchandiser-value]')) {
                const key = cell.dataset.merchandiserValue;
                cell.textContent = key === 'stock'
                    ? (item.stock === null ? '' : item.stock.toLocaleString(document.documentElement.lang || undefined, { maximumFractionDigits: 4 }))
                    : item[key];
            }
            element.querySelector('[data-merchandiser-disabled]').hidden = item.enabled;
            const image = element.querySelector('[data-merchandiser-image]');
            if (item.image) image.src = item.image; else image.alt = labels.noImage;
            image.hidden = !item.image;
            const position = element.querySelector('[data-merchandiser-position]');
            position.value = String(start + index);
            position.max = String(Math.max(0, order.length - 1));
            position.setAttribute('aria-label', format(labels.position, item.name));
            position.disabled = !editable();
            for (const [selector, label] of [
                ['[data-merchandiser-remove]', labels.remove], ['[data-merchandiser-move="top"]', labels.top],
                ['[data-merchandiser-move="bottom"]', labels.bottom],
            ]) {
                const button = element.querySelector(selector);
                if (!button) continue;
                button.setAttribute('aria-label', format(label, item.name));
                button.disabled = !editable();
            }
            const handle = element.querySelector('[data-merchandiser-handle]');
            handle.setAttribute('aria-label', format(labels.drag, item.name));
            handle.hidden = !editable();
            return element;
        });
        grid.hidden = view !== 'grid';
        tiles.hidden = view !== 'tile';
        (view === 'tile' ? tiles : rows).replaceChildren(...elements);
        (view === 'tile' ? rows : tiles).replaceChildren();
        status.textContent = failure || (!loaded ? labels.loading : order.length ? format(labels.count, order.length) : labels.empty);
        retry.hidden = loaded || Boolean(reading) || Boolean(saving);
        for (const button of [addButton, skuOpen, sortButton]) if (button) button.disabled = !editable();
        // Magento keeps posted positions for the next page when it rejects the save, so an unread list posts none.
        positionsInput.disabled = !loaded;
        pagination.hidden = pages <= 1;
        pageLabel.textContent = format(labels.page, page, pages);
        // A change reads the list back itself; another read would replace that one.
        previous.disabled = page <= 1 || Boolean(saving);
        next.disabled = page >= pages || Boolean(saving);
        limitSelect.disabled = Boolean(saving);
        for (const button of views) button.setAttribute('aria-pressed', String(button.dataset.merchandiserView === view));
    }

    async function load(target = page) {
        reading?.abort();
        const request = new AbortController();
        reading = request;
        root.setAttribute('aria-busy', 'true');
        if (!loaded) {
            failure = '';
            render();
        }
        try {
            const result = await post(config.urls.products, {
                position_cache_key: config.cacheKey, page: String(target), limit: limitSelect.value,
            }, request.signal);
            if (!Array.isArray(result.order) || !Array.isArray(result.items)) throw new Error(labels.error);
            order = result.order.map(Number);
            items = result.items;
            page = result.page;
            pages = result.pages;
            loaded = true;
            failure = '';
            positionsInput.value = JSON.stringify(positionMap(order));
        } catch (error) {
            if (error.name !== 'AbortError') failure = labels.error;
            throw error;
        } finally {
            if (reading === request) {
                reading = null;
                root.removeAttribute('aria-busy');
                render();
            }
        }
    }

    /**
     * Stores a new order (and optionally a sort order to apply) in Magento's position cache, then reads it back.
     *
     * Rejects when the order was not stored or could not be read back, so a category save waiting for it does not go
     * ahead without the change. The list keeps showing what Magento holds, with the error in its status line.
     */
    function change(ids, sort = '0') {
        if (saving) return saving;
        const work = (async () => {
            try {
                await post(config.urls.positions, {
                    position_cache_key: config.cacheKey,
                    positions: JSON.stringify(positionMap(ids)),
                    sort_order: sort,
                    category_id: config.categoryId ? String(config.categoryId) : '',
                });
            } catch (error) {
                failure = labels.saveError;
                throw new Error(labels.saveError);
            }
            try {
                await load(Math.min(page, Math.max(1, Math.ceil(ids.length / Number(limitSelect.value)))));
            } catch (error) {
                // Magento holds the new order, but the list no longer shows it: read it again before any other change.
                loaded = false;
                failure = labels.error;
                throw new Error(labels.error);
            }
            positionsInput.dispatchEvent(new Event('input', { bubbles: true }));
        })();
        saving = work.finally(() => {
            saving = null;
            render();
        });
        // The status line reports a failure; callers that wait for the change handle the rejection themselves.
        saving.catch(() => {});
        render();
        return saving;
    }

    function move(id, target) {
        const ids = order.filter(entry => entry !== id);
        ids.splice(Math.max(0, Math.min(target, ids.length)), 0, id);
        if (ids.some((entry, index) => entry !== order[index])) change(ids);
    }

    function itemId(element) {
        return Number(element.closest('[data-merchandiser-item]')?.dataset.merchandiserId);
    }

    for (const list of [rows, tiles]) {
        list.addEventListener('click', event => {
            const button = event.target.closest('button');
            if (!button || !editable()) return;
            const id = itemId(button);
            if (button.matches('[data-merchandiser-remove]')) change(order.filter(entry => entry !== id));
            else if (button.dataset.merchandiserMove === 'top') move(id, 0);
            else if (button.dataset.merchandiserMove === 'bottom') move(id, order.length - 1);
        });
        list.addEventListener('change', event => {
            const input = event.target.closest('[data-merchandiser-position]');
            if (!input || !editable()) return;
            if (!/^\d+$/.test(input.value)) {
                render();
                return;
            }
            move(itemId(input), Number(input.value));
        });
        list.addEventListener('keydown', event => {
            if (event.key === 'Enter' && event.target.matches('[data-merchandiser-position]')) {
                event.preventDefault();
                event.target.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
        list.addEventListener('pointerdown', event => {
            const item = event.target.closest('[data-merchandiser-handle]')?.closest('[data-merchandiser-item]');
            if (item && editable()) item.draggable = true;
        });
        list.addEventListener('dragstart', event => {
            const item = event.target.closest?.('[data-merchandiser-item]');
            if (!item?.draggable) {
                event.preventDefault();
                return;
            }
            dragged = item;
            item.toggleAttribute('data-dragging', true);
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', item.dataset.merchandiserId);
        });
        list.addEventListener('dragover', event => {
            const item = event.target.closest('[data-merchandiser-item]');
            if (!dragged || !item || item === dragged || item.parentElement !== dragged.parentElement) return;
            event.preventDefault();
            for (const other of list.querySelectorAll('[data-drop]')) if (other !== item) other.removeAttribute('data-drop');
            item.toggleAttribute('data-drop', true);
        });
        list.addEventListener('drop', event => {
            const item = event.target.closest('[data-merchandiser-item]');
            if (!dragged || !item || item === dragged) return;
            event.preventDefault();
            const siblings = [...list.querySelectorAll('[data-merchandiser-item]')];
            const start = (page - 1) * Number(limitSelect.value);
            move(Number(dragged.dataset.merchandiserId), start + siblings.indexOf(item));
        });
        list.addEventListener('dragend', () => {
            for (const element of list.querySelectorAll('[data-merchandiser-item]')) {
                element.draggable = false;
                element.removeAttribute('data-dragging');
                element.removeAttribute('data-drop');
            }
            dragged = null;
        });
    }

    previous.addEventListener('click', () => load(page - 1).catch(() => {}));
    next.addEventListener('click', () => load(page + 1).catch(() => {}));
    limitSelect.addEventListener('change', () => load(1).catch(() => {}));
    for (const button of views) {
        button.addEventListener('click', () => {
            view = button.dataset.merchandiserView;
            render();
        });
    }
    sortButton.addEventListener('click', () => {
        if (editable() && order.length) change(order, sortOrder.value);
    });
    retry.addEventListener('click', () => load(page).catch(() => {}));

    addButton?.addEventListener('click', async event => {
        if (!editable() || !window.hyvaAdminProductSelector) return;
        const chosen = await window.hyvaAdminProductSelector.open({
            title: labels.selectorTitle,
            confirmLabel: labels.selectorConfirm,
            opener: event.currentTarget,
            added: order.map(String),
            filters: [],
            sortable: false,
            // Magento's own Add Products listing, searched by its full-text filter (name or SKU).
            source: async ({ search, page: listPage, pageSize, signal }) => {
                const url = new URL(config.urls.listing, location.href);
                url.searchParams.set('namespace', 'merchandiser_product_listing');
                url.searchParams.set('isAjax', 'true');
                url.searchParams.set('paging[current]', String(listPage));
                url.searchParams.set('paging[pageSize]', String(pageSize));
                url.searchParams.set('cache_key', config.cacheKey);
                url.searchParams.set('store_id', String(config.store));
                if (config.categoryId) url.searchParams.set('category_id', String(config.categoryId));
                if (search) url.searchParams.set('search', search);
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    cache: 'no-store', credentials: 'same-origin', redirect: 'error', signal,
                });
                const data = response.ok ? await response.json() : null;
                if (!Array.isArray(data?.items)) throw new Error(labels.error);
                return { items: data.items, total: Number(data.totalRecords) || 0 };
            },
        });
        // The order can change while the selector is open.
        if (saving) await saving.catch(() => {});
        if (!editable()) return;
        const ids = (chosen ?? []).map(item => Number(item.entity_id)).filter(id => id > 0 && !order.includes(id));
        // Magento's merchandiser puts newly added products first.
        if (ids.length) change([...ids, ...order]);
    });

    const skuDialog = find('[data-merchandiser-sku]');
    const skuInput = find('[data-merchandiser-sku-input]');
    const skuStatus = find('[data-merchandiser-sku-status]');
    skuOpen.addEventListener('click', () => {
        if (!editable()) return;
        skuStatus.textContent = '';
        skuDialog.showModal();
        skuInput.focus();
    });
    find('[data-merchandiser-sku-close]').addEventListener('click', () => skuDialog.close());
    for (const button of root.querySelectorAll('[data-merchandiser-sku-action]')) {
        button.addEventListener('click', async () => {
            if (!skuInput.value.trim()) {
                skuStatus.textContent = labels.skuEmpty;
                return;
            }
            const action = button.dataset.merchandiserSkuAction;
            let result;
            let processed;
            try {
                result = await post(config.urls.skus, { add_product_sku: skuInput.value, action });
                const message = new DOMParser().parseFromString(String(result.html_message ?? ''), 'text/html');
                const notices = message.querySelectorAll('[data-ui-id^=messages-message]');
                processed = [...(notices.length ? notices : message.querySelectorAll('.message'))]
                    .map(node => node.textContent.trim()).filter(Boolean).join(' ') || message.body.textContent.trim();
            } catch (error) {
                skuStatus.textContent = labels.skuError;
                return;
            }
            const ids = (Array.isArray(result.ids) ? result.ids : []).map(Number).filter(id => id > 0);
            if (!ids.length || result.error) {
                skuStatus.textContent = processed;
                return;
            }
            try {
                // An earlier change may still be on its way; this one starts from the order it leaves.
                if (saving) await saving.catch(() => {});
                if (!editable()) throw new Error(failure || labels.saveError);
                if (result.action === 'assign') {
                    const added = ids.filter((id, index) => !order.includes(id) && ids.indexOf(id) === index);
                    if (added.length) await change([...added, ...order]);
                } else if (result.action === 'remove') {
                    await change(order.filter(id => !ids.includes(id)));
                }
                skuStatus.textContent = processed;
            } catch (error) {
                skuStatus.textContent = error.message;
            }
        });
    }

    if (smart && rulePanel) {
        const attributes = utils.json(rulePanel, 'ruleAttributes', []);
        const operators = utils.json(rulePanel, 'ruleOperators', {});
        const logic = utils.json(rulePanel, 'ruleLogic', {});
        const ruleRows = rulePanel.querySelector('[data-merchandiser-rule-rows]');
        const ruleTemplate = rulePanel.querySelector('[data-merchandiser-rule-row]');
        const table = rulePanel.querySelector('[data-merchandiser-rule-table]');
        const choose = rulePanel.dataset.ruleChoose;

        const options = (select, entries, value) => {
            select.replaceChildren(...entries.map(([optionValue, label]) => new Option(label, optionValue)));
            select.value = value;
        };
        // Magento's rule editor offers fewer operators for some attributes; a stored operator always stays available.
        const allowedOperators = (attribute, current) => Object.entries(operators).filter(([code]) => code === current
            || (['category_id', 'category_ids'].includes(attribute) ? ['eq', 'neq'].includes(code)
                : ['created_at', 'updated_at'].includes(attribute) ? !['neq', 'like'].includes(code) : true));

        const syncRows = () => {
            const all = [...ruleRows.children];
            all.forEach((row, index) => { row.querySelector('[data-rule="logic"]').hidden = index === all.length - 1; });
            table.hidden = !all.length;
        };
        const serialize = () => {
            const rules = [...ruleRows.children].map(row => ({
                attribute: row.querySelector('[data-rule="attribute"]').value,
                operator: row.querySelector('[data-rule="operator"]').value,
                value: row.querySelector('[data-rule="value"]').value,
                logic: row.querySelector('[data-rule="logic"]').value,
            })).filter(rule => rule.attribute !== '');
            rulesInput.value = JSON.stringify(rules);
            rulesInput.dispatchEvent(new Event('input', { bubbles: true }));
        };
        const addRule = (rule = { attribute: '', operator: '', value: '', logic: logic[0] }) => {
            const row = ruleTemplate.content.firstElementChild.cloneNode(true);
            const attribute = row.querySelector('[data-rule="attribute"]');
            const operator = row.querySelector('[data-rule="operator"]');
            options(attribute, [['', choose], ...Object.entries(attributes)], rule.attribute);
            options(operator, [['', choose], ...allowedOperators(rule.attribute, rule.operator)], rule.operator);
            row.querySelector('[data-rule="value"]').value = rule.value;
            options(row.querySelector('[data-rule="logic"]'), logic.map(entry => [entry, entry]), rule.logic);
            attribute.addEventListener('change', () => {
                const current = operator.value;
                options(operator, [['', choose], ...allowedOperators(attribute.value, '')], '');
                if ([...operator.options].some(option => option.value === current)) operator.value = current;
            });
            row.querySelector('[data-rule-remove]').addEventListener('click', () => {
                row.remove();
                syncRows();
                serialize();
            });
            ruleRows.append(row);
            syncRows();
            return row;
        };

        utils.json(rulePanel, 'ruleValues', []).forEach(rule => addRule(rule));
        syncRows();
        ruleRows.addEventListener('change', serialize);
        ruleRows.addEventListener('input', event => {
            if (event.target.matches('[data-rule="value"]')) serialize();
        });
        rulePanel.querySelector('[data-merchandiser-rule-add]').addEventListener('click', () => {
            addRule().querySelector('[data-rule="attribute"]').focus();
        });
        smart.addEventListener('change', () => {
            rulePanel.hidden = !smart.checked;
            manual.hidden = smart.checked;
            render();
        });
    }

    form.addEventListener('hyva:admin-category:prepare-save', event => {
        if (saving) event.detail.waitUntil(saving);
    });

    load(1).catch(() => {});
})();
