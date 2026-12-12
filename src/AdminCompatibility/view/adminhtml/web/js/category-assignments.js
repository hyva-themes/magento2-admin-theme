/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const panel = document.querySelector('[data-assignments-url]');
    if (!panel) return;

    const form = panel.closest('form');
    const payload = panel.querySelector('[data-category-assignment-payload]');
    const search = panel.querySelector('[data-assignment-search]');
    const field = panel.querySelector('[data-assignment-field]');
    const membership = panel.querySelector('[data-assignment-membership]');
    const status = panel.querySelector('[data-assignment-status]');
    const rows = panel.querySelector('[data-assignment-rows]');
    const row = panel.querySelector('[data-assignment-row]');
    const pagination = panel.querySelector('[data-assignment-pagination]');
    const previous = pagination.querySelector('[data-assignment-page="previous"]');
    const next = pagination.querySelector('[data-assignment-page="next"]');
    const sorts = [...panel.querySelectorAll('[data-assignment-sort]')];
    const { json, parse, formKey } = window.hyvaAdminUtils;
    let positions = payload.disabled ? undefined : parse(payload.value, {}, 'category product positions');
    let initial = positions === undefined ? undefined : JSON.stringify(json(payload, 'assignmentOriginal', {}));
    let limit;
    let pending;
    let page = 1;
    let sort = 'position';
    let direction = 'asc';

    function updatePayload() {
        payload.value = JSON.stringify(positions);
        payload.disabled = payload.value === initial;
        payload.dispatchEvent(new Event('input', {bubbles: true}));
    }

    function renderProduct(product) {
        const element = row.content.firstElementChild.cloneNode(true);
        for (const cell of element.querySelectorAll('[data-assignment-value]')) {
            const key = cell.dataset.assignmentValue;
            cell.textContent = product[key];
            if (key === 'status') cell.toggleAttribute('data-enabled', product.enabled);
        }
        const assign = element.querySelector('[data-assignment-check]');
        const position = element.querySelector('[data-assignment-position]');
        assign.setAttribute('aria-label', panel.dataset.assignmentsCheck.replace('%1', () => product.name));
        position.setAttribute('aria-label', panel.dataset.assignmentsPosition.replace('%1', () => product.name));
        assign.checked = Object.hasOwn(positions, product.id);
        position.disabled = !assign.checked;
        position.value = positions[product.id] ?? '0';

        assign.addEventListener('change', () => {
            if (assign.checked && Object.keys(positions).length >= limit) {
                assign.checked = false;
                status.textContent = panel.dataset.assignmentsLimit;
                return;
            }
            position.disabled = !assign.checked;
            if (assign.checked) {
                if (!position.validity.valid) position.value = '0';
                positions[product.id] = String(position.valueAsNumber);
            } else {
                delete positions[product.id];
            }
            updatePayload();
        });
        position.addEventListener('input', () => {
            if (!position.validity.valid) return;
            positions[product.id] = String(position.valueAsNumber);
            updatePayload();
        });
        return element;
    }

    async function load(target = 1) {
        pending?.abort();
        const request = new AbortController();
        pending = request;
        panel.setAttribute('aria-busy', 'true');
        const body = new URLSearchParams({
            form_key: formKey(form),
            query: search.value.trim(), field: field.value, membership: membership.value,
            sort, direction, page: String(target),
        });
        if (positions) body.set('selection', JSON.stringify(Object.keys(positions).map(Number)));
        try {
            const response = await fetch(panel.dataset.assignmentsUrl, {
                method: 'POST', body, signal: request.signal, credentials: 'same-origin', redirect: 'error',
            });
            if (!response.ok) throw new Error();
            const result = await response.json();
            if (positions === undefined) {
                positions = result.positions;
                initial = JSON.stringify(positions);
            }
            limit = result.limit;
            rows.replaceChildren(...result.items.map(renderProduct));
            page = result.page;
            previous.disabled = page <= 1;
            next.disabled = page >= result.pages;
            pagination.hidden = result.pages <= 1;
            status.textContent = result.total
                ? panel.dataset.assignmentsCount.replace('%1', result.total).replace('%2', page).replace('%3', result.pages)
                : panel.dataset.assignmentsEmpty;
            for (const button of sorts) {
                const heading = button.closest('th');
                if (button.dataset.assignmentSort === sort) {
                    heading.setAttribute('aria-sort', direction === 'asc' ? 'ascending' : 'descending');
                } else {
                    heading.removeAttribute('aria-sort');
                }
            }
        } catch (error) {
            if (error.name !== 'AbortError') status.textContent = panel.dataset.assignmentsError;
        } finally {
            if (request === pending) {
                pending = null;
                panel.removeAttribute('aria-busy');
            }
        }
    }

    // The list sits in the "Manage products" dialog (category/products.phtml): it loads when the dialog first opens.
    panel.addEventListener('hyva:category-products-open', () => {
        if (positions === undefined && !pending) load();
    });
    panel.querySelector('[data-assignment-apply]').addEventListener('click', () => load());
    search.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        load();
    });
    for (const control of [field, membership]) control.addEventListener('change', () => load());
    previous.addEventListener('click', () => load(page - 1));
    next.addEventListener('click', () => load(page + 1));
    for (const button of sorts) {
        button.addEventListener('click', () => {
            const nextSort = button.dataset.assignmentSort;
            direction = nextSort === sort && direction === 'asc' ? 'desc' : 'asc';
            sort = nextSort;
            load();
        });
    }
    if (!payload.disabled) load();
})();
