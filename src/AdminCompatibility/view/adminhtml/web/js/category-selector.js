/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The shared category selector, the product selector's sibling. A page renders
 * Hyva_AdminCompatibility::category/selector.phtml once (the layout handle hyva_admin_category_selector does), then:
 *
 *   // A dialog: resolves with the chosen categories ({id, name, path, parents, active, children}) or null.
 *   const categories = await window.hyvaAdminCategorySelector.open({ selected: ['3', '12'], store: 1 });
 *
 *   // A field: the control keeps its name and value shape (a <select> keeps selected options, a text input keeps
 *   // comma-separated IDs); it is hidden and the selection shows as chips with a "Choose categories" button.
 *   window.hyvaAdminCategorySelector.attach(control, { multiple: true, store: 0 });
 *
 *   // presentation "inline" (Record inputs I-19, the product page): the list opens under the field instead of a
 *   // dialog, with search, All / Chosen and Clear; a tick applies at once, Escape or a click outside closes it. A
 *   // footerAction {label, target} adds a button under the list that closes it and clicks the element #target.
 *
 * Controls marked data-category-selector-field='{"multiple":true,"store":0}' are attached when the script loads and
 * when a container dispatches hyva:admin-category-selector:mount. An attached control dispatches input and change
 * when the selection changes, then hyva:admin-category-selector:change with detail {ids, categories}.
 */
(() => {
    'use strict';

    if (window.hyvaAdminCategorySelector) return;

    const SEARCH_DELAY = 150;
    const CHIP_LIMIT = 8;
    const string = value => value === null || value === undefined ? '' : String(value);
    const format = (template, ...values) => values.reduce((text, value, index) => text.replace('%' + (index + 1), value), template);
    const validId = id => /^[1-9][0-9]*$/.test(id);
    const attached = new WeakMap();
    // Categories as the endpoint returned them, and names guessed from a select's own labels until those arrive.
    const known = new Map();
    const guesses = new Map();
    let active = null;

    function templates() {
        const find = name => document.querySelector('template[data-' + name + ']');
        const dialog = find('category-selector');
        if (!dialog) throw new Error('The category selector template is not on this page');
        return {
            dialog,
            node: find('category-selector-node'),
            loading: find('category-selector-loading'),
            review: find('category-selector-review-item'),
            field: find('category-field'),
            chip: find('category-field-chip'),
            more: find('category-field-more'),
            tokens: find('category-field-tokens'),
            token: find('category-field-token'),
            inline: find('category-selector-inline'),
        };
    }

    const clone = template => template.content.firstElementChild.cloneNode(true);
    const labels = () => JSON.parse(templates().dialog.dataset.labels);
    const keyOf = (store, id) => store + ':' + id;

    function normalise(node) {
        const id = string(node?.id);
        if (!validId(id)) return null;
        return {
            id,
            name: string(node.name) || '#' + id,
            path: Array.isArray(node.path) ? node.path.map(string) : [],
            parents: Array.isArray(node.parents) ? node.parents.map(string) : [],
            active: node.active !== false,
            children: Number(node.children) || 0,
        };
    }

    function remember(store, node) {
        const category = normalise(node);
        if (category) known.set(keyOf(store, category.id), category);
        return category;
    }

    const fullPath = (category, separator) => [...category.path, category.name].join(separator);

    async function request(params, signal) {
        const url = new URL(templates().dialog.dataset.url, location.href);
        if (url.origin !== location.origin) throw new Error('Unexpected category endpoint');
        for (const [name, value] of Object.entries(params)) url.searchParams.set(name, value);
        const response = await fetch(url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            cache: 'no-store', mode: 'same-origin', redirect: 'error', signal,
        });
        const data = response.ok ? await response.json() : null;
        if (!Array.isArray(data?.items)) throw new Error('Categories unavailable');
        const store = string(params.store ?? 0);
        return { ...data, items: data.items.map(item => remember(store, item)).filter(Boolean) };
    }

    // Chips of several fields on one page ask for their names together.
    const pendingLookups = new Map();
    function lookup(ids, store = 0) {
        store = string(store);
        const missing = [...new Set(ids.map(string))].filter(id => validId(id) && !known.has(keyOf(store, id)));
        if (!missing.length) return Promise.resolve(ids.map(id => known.get(keyOf(store, string(id)))).filter(Boolean));
        let batch = pendingLookups.get(store);
        if (!batch) {
            batch = { ids: new Set() };
            batch.promise = new Promise(resolve => queueMicrotask(resolve)).then(() => {
                pendingLookups.delete(store);
                const all = [...batch.ids];
                const chunks = [];
                for (let index = 0; index < all.length; index += 400) chunks.push(all.slice(index, index + 400));
                return Promise.all(chunks.map(chunk => request({ mode: 'lookup', ids: chunk.join(','), store })));
            });
            pendingLookups.set(store, batch);
        }
        missing.forEach(id => batch.ids.add(id));
        return batch.promise.then(
            () => ids.map(id => known.get(keyOf(store, string(id)))).filter(Boolean),
            () => ids.map(id => known.get(keyOf(store, string(id)))).filter(Boolean),
        );
    }

    function open(options = {}) {
        // An inline list closes when another selector opens; a dialog is modal, so nothing else opens over it.
        if (active?.inline) active.close();
        if (active) return Promise.resolve(null);
        const parts = templates();
        const inline = options.inline === true && parts.inline && options.anchor instanceof Element;
        const text = { ...JSON.parse(parts.dialog.dataset.labels), ...(options.labels ?? {}) };
        const multiple = options.multiple !== false;
        const store = string(Number.parseInt(options.store, 10) || 0);
        const selected = new Map();
        for (const entry of options.selected ?? []) {
            const id = string(typeof entry === 'object' ? entry?.id : entry);
            if (!validId(id)) continue;
            selected.set(id, known.get(keyOf(store, id)) ?? (typeof entry === 'object' ? normalise(entry) : null)
                ?? { id, name: '#' + id, path: [], parents: [], active: true, children: 0 });
        }
        // Chips may only have guessed names and no ancestors; the "selected inside" hints need the real ones.
        const unresolved = [...selected.keys()].filter(id => !known.has(keyOf(store, id)));

        const dialog = clone(inline ? parts.inline : parts.dialog);
        const uid = 'hyva-category-selector-' + Math.random().toString(36).slice(2);
        const find = selector => dialog.querySelector('[data-cs-' + selector + ']');
        const title = find('title');
        const description = find('description');
        const searchInput = find('search');
        const reviewButton = find('review');
        const reviewCount = find('review-count');
        const scroll = find('scroll');
        const summary = find('summary');
        const tree = find('tree');
        const list = find('list');
        const state = find('state');
        const stateAction = find('state-action');
        const count = find('count');
        const clearAll = find('clear');
        const error = find('error');
        const confirm = find('confirm');
        const keys = find('keys');
        const allButton = find('all-view');
        const footer = find('footer');
        const opener = options.opener ?? document.activeElement;
        // Inline, a store's single root ("Default Category") is left out: its children are the first level.
        let skipRoot = '';
        const changed = () => options.onChange?.([...selected.values()]);

        dialog.id = uid;
        title.id = uid + '-title';
        title.textContent = options.title || (multiple ? text.title : text.titleSingle);
        dialog.setAttribute('aria-labelledby', title.id);
        if (options.description) {
            description.id = uid + '-description';
            description.textContent = options.description;
            description.hidden = false;
            dialog.setAttribute('aria-describedby', description.id);
        }
        keys.id = uid + '-keys';
        tree.setAttribute('aria-labelledby', title.id);
        tree.setAttribute('aria-describedby', keys.id);
        tree.setAttribute('aria-multiselectable', String(multiple));
        confirm.textContent = options.confirmLabel || (multiple ? text.confirm : text.confirmSingle);
        if (!multiple) reviewButton.hidden = true;
        if (allButton && !multiple) allButton.hidden = true;
        if (footer && options.footerAction?.label && options.footerAction.target) {
            const action = document.createElement('button');
            action.type = 'button';
            action.className = clearAll.className;
            action.textContent = options.footerAction.label;
            action.addEventListener('click', () => {
                closeDialog();
                document.getElementById(options.footerAction.target)?.click();
            });
            footer.append(action);
        }
        // On a dialog the review is a pressed button; inline it is the second of All / Chosen.
        const reviewing = () => reviewButton.getAttribute('aria-pressed') === 'true';
        const setReviewing = on => {
            reviewButton.setAttribute('aria-pressed', String(on));
            allButton?.setAttribute('aria-pressed', String(!on));
        };

        const nodes = new Map();
        let view = 'tree';
        let result = 'cancel';
        let searchTimer = 0;
        let searchRequest = null;
        let lastTerm = '';
        const controllers = new Set();
        const track = () => {
            const controller = new AbortController();
            controllers.add(controller);
            return controller;
        };

        function insideCounts() {
            const counts = new Map();
            for (const node of selected.values()) {
                for (const parent of node.parents) counts.set(parent, (counts.get(parent) ?? 0) + 1);
            }
            return counts;
        }

        function paint(item) {
            const node = nodes.get(item);
            if (!node) return;
            const on = selected.has(node.id);
            const row = item.querySelector('[data-cs-row]');
            item.setAttribute('aria-selected', String(on));
            row.dataset.selected = String(on);
            row.querySelector('[data-cs-check]').checked = on;
        }

        function update() {
            const counts = insideCounts();
            for (const item of dialog.querySelectorAll('[role="treeitem"]')) {
                paint(item);
                const node = nodes.get(item);
                const inside = item.querySelector(':scope > [data-cs-row] [data-cs-inside]');
                const hint = node && view === 'tree' ? counts.get(node.id) ?? 0 : 0;
                // The hint matters most on a closed branch; an open one shows its selected children itself.
                inside.hidden = hint === 0 || item.getAttribute('aria-expanded') === 'true';
                inside.textContent = format(text.inside, hint);
                const none = item.querySelector(':scope > [data-cs-row] [data-cs-none]');
                if (none) none.hidden = hint === 0;
            }
            const size = selected.size;
            reviewCount.textContent = String(size);
            count.textContent = multiple ? (size ? format(text.selected, size) : text.selectedNone)
                : (size ? fullPath([...selected.values()][0], text.separator) : text.selectedNone);
            clearAll.hidden = !multiple || size === 0;
            confirm.disabled = size === 0 && !options.allowEmpty;
            if (view === 'review') renderReview();
        }

        function toggle(node, force) {
            const on = force ?? !selected.has(node.id);
            if (!multiple) selected.clear();
            if (on) selected.set(node.id, node);
            else selected.delete(node.id);
            error.hidden = true;
            update();
            changed();
        }

        function showState(kind, message = '') {
            const texts = {
                loading: [text.loading, '', ''],
                empty: [text.empty, text.emptyHint, ''],
                tree: [text.tree, '', ''],
                review: [text.reviewEmpty, text.reviewEmptyHint, ''],
                failed: [message || text.failed, text.failedHint, text.retry],
            }[kind];
            state.hidden = !texts;
            if (!texts) return;
            find('state-title').textContent = texts[0];
            find('state-hint').textContent = texts[1];
            stateAction.textContent = texts[2];
            stateAction.hidden = texts[2] === '';
        }

        function highlight(target, name, term) {
            const index = term ? name.toLocaleLowerCase().indexOf(term.toLocaleLowerCase()) : -1;
            if (index < 0) {
                target.textContent = name;
                return;
            }
            const mark = document.createElement('mark');
            mark.className = 'bg-transparent font-semibold text-ink';
            mark.textContent = name.slice(index, index + term.length);
            target.replaceChildren(name.slice(0, index), mark, name.slice(index + term.length));
        }

        function renderNode(node, level, flat = false, term = '') {
            const item = clone(parts.node);
            const row = item.querySelector('[data-cs-row]');
            const toggleArrow = item.querySelector('[data-cs-toggle]');
            const name = item.querySelector('[data-cs-name]');
            const path = item.querySelector('[data-cs-path]');
            const check = item.querySelector('[data-cs-check]');
            const children = item.querySelector('[data-cs-children]');
            nodes.set(item, node);
            item.id = uid + '-node-' + (flat ? 'hit-' : '') + node.id;
            item.dataset.csId = node.id;
            item.setAttribute('aria-level', String(level));
            row.style.setProperty('--node-level', String(flat ? 0 : level - 1));
            children.style.setProperty('--node-level', String(level - 1));
            check.type = multiple ? 'checkbox' : 'radio';
            highlight(name, node.name, term);
            if (flat && node.path.length) {
                path.textContent = node.path.join(text.separator);
                path.hidden = false;
            }
            row.title = fullPath(node, text.separator);
            if (!node.active) {
                row.dataset.inactive = 'true';
                const badge = item.querySelector('[data-cs-inactive]');
                badge.textContent = text.inactive;
                badge.hidden = false;
            }
            const branch = !flat && node.children > 0;
            toggleArrow.dataset.leaf = String(!branch);
            if (branch) {
                item.setAttribute('aria-expanded', 'false');
                toggleArrow.addEventListener('click', event => {
                    event.stopPropagation();
                    setExpanded(item, item.getAttribute('aria-expanded') !== 'true');
                    focusItem(item);
                });
            } else {
                children.remove();
            }
            const actions = item.querySelector('[data-cs-actions]');
            if (multiple && node.children > 0) {
                actions.hidden = false;
                actions.querySelector('[data-cs-all]').addEventListener('click', event => {
                    event.stopPropagation();
                    selectInside(node, true);
                });
                actions.querySelector('[data-cs-none]').addEventListener('click', event => {
                    event.stopPropagation();
                    selectInside(node, false);
                });
            } else {
                actions.remove();
            }
            row.addEventListener('click', () => {
                toggle(node, multiple ? undefined : true);
                focusItem(item);
            });
            row.addEventListener('dblclick', () => {
                if (!multiple) confirm.click();
            });
            paint(item);
            return item;
        }

        function loadingRow(level) {
            const row = clone(parts.loading);
            row.style.setProperty('--node-level', String(level));
            row.querySelector('[data-cs-loading-text]').textContent = text.loadingBranch;
            return row;
        }

        async function loadChildren(item) {
            const node = nodes.get(item);
            const group = item.querySelector(':scope > [data-cs-children]');
            if (!node || !group || group.dataset.loaded) return;
            group.dataset.loaded = 'loading';
            const level = Number(item.getAttribute('aria-level')) + 1;
            group.replaceChildren(loadingRow(level - 1));
            item.setAttribute('aria-busy', 'true');
            const controller = track();
            try {
                const data = await request({ mode: 'children', parent: node.id, store }, controller.signal);
                group.replaceChildren(...data.items.map(child => renderNode(child, level)));
                group.dataset.loaded = 'true';
                if (!data.items.length) {
                    node.children = 0;
                    item.removeAttribute('aria-expanded');
                    item.querySelector('[data-cs-toggle]').dataset.leaf = 'true';
                }
            } catch {
                if (controller.signal.aborted) return;
                delete group.dataset.loaded;
                group.replaceChildren();
                setExpanded(item, false);
                error.textContent = text.failed;
                error.hidden = false;
            } finally {
                controllers.delete(controller);
                item.removeAttribute('aria-busy');
                update();
            }
        }

        function setExpanded(item, expanded) {
            const group = item.querySelector(':scope > [data-cs-children]');
            if (!group) return;
            item.setAttribute('aria-expanded', String(expanded));
            item.querySelector(':scope > [data-cs-row] [data-cs-toggle]').dataset.expanded = String(expanded);
            group.hidden = !expanded;
            if (expanded) loadChildren(item);
            update();
        }

        async function selectInside(node, on) {
            if (!on) {
                for (const [id, entry] of selected) {
                    if (entry.parents.includes(node.id)) selected.delete(id);
                }
                update();
                changed();
                return;
            }
            const controller = track();
            try {
                const data = await request({ mode: 'branch', parent: node.id, store }, controller.signal);
                if (data.tooMany) {
                    error.textContent = format(text.tooMany, data.limit);
                    error.hidden = false;
                    return;
                }
                for (const child of data.items) selected.set(child.id, child);
                error.hidden = true;
                changed();
            } catch {
                if (controller.signal.aborted) return;
                error.textContent = format(text.branchFailed, node.name);
                error.hidden = false;
            } finally {
                controllers.delete(controller);
                update();
            }
        }

        const visibleItems = () => [...(view === 'tree' ? tree : list).querySelectorAll('[role="treeitem"]')]
            .filter(item => !item.parentElement.closest('[hidden]'));

        function focusItem(item, scrollIntoView = true) {
            if (!item) return;
            for (const other of dialog.querySelectorAll('[role="treeitem"][tabindex="0"]')) other.tabIndex = -1;
            item.tabIndex = 0;
            item.focus({ preventScroll: !scrollIntoView });
            if (scrollIntoView) item.querySelector('[data-cs-row]').scrollIntoView({ block: 'nearest' });
        }

        function onTreeKey(event) {
            const item = event.target.closest('[role="treeitem"]');
            if (!item || event.target !== item) return;
            const items = visibleItems();
            const index = items.indexOf(item);
            const node = nodes.get(item);
            const rtl = item.matches(':dir(rtl)');
            const key = rtl && event.key === 'ArrowLeft' ? 'ArrowRight' : rtl && event.key === 'ArrowRight' ? 'ArrowLeft' : event.key;
            const expandable = item.hasAttribute('aria-expanded');
            const expanded = item.getAttribute('aria-expanded') === 'true';
            const go = target => {
                event.preventDefault();
                focusItem(target);
            };
            switch (key) {
                case 'ArrowDown': return go(items[index + 1]);
                case 'ArrowUp': return go(items[index - 1]);
                case 'Home': return go(items[0]);
                case 'End': return go(items[items.length - 1]);
                case 'ArrowRight':
                    event.preventDefault();
                    if (expandable && !expanded) setExpanded(item, true);
                    else if (expanded) focusItem(item.querySelector(':scope > [data-cs-children] > [role="treeitem"]'));
                    return;
                case 'ArrowLeft':
                    event.preventDefault();
                    if (expanded) setExpanded(item, false);
                    else focusItem(item.parentElement.closest('[role="treeitem"]'));
                    return;
                case '*': {
                    event.preventDefault();
                    const siblings = item.parentElement.querySelectorAll(':scope > [role="treeitem"][aria-expanded="false"]');
                    siblings.forEach(sibling => setExpanded(sibling, true));
                    return;
                }
                case ' ':
                case 'Enter':
                    event.preventDefault();
                    if (event.repeat) return;
                    if (event.shiftKey && multiple && node.children > 0) {
                        const counts = insideCounts();
                        selectInside(node, !(counts.get(node.id) > 0));
                        return;
                    }
                    if (!multiple) {
                        toggle(node, true);
                        if (key === 'Enter') confirm.click();
                        return;
                    }
                    toggle(node);
                    return;
                default:
                    // Typing anywhere in the tree searches.
                    if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey && event.key !== ' ') {
                        event.preventDefault();
                        searchInput.focus();
                        searchInput.setRangeText(event.key, searchInput.selectionStart ?? searchInput.value.length,
                            searchInput.selectionEnd ?? searchInput.value.length, 'end');
                        searchInput.dispatchEvent(new Event('input'));
                    }
            }
        }

        async function loadRoots() {
            const controller = track();
            showState('loading');
            tree.setAttribute('aria-busy', 'true');
            try {
                let data = await request({ mode: 'children', parent: 1, store }, controller.signal);
                if (inline && data.items.length === 1 && data.items[0].children > 0) {
                    skipRoot = data.items[0].id;
                    data = await request({ mode: 'children', parent: skipRoot, store }, controller.signal);
                }
                tree.replaceChildren(...data.items.map(node => renderNode(node, 1)));
                showState(data.items.length ? null : 'tree');
                // A store with one root (usually "Default Category") opens it: there is nothing else to choose between.
                const roots = [...tree.children];
                if (roots.length === 1 && roots[0].hasAttribute('aria-expanded')) setExpanded(roots[0], true);
                const first = roots[0];
                if (first) first.tabIndex = 0;
            } catch {
                if (controller.signal.aborted) return;
                tree.replaceChildren();
                showState('failed');
                stateAction.onclick = loadRoots;
            } finally {
                controllers.delete(controller);
                tree.setAttribute('aria-busy', 'false');
                update();
            }
        }

        async function search() {
            const term = searchInput.value.trim();
            clearTimeout(searchTimer);
            searchRequest?.abort();
            if (!term) {
                setView(reviewing() ? 'review' : 'tree');
                return;
            }
            setView('search');
            if (term === lastTerm && list.childElementCount) return;
            const controller = searchRequest = track();
            summary.textContent = text.searching;
            summary.hidden = false;
            list.setAttribute('aria-busy', 'true');
            try {
                const data = await request({ mode: 'search', q: term, store }, controller.signal);
                lastTerm = term;
                list.replaceChildren(...(inline ? pathTree(data.items, term) : data.items.map(node => renderNode(node, 1, true, term))));
                const first = list.querySelector('[role="treeitem"]');
                if (first) first.tabIndex = 0;
                const total = Number(data.total) || data.items.length;
                summary.textContent = total > data.items.length ? format(text.resultsSome, data.items.length, total)
                    : format(text.results, total);
                summary.hidden = !data.items.length;
                showState(data.items.length ? null : 'empty');
            } catch {
                if (controller.signal.aborted) return;
                list.replaceChildren();
                summary.hidden = true;
                showState('failed');
                stateAction.onclick = search;
            } finally {
                controllers.delete(controller);
                if (searchRequest === controller) searchRequest = null;
                list.setAttribute('aria-busy', 'false');
                update();
            }
        }

        // Inline, search results and Chosen show as the tree around them: each with its parents, opened.
        function pathTree(entries, term = '') {
            const top = [];
            const items = new Map();
            for (const entry of entries) {
                const chain = entry.parents.map((id, index) => known.get(keyOf(store, id)) ?? {
                    id, name: entry.path[index] ?? '#' + id, path: entry.path.slice(0, index),
                    parents: entry.parents.slice(0, index), active: true, children: 1,
                });
                chain.push(entry);
                if (skipRoot && chain[0]?.id === skipRoot) chain.shift();
                let parent = null;
                chain.forEach((node, index) => {
                    let item = items.get(node.id);
                    if (!item) {
                        const ancestor = index < chain.length - 1;
                        item = renderNode(ancestor ? { ...node, children: Math.max(node.children, 1) } : node, index + 1, false, term);
                        if (ancestor) item.querySelector(':scope > [data-cs-children]').dataset.loaded = 'true';
                        items.set(node.id, item);
                        (parent ? parent.querySelector(':scope > [data-cs-children]') : null)?.append(item) ?? top.push(item);
                    }
                    if (index < chain.length - 1) {
                        const group = item.querySelector(':scope > [data-cs-children]');
                        if (group) {
                            group.dataset.loaded = 'true';
                            item.setAttribute('aria-expanded', 'true');
                            item.querySelector(':scope > [data-cs-row] [data-cs-toggle]').dataset.expanded = 'true';
                            group.hidden = false;
                        }
                    }
                    parent = item;
                });
            }
            return top;
        }

        function renderReview() {
            const term = searchInput.value.trim().toLocaleLowerCase();
            const entries = [...selected.values()]
                .filter(node => !term || fullPath(node, text.separator).toLocaleLowerCase().includes(term))
                .sort((a, b) => fullPath(a, text.separator).localeCompare(fullPath(b, text.separator)));
            if (inline) {
                const focusedId = list.contains(document.activeElement) ? document.activeElement.closest('[role="treeitem"]')?.dataset.csId : null;
                list.replaceChildren(...pathTree(entries));
                const first = (focusedId && list.querySelector(`[data-cs-id="${CSS.escape(focusedId)}"]`)) || list.querySelector('[role="treeitem"]');
                if (first) first.tabIndex = 0;
                if (focusedId && first) first.focus({ preventScroll: true });
                summary.hidden = true;
                showState(entries.length ? null : 'review');
                return;
            }
            const focused = list.contains(document.activeElement) ? [...list.children].indexOf(document.activeElement.closest('li')) : -1;
            list.replaceChildren(...entries.map(node => {
                const item = clone(parts.review);
                item.querySelector('[data-cs-name]').textContent = node.name;
                item.querySelector('[data-cs-path]').textContent = node.path.join(text.separator);
                if (!node.active) {
                    item.dataset.inactive = 'true';
                    const badge = item.querySelector('[data-cs-inactive]');
                    badge.textContent = text.inactive;
                    badge.hidden = false;
                }
                const remove = item.querySelector('[data-cs-remove]');
                remove.setAttribute('aria-label', format(text.remove, fullPath(node, text.separator)));
                remove.addEventListener('click', () => toggle(node, false));
                return item;
            }));
            if (focused >= 0) {
                const next = list.children[Math.min(focused, list.childElementCount - 1)];
                (next?.querySelector('[data-cs-remove]') ?? searchInput).focus();
            }
            summary.hidden = true;
            showState(entries.length ? null : 'review');
        }

        function setView(next) {
            view = next;
            tree.hidden = next !== 'tree';
            list.hidden = next === 'tree';
            const treeView = next === 'search' || (inline && next === 'review');
            list.setAttribute('role', treeView ? 'tree' : 'list');
            if (treeView) {
                list.setAttribute('aria-labelledby', title.id);
                list.setAttribute('aria-describedby', keys.id);
                list.setAttribute('aria-multiselectable', String(multiple));
            } else {
                list.removeAttribute('aria-labelledby');
                list.removeAttribute('aria-describedby');
                list.removeAttribute('aria-multiselectable');
            }
            if (next !== 'search') {
                lastTerm = '';
                summary.hidden = true;
            }
            if (next === 'tree') showState(tree.childElementCount ? null : (tree.getAttribute('aria-busy') === 'true' ? 'loading' : 'tree'));
            if (next === 'review') renderReview();
            update();
        }

        searchInput.addEventListener('input', () => {
            if (reviewing()) {
                renderReview();
                return;
            }
            clearTimeout(searchTimer);
            searchTimer = setTimeout(search, searchInput.value.trim() ? SEARCH_DELAY : 0);
        });
        searchInput.addEventListener('keydown', event => {
            if (event.key === 'Enter') {
                event.preventDefault();
                if (!reviewing()) search();
            } else if (event.key === 'ArrowDown') {
                const first = visibleItems()[0];
                if (first) {
                    event.preventDefault();
                    focusItem(first);
                }
            } else if (event.key === 'Escape' && searchInput.value) {
                event.preventDefault();
                searchInput.value = '';
                search();
            }
        });
        tree.addEventListener('keydown', onTreeKey);
        list.addEventListener('keydown', event => {
            if (view === 'search' || (inline && view === 'review')) onTreeKey(event);
        });
        // Roving focus: the tree is one stop; the focused item is remembered.
        for (const container of [tree, list]) {
            container.addEventListener('focusin', event => {
                const item = event.target.closest('[role="treeitem"]');
                if (item && item.tabIndex !== 0) focusItem(item, false);
            });
        }
        reviewButton.addEventListener('click', () => {
            const on = inline || !reviewing();
            setReviewing(on);
            if (on) setView('review');
            else search();
        });
        allButton?.addEventListener('click', () => {
            setReviewing(false);
            search();
        });
        clearAll.addEventListener('click', () => {
            selected.clear();
            update();
            changed();
            searchInput.focus();
        });
        stateAction.addEventListener('click', () => stateAction.onclick?.());
        for (const cancel of dialog.querySelectorAll('[data-cs-cancel]')) cancel.addEventListener('click', () => closeDialog());
        confirm.addEventListener('click', () => {
            if (confirm.disabled) return;
            result = 'confirm';
            closeDialog();
        });

        // Inline, the list closes with Escape (focus back on the field), a click outside, or focus leaving it.
        let closeInline = null;
        function closeDialog(refocus = true) {
            if (!inline) {
                dialog.close();
                return;
            }
            closeInline?.(refocus);
        }

        return new Promise(resolve => {
            const finish = (refocus = true) => {
                clearTimeout(searchTimer);
                controllers.forEach(controller => controller.abort());
                dialog.remove();
                active = null;
                if (refocus && opener instanceof HTMLElement && opener.isConnected) opener.focus({ preventScroll: true });
                // Inline, every tick already applied; closing confirms nothing more.
                const chosen = result === 'confirm' || inline ? [...selected.values()] : null;
                options.onClose?.(inline ? 'close' : result, chosen);
                resolve(inline ? null : chosen);
            };
            if (inline) {
                const anchor = options.anchor;
                const outside = event => {
                    if (!dialog.contains(event.target) && !anchor.contains(event.target)) closeInline(false);
                };
                const leave = event => {
                    const next = event.relatedTarget;
                    if (next instanceof Node && !dialog.contains(next) && !anchor.contains(next)) closeInline(false);
                };
                const escape = event => {
                    if (event.key === 'Escape' && !event.defaultPrevented) {
                        event.preventDefault();
                        event.stopPropagation();
                        closeInline(true);
                    }
                };
                closeInline = refocus => {
                    if (!dialog.isConnected) return;
                    document.removeEventListener('pointerdown', outside, true);
                    dialog.removeEventListener('focusout', leave);
                    dialog.removeEventListener('keydown', escape);
                    finish(refocus);
                };
                document.addEventListener('pointerdown', outside, true);
                dialog.addEventListener('focusout', leave);
                dialog.addEventListener('keydown', escape);
                dialog.inline = true;
                dialog.close = () => closeInline(false);
                // A chip removed while the list is open: the list follows.
                dialog.sync = categories => {
                    selected.clear();
                    for (const category of categories) selected.set(category.id, category);
                    update();
                };
                active = dialog;
                anchor.append(dialog);
                update();
                searchInput.focus();
            } else {
                dialog.addEventListener('close', () => finish(), { once: true });
                active = dialog;
                (options.container ?? document.body).append(dialog);
                update();
                dialog.showModal();
                searchInput.focus();
            }
            loadRoots();
            if (unresolved.length) {
                lookup(unresolved, store).then(found => {
                    for (const node of found) {
                        if (selected.has(node.id)) selected.set(node.id, node);
                    }
                    update();
                });
            }
        });
    }

    /** A control's selected IDs: a select's selected options, or a text input's comma-separated IDs. */
    function read(control) {
        if (control instanceof HTMLSelectElement) return [...control.selectedOptions].map(option => option.value).filter(validId);
        return string(control.value).split(/\s*[,;]\s*/).filter(validId);
    }

    function write(control, categories, multiple, separator) {
        const ids = categories.map(category => category.id);
        if (control instanceof HTMLSelectElement) {
            const wanted = new Set(ids);
            for (const option of control.options) option.selected = wanted.has(option.value);
            for (const category of categories) {
                if (![...control.options].some(option => option.value === category.id)) {
                    control.add(new Option(fullPath(category, separator), category.id, true, true));
                }
            }
        } else {
            control.value = (multiple ? ids : ids.slice(0, 1)).join(',');
        }
    }

    function attach(control, settings = {}) {
        if (!(control instanceof HTMLSelectElement || control instanceof HTMLInputElement)) return null;
        if (attached.has(control)) return attached.get(control);
        const parts = templates();
        let config = {};
        try {
            config = JSON.parse(control.dataset.categorySelectorField || '{}') ?? {};
        } catch {
            config = {};
        }
        config = { ...config, ...settings };
        const text = { ...labels(), ...(config.labels ?? {}) };
        const multiple = control instanceof HTMLSelectElement ? control.multiple && config.multiple !== false : config.multiple !== false;
        const store = string(Number.parseInt(config.store, 10) || 0);
        const limit = Number(config.chipLimit) > 0 ? Number(config.chipLimit) : CHIP_LIMIT;
        for (const node of config.nodes ?? []) remember(store, node);
        // A select's own labels ("Parent / Child") stand in until the names arrive.
        const guess = () => {
            if (!(control instanceof HTMLSelectElement)) return;
            for (const option of control.selectedOptions) {
                const key = keyOf(store, option.value);
                if (!validId(option.value) || known.has(key) || guesses.has(key)) continue;
                const segments = option.label.split(text.separator);
                guesses.set(key, {
                    id: option.value, name: segments.pop() || option.label, path: segments, parents: [], active: true, children: 0,
                });
            }
        };

        // "tokens": the Record inputs token field (a select-looking box, tokens keyed by their path, a summary line).
        const tokens = config.appearance === 'tokens' && parts.tokens && parts.token;
        const field = clone(tokens ? parts.tokens : parts.field);
        const summary = field.querySelector('[data-category-field-summary]');
        const chips = field.querySelector('[data-category-field-chips]');
        const empty = field.querySelector('[data-category-field-empty]');
        const choose = field.querySelector('[data-category-field-choose]');
        const chooseLabel = field.querySelector('[data-category-field-choose-label]');
        const uid = (control.id || 'hyva-category-field-' + Math.random().toString(36).slice(2)) + '-categories';
        field.id = uid;
        choose.id = uid + '-choose';
        empty.id = uid + '-empty';
        const labelIds = [...(control.labels ?? [])].map((label, index) => label.id ||= uid + '-label-' + index);
        if (labelIds.length) field.setAttribute('aria-labelledby', labelIds.join(' '));
        else if (control.getAttribute('aria-label')) field.setAttribute('aria-label', control.getAttribute('aria-label'));
        let expanded = false;
        let current = [];
        let writing = false;
        const requested = new Set();

        control.hidden = true;
        control.dataset.categorySelectorAttached = '';
        control.after(field);

        const disabled = () => control.matches(':disabled') || control.readOnly === true;
        const categoryFor = id => known.get(keyOf(store, id)) ?? guesses.get(keyOf(store, id))
            ?? { id, name: '#' + id, path: [], parents: [], active: true, children: 0 };

        function render() {
            guess();
            const ids = read(control);
            current = ids.map(categoryFor);
            const locked = disabled();
            const shown = expanded || current.length <= limit + 1 ? current : current.slice(0, limit);
            const focusedIndex = chips.contains(document.activeElement)
                ? [...chips.querySelectorAll('button')].indexOf(document.activeElement) : -1;
            chips.replaceChildren(...shown.map(category => {
                const chip = clone(tokens ? parts.token : parts.chip);
                const path = fullPath(category, text.separator);
                chip.title = path;
                chip.querySelector('[data-category-chip-name]').textContent = category.name;
                const key = chip.querySelector('[data-category-chip-key]');
                // The key leaves out the root category, which every path shares; the tooltip keeps the full path.
                if (key && category.path.length > 1) {
                    key.textContent = category.path.slice(1).join(text.keySeparator || ' › ') + (text.keySeparator || ' › ').trimEnd();
                    key.hidden = false;
                }
                if (!category.active) {
                    chip.dataset.inactive = 'true';
                    chip.querySelector('[data-category-chip-state]').textContent = ' (' + text.inactive + ')';
                }
                const remove = chip.querySelector('[data-category-chip-remove]');
                remove.setAttribute('aria-label', format(text.remove, path));
                if (locked) remove.remove();
                else remove.addEventListener('click', () => {
                    const next = read(control).filter(id => id !== category.id).map(categoryFor);
                    set(next);
                    inlineOpen?.sync?.(next);
                });
                return chip;
            }));
            if (current.length > shown.length || expanded && current.length > limit + 1) {
                const more = clone(parts.more);
                const button = more.querySelector('button');
                button.textContent = expanded ? text.less : format(text.more, current.length - shown.length);
                button.setAttribute('aria-expanded', String(expanded));
                button.setAttribute('aria-controls', uid);
                button.addEventListener('click', () => {
                    expanded = !expanded;
                    render();
                    chips.querySelector('[data-category-field-more]')?.focus();
                });
                chips.append(more);
            }
            if (focusedIndex >= 0) {
                const buttons = chips.querySelectorAll('button');
                (buttons[Math.min(focusedIndex, buttons.length - 1)] ?? choose).focus();
            }
            chips.hidden = current.length === 0;
            if (summary) {
                const words = config.summary ?? {};
                const line = current.length === 1 ? words.one : words.many;
                summary.textContent = current.length && line ? format(line, current.length) : '';
                summary.hidden = summary.textContent === '';
            }
            empty.hidden = current.length > 0;
            empty.textContent = multiple ? text.none : text.noneSingle;
            chooseLabel.textContent = config.chooseLabel || (current.length && !multiple ? text.change : multiple ? text.choose : text.chooseSingle);
            choose.disabled = locked;
            if (current.length) choose.removeAttribute('aria-describedby');
            else choose.setAttribute('aria-describedby', empty.id);
            // Names that were only guessed (from a select's labels or an ID) are looked up once.
            const missing = ids.filter(id => !known.has(keyOf(store, id)) && !requested.has(id));
            if (missing.length) {
                missing.forEach(id => requested.add(id));
                lookup(missing, store).then(found => found.length && render());
            }
        }

        function set(categories) {
            write(control, categories, multiple, text.separator);
            render();
            writing = true;
            try {
                control.dispatchEvent(new Event('input', { bubbles: true }));
                control.dispatchEvent(new Event('change', { bubbles: true }));
            } finally {
                writing = false;
            }
            control.dispatchEvent(new CustomEvent('hyva:admin-category-selector:change', {
                bubbles: true, detail: { ids: categories.map(category => category.id), categories },
            }));
        }

        const inlineList = config.presentation === 'inline' && Boolean(parts.inline);
        // Inline, the list opens right under the box (over the summary line), as a select's list does.
        const box = field.querySelector('[data-category-field-box]') ?? field;
        if (inlineList) {
            box.classList.add('relative');
            choose.setAttribute('aria-expanded', 'false');
        }
        let inlineOpen = null;
        choose.addEventListener('click', async () => {
            if (disabled()) return;
            if (inlineList) {
                if (inlineOpen) {
                    inlineOpen.close();
                    choose.focus();
                    return;
                }
                const pending = open({
                    multiple, store, inline: true, anchor: box,
                    selected: read(control).map(categoryFor),
                    title: config.title, labels: config.labels, allowEmpty: true, opener: choose,
                    footerAction: config.footerAction,
                    onChange: categories => set(categories),
                    onClose: () => {
                        inlineOpen = null;
                        choose.setAttribute('aria-expanded', 'false');
                    },
                });
                inlineOpen = active;
                if (inlineOpen) {
                    choose.setAttribute('aria-expanded', 'true');
                    choose.setAttribute('aria-controls', inlineOpen.id);
                }
                await pending;
                return;
            }
            const chosen = await open({
                multiple,
                store,
                selected: read(control).map(categoryFor),
                title: config.title,
                description: config.description,
                labels: config.labels,
                allowEmpty: multiple,
                opener: choose,
            });
            if (chosen) set(chosen);
        });
        // Another script may change the control (Magento's "New Category" adds and selects one).
        control.addEventListener('change', () => {
            if (!writing) render();
        });
        new MutationObserver(render).observe(control, { attributes: true, attributeFilter: ['disabled', 'readonly'] });

        const api = { element: field, control, render, get value() { return read(control); }, set: ids => set(ids.map(id => categoryFor(string(id)))) };
        attached.set(control, api);
        render();
        return api;
    }

    function mount(root = document) {
        if (!document.querySelector('template[data-category-selector]')) return;
        for (const control of root.querySelectorAll?.('[data-category-selector-field]') ?? []) attach(control);
        if (root instanceof Element && root.matches('[data-category-selector-field]')) attach(root);
    }

    window.hyvaAdminCategorySelector = {
        open,
        attach,
        lookup,
        mount,
        close: () => active?.close(),
        get isOpen() { return active !== null; },
    };
    document.addEventListener('hyva:admin-category-selector:mount', ({ target }) => mount(target));
    mount();
    document.dispatchEvent(new CustomEvent('hyva:admin-category-selector:ready'));
})();
