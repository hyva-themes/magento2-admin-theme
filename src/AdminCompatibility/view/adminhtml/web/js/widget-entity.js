/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const selectorUrl = document.currentScript?.src ? new URL('product-selector.js', document.currentScript.src) : null;

    function initialize(picker) {
        const trigger = picker.querySelector('[data-widget-entity-open]');
        const input = picker.querySelector('[data-widget-entity-value]');
        const summary = picker.querySelector('[data-widget-entity-summary]');
        const missing = picker.querySelector('[data-widget-entity-missing]');
        const filter = input.hasAttribute('data-widget-entity-filter');
        const multiple = picker.dataset.widgetEntityMultiple;
        const clear = filter ? picker.querySelector('[data-widget-entity-clear]') : null;
        const dialog = picker.querySelector('dialog');
        const viewport = window.visualViewport;
        const owned = selector => [...dialog.querySelectorAll(selector)].filter(element => element.closest('dialog') === dialog);
        const [list] = owned('[data-widget-entity-list]');
        const [template] = owned('[data-widget-entity-choice]');
        const filters = owned('[data-widget-entity-filter]');
        const category = filters.find(control => control.dataset.widgetEntityFilter === 'category');
        const [status] = owned('[data-widget-entity-status]');
        const [pagination] = owned('[data-widget-entity-pagination]');
        const [count] = owned('[data-widget-entity-count]');
        const index = pagination.querySelector('[data-widget-entity-index]');
        const previous = pagination.querySelector('[data-widget-entity-prev]');
        const next = pagination.querySelector('[data-widget-entity-next]');
        const url = new URL(picker.dataset.widgetEntityUrl, location.href);
        const post = picker.dataset.widgetEntityMethod === 'post';
        let current = 1;
        let pending = null;
        let applied = [];
        let draft;

        const selected = () => new Set(input.value.split(',').filter(Boolean));
        const countLabel = size => multiple.replace('%1', size);

        function updateDraft() {
            count.textContent = countLabel(draft.size);
            for (const choice of list.children) {
                choice.setAttribute('aria-pressed', String(draft.has(choice.dataset.widgetEntityId)));
            }
        }

        function label(item) {
            return [item.context, item.title, item.identifier, '#' + item.id].filter(Boolean).join(' · ');
        }

        function select(item) {
            input.value = item ? (filter ? item.id : (item.value ?? item.id)) : '';
            summary.textContent = item ? label(item) : picker.dataset.widgetEntityNone;
            missing.hidden = true;
            if (clear) clear.hidden = !item;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function row(item) {
            const button = template.content.firstElementChild.cloneNode(true);
            button.querySelector('[data-widget-entity-title]').textContent = item.title;
            button.querySelector('[data-widget-entity-meta]').textContent = [
                item.identifier, '#' + item.id, item.enabled === undefined ? ''
                    : item.enabled ? picker.dataset.widgetEntityEnabled : picker.dataset.widgetEntityDisabled,
            ].filter(Boolean).join(' · ');
            if (multiple) {
                button.dataset.widgetEntityId = item.id;
                button.setAttribute('aria-pressed', String(draft.has(item.id)));
            }
            button.addEventListener('click', () => {
                if (multiple) {
                    if (!draft.delete(item.id)) draft.add(item.id);
                    updateDraft();
                } else {
                    dialog.close();
                    select(item);
                }
            });
            return button;
        }

        async function load(page) {
            pending?.abort();
            const request = new AbortController();
            pending = request;
            for (const [key, value] of applied) url.searchParams.set(key, value);
            url.searchParams.set('choice_page', page);
            list.replaceChildren();
            status.textContent = picker.dataset.widgetEntityLoading;
            pagination.hidden = true;
            try {
                const response = await fetch(url, {
                    method: post ? 'POST' : 'GET',
                    body: post ? new URLSearchParams({ form_key: input.form.elements.namedItem('form_key').value }) : undefined,
                    mode: 'same-origin', redirect: 'error', cache: 'no-store', signal: request.signal,
                    headers: { Accept: 'application/json' },
                });
                if (!response.ok) throw new Error('Widget choices unavailable');
                const result = await response.json();
                if (request.signal.aborted) return;
                current = Math.min(page, result.pages);
                if (current < page) {
                    await load(current);
                    return;
                }
                list.replaceChildren(...result.items.map(row));
                status.textContent = result.items.length ? '' : picker.dataset.widgetEntityEmpty;
                pagination.hidden = result.pages < 2;
                index.textContent = picker.dataset.widgetEntityPageLabel.replace('%1', current).replace('%2', result.pages);
                previous.disabled = current <= 1;
                next.disabled = current >= result.pages;
            } catch {
                if (!request.signal.aborted) status.textContent = picker.dataset.widgetEntityError;
            }
        }

        function search() {
            applied = filters.map(control => [control.dataset.widgetEntityFilter, control.value.trim()]);
            load(1);
        }

        // Products open the shared product selector with a category filter; false means use this field's own dialog.
        const selectorSettings = picker.querySelector('template[data-widget-entity-selector]');
        async function openSelector() {
            if (!window.hyvaAdminProductSelector && selectorUrl) await import(selectorUrl).catch(() => null);
            const selector = window.hyvaAdminProductSelector;
            if (!selector) return false;
            const settings = JSON.parse(selectorSettings.dataset.widgetEntitySelector);
            const names = settings.params;
            let reason = null;
            const chosen = await selector.open({
                title: settings.title.replace(/\s*(?:\.\.\.|…)$/, ''),
                multiple: false,
                key: item => String(item?.id ?? ''),
                filters: ['type', 'status'],
                extraFilters: [{ name: 'category', label: settings.category, all: settings.allCategories, options: settings.categories }],
                sortable: false,
                opener: trigger,
                onClose: closed => { reason = closed; },
                source: async ({ search, filters: chosenFilters, page, signal }) => {
                    const request = new URL(picker.dataset.widgetEntityUrl, location.href);
                    request.searchParams.set(names.selector, '1');
                    request.searchParams.set('choice_page', page);
                    if (search) request.searchParams.set(names.search, search);
                    if (chosenFilters.type) request.searchParams.set(names.type, chosenFilters.type);
                    if (chosenFilters.status) request.searchParams.set(names.status, chosenFilters.status);
                    if (chosenFilters.category) request.searchParams.set('category', chosenFilters.category);
                    const response = await fetch(request, {
                        method: post ? 'POST' : 'GET',
                        body: post ? new URLSearchParams({ form_key: input.form.elements.namedItem('form_key').value }) : undefined,
                        mode: 'same-origin', redirect: 'error', cache: 'no-store', signal,
                        headers: { Accept: 'application/json' },
                    });
                    // An endpoint that does not answer the selector's query falls back to the field's own dialog.
                    if (!response.ok) throw Object.assign(new Error('Product selector unavailable'), { closeReason: 'legacy' });
                    const result = await response.json();
                    return {
                        items: result.items.map(item => ({ ...item, name: item.title, sku: item.identifier })),
                        total: Number(result.total) || 0,
                    };
                },
            });
            if (reason === 'legacy') return false;
            if (chosen?.[0]) select(chosen[0]);
            return true;
        }

        // Categories open the shared category selector when the page has it (hyva_admin_category_selector).
        async function openCategorySelector() {
            const selector = window.hyvaAdminCategorySelector;
            if (picker.dataset.widgetEntityCategories === undefined || !selector
                || !document.querySelector('template[data-category-selector]')) return false;
            const current = input.value.match(/(?:^|\/)([1-9][0-9]*)$/)?.[1];
            const chosen = await selector.open({ multiple: false, selected: current ? [current] : [], opener: trigger });
            const category = chosen?.[0];
            if (category) {
                select({
                    id: category.id, value: 'category/' + category.id, title: category.name,
                    identifier: category.path.join(' › '),
                });
            }
            return true;
        }

        function sizeSheet() {
            dialog.style.setProperty('--ha-dialog-viewport-height', `${viewport.height}px`);
        }

        trigger.addEventListener('click', async () => {
            if (selectorSettings && !multiple && await openSelector()) return;
            if (!multiple && await openCategorySelector()) return;
            if (multiple) {
                draft = selected();
                updateDraft();
            }
            if (viewport) {
                sizeSheet();
                viewport.addEventListener('resize', sizeSheet);
            }
            dialog.showModal();
            search();
        });
        owned('[data-widget-entity-close]')[0].addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => {
            pending?.abort();
            viewport?.removeEventListener('resize', sizeSheet);
            dialog.style.removeProperty('--ha-dialog-viewport-height');
            trigger.focus();
        });
        owned('[data-widget-entity-search]')[0].addEventListener('click', search);
        dialog.addEventListener('keydown', event => {
            if (event.key === 'Enter' && filters.includes(event.target)) {
                event.preventDefault();
                search();
            }
        });
        previous.addEventListener('click', () => load(current - 1));
        next.addEventListener('click', () => load(current + 1));
        category?.addEventListener('change', search);
        if (clear) {
            clear.addEventListener('click', () => {
                select(null);
                trigger.focus();
            });
        }
        if (multiple) {
            const updateSummary = () => { summary.textContent = countLabel(selected().size); };
            updateSummary();
            owned('[data-widget-entity-reset]')[0].addEventListener('click', () => {
                draft.clear();
                updateDraft();
            });
            owned('[data-widget-entity-apply]')[0].addEventListener('click', () => {
                input.value = [...draft].join(',');
                updateSummary();
                input.dispatchEvent(new Event('change', { bubbles: true }));
                dialog.close();
            });
        }

        if (!input.hasAttribute('data-widget-value-required')) return;
        input.form.addEventListener('submit', event => {
            if (event.defaultPrevented || input.disabled || input.value) return;
            event.preventDefault();
            missing.textContent = picker.dataset.widgetEntityRequired;
            missing.hidden = false;
            trigger.focus();
        });
    }

    document.querySelectorAll('[data-widget-entity]').forEach(initialize);
    document.addEventListener('hyva-admin-widget-entity-added', event => initialize(event.target));
})();
