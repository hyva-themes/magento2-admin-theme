/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const create = (tag, classes, text = '') => {
        const element = document.createElement(tag);
        element.className = classes;
        element.textContent = text;
        return element;
    };

    for (const widget of document.querySelectorAll('[data-product-reviews], [data-product-alert-grid]')) {
        const prefix = widget.hasAttribute('data-product-reviews') ? 'reviews' : 'listing';
        const find = name => widget.querySelector('[data-' + prefix + '-' + name + ']');
        const controls = find('controls');
        const filters = find('filters');
        const status = find('status');
        const viewport = find('viewport');
        const headers = find('columns');
        const body = find('rows');
        const pagination = find('pages');
        const previous = find('prev');
        const next = find('next');
        const retry = find('retry');
        let sorting;
        let budget;
        let total = 0;
        let page = 1;
        let request;
        let conditions = {};

        function optionLabels(options) {
            return new Map(Object.values(options ?? {}).filter(option => typeof option?.value !== 'undefined')
                .map(option => [String(option.value), String(option.label)]));
        }

        function buildFilters(definitions) {
            if (filters.childElementCount) return;
            for (const filter of Object.values(definitions)) {
                const label = create('label', 'grid min-w-0 gap-1 text-sm');
                label.append(create('span', 'font-medium', filter.label));
                if (filter.type === 'select') {
                    const select = create('select', widget.dataset.inputClass);
                    select.add(new Option(widget.dataset.any, ''));
                    for (const [value, title] of optionLabels(filter.options)) {
                        select.add(new Option(title, value));
                    }
                    select.dataset.filterKey = filter.key;
                    label.append(select);
                    filters.append(label);
                } else if (['textRange', 'dateRange'].includes(filter.type)) {
                    for (const edge of ['from', 'to']) {
                        const rangeLabel = create('label', 'grid min-w-0 gap-1 text-sm');
                        rangeLabel.append(create('span', 'font-medium', filter.label + ' ' + widget.dataset[edge]));
                        const input = create('input', widget.dataset.inputClass);
                        input.type = filter.type === 'dateRange' ? 'date' : 'number';
                        input.dataset.filterKey = filter.key;
                        input.dataset.filterBound = edge;
                        rangeLabel.append(input);
                        filters.append(rangeLabel);
                    }
                } else {
                    const input = create('input', widget.dataset.inputClass);
                    input.type = 'text';
                    input.maxLength = 200;
                    input.dataset.filterKey = filter.key;
                    label.append(input);
                    filters.append(label);
                }
            }
            controls.hidden = filters.childElementCount === 0;
        }

        function setFilters() {
            conditions = {};
            for (const input of filters.querySelectorAll('[data-filter-key]')) {
                if (input.value === '') continue;
                const { filterKey, filterBound } = input.dataset;
                if (filterBound) {
                    conditions[filterKey] ??= {};
                    conditions[filterKey][filterBound] = input.value;
                } else {
                    conditions[filterKey] = input.value;
                }
            }
        }

        function render(grid) {
            const columns = Object.values(grid.columns);
            sorting = grid.query.sorting;
            budget = grid.query.paging.pageSize;
            total = grid.total;
            page = grid.query.paging.current;
            const last = Math.max(1, Math.ceil(total / budget));
            buildFilters(grid.filters);
            headers.replaceChildren();
            body.replaceChildren();
            for (const column of columns) {
                const cell = create('th', 'whitespace-nowrap px-3 py-2 font-semibold', column.sortable ? '' : column.label);
                cell.scope = 'col';
                if (column.sortable) {
                    const direction = sorting.field === column.key ? sorting.direction : '';
                    const button = create('button', 'cursor-pointer hover:underline', column.label);
                    button.type = 'button';
                    if (direction) cell.setAttribute('aria-sort', direction === 'asc' ? 'ascending' : 'descending');
                    button.addEventListener('click', () => {
                        sorting = { field: column.key, direction: direction === 'asc' ? 'desc' : 'asc' };
                        page = 1;
                        load();
                    });
                    cell.append(button);
                }
                headers.append(cell);
            }
            const labels = columns.map(column => optionLabels(column.choices ?? []));
            for (const row of grid.items) {
                const tr = create('tr', 'border-t border-line');
                columns.forEach((column, index) => {
                    const value = row[column.key];
                    const td = create('td', 'max-w-64 truncate px-3 py-2 align-top');
                    if (column.cell === 'actions') {
                        for (const action of Object.values(value ?? {})) {
                            if (action.hidden || typeof action.href !== 'string') continue;
                            try {
                                const target = new URL(action.href, window.location.href);
                                if (target.origin === window.location.origin) {
                                    const link = create('a', 'text-accent underline', action.label);
                                    link.href = target.href;
                                    link.dataset.productLeave = '';
                                    td.append(link);
                                }
                            } catch {
                                // The prepared action has no navigable URL.
                            }
                        }
                    } else if (typeof value === 'string' || typeof value === 'number') {
                        td.textContent = labels[index].get(String(value)) ?? String(value);
                        td.title = td.textContent;
                    }
                    tr.append(td);
                });
                body.append(tr);
            }
            viewport.hidden = grid.items.length === 0;
            pagination.hidden = last <= 1;
            status.textContent = grid.items.length ? '' : widget.dataset.empty;
            previous.disabled = page <= 1;
            next.disabled = page >= last;
            find('page').textContent = widget.dataset.page
                .replace('%1', String(page)).replace('%2', String(last));
        }

        async function load() {
            request?.abort();
            const pending = new AbortController();
            request = pending;
            const url = new URL(widget.dataset.url);
            url.searchParams.set('paging[current]', String(page));
            url.searchParams.set('paging[pageSize]', String(budget ?? 20));
            if (sorting?.field) {
                url.searchParams.set('sorting[field]', sorting.field);
                url.searchParams.set('sorting[direction]', sorting.direction);
            }
            for (const [field, value] of Object.entries(conditions)) {
                if (typeof value === 'object') {
                    for (const [edge, bound] of Object.entries(value)) url.searchParams.set('filters[' + field + '][' + edge + ']', bound);
                } else {
                    url.searchParams.set('filters[' + field + ']', value);
                }
            }

            widget.setAttribute('aria-busy', 'true');
            status.textContent = widget.dataset.loading;
            retry.hidden = true;
            try {
                const response = await fetch(url, {
                    credentials: 'same-origin', redirect: 'error', signal: pending.signal,
                });
                if (!response.ok) throw new Error('Product grid request failed');
                const data = await response.json();
                if (!pending.signal.aborted) render(data);
            } catch {
                if (!pending.signal.aborted) {
                    status.textContent = widget.dataset.error;
                    retry.hidden = false;
                }
            } finally {
                if (request === pending) widget.removeAttribute('aria-busy');
            }
        }

        find('filter').addEventListener('click', () => { setFilters(); page = 1; load(); });
        find('reset').addEventListener('click', () => {
            filters.querySelectorAll('[data-filter-key]').forEach(input => { input.value = ''; });
            conditions = {};
            page = 1;
            load();
        });
        filters.addEventListener('keydown', event => {
            if (event.key === 'Enter' && event.target.matches('input')) {
                event.preventDefault();
                setFilters();
                page = 1;
                load();
            }
        });
        previous.addEventListener('click', () => { if (page > 1) { page--; load(); } });
        next.addEventListener('click', () => { if (page < Math.ceil(total / budget)) { page++; load(); } });
        retry.addEventListener('click', load);
        const observer = new IntersectionObserver(entries => {
            if (entries.some(entry => entry.isIntersecting)) {
                observer.disconnect();
                load();
            }
        }, { rootMargin: '160px' });
        observer.observe(widget);
    }
})();
