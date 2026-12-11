/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const editor = document.querySelector('[data-category-editor]');
    if (!editor) return;

    const panel = editor.querySelector('[data-category-tree-panel]');
    const branchStatus = panel?.querySelector('[data-category-branch-status]');
    const branchError = panel?.dataset.categoryBranchError;
    const tree = panel?.querySelector('[data-category-tree]');
    const expandToggle = panel?.querySelector('[data-category-expand-toggle]');
    const rowSelector = ':scope > [data-category-row]';
    const branchLoads = new WeakMap();
    let bulkRequest;
    let collapseCount = 0;

    const refreshTree = () => document.dispatchEvent(new Event('hyva:ui-tree:refresh'));

    function setBranchExpanded(toggle, expanded) {
        const branch = document.getElementById(toggle.getAttribute('aria-controls'));
        const url = toggle.dataset.categoryBranchUrl;
        if (expanded && url) {
            if (!branchLoads.has(toggle)) {
                branchLoads.set(toggle, loadBranch(toggle, branch, url));
            }
            return branchLoads.get(toggle);
        }
        branch.hidden = !expanded;
        toggle.setAttribute('aria-expanded', String(expanded));
        return Promise.resolve(true);
    }

    async function loadBranch(toggle, branch, url) {
        const opensAfterLoad = collapseCount;
        toggle.setAttribute('aria-busy', 'true');
        branchStatus.textContent = '';
        try {
            const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', redirect: 'error'});
            if (!response.ok) throw new Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!toggle.isConnected) return true;
            const children = page.querySelector('[data-category-branch-response]');
            const node = toggle.closest('[data-category-node]');
            if (!children || children.dataset.categoryBranchResponse !== node.dataset.categoryNode) throw new Error();
            delete toggle.dataset.categoryBranchUrl;
            if (!children.childElementCount) {
                const item = node.querySelector(rowSelector + ' [role="treeitem"]');
                item?.removeAttribute('aria-expanded');
                if (document.activeElement === toggle) item?.focus();
                toggle.replaceWith(Object.assign(document.createElement('span'), {className: 'size-5 shrink-0'}));
                branch.remove();
                return true;
            }
            branch.replaceChildren(...children.children);
            if (opensAfterLoad === collapseCount) await setBranchExpanded(toggle, true);
            return true;
        } catch {
            if (toggle.isConnected) branchStatus.textContent = branchError;
            return false;
        } finally {
            toggle.removeAttribute('aria-busy');
            branchLoads.delete(toggle);
        }
    }

    // Expand all leaves catalogues (roots) as they are: only categories open and close.
    const categoryToggles = state => tree.querySelectorAll(
        `[data-category-node]:not([data-category-level="1"]) > [data-category-row] > [data-category-branch][aria-expanded="${state}"]`
    );

    async function expandAll() {
        if (!tree || tree.hasAttribute('aria-busy')) return;
        branchStatus.textContent = '';
        if (tree.querySelector('[data-category-branch-url]')) {
            const request = new AbortController();
            bulkRequest = request;
            tree.setAttribute('aria-busy', 'true');
            expandToggle?.setAttribute('aria-disabled', 'true');
            try {
                const response = await fetch(tree.dataset.categoryTreeUrl, {
                    credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: request.signal,
                });
                if (!response.ok) throw new Error();
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const list = page.querySelector('[data-category-tree-response]');
                if (!list) throw new Error();
                if (request.signal.aborted) return;
                tree.replaceChildren(list);
                tree.setAttribute('data-category-all-loaded', '');
                refreshTree();
            } catch {
                if (!request.signal.aborted) branchStatus.textContent = branchError;
                return;
            } finally {
                bulkRequest = null;
                tree.removeAttribute('aria-busy');
                expandToggle?.removeAttribute('aria-disabled');
            }
        }
        for (const toggle of tree.querySelectorAll('[data-category-branch][aria-expanded="false"]')) {
            setBranchExpanded(toggle, true);
        }
    }

    function collapseAll() {
        if (!tree || (tree.hasAttribute('aria-busy') && !bulkRequest)) return;
        bulkRequest?.abort();
        collapseCount++;
        branchStatus.textContent = '';
        for (const toggle of categoryToggles('true')) setBranchExpanded(toggle, false);
    }

    if (expandToggle && tree) {
        expandToggle.hidden = false;
        const label = () => {
            const pressed = expandToggle.getAttribute('aria-pressed') === 'true';
            expandToggle.setAttribute('aria-label', pressed ? expandToggle.dataset.labelCollapse : expandToggle.dataset.labelExpand);
        };
        expandToggle.addEventListener('click', () => {
            if (expandToggle.getAttribute('aria-disabled') === 'true') return;
            const expand = expandToggle.getAttribute('aria-pressed') !== 'true';
            expandToggle.setAttribute('aria-pressed', String(expand));
            label();
            if (expand) expandAll(); else collapseAll();
        });
        label();
    }

    editor.addEventListener('click', event => {
        const toggle = event.target.closest('[data-category-branch]');
        if (toggle && !bulkRequest) setBranchExpanded(toggle, toggle.getAttribute('aria-expanded') !== 'true');
    });
    editor.addEventListener('hyva:category-branch-expand', event => {
        event.detail.waitUntil(setBranchExpanded(event.target, true));
    });

    // The panel is a drawer below 64rem: it opens from the header and closes when it is no longer one.
    const drawerOpen = () => panel?.matches(':popover-open');
    // Beside the page the panel is as tall as the scroll pane, so it scrolls on its own.
    const pane = editor.closest('.ha-main');
    if (pane) {
        const measure = () => editor.style.setProperty('--ha-category-pane-height', pane.clientHeight + 'px');
        new ResizeObserver(measure).observe(pane);
        measure();
    }
    if (panel) {
        new ResizeObserver(() => {
            if (drawerOpen() && getComputedStyle(panel).position === 'static') panel.hidePopover();
        }).observe(editor);
        panel.addEventListener('toggle', event => {
            if (event.newState === 'open') {
                (panel.querySelector('[role="treeitem"][aria-current="page"]') ?? panel.querySelector('[data-category-tree-search]'))
                    ?.focus({preventScroll: false});
            }
        });
    }

    // Search: the tree gives way to a flat list of matches, each with its path.
    const search = panel?.querySelector('[data-category-tree-search]');
    const results = panel?.querySelector('[data-category-search-results]');
    const resultTemplate = panel?.querySelector('[data-category-search-result]')?.content.firstElementChild;
    const searchStatus = panel?.querySelector('[data-category-search-status]');
    const rowUrls = JSON.parse(panel?.dataset.categoryRowUrls || '{}');
    const placeholder = panel?.dataset.categoryIdPlaceholder || '00000';
    const urlFor = (action, id) => rowUrls[action]?.replace('/' + placeholder + '/', '/' + encodeURIComponent(id) + '/');
    const format = (text, ...values) => values.reduce((result, value, index) => result.replace('%' + (index + 1), value), text);
    const currentId = editor.querySelector('[data-category-form] input[name="entity_id"]')?.value;
    let searchTimer;
    let searchRequest;

    function showTree() {
        results.hidden = true;
        results.replaceChildren();
        tree.hidden = false;
        searchStatus.textContent = '';
    }

    async function runSearch(term) {
        searchRequest?.abort();
        const request = new AbortController();
        searchRequest = request;
        panel.setAttribute('aria-busy', 'true');
        try {
            const url = new URL(panel.dataset.categorySearchUrl, window.location.href);
            url.searchParams.set('q', term);
            const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: request.signal});
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (request.signal.aborted) return;
            const items = Array.isArray(data.items) ? data.items : [];
            const total = Number(data.total ?? items.length);
            results.replaceChildren(...items.map(item => {
                const entry = resultTemplate.cloneNode(true);
                const link = entry.querySelector('[data-category-search-link]');
                link.href = urlFor('edit', item.id);
                if (String(item.id) === currentId) link.setAttribute('aria-current', 'page');
                const name = entry.querySelector('[data-category-search-name]');
                name.textContent = item.name;
                name.toggleAttribute('data-disabled', !item.active);
                entry.querySelector('[data-category-search-path]').textContent = (item.path || []).join(' › ');
                return entry;
            }));
            tree.hidden = true;
            results.hidden = false;
            searchStatus.textContent = !items.length ? format(panel.dataset.categorySearchNone, term)
                : total > items.length ? format(panel.dataset.categorySearchMore, items.length, total)
                    : total === 1 ? panel.dataset.categorySearchOne : format(panel.dataset.categorySearchCount, total);
        } catch {
            if (!request.signal.aborted) searchStatus.textContent = panel.dataset.categorySearchError;
        } finally {
            if (searchRequest === request) panel.removeAttribute('aria-busy');
        }
    }

    search?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        const term = search.value.trim();
        if (!term) {
            searchRequest?.abort();
            showTree();
            return;
        }
        searchTimer = setTimeout(() => runSearch(term), 220);
    });
    search?.addEventListener('keydown', event => {
        if (event.key === 'Escape' && search.value) {
            event.preventDefault();
            event.stopPropagation();
            search.value = '';
            search.dispatchEvent(new Event('input'));
        } else if (event.key === 'ArrowDown') {
            const first = results.hidden ? tree.querySelector('[role="treeitem"][tabindex="0"]') : results.querySelector('a');
            if (first) {
                event.preventDefault();
                first.focus();
            }
        }
    });
    results?.addEventListener('keydown', event => {
        const links = [...results.querySelectorAll('a')];
        const index = links.indexOf(event.target);
        if (index < 0) return;
        if (event.key === 'ArrowDown') links[index + 1]?.focus();
        else if (event.key === 'ArrowUp') (links[index - 1] ?? search).focus();
        else if (event.key === 'Escape') search.focus();
        else return;
        event.preventDefault();
    });

    // The row "⋯": one menu for every row, filled from the row it opens from.
    // "Move to…": the category picker (Move into), then the move as the tree's own Move dialog would make it, as the
    // new parent's last subcategory. Without the picker the tree's Move dialog opens instead.
    async function moveTo(node, opener = null) {
        const handle = node?.querySelector(':scope > [data-category-row] [data-category-move-handle]');
        const selector = window.hyvaAdminCategorySelector;
        if (!handle) return;
        if (!selector?.children || !panel.dataset.categoryMoveTitle) {
            handle.dispatchEvent(new CustomEvent('hyva:category-move-open', {bubbles: true}));
            return;
        }
        const id = node.dataset.categoryNode;
        const parentNode = node.parentElement.closest('[data-category-node]');
        const parentId = parentNode?.dataset.categoryNode ?? '1';
        const path = [];
        for (let entry = parentNode; entry; entry = entry.parentElement.closest('[data-category-node]')) {
            path.unshift(entry.dataset.categoryNodeName);
        }
        const chosen = await selector.open({
            multiple: false,
            store: 0,
            title: format(panel.dataset.categoryMoveTitle, node.dataset.categoryNodeName),
            description: path.length ? format(panel.dataset.categoryMoveNow, path.join(' › ')) : '',
            confirmLabel: panel.dataset.categoryMoveConfirm,
            isDisabled: category => category.id === id || category.parents.includes(id) || category.id === parentId,
            opener: opener ?? handle.closest('[data-category-row]')?.querySelector('[role="treeitem"]') ?? undefined,
        });
        const target = chosen?.[0];
        if (!target) return;
        let aid = '0';
        try {
            aid = (await selector.children(target.id, 0)).filter(child => child.id !== id).at(-1)?.id ?? '0';
        } catch {
            // Without its subcategories the category goes first in its new parent.
        }
        tree?.dispatchEvent(new CustomEvent('hyva:category-move-apply', {
            detail: {id, pid: target.id, paid: parentId, aid},
        }));
    }

    const menu = panel?.querySelector('[data-category-row-menu-panel]');
    const deleteRowDialog = editor.querySelector('[data-category-row-delete]');
    let menuRow;
    let menuTrigger;

    function placeMenu() {
        if (!menuTrigger?.isConnected) return;
        const anchor = menuTrigger.getBoundingClientRect();
        const width = menu.offsetWidth;
        const height = menu.offsetHeight;
        let left = Math.min(anchor.left, window.innerWidth - width - 8);
        let top = anchor.bottom + 4;
        if (top + height > window.innerHeight - 8) top = Math.max(8, anchor.top - height - 4);
        menu.style.left = Math.max(8, left) + 'px';
        menu.style.top = top + 'px';
    }

    function openMenu(trigger) {
        const node = trigger.closest('[data-category-node]');
        if (!node || !menu) return;
        menuRow = node;
        menuTrigger = trigger;
        const id = node.dataset.categoryNode;
        const level = Number(node.dataset.categoryLevel);
        const parent = node.parentElement.closest('[data-category-node]');
        const show = (selector, visible) => {
            const element = menu.querySelector(selector);
            if (element) element.hidden = !visible;
            return element;
        };
        menu.querySelector('[data-category-menu-name]').textContent = node.dataset.categoryNodeName;
        menu.querySelector('[data-category-menu-id]').textContent = id;
        const parentLink = show('[data-category-menu-parent]', Boolean(parent));
        show('[data-category-menu-parent-rule]', Boolean(parent));
        if (parent) {
            parentLink.href = urlFor('edit', parent.dataset.categoryNode);
            menu.querySelector('[data-category-menu-parent-name]').textContent = parent.dataset.categoryNodeName;
        }
        const add = show('[data-category-menu-add]', Boolean(rowUrls.add));
        if (rowUrls.add) add.href = urlFor('add', id);
        show('[data-category-menu-move]', Boolean(node.querySelector(rowSelector + ' [data-category-move-handle]')));
        const storefront = show('[data-category-menu-storefront]', level > 1);
        if (level > 1) storefront.href = urlFor('storefront', id);
        const canDelete = Boolean(rowUrls.delete && deleteRowDialog) && level > 1;
        show('[data-category-menu-delete]', canDelete);
        show('[data-category-menu-delete-rule]', canDelete);
        const actions = [...menu.querySelectorAll('[data-category-menu-add], [data-category-menu-move], [data-category-menu-storefront]')];
        show('[data-category-menu-actions-rule]', actions.some(element => !element.hidden));
        trigger.setAttribute('aria-expanded', 'true');
        menu.showPopover();
        placeMenu();
        menu.querySelector('[role="menuitem"]:not([hidden], [data-category-menu-copy])')?.focus();
    }

    if (menu) {
        menu.style.position = 'fixed';
        tree?.addEventListener('click', event => {
            const trigger = event.target.closest('[data-category-row-menu]');
            if (!trigger) return;
            event.preventDefault();
            if (menu.matches(':popover-open') && menuTrigger === trigger) menu.hidePopover();
            else openMenu(trigger);
        });
        menu.addEventListener('toggle', event => {
            if (event.newState !== 'closed') return;
            menuTrigger?.setAttribute('aria-expanded', 'false');
            if (menu.contains(document.activeElement) || document.activeElement === document.body) backToRow();
        });
        const backToRow = () => menuTrigger?.closest('[data-category-row]')?.querySelector('[role="treeitem"]')?.focus({preventScroll: true});
        menu.addEventListener('keydown', event => {
            if (event.key === 'Escape' || event.key === 'Tab') {
                if (event.key === 'Escape') event.preventDefault();
                menu.hidePopover();
                if (event.key === 'Escape') backToRow();
                return;
            }
            const items = [...menu.querySelectorAll('[role="menuitem"]')].filter(item => !item.hidden);
            const index = items.indexOf(document.activeElement);
            const step = {ArrowDown: 1, ArrowUp: -1}[event.key];
            if (step) items[(index + step + items.length) % items.length]?.focus();
            else if (event.key === 'Home') items[0]?.focus();
            else if (event.key === 'End') items.at(-1)?.focus();
            else return;
            event.preventDefault();
        });
        window.addEventListener('resize', () => menu.matches(':popover-open') && menu.hidePopover());
        panel.addEventListener('scroll', () => menu.matches(':popover-open') && placeMenu(), {passive: true});
        menu.querySelector('[data-category-menu-copy]').addEventListener('click', async () => {
            const id = menu.querySelector('[data-category-menu-id]').textContent;
            try {
                await navigator.clipboard.writeText(id);
                window.hyvaAdminToasts?.show?.({message: format(panel.dataset.categoryCopied, id)});
            } catch {
                // Copying needs a secure context; the ID stays readable in the menu.
            }
            menu.hidePopover();
        });
        menu.querySelector('[data-category-menu-move]').addEventListener('click', () => {
            const node = menuRow;
            menu.hidePopover();
            moveTo(node);
        });
        menu.querySelector('[data-category-menu-delete]').addEventListener('click', () => {
            const node = menuRow;
            menu.hidePopover();
            if (!node || !deleteRowDialog) return;
            const title = deleteRowDialog.querySelector('h2');
            title.textContent = format(title.dataset.title, node.dataset.categoryNodeName);
            deleteRowDialog.querySelector('form').action = urlFor('delete', node.dataset.categoryNode);
            deleteRowDialog.returnFocus = node.querySelector(rowSelector + ' [role="treeitem"]');
            deleteRowDialog.showModal();
        });
    }
    if (deleteRowDialog) {
        for (const cancel of deleteRowDialog.querySelectorAll('[data-category-row-delete-cancel]')) {
            cancel.addEventListener('click', () => deleteRowDialog.close());
        }
        deleteRowDialog.addEventListener('close', () => deleteRowDialog.returnFocus?.focus());
        deleteRowDialog.querySelector('form').addEventListener('submit', event => {
            const button = event.submitter;
            if (button) button.disabled = true;
            document.dispatchEvent(new Event('hyva:admin-editor:leave'));
        });
    }

    const form = editor.querySelector('[data-category-form]');
    const save = editor.querySelector('[data-category-save]');
    const scope = editor.querySelector('[data-category-store]');
    const initialScope = scope?.value;
    const error = form.querySelector('[data-category-save-error]');
    const inputLimit = Number(form.dataset.inputLimit);
    const dirtyNotice = editor.querySelector('[data-category-dirty]');
    const dirtyLabel = dirtyNotice.querySelector('[data-category-dirty-label]');
    const deleteTrigger = editor.querySelector('[data-category-delete]');
    const deleteDialog = deleteTrigger && document.getElementById(deleteTrigger.getAttribute('aria-controls'));
    const deleteButton = deleteDialog?.querySelector('button[type=submit]');
    let dirty = form.hasAttribute('data-category-draft');
    let submitting = false;
    let preparing = false;
    let prepared = false;

    // Save waits for a change (a new category can always be saved); the unsaved note says what is going on.
    function syncNotice() {
        const saving = preparing || submitting;
        dirtyNotice.hidden = !dirty && !saving;
        editor.toggleAttribute('data-product-dirty', dirty);
        dirtyLabel.textContent = saving ? dirtyNotice.dataset.saving : dirtyNotice.dataset.unsaved;
        if (save && !saving) save.disabled = !dirty && !save.hasAttribute('data-category-save-always');
    }

    function setPreparing(value) {
        preparing = value;
        form.inert = value;
        if (value) editor.setAttribute('aria-busy', 'true');
        else editor.removeAttribute('aria-busy');
        if (save) save.disabled = value;
        if (scope) scope.disabled = value;
        if (deleteTrigger) deleteTrigger.disabled = value;
        syncNotice();
    }

    function showError(message) {
        error.textContent = message;
        error.hidden = false;
        error.focus();
    }

    if (deleteDialog) {
        deleteTrigger.addEventListener('click', () => deleteDialog.showModal());
        for (const cancel of deleteDialog.querySelectorAll('[data-category-delete-cancel]')) {
            cancel.addEventListener('click', () => deleteDialog.close());
        }
        deleteDialog.querySelector('form').addEventListener('submit', event => {
            if (submitting || preparing) {
                event.preventDefault();
                return;
            }
            submitting = true;
            deleteButton.disabled = true;
        });
    }

    scope?.addEventListener('change', () => {
        if (!scope.value || scope.value === initialScope) return;
        // Asked here, so a refusal can put the select back; the page then leaves without asking again.
        if (!preparing && (!dirty || window.confirm(editor.dataset.confirmLeave))) {
            document.dispatchEvent(new Event('hyva:admin-editor:leave'));
            window.location.assign(scope.value);
        } else {
            scope.value = initialScope;
            scope.dispatchEvent(new Event('change'));
        }
    });

    const urlKey = form.querySelector('[data-product-field-code="url_key"] input');
    const initialUrlKey = form.dataset.originalUrlKey ?? urlKey?.value;
    const redirectFields = form.querySelectorAll('[data-category-redirect]');
    const syncRedirect = () => {
        for (const fieldset of redirectFields) {
            fieldset.disabled = !urlKey || urlKey.matches(':disabled') || urlKey.value === initialUrlKey;
        }
    };
    urlKey?.addEventListener('input', syncRedirect);
    syncRedirect();

    const trackChange = () => {
        dirty = true;
        syncNotice();
    };
    // "Manage products" opens the product assignments in a dialog inside the form, so they post with the category.
    const productsDialog = form.querySelector('[data-category-products-dialog]');
    if (productsDialog) {
        const changed = form.querySelector('[data-category-products-changed]');
        const payloadField = productsDialog.querySelector('[data-category-assignment-payload]');
        const openProducts = () => {
            if (!productsDialog.open) productsDialog.showModal();
            productsDialog.querySelector('[data-category-assignments]')
                ?.dispatchEvent(new CustomEvent('hyva:category-products-open'));
        };
        for (const opener of editor.querySelectorAll('[data-category-products-open]')) {
            opener.addEventListener('click', openProducts);
        }
        // The Order figure follows Default Product Listing Sort By (and its Use Config Settings box) before saving.
        const orderFigure = editor.querySelector('[data-category-products-order]');
        const sortBy = form.elements.namedItem('default_sort_by');
        if (orderFigure && sortBy instanceof HTMLSelectElement) {
            const labels = JSON.parse(orderFigure.dataset.categoryProductsOrder);
            const useConfig = form.elements.namedItem('use_config[default_sort_by]');
            const showOrder = () => {
                const value = useConfig instanceof HTMLInputElement && useConfig.checked ? '' : sortBy.value;
                const label = value === '' ? labels.config
                    : (value === 'position' ? labels.manual : labels.options[value] ?? value);
                orderFigure.textContent = label;
                orderFigure.setAttribute('aria-label', labels.aria.replace('%1', label));
            };
            sortBy.addEventListener('change', showOrder);
            useConfig?.addEventListener('change', showOrder);
            form.addEventListener('reset', () => setTimeout(showOrder));
        }
        for (const close of productsDialog.querySelectorAll('[data-category-products-close]')) {
            close.addEventListener('click', () => productsDialog.close());
        }
        productsDialog.addEventListener('close', () => {
            if (changed && payloadField) changed.hidden = payloadField.disabled;
        });
        // A product field that stops the save opens the dialog, so the browser can point at it.
        form.addEventListener('invalid', event => {
            if (productsDialog.contains(event.target) && !productsDialog.open) productsDialog.showModal();
        }, true);
        if (changed && payloadField) changed.hidden = payloadField.disabled;
    }

    // The slim bar: once the header has scrolled out of the pane, the actions move into the bar that slides in.
    const header = editor.querySelector('[data-category-toolbar]');
    const actions = editor.querySelector('[data-category-actions]');
    const actionSlots = {
        header: editor.querySelector('[data-category-actions-slot="header"]'),
        slim: editor.querySelector('[data-category-actions-slot="slim"]'),
    };
    const scroller = editor.closest('.ha-main');
    if (header && actions && actionSlots.header && actionSlots.slim && scroller) {
        let slim = false;
        const busy = () => actions.querySelector(':popover-open, dialog[open]');
        const place = () => {
            const target = slim ? actionSlots.slim : actionSlots.header;
            if (actions.parentElement === target || busy()) return;
            const focused = actions.contains(document.activeElement) ? document.activeElement : null;
            target.append(actions);
            focused?.focus({preventScroll: true});
        };
        new IntersectionObserver(([entry]) => {
            slim = !entry.isIntersecting && entry.boundingClientRect.top < (entry.rootBounds?.top ?? 0) + 1;
            editor.toggleAttribute('data-product-slim', slim);
            place();
        }, {root: scroller, threshold: 0}).observe(header);
        actions.addEventListener('toggle', () => setTimeout(place, 0), true);
    }

    // "Move to…" in the header's ⋯ menu opens the tree's Move dialog for this category, when the tree can move it.
    const headerMove = editor.querySelector('[data-category-header-move]');
    if (headerMove) {
        const handle = () => tree?.querySelector(`[data-category-node="${headerMove.dataset.categoryHeaderMove}"]`
            + ` > [data-category-row] [data-category-move-handle]`);
        headerMove.hidden = !handle();
        headerMove.addEventListener('click', () => {
            headerMove.closest('[popover]')?.hidePopover();
            moveTo(handle()?.closest('[data-category-node]'), editor.querySelector('[popovertarget="hyva-category-more"]'));
        });
    }

    // The CMS block field shows only while a block is part of the page (What the page shows). Hidden, it still posts.
    const displayMode = form.elements.namedItem('display_mode');
    const landingField = form.querySelector('[data-product-field-code="landing_page"]');
    if (displayMode instanceof HTMLSelectElement && landingField) {
        const landing = landingField.closest('[data-scope-field]') ?? landingField;
        const syncLanding = () => {
            landing.hidden = !['PAGE', 'PRODUCTS_AND_PAGE'].includes(displayMode.value);
        };
        displayMode.addEventListener('change', syncLanding);
        form.addEventListener('reset', () => setTimeout(syncLanding));
        syncLanding();
    }
    // "Empty uses the name": the meta title's hint quotes the name as it is typed.
    const nameInput = form.elements.namedItem('name');
    const titleHint = form.querySelector('[data-product-field-code="meta_title"] [id$="-help"] > span:first-child');
    if (nameInput instanceof HTMLInputElement && titleHint && form.dataset.metaTitleEmpty) {
        const syncHint = () => {
            if (nameInput.value.trim() !== '') {
                titleHint.textContent = form.dataset.metaTitleEmpty.replace('%1', nameInput.value.trim());
            }
        };
        nameInput.addEventListener('input', syncHint);
    }
    // A new category's title is "Untitled category" until it has a name.
    const titles = editor.querySelectorAll('[data-category-title][data-untitled]');
    if (nameInput instanceof HTMLInputElement && titles.length) {
        const syncTitle = () => titles.forEach(title => {
            title.textContent = nameInput.value.trim() || title.dataset.untitled;
        });
        nameInput.addEventListener('input', syncTitle);
        form.addEventListener('reset', () => setTimeout(syncTitle));
        syncTitle();
    }

    // The header's status line follows Enabled and Show in the menu as they are edited.
    for (const status of editor.querySelectorAll('[data-category-status]')) {
        const field = form.querySelector(`[name="${status.dataset.categoryStatus}"]:not([type="hidden"])`);
        if (!field) continue;
        const sync = () => {
            const on = field.type === 'checkbox' ? field.checked : field.value === '1';
            status.hidden = on || field.disabled;
        };
        field.addEventListener('change', sync);
        field.closest('[data-scope-field]')?.addEventListener('change', () => setTimeout(sync, 0));
    }
    editor.querySelector('[data-category-copy-id]')?.addEventListener('click', async event => {
        const button = event.currentTarget;
        try {
            await navigator.clipboard.writeText(button.dataset.categoryCopyId);
            button.setAttribute('aria-label', button.dataset.copied);
        } catch {
            // Copying needs a secure context; the ID stays in the line.
        }
    });
    const changesCategory = target => !target.closest('[data-category-assignments]')
        || target.matches('[data-category-assignment-payload]');
    const validate = control => {
        if (!control.matches('[data-product-no-marginal-whitespace]')) return;
        control.setCustomValidity(control.value.trim() === control.value ? '' : form.dataset.invalidWhitespace);
    };

    form.querySelectorAll('[data-product-no-marginal-whitespace]').forEach(validate);
    form.addEventListener('input', event => {
        if (changesCategory(event.target)) trackChange();
        validate(event.target);
    });
    form.addEventListener('change', event => {
        if (event.target.matches('[data-category-inherit]')) {
            const fieldset = document.getElementById(event.target.getAttribute('aria-controls'));
            fieldset.disabled = event.target.checked;
            syncRedirect();
        }
        if (changesCategory(event.target)) trackChange();
    });
    form.addEventListener('submit', async event => {
        if (event.defaultPrevented) return;
        if (submitting || preparing) {
            event.preventDefault();
            return;
        }
        if (inputLimit > 0 && [...new FormData(form).keys()].length > inputLimit) {
            event.preventDefault();
            showError(form.dataset.inputLimitError);
            return;
        }
        error.hidden = true;
        const work = [];
        if (!prepared) {
            form.dispatchEvent(new CustomEvent('hyva:admin-category:prepare-save', {
                detail: { waitUntil: promise => work.push(promise) },
            }));
        }
        if (work.length) {
            event.preventDefault();
            setPreparing(true);
            try {
                await Promise.all(work);
                if (!preparing) return;
                setPreparing(false);
                prepared = true;
                form.requestSubmit(event.submitter || save || undefined);
            } catch (failure) {
                setPreparing(false);
                showError(failure.message);
            } finally {
                prepared = false;
            }
            return;
        }
        submitting = true;
        if (save) save.disabled = true;
        syncNotice();
    });
    window.addEventListener('pageshow', () => {
        submitting = false;
        setPreparing(false);
        syncNotice();
        if (deleteButton) deleteButton.disabled = false;
    });
})();
