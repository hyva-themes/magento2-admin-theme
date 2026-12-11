/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The shared product selector. A page renders Hyva_AdminCompatibility::product/selector.phtml once (the layout handle
 * hyva_admin_product_selector does), then any script opens it:
 *
 *   const items = await window.hyvaAdminProductSelector.open({
 *       title: 'Add related products',
 *       source: { url: listingRenderUrl, namespace: 'related_product_listing', params: { current_product_id: 4 } },
 *       added: ['12', '15'],
 *   });
 *
 * It resolves with the chosen rows exactly as the source returned them, or null when cancelled. See the
 * AdminCompatibility README for every option.
 */
(() => {
    'use strict';

    if (window.hyvaAdminProductSelector) return;

    const PAGE_SIZE = 20;
    const string = value => value === null || value === undefined ? '' : String(value);
    const format = (template, ...values) => values.reduce((text, value, index) => text.replace('%' + (index + 1), value), template);
    let active = null;

    function templates() {
        const dialog = document.querySelector('template[data-product-selector]');
        const row = document.querySelector('template[data-product-selector-row]');
        const skeleton = document.querySelector('template[data-product-selector-skeleton]');
        if (!dialog || !row || !skeleton) throw new Error('The product selector template is not on this page');
        return { dialog, row, skeleton };
    }

    /** Magento UI listings (mui/index/render) answer the selector's own search, filter and sort parameters. */
    function listingSource({ url, namespace, params }, names) {
        const endpoint = new URL(url, location.href);
        if (endpoint.origin !== location.origin || !/^[a-zA-Z][a-zA-Z0-9_]*$/.test(namespace ?? '')) {
            throw new Error('Unexpected product listing');
        }
        return async ({ search, filters, sort, page, pageSize, signal }) => {
            const request = new URL(endpoint);
            const extra = typeof params === 'function' ? params() : params;
            for (const [name, value] of extra instanceof URLSearchParams ? extra : Object.entries(extra ?? {})) {
                if (value !== undefined && value !== null && value !== '') request.searchParams.append(name, value);
            }
            request.searchParams.set('namespace', namespace);
            request.searchParams.set('isAjax', 'true');
            request.searchParams.set('paging[current]', page);
            request.searchParams.set('paging[pageSize]', pageSize);
            request.searchParams.set(names.selector, '1');
            if (search) request.searchParams.set(names.search, search);
            // Built-in filters use the selector's parameter names; an extra filter's name is its own parameter.
            for (const [filter, value] of Object.entries(filters)) {
                if (value) request.searchParams.set(names[filter] ?? filter, value);
            }
            if (sort) {
                request.searchParams.set('sorting[field]', sort.field);
                request.searchParams.set('sorting[direction]', sort.direction);
            }
            const response = await fetch(request, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store', mode: 'same-origin', redirect: 'error', signal,
            });
            const data = response.ok ? await response.json() : null;
            if (!Array.isArray(data?.items)) throw new Error('Product listing unavailable');
            return { items: data.items, total: Number(data.totalRecords) || 0 };
        };
    }

    function open(options = {}) {
        if (active) return Promise.resolve(null);
        const { dialog: dialogTemplate, row: rowTemplate, skeleton } = templates();
        const labels = { ...JSON.parse(dialogTemplate.dataset.labels), ...(options.labels ?? {}) };
        const choices = JSON.parse(dialogTemplate.dataset.options);
        const names = JSON.parse(dialogTemplate.dataset.params);
        const multiple = options.multiple !== false;
        const pageSize = Number(options.pageSize) > 0 ? Math.min(Number(options.pageSize), 100) : PAGE_SIZE;
        const isListing = typeof options.source !== 'function';
        const source = isListing ? listingSource(options.source ?? {}, names) : options.source;
        const filterNames = [...(options.filters ?? (isListing ? ['type', 'status'] : []))];
        const sortable = options.sortable ?? isListing;
        const identify = options.key ?? (item => string(item?.entity_id ?? item?.id ?? item?.value));
        const added = new Set([...(options.added ?? [])].map(string));
        const selected = new Map();
        const rowItems = new WeakMap();
        for (const item of options.selected ?? []) {
            const id = identify(item);
            if (id) selected.set(id, item);
        }

        const dialog = dialogTemplate.content.firstElementChild.cloneNode(true);
        const uid = 'hyva-product-selector-' + Math.random().toString(36).slice(2);
        const find = selector => dialog.querySelector(selector);
        const title = find('[data-selector-title]');
        const description = find('[data-selector-description]');
        const searchInput = find('[data-selector-search]');
        const filterSlot = find('template[data-selector-extra-filter]');
        for (const extra of options.extraFilters ?? []) {
            const name = string(extra?.name);
            if (!/^[a-zA-Z][a-zA-Z0-9_]*$/.test(name) || filterNames.includes(name)) continue;
            const wrapper = filterSlot.content.firstElementChild.cloneNode(true);
            wrapper.dataset.selectorFilter = name;
            wrapper.querySelector('[data-selector-filter-label]').textContent = string(extra.label) || name;
            const select = wrapper.querySelector('select');
            const entries = Array.isArray(extra.options) ? extra.options
                : Object.entries(extra.options ?? {}).map(([value, label]) => ({ value, label }));
            if (extra.all) select.append(new Option(string(extra.all), ''));
            for (const choice of entries) select.append(new Option(string(choice.label), string(choice.value)));
            select.value = string(extra.value);
            if (select.selectedIndex < 0) select.selectedIndex = 0;
            filterNames.push(name);
            filterSlot.before(wrapper);
        }
        const filterControls = [...dialog.querySelectorAll('[data-selector-filter]')].map(wrapper => {
            const select = wrapper.querySelector('select');
            select.id = uid + '-filter-' + wrapper.dataset.selectorFilter;
            wrapper.querySelector('[data-selector-filter-label]').htmlFor = select.id;
            return { name: wrapper.dataset.selectorFilter, wrapper, select };
        });
        const clear = find('[data-selector-clear]');
        const review = find('[data-selector-review]');
        const reviewCount = find('[data-selector-review-count]');
        const scroll = find('[data-selector-scroll]');
        const table = find('[data-selector-table]');
        const rows = find('[data-selector-rows]');
        const all = find('[data-selector-all]');
        const state = find('[data-selector-state]');
        const stateAction = find('[data-selector-state-action]');
        const pages = find('[data-selector-pages]');
        const previous = find('[data-selector-page="previous"]');
        const next = find('[data-selector-page="next"]');
        const range = find('[data-selector-range]');
        const count = find('[data-selector-count]');
        const error = find('[data-selector-error]');
        const confirm = find('[data-selector-confirm]');

        title.id = uid + '-title';
        title.textContent = options.title || (multiple ? labels.title : labels.titleSingle);
        dialog.setAttribute('aria-labelledby', title.id);
        find('[data-selector-caption]').textContent = title.textContent;
        if (options.description) {
            description.id = uid + '-description';
            description.textContent = options.description;
            description.hidden = false;
            dialog.setAttribute('aria-describedby', description.id);
        }
        confirm.textContent = options.confirmLabel || (multiple ? labels.confirm : labels.confirmSingle);
        range.id = uid + '-range';
        table.setAttribute('aria-describedby', range.id);
        for (const control of filterControls) control.wrapper.hidden = !filterNames.includes(control.name);
        if (!multiple) {
            all.hidden = true;
            review.hidden = true;
        }

        let page = 1;
        let total = 0;
        let items = [];
        let sort = null;
        let reviewing = false;
        let request = null;
        let timer = 0;
        let result = 'cancel';
        let applying = null;
        const opener = options.opener ?? document.activeElement;

        const filters = () => Object.fromEntries(filterControls.filter(control => !control.wrapper.hidden)
            .map(control => [control.name, control.select.value]));
        const narrowed = () => searchInput.value.trim() !== '' || Object.values(filters()).some(Boolean);

        function describe(item) {
            const type = string(item.type_text ?? item.type_id_text ?? choices.types[item.type_id] ?? item.type_id);
            const status = string(item.status);
            const quantities = Array.isArray(item.quantity_per_source) ? item.quantity_per_source : null;
            let qty = item.qty;
            if ((qty === undefined || qty === null || qty === '') && quantities) {
                qty = quantities.reduce((sum, entry) => sum + (Number(entry?.qty ?? entry?.quantity) || 0), 0);
            }
            const composite = Object.hasOwn(item, 'qty') && item.qty === null && Object.hasOwn(item, 'type_text');
            return {
                name: string(item.name ?? item.label) || string(item.sku ?? item.path),
                sku: string(item.sku ?? item.path),
                type,
                status: string(item.status_text ?? choices.statuses[status] ?? ''),
                enabled: status === '' ? null : status === '1',
                visibility: string(item.visibility_text ?? choices.visibilities[string(item.visibility)] ?? ''),
                price: string(item.price),
                qty: composite ? labels.composite
                    : qty === undefined || qty === null || qty === '' || !Number.isFinite(Number(qty)) ? ''
                        : Number(qty).toLocaleString(document.documentElement.lang || undefined, { maximumFractionDigits: 4 }),
                // Magento's placeholder is a white tile; the template's own icon reads better in both schemes.
                image: typeof item.thumbnail_src === 'string' && /^https?:\/\//.test(item.thumbnail_src)
                    && !/\/placeholder\//.test(item.thumbnail_src) ? item.thumbnail_src : '',
            };
        }

        function updateSelection() {
            const size = selected.size;
            count.textContent = multiple ? (size ? format(labels.selected, size) : labels.selectedNone) : '';
            reviewCount.textContent = String(size);
            confirm.disabled = size === 0 || applying !== null;
            const chosen = options.unavailable ? [...selected.values()] : null;
            for (const row of rows.children) {
                const check = row.querySelector('[data-selector-check]');
                if (!check || row.getAttribute('aria-disabled') === 'true') continue;
                check.checked = selected.has(row.dataset.selectorId);
                row.dataset.selected = String(check.checked);
                if (chosen) {
                    // A row that clashes with the record or with the current selection is shown with the reason.
                    const reason = check.checked ? '' : string(options.unavailable(rowItems.get(row), chosen));
                    const badge = row.querySelector('[data-selector-added]');
                    badge.textContent = reason;
                    badge.hidden = !reason;
                    badge.id = reason ? uid + '-reason-' + row.dataset.selectorId : '';
                    check.disabled = reason !== '';
                    if (reason) check.setAttribute('aria-describedby', badge.id);
                    else check.removeAttribute('aria-describedby');
                }
            }
            const selectable = [...rows.querySelectorAll('[data-selector-check]:not(:disabled)')];
            const on = selectable.filter(check => check.checked).length;
            all.disabled = selectable.length === 0;
            all.checked = selectable.length > 0 && on === selectable.length;
            all.indeterminate = on > 0 && on < selectable.length;
        }

        function toggle(id, item, force) {
            const on = force ?? !selected.has(id);
            if (!multiple) selected.clear();
            if (on) selected.set(id, item);
            else selected.delete(id);
            error.hidden = true;
            updateSelection();
        }

        function render(item) {
            const id = identify(item);
            const row = rowTemplate.content.firstElementChild.cloneNode(true);
            const fields = describe(item);
            const check = row.querySelector('[data-selector-check]');
            const isAdded = added.has(id);
            row.dataset.selectorId = id;
            row.querySelector('[data-selector-name]').textContent = fields.name;
            row.querySelector('[data-selector-name]').title = fields.name;
            row.querySelector('[data-selector-meta]').textContent = [fields.sku, fields.status].filter(Boolean).join(' · ');
            row.querySelector('[data-selector-sku]').textContent = fields.sku;
            row.querySelector('[data-selector-sku]').title = fields.sku;
            row.querySelector('[data-selector-type]').textContent = fields.type || labels.unknown;
            row.querySelector('[data-selector-visibility]').textContent = fields.visibility || labels.unknown;
            row.querySelector('[data-selector-price]').textContent = fields.price || labels.unknown;
            row.querySelector('[data-selector-qty]').textContent = fields.qty || labels.unknown;
            const status = row.querySelector('[data-selector-status]');
            if (fields.status) {
                status.textContent = fields.status;
                status.dataset.gridTone = fields.enabled ? 'success' : 'neutral';
            } else {
                status.replaceWith(labels.unknown);
            }
            if (fields.image) {
                const image = row.querySelector('[data-selector-image]');
                image.addEventListener('load', () => { image.hidden = false; }, { once: true });
                image.src = fields.image;
            }
            check.type = multiple ? 'checkbox' : 'radio';
            check.name = uid + '-choice';
            check.setAttribute('aria-label', format(labels.select, fields.name));
            if (isAdded) {
                const badge = row.querySelector('[data-selector-added]');
                badge.textContent = labels.added;
                badge.hidden = false;
                check.checked = true;
                check.disabled = true;
                check.setAttribute('aria-label', format(labels.addedHint, fields.name));
                row.setAttribute('aria-disabled', 'true');
                return row;
            }
            rowItems.set(row, item);
            check.addEventListener('change', () => toggle(id, item, check.checked));
            check.addEventListener('keydown', event => {
                if (event.key === 'Enter' && !multiple && !event.repeat) {
                    event.preventDefault();
                    toggle(id, item, true);
                    confirm.click();
                }
            });
            row.addEventListener('click', event => {
                if (event.target === check || check.disabled || event.target.closest('a,button')) return;
                toggle(id, item, multiple ? !selected.has(id) : true);
                check.focus({ preventScroll: true });
            });
            return row;
        }

        function showState(kind, message = '') {
            const texts = {
                empty: [labels.empty, narrowed() ? labels.emptyHint : '', narrowed() ? clear.textContent.trim() : ''],
                review: [labels.reviewEmpty, labels.reviewEmptyHint, ''],
                failed: [labels.failed, labels.failedHint, labels.retry],
                prompt: [message, '', ''],
            }[kind];
            state.hidden = !texts;
            if (!texts) return;
            find('[data-selector-state-title]').textContent = texts[0];
            find('[data-selector-state-hint]').textContent = texts[1];
            stateAction.textContent = texts[2];
            stateAction.hidden = texts[2] === '';
            stateAction.dataset.action = kind;
        }

        function showSkeleton() {
            const count = Math.min(pageSize, Math.max(6, Math.ceil(scroll.clientHeight / 56)));
            rows.replaceChildren(...Array.from({ length: count }, () => skeleton.content.firstElementChild.cloneNode(true)));
        }

        function updatePaging() {
            const pageCount = Math.max(1, Math.ceil(total / pageSize));
            previous.disabled = page <= 1 || request !== null;
            next.disabled = page >= pageCount || request !== null;
            previous.hidden = next.hidden = reviewing;
            if (reviewing) {
                range.textContent = rows.childElementCount < selected.size
                    ? format(labels.reviewingSome, rows.childElementCount, selected.size) : format(labels.reviewing, selected.size);
            }
            else if (!total) range.textContent = request ? labels.loading : labels.none;
            else range.textContent = format(labels.range, (page - 1) * pageSize + 1, Math.min(total, page * pageSize), total);
        }

        function showReview() {
            const term = searchInput.value.trim().toLocaleLowerCase();
            const list = [...selected.values()].filter(item => {
                if (!term) return true;
                const { name, sku } = describe(item);
                return name.toLocaleLowerCase().includes(term) || sku.toLocaleLowerCase().includes(term);
            });
            rows.replaceChildren(...list.map(render));
            showState(list.length ? null : 'review');
            updateSelection();
            updatePaging();
        }

        async function load() {
            request?.abort();
            clearTimeout(timer);
            if (reviewing) {
                request = null;
                showReview();
                return;
            }
            const controller = request = new AbortController();
            table.setAttribute('aria-busy', 'true');
            showState(null);
            showSkeleton();
            scroll.scrollTop = 0;
            updatePaging();
            try {
                const data = await source({
                    search: searchInput.value.trim(), filters: filters(), sort, page, pageSize, signal: controller.signal,
                });
                if (controller.signal.aborted) return;
                if (typeof data?.prompt === 'string') {
                    items = [];
                    total = 0;
                    rows.replaceChildren();
                    showState('prompt', data.prompt);
                    return;
                }
                if (!Array.isArray(data?.items)) throw new Error('Unexpected product data');
                items = data.items.filter(item => item && typeof item === 'object' && identify(item)
                    && (!options.include || options.include(item)));
                total = Math.max(Number(data.total) || 0, (page - 1) * pageSize + items.length);
                rows.replaceChildren(...items.map(render));
                showState(items.length ? null : 'empty');
            } catch (failure) {
                if (controller.signal.aborted) return;
                if (failure?.closeReason) {
                    result = failure.closeReason;
                    dialog.close();
                    return;
                }
                rows.replaceChildren();
                total = 0;
                showState('failed');
            } finally {
                if (request === controller) {
                    request = null;
                    table.setAttribute('aria-busy', 'false');
                    updateSelection();
                    updatePaging();
                }
            }
        }

        function search(delay = 0) {
            page = 1;
            clear.hidden = !narrowed();
            clearTimeout(timer);
            if (delay) timer = setTimeout(load, delay);
            else load();
        }

        function setReview(on) {
            reviewing = on;
            review.setAttribute('aria-pressed', String(on));
            for (const control of filterControls) control.select.disabled = on;
            for (const header of headers) {
                const control = header.querySelector('button');
                if (control) control.disabled = on;
            }
            load();
        }

        const headers = [...dialog.querySelectorAll('[data-selector-sort]')];
        for (const header of headers) {
            const control = header.querySelector('button');
            if (!sortable) {
                control.replaceWith(control.textContent.trim());
                continue;
            }
            const field = header.dataset.selectorSort;
            control.addEventListener('click', () => {
                sort = sort?.field !== field ? { field, direction: 'asc' }
                    : sort.direction === 'asc' ? { field, direction: 'desc' } : null;
                for (const other of headers) {
                    const direction = sort?.field === other.dataset.selectorSort ? sort.direction : null;
                    other.setAttribute('aria-sort', direction ? direction + 'ending' : 'none');
                    other.dataset.selectorSorted = direction ?? '';
                }
                page = 1;
                load();
            });
        }

        searchInput.addEventListener('input', () => reviewing ? showReview() : search(250));
        searchInput.addEventListener('keydown', event => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            if (reviewing) showReview();
            else search();
        });
        for (const control of filterControls) control.select.addEventListener('change', event => event.detail?.selectorClear || search());
        clear.addEventListener('click', () => {
            searchInput.value = '';
            for (const { select } of filterControls) {
                select.value = '';
                if (select.selectedIndex < 0) select.selectedIndex = 0;
                // The styled picker (picker.js) redraws its trigger on change; the selector's own handler is not bound to it.
                select.dispatchEvent(new CustomEvent('change', { detail: { selectorClear: true } }));
            }
            search();
            searchInput.focus();
        });
        stateAction.addEventListener('click', () => {
            if (stateAction.dataset.action === 'empty') clear.click();
            else load();
        });
        review.addEventListener('click', () => setReview(!reviewing));
        all.addEventListener('change', () => {
            for (const row of rows.children) {
                const check = row.querySelector('[data-selector-check]');
                if (!check || check.disabled) continue;
                const item = reviewing ? selected.get(row.dataset.selectorId) : items.find(entry => identify(entry) === row.dataset.selectorId);
                if (item) toggle(row.dataset.selectorId, item, all.checked);
            }
        });
        previous.addEventListener('click', () => { page--; load(); });
        next.addEventListener('click', () => { page++; load(); });
        for (const cancel of dialog.querySelectorAll('[data-selector-cancel]')) cancel.addEventListener('click', () => dialog.close());
        confirm.addEventListener('click', async () => {
            if (!selected.size || applying) return;
            const chosen = [...selected.values()];
            if (!options.onConfirm) {
                result = 'confirm';
                dialog.close();
                return;
            }
            applying = new AbortController();
            confirm.disabled = true;
            let applied = false;
            try {
                applied = await options.onConfirm(chosen, applying.signal);
            } catch {
                applied = false;
            }
            if (applying.signal.aborted) return;
            applying = null;
            if (applied !== false) {
                result = 'confirm';
                dialog.close();
                return;
            }
            error.textContent = options.applyError ?? labels.applyError;
            error.hidden = false;
            updateSelection();
        });

        return new Promise(resolve => {
            dialog.addEventListener('close', () => {
                request?.abort();
                applying?.abort();
                clearTimeout(timer);
                dialog.dispatchEvent(new CustomEvent('hyva:admin-picker:unmounting', { bubbles: true }));
                dialog.remove();
                active = null;
                if (opener instanceof HTMLElement && opener.isConnected) opener.focus({ preventScroll: true });
                const chosen = result === 'confirm' ? [...selected.values()] : null;
                options.onClose?.(result, chosen);
                resolve(chosen);
            }, { once: true });
            active = dialog;
            (options.container ?? document.body).append(dialog);
            updateSelection();
            dialog.showModal();
            // picker.js gives the filter selects the admin's styled trigger; without it they stay native selects.
            dialog.dispatchEvent(new CustomEvent('hyva:admin-picker:mounted', { bubbles: true }));
            searchInput.focus();
            load();
        });
    }

    window.hyvaAdminProductSelector = {
        open,
        // The selector's listing source for other dialogs (Manage products): ({ search, filters, sort, page,
        // pageSize, signal }) => Promise<{ items, total }>. filters.skus is a list of exact SKUs, one per line.
        listingSource: source => listingSource(source, JSON.parse(templates().dialog.dataset.params)),
        close: () => active?.close(),
        get isOpen() { return active !== null; },
    };
})();
