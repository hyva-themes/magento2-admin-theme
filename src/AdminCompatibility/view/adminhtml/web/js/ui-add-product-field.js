/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The Add field (templates/ui/add-product-field.phtml): type part of a name or SKU, and the products that match show
 * under the field. ↑ ↓ move, Enter or a click adds the active one, Escape closes the results (and nothing else).
 * A product already in the list shows "Added" and cannot be added again.
 *
 *   const field = window.hyvaAdminAddProductField.create({
 *       label: 'Add a related product by name or SKU', // the input's label and placeholder
 *       source,                                       // ({ search, filters, page, pageSize, signal }) => { items, total }
 *       include: item => true,                        // which listing items may be offered
 *       isAdded: item => false,                       // shows "Added" instead of "Add"
 *       onAdd: item => {},                            // the merchant chose one
 *       more: { label, onClick },                     // an action at the foot of the results (optional)
 *       lead: 'plus',                                 // the leading icon: plus to add in place (default: search)
 *   });
 *   container.append(field.element);
 */
(() => {
    'use strict';

    if (window.hyvaAdminAddProductField) return;

    const string = value => value === null || value === undefined ? '' : String(value);
    const format = (text, ...values) => values.reduce((result, value, index) => result.replace('%' + (index + 1), value), text);
    let sequence = 0;

    function make(tag, className = '', text = '') {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text) element.textContent = text;
        return element;
    }

    function create(options) {
        const template = document.querySelector('template[data-add-product-field]');
        if (!template) throw new Error('The Add field is not on this page');
        const labels = { ...JSON.parse(template.dataset.labels), ...(options.labels ?? {}) };
        const classes = JSON.parse(template.dataset.classes);
        const icons = new Map([...template.content.querySelectorAll('template[data-add-icon]')]
            .map(icon => [icon.dataset.addIcon, icon.content.firstElementChild]));
        const icon = name => icons.get(name)?.cloneNode(true) ?? make('span');
        const pageSize = options.pageSize ?? 8;
        const include = options.include ?? (item => Number(item.entity_id) > 0);
        const isAdded = options.isAdded ?? (() => false);
        const id = 'hyva-add-product-' + (++sequence);

        const element = template.content.firstElementChild.cloneNode(true);
        const find = name => element.querySelector('[data-add-' + name + ']');
        const label = find('label');
        const input = find('input');
        const results = find('results');
        const optionList = find('options');
        const state = find('state');
        const count = find('count');
        const more = find('more');
        input.id = id;
        label.htmlFor = id;
        label.textContent = options.label ?? '';
        input.placeholder = options.placeholder ?? options.label ?? '';
        // options.lead: 'plus' for a field that adds to the list it sits under (Related list); search is the default.
        if (options.lead && icons.has('lead-' + options.lead)) find('lead').replaceChildren(icon('lead-' + options.lead));
        optionList.id = id + '-results';
        input.setAttribute('aria-controls', optionList.id);
        if (options.more) {
            more.hidden = false;
            more.textContent = options.more.label;
            more.addEventListener('click', () => {
                close();
                options.more.onClick();
            });
        }

        let request = null;
        let timer = 0;
        let found = [];
        let activeIndex = -1;
        let query = '';

        function thumbnail(url) {
            const preview = make('span', classes.thumb);
            preview.setAttribute('aria-hidden', 'true');
            const placeholder = icon('image');
            preview.append(placeholder);
            let address = null;
            try {
                address = url ? new URL(url, location.href) : null;
            } catch {
                address = null;
            }
            if (address && /^https?:$/.test(address.protocol)) {
                const image = make('img', classes.image);
                image.alt = '';
                image.loading = 'lazy';
                image.addEventListener('load', () => placeholder.remove());
                image.addEventListener('error', () => image.remove());
                image.src = address.href;
                preview.append(image);
            }
            return preview;
        }

        function highlight(text) {
            const fragment = document.createDocumentFragment();
            const index = query ? text.toLocaleLowerCase().indexOf(query.toLocaleLowerCase()) : -1;
            if (index < 0) {
                fragment.append(text);
                return fragment;
            }
            fragment.append(text.slice(0, index), make('mark', '', text.slice(index, index + query.length)),
                text.slice(index + query.length));
            return fragment;
        }

        function show(open) {
            results.hidden = !open;
            input.setAttribute('aria-expanded', String(open));
            if (!open) setActive(-1);
        }

        function close() {
            request?.abort();
            clearTimeout(timer);
            show(false);
        }

        function setActive(index) {
            const options = [...optionList.children];
            activeIndex = index < 0 || !options.length ? -1 : (index + options.length) % options.length;
            options.forEach((option, position) => {
                option.toggleAttribute('data-active', position === activeIndex);
                option.setAttribute('aria-selected', String(position === activeIndex));
            });
            const current = options[activeIndex];
            if (current) {
                input.setAttribute('aria-activedescendant', current.id);
                current.scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function draw(total) {
            optionList.replaceChildren(...found.map((item, index) => {
                const added = isAdded(item);
                const option = make('li', classes.option);
                option.id = id + '-option-' + index;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                if (added) option.setAttribute('aria-disabled', 'true');
                const text = make('span', classes.optionText);
                const name = make('span', classes.optionName);
                name.append(highlight(string(item.name) || string(item.sku)));
                const sub = make('span', classes.optionSub);
                sub.append(highlight(string(item.sku)));
                if (string(item.price)) sub.append(' · ' + string(item.price));
                text.append(name, sub);
                const action = make('span', added ? classes.optionAdded : classes.optionAdd, added ? labels.added : '');
                if (!added) action.append(icon('plus'), labels.add);
                option.append(thumbnail(item.thumbnail_src), text, action);
                // Keep focus in the input: the list is only pointed at.
                option.addEventListener('pointerdown', event => event.preventDefault());
                option.addEventListener('pointermove', () => {
                    if (activeIndex !== index) setActive(index);
                });
                option.addEventListener('click', () => choose(index));
                return option;
            }));
            state.hidden = found.length > 0;
            state.textContent = found.length ? '' : format(labels.noResults, query);
            count.textContent = total > found.length ? format(labels.resultsMore, found.length, total)
                : format(labels.resultsCount, total);
            setActive(found.length ? Math.max(0, found.findIndex(item => !isAdded(item))) : -1);
        }

        async function lookUp() {
            query = input.value.trim();
            request?.abort();
            if (!query) {
                show(false);
                return;
            }
            const current = new AbortController();
            request = current;
            count.textContent = labels.searching;
            show(true);
            try {
                const { items, total } = await options.source({ search: query, filters: {}, page: 1, pageSize,
                    signal: current.signal });
                if (current.signal.aborted) return;
                found = items.filter(include);
                draw(Math.max(total - (items.length - found.length), found.length));
            } catch {
                if (current.signal.aborted) return;
                found = [];
                optionList.replaceChildren();
                state.hidden = false;
                state.textContent = labels.searchFailed;
                count.textContent = '';
            }
        }

        function choose(index) {
            const item = found[index];
            if (!item || isAdded(item)) return;
            options.onAdd(item);
            if (input.isConnected) {
                draw(found.length);
                setActive(index);
                input.focus();
            }
        }

        // Typing a search is not an edit of the record: the form around it does not hear it.
        for (const type of ['input', 'change']) element.addEventListener(type, event => event.stopPropagation());
        input.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(lookUp, 200);
        });
        input.addEventListener('focus', () => {
            if (input.value.trim() && found.length) show(true);
        });
        input.addEventListener('blur', () => setTimeout(() => {
            if (!element.contains(document.activeElement)) show(false);
        }));
        input.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (results.hidden) {
                    if (input.value.trim()) lookUp();
                    return;
                }
                setActive(activeIndex + (event.key === 'ArrowDown' ? 1 : -1));
            } else if (event.key === 'Enter') {
                // Enter never submits the product form from here.
                event.preventDefault();
                if (!results.hidden && activeIndex >= 0) choose(activeIndex);
            } else if (event.key === 'Escape' && !results.hidden) {
                event.preventDefault();
                event.stopPropagation();
                show(false);
            }
        });

        return {
            element,
            input,
            close,
            // Redraws the results, after the list changed elsewhere.
            refresh: () => {
                if (!results.hidden && found.length) draw(found.length);
            },
        };
    }

    window.hyvaAdminAddProductField = { create };
})();
