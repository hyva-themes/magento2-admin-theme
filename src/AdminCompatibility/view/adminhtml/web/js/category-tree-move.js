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
    const position = dialog.querySelector('[data-category-move-position]');
    const targetControl = dialog.querySelector('[data-category-move-target]');
    const emptyOption = targetControl.options[0];
    const confirm = dialog.querySelector('[data-category-move-confirm]');
    const positionStatus = dialog.querySelector('[data-category-move-position-status]');
    const status = panel.querySelector('[data-category-move-status]');
    const formKey = document.querySelector('[data-category-form] input[name=form_key]');
    if (!formKey) return;

    const id = node => node?.dataset.categoryNode;
    const name = node => node.dataset.categoryNodeName;
    const parent = node => node.parentElement.closest(nodeSelector);
    const rowLink = node => node?.querySelector(':scope > [data-category-row]');
    const parentId = node => id(parent(node)) ?? '1';
    const previousId = node => id(node.previousElementSibling) ?? '0';
    const nodes = () => [...tree.querySelectorAll(nodeSelector)];
    const categoryLabel = node => {
        const path = [];
        for (let entry = node; entry; entry = parent(entry)) path.unshift(name(entry));
        return path.join(' / ');
    };
    let source;
    let pending = false;
    let stale = false;
    let drag;
    let ignoreClickUntil = 0;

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

    function readSelection() {
        return getMove(source, nodes().find(node => id(node) === targetControl.value), position.value);
    }

    function syncDialog() {
        confirm.disabled = !readSelection();
        positionStatus.textContent = targetControl.value && confirm.disabled ? panel.dataset.categoryMoveInvalid : '';
    }

    function open(node, target = null, where = 'after') {
        if (pending || stale || dialog.open || tree.hasAttribute('aria-busy')) return;
        source = node;
        dialog.querySelector('[data-category-move-name]').textContent = name(node);
        targetControl.replaceChildren(emptyOption, ...nodes().filter(candidate => candidate !== node && !node.contains(candidate))
            .map(candidate => new Option(categoryLabel(candidate), id(candidate))));
        targetControl.value = id(target) ?? '';
        position.value = where;
        targetControl.dispatchEvent(new Event('change'));
        position.dispatchEvent(new Event('change'));
        dialog.showModal();
    }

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

    async function moveCategory(prepared = null) {
        const selection = prepared ?? readSelection();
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
    // "Move to…" in a row's menu.
    tree.addEventListener('hyva:category-move-open', event => {
        const node = event.target.closest(nodeSelector);
        if (node) open(node);
    });
    // "Move to…" with the category picker (category.js): the move is chosen there, {id, pid, paid, aid}.
    tree.addEventListener('hyva:category-move-apply', event => {
        const move = event.detail;
        if (move?.id && move.pid && move.id !== move.pid) moveCategory(move);
    });
    targetControl.addEventListener('change', syncDialog);
    position.addEventListener('change', syncDialog);
    confirm.addEventListener('click', () => moveCategory());
    dialog.addEventListener('close', () => {
        if (document.activeElement === document.body || !document.activeElement?.isConnected) {
            source?.querySelector(':scope > [data-category-row] [role="treeitem"]')?.focus({preventScroll: true});
        }
    });
    for (const cancel of dialog.querySelectorAll('[data-category-move-cancel]')) {
        cancel.addEventListener('click', () => dialog.close());
    }
})();
