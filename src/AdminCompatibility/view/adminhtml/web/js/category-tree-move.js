/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const panel = document.querySelector('[data-category-move-url]');
    const tree = panel?.querySelector('[data-category-tree]');
    const dialog = document.querySelector('[data-category-move-dialog]');
    if (!tree || !dialog) return;

    const nodeSelector = '[data-category-node]';
    const handleSelector = '[data-category-move-handle]';
    const find = name => dialog.querySelector('[data-category-move-' + name + ']');
    const title = find('name');
    const now = find('now');
    const picker = find('picker');
    const pickerState = find('state');
    const expandAll = find('expand');
    const warning = find('warning');
    const summary = find('summary');
    const confirm = find('confirm');
    const text = dialog.dataset;
    const status = panel.querySelector('[data-category-move-status]');
    const formKey = document.querySelector('[data-category-form] input[name=form_key]');
    if (!formKey) return;

    const id = node => node?.dataset.categoryNode;
    const name = node => node.dataset.categoryNodeName;
    const parent = node => node.parentElement.closest(nodeSelector);
    const rowLink = node => node?.querySelector(':scope > [data-category-row]');
    const parentId = node => id(parent(node)) ?? '1';
    const previousId = node => id(node.previousElementSibling) ?? '0';
    const format = (value, ...values) => values.reduce((result, part, index) => result.replace('%' + (index + 1), part), value);
    const nodes = () => [...tree.querySelectorAll(nodeSelector)];
    const path = node => {
        const names = [];
        for (let entry = node; entry; entry = parent(entry)) names.unshift(name(entry));
        return names;
    };
    const catalogue = node => {
        let top = node;
        for (let entry = node; entry; entry = parent(entry)) top = entry;
        return top;
    };
    let source;
    let pending = false;
    let stale = false;
    let drag;
    let ignoreClickUntil = 0;
    // The dialog's choice: the new parent's row in the picker, and a drop's exact place while it is still the choice.
    let chosen = null;
    let dropped = null;
    let loadRequest = null;

    function getMove(node, target, where) {
        if (!node || !target || node === target || node.contains(target)) return null;
        const inside = where === 'inside';
        const destinationParent = inside ? target : parent(target);
        if (destinationParent && !destinationParent.hasAttribute('data-category-drop')) return null;
        const pid = id(destinationParent) ?? '1';
        const paid = parentId(node);
        let aid = '0';
        if (where === 'after') {
            aid = id(target);
        } else if (where === 'before') {
            const sibling = target.previousElementSibling;
            aid = sibling === node ? previousId(sibling) : id(sibling) ?? '0';
        }
        return pid === paid && aid === previousId(node) ? null : {id: id(node), pid, paid, aid};
    }

    // The picker: the whole tree (the tree's own "expand all" response), its rows made choices rather than links.
    const pickItem = node => node.querySelector(':scope > [data-category-row] > [role="treeitem"]');
    const pickNodes = () => [...picker.querySelectorAll(nodeSelector)];
    const pickVisible = () => pickNodes().filter(node => !node.closest('ul[hidden]'));
    const pickBranch = node => node.querySelector(':scope > ul');
    const pickTwisties = node => node.querySelectorAll(':scope > [data-category-row] > [data-category-branch]');

    function setOpen(node, open) {
        const group = pickBranch(node);
        if (!group) return;
        group.hidden = !open;
        pickTwisties(node).forEach(twisty => twisty.setAttribute('aria-expanded', String(open)));
        pickItem(node)?.setAttribute('aria-expanded', String(open));
    }

    function choosable(node) {
        return node && !node.hasAttribute('data-move-disabled');
    }

    function focusPick(node) {
        if (!node) return;
        picker.querySelectorAll('[role="treeitem"][tabindex="0"]').forEach(item => { item.tabIndex = -1; });
        const item = pickItem(node);
        item.tabIndex = 0;
        item.focus();
    }

    function choose(node, keepDrop = false) {
        if (!choosable(node)) return;
        chosen = node;
        if (!keepDrop) dropped = null;
        for (const item of picker.querySelectorAll('[role="treeitem"]')) item.setAttribute('aria-selected', 'false');
        picker.querySelectorAll('[data-category-row][data-current]').forEach(row => row.removeAttribute('data-current'));
        pickItem(node).setAttribute('aria-selected', 'true');
        node.querySelector(':scope > [data-category-row]').setAttribute('data-current', '');
        syncDialog();
    }

    function syncDialog() {
        const move = readSelection();
        confirm.disabled = !move;
        if (!chosen) {
            summary.textContent = text.pick;
        } else {
            let place = '';
            if (dropped) {
                const after = dropped.aid !== '0' && picker.querySelector(`[data-category-node="${dropped.aid}"]`);
                place = ', ' + (after ? format(text.after, name(after)) : text.first);
            }
            const bold = document.createElement('b');
            bold.textContent = name(chosen);
            const [before, rest] = format(text.into, '\u0000').split('\u0000');
            summary.replaceChildren(before, bold, (rest ?? '') + place);
        }
        const from = catalogue(source);
        const to = chosen && catalogue(picker.querySelector(`[data-category-node="${id(chosen)}"]`) ?? chosen);
        const other = to && id(to) !== id(from);
        warning.hidden = !other;
        if (other) warning.textContent = format(text.other, name(to), name(source));
    }

    function readSelection() {
        if (!source || !chosen) return null;
        if (dropped) return dropped;
        // Picked in the dialog: last inside the new parent.
        const children = [...(pickBranch(chosen)?.children ?? [])].filter(node => node.matches(nodeSelector) && id(node) !== id(source));
        const move = {id: id(source), pid: id(chosen), paid: parentId(source), aid: id(children.at(-1)) ?? '0'};
        return move.pid === move.paid ? null : move;
    }

    function preparePicker(list) {
        const currentParent = parentId(source);
        for (const node of list.querySelectorAll(nodeSelector)) {
            const row = node.querySelector(':scope > [data-category-row]');
            row.removeAttribute('data-current');
            row.querySelectorAll('[data-category-move-handle], [data-category-row-menu], [data-ui-tree-more]').forEach(element => element.remove());
            const link = row.querySelector('[role="treeitem"]');
            const item = document.createElement('div');
            for (const attribute of link.attributes) {
                if (!['href', 'aria-current', 'data-category-link'].includes(attribute.name)) item.setAttribute(attribute.name, attribute.value);
            }
            item.replaceChildren(...link.childNodes);
            item.tabIndex = -1;
            item.setAttribute('aria-selected', 'false');
            item.classList.add('cursor-pointer');
            link.replaceWith(item);
            const group = pickBranch(node);
            if (group) group.id = 'hyva-category-move-' + group.id;
            pickTwisties(node).forEach(twisty => {
                twisty.removeAttribute('data-category-branch-url');
                if (group) twisty.setAttribute('aria-controls', group.id);
            });
            const nodeId = id(node);
            if (nodeId === id(source) || nodeId === currentParent || !node.hasAttribute('data-category-drop')
                || source.contains(tree.querySelector(`[data-category-node="${nodeId}"]`))) {
                node.setAttribute('data-move-disabled', '');
                item.setAttribute('aria-disabled', 'true');
                item.classList.remove('cursor-pointer');
                item.classList.add('cursor-not-allowed', 'text-muted!');
            }
            // The category being moved stays closed: nothing inside it can be its new parent.
            if (nodeId === id(source)) setOpen(node, false);
        }
        const moving = list.querySelector(`[data-category-node="${id(source)}"]`);
        moving?.querySelectorAll(nodeSelector).forEach(node => {
            node.setAttribute('data-move-disabled', '');
            node.querySelector(':scope > [data-category-row] > [role="treeitem"]')?.setAttribute('aria-disabled', 'true');
        });
        // Open the way to where it is now.
        for (let entry = picker.querySelector(`[data-category-node="${currentParent}"]`); entry; entry = parent(entry)) setOpen(entry, true);
    }

    async function loadPicker() {
        pickerState.textContent = text.loading;
        pickerState.hidden = false;
        picker.replaceChildren();
        const request = loadRequest = fetch(tree.dataset.categoryTreeUrl, {
            credentials: 'same-origin', cache: 'no-store', redirect: 'error',
        }).then(response => {
            if (!response.ok) throw new Error();
            return response.text();
        });
        try {
            const page = new DOMParser().parseFromString(await request, 'text/html');
            const list = page.querySelector('[data-category-tree-response]');
            if (!list || request !== loadRequest || !dialog.open) return;
            list.id = 'hyva-category-move-list';
            list.removeAttribute('data-ui-tree');
            list.removeAttribute('data-category-tree-response');
            list.setAttribute('aria-labelledby', 'hyva-category-move-into');
            list.classList.remove('-ms-3');
            picker.replaceChildren(document.importNode(list, true));
            preparePicker(picker);
            pickerState.hidden = true;
            const start = dropped ? picker.querySelector(`[data-category-node="${dropped.pid}"]`) : null;
            if (start) choose(start, true);
            const first = start ?? pickVisible().find(choosable) ?? pickVisible()[0];
            if (first) {
                pickItem(first).tabIndex = 0;
                if (start) pickItem(start).scrollIntoView({block: 'nearest'});
                // Focus moves into the tree once it is there, unless it has gone somewhere else meanwhile.
                if (!dialog.contains(document.activeElement) || document.activeElement.matches('[data-category-move-cancel]')) {
                    focusPick(first);
                }
            }
            syncDialog();
        } catch {
            if (request === loadRequest) pickerState.textContent = text.failed;
        }
    }

    function open(node, target = null, where = 'after') {
        if (pending || stale || dialog.open || tree.hasAttribute('aria-busy')) return;
        source = node;
        chosen = null;
        dropped = target ? getMove(node, target, where) : null;
        title.textContent = format(text.title, name(node));
        const from = path(parent(node) ?? node).slice(parent(node) ? 0 : 1);
        now.textContent = from.length ? format(text.now, from.join(' › ')) : '';
        now.hidden = !from.length;
        expandAll.setAttribute('aria-pressed', 'false');
        expandAll.setAttribute('aria-label', text.labelExpand);
        warning.hidden = true;
        syncDialog();
        dialog.showModal();
        loadPicker();
    }

    picker.addEventListener('click', event => {
        const node = event.target.closest(nodeSelector);
        if (!node) return;
        const twisty = event.target.closest('[data-category-branch]');
        if (twisty) {
            setOpen(node, twisty.getAttribute('aria-expanded') !== 'true');
            return;
        }
        if (event.target.closest('[data-category-row]') && choosable(node)) {
            choose(node);
            focusPick(node);
        }
    });
    picker.addEventListener('dblclick', event => {
        const node = event.target.closest(nodeSelector);
        if (node && choosable(node) && event.target.closest('[data-category-row]') && !confirm.disabled) confirm.click();
    });
    picker.addEventListener('keydown', event => {
        const node = event.target.closest(nodeSelector);
        if (!node || !event.target.matches('[role="treeitem"]')) return;
        const visible = pickVisible();
        const index = visible.indexOf(node);
        const group = pickBranch(node);
        const isOpen = group && !group.hidden;
        let next = null;
        switch (event.key) {
            case 'ArrowDown': next = visible[index + 1]; break;
            case 'ArrowUp': next = visible[index - 1]; break;
            case 'Home': next = visible[0]; break;
            case 'End': next = visible.at(-1); break;
            case 'ArrowRight':
                if (group && !isOpen) setOpen(node, true);
                else if (isOpen) next = group.querySelector(nodeSelector);
                break;
            case 'ArrowLeft':
                if (isOpen) setOpen(node, false);
                else next = parent(node);
                break;
            case 'Enter':
            case ' ':
                if (choosable(node)) {
                    choose(node);
                    if (event.key === 'Enter' && !confirm.disabled) confirm.click();
                }
                break;
            default:
                return;
        }
        event.preventDefault();
        if (next) focusPick(next);
    });
    expandAll.addEventListener('click', () => {
        const expand = expandAll.getAttribute('aria-pressed') !== 'true';
        for (const node of pickNodes()) {
            if (id(node) !== id(source)) setOpen(node, expand);
        }
        if (!expand && source) {
            for (let entry = picker.querySelector(`[data-category-node="${parentId(source)}"]`); entry; entry = parent(entry)) setOpen(entry, true);
        }
        expandAll.setAttribute('aria-pressed', String(expand));
        expandAll.setAttribute('aria-label', expand ? text.labelCollapse : text.labelExpand);
    });

    function expandedBranches() {
        return new Set(nodes().filter(node => node.querySelector(':scope > [data-category-row] > [data-category-branch][aria-expanded="true"]')).map(id));
    }

    function expandBranch(branch) {
        let result;
        branch.dispatchEvent(new CustomEvent('hyva:category-branch-expand', {
            bubbles: true,
            detail: {waitUntil: promise => { result = promise; }},
        }));
        return result;
    }

    async function restoreBranches(list, expanded) {
        for (const node of list.children) {
            const branch = node.querySelector(':scope > [data-category-row] > [data-category-branch]');
            if (!branch) continue;
            if (expanded.has(id(node))) await expandBranch(branch);
            const children = node.querySelector(':scope > ul');
            if (children && !children.hidden) await restoreBranches(children, expanded);
        }
    }

    async function refresh(move) {
        const expanded = expandedBranches();
        const destination = nodes().find(node => id(node) === move.pid);
        for (let node = destination; node; node = parent(node)) expanded.add(id(node));
        const allLoaded = tree.hasAttribute('data-category-all-loaded');
        const response = await fetch(allLoaded ? tree.dataset.categoryTreeUrl : window.location.href, {
            credentials: 'same-origin', cache: 'no-store', redirect: 'error',
        });
        if (!response.ok) throw new Error();
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const updated = page.querySelector(allLoaded ? '[data-category-tree-response]' : '[data-category-tree]');
        if (!updated) throw new Error();
        tree.replaceChildren(...(allLoaded ? [updated] : updated.childNodes));
        await restoreBranches(tree.firstElementChild, expanded);
        const moved = nodes().find(node => id(node) === move.id);
        document.dispatchEvent(new Event('hyva:ui-tree:refresh'));
        moved?.querySelector(':scope > [data-category-row] [role="treeitem"]')?.focus({preventScroll: true});
    }

    async function moveCategory() {
        const selection = readSelection();
        if (pending || stale || !selection || tree.hasAttribute('aria-busy')) return;
        pending = true;
        confirm.disabled = true;
        if (dialog.open) dialog.close();
        tree.setAttribute('aria-busy', 'true');
        status.textContent = '';
        try {
            const response = await fetch(panel.dataset.categoryMoveUrl, {
                method: 'POST', credentials: 'same-origin', redirect: 'error',
                body: new URLSearchParams({...selection, form_key: formKey.value}),
            });
            if (!response.ok) throw new Error();
            const result = await response.json();
            status.textContent = result.error === false ? panel.dataset.categoryMoveSuccess : panel.dataset.categoryMoveError;
        } catch {
            status.textContent = panel.dataset.categoryMoveError;
        }
        try {
            await refresh(selection);
        } catch {
            stale = true;
            status.textContent += ' ' + panel.dataset.categoryMoveReload;
            tree.querySelectorAll(handleSelector).forEach(handle => { handle.disabled = true; });
        } finally {
            pending = false;
            tree.removeAttribute('aria-busy');
        }
    }

    function hitTest() {
        const target = document.elementFromPoint(drag.x, drag.y)?.closest(nodeSelector);
        const link = rowLink(target);
        const bounds = link?.getBoundingClientRect();
        let where = 'inside';
        if (bounds && drag.y < bounds.top + bounds.height * .3) where = 'before';
        if (bounds && drag.y > bounds.bottom - bounds.height * .3) where = 'after';
        const next = bounds && drag.y >= bounds.top && drag.y <= bounds.bottom
            && tree.contains(target) && getMove(drag.source, target, where) ? target : null;
        if (drag.target === next && drag.where === where) return;
        clearTimeout(drag.expandTimer);
        rowLink(drag.target)?.removeAttribute('data-category-drop-active');
        drag.target = next;
        drag.where = where;
        if (!next) return;

        link.setAttribute('data-category-drop-active', where);
        const branch = where === 'inside' && next.querySelector(':scope > [data-category-row] > [data-category-branch][aria-expanded="false"]');
        if (branch) {
            const activeDrag = drag;
            drag.expandTimer = setTimeout(() => {
                expandBranch(branch)?.then(() => {
                    if (drag === activeDrag) hitTest();
                });
            }, 550);
        }
    }

    function scrollDuringDrag() {
        if (!drag) return;
        drag.frame = 0;
        const {left, right} = tree.getBoundingClientRect();
        if (drag.x < left || drag.x > right || !drag.scroller) return;
        const {top, bottom} = drag.scroller.getBoundingClientRect();
        if (drag.y < top - 10 || drag.y > bottom + 10) return;
        const edge = 42;
        const speed = drag.y < top + edge ? Math.max(-12, (drag.y - top - edge) / 4)
            : Math.min(12, Math.max(0, (drag.y - bottom + edge) / 4));
        const before = drag.scroller.scrollTop;
        drag.scroller.scrollTop += speed;
        if (drag.scroller.scrollTop === before) return;
        hitTest();
        drag.frame = requestAnimationFrame(scrollDuringDrag);
    }

    function endDrag(apply = false) {
        if (!drag) return;
        const {source: node, target, where, frame, moved, expandTimer} = drag;
        cancelAnimationFrame(frame);
        clearTimeout(expandTimer);
        node.removeAttribute('data-category-dragging');
        rowLink(target)?.removeAttribute('data-category-drop-active');
        drag = null;
        if (!moved) return;
        ignoreClickUntil = performance.now() + 350;
        if (apply && target) open(node, target, where);
    }

    tree.addEventListener('pointerdown', event => {
        const handle = event.target.closest(handleSelector);
        if (!handle || !event.isPrimary || event.button !== 0 || drag || dialog.open || pending || stale
            || tree.hasAttribute('aria-busy')) return;
        const scroller = panel.scrollHeight > panel.clientHeight && getComputedStyle(panel).overflowY === 'auto' ? panel : panel.closest('main');
        drag = {source: handle.closest(nodeSelector), pointerId: event.pointerId,
            startX: event.clientX, startY: event.clientY, frame: 0, scroller};
        handle.setPointerCapture(event.pointerId);
    });
    tree.addEventListener('pointermove', event => {
        if (!drag || drag.pointerId !== event.pointerId) return;
        if (!drag.moved && Math.hypot(event.clientX - drag.startX, event.clientY - drag.startY) < 7) return;
        drag.moved = true;
        drag.source.setAttribute('data-category-dragging', '');
        drag.x = event.clientX;
        drag.y = event.clientY;
        hitTest();
        if (!drag.frame) drag.frame = requestAnimationFrame(scrollDuringDrag);
    });
    tree.addEventListener('pointerup', event => {
        if (drag?.pointerId !== event.pointerId) return;
        if (drag.moved) {
            drag.x = event.clientX;
            drag.y = event.clientY;
            hitTest();
        }
        endDrag(true);
    });
    tree.addEventListener('pointercancel', event => {
        if (drag?.pointerId === event.pointerId) endDrag();
    });
    tree.addEventListener('lostpointercapture', event => {
        if (drag?.pointerId === event.pointerId) endDrag();
    });
    tree.addEventListener('keydown', event => {
        if (event.key === 'Escape') endDrag();
    });
    tree.addEventListener('click', event => {
        const handle = event.target.closest(handleSelector);
        if (!handle || (event.detail && performance.now() < ignoreClickUntil)) return;
        open(handle.closest(nodeSelector));
    });
    // "Move to…" in a row's menu and in the page header's menu (category.js).
    tree.addEventListener('hyva:category-move-open', event => {
        const node = event.target.closest(nodeSelector);
        if (node) open(node);
    });
    confirm.addEventListener('click', () => moveCategory());
    dialog.addEventListener('close', () => {
        loadRequest = null;
        if (document.activeElement === document.body || !document.activeElement?.isConnected) {
            source?.querySelector(':scope > [data-category-row] [role="treeitem"]')?.focus({preventScroll: true});
        }
    });
    for (const cancel of dialog.querySelectorAll('[data-category-move-cancel]')) {
        cancel.addEventListener('click', () => dialog.close());
    }
})();
