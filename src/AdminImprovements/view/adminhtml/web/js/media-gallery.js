/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const gallerySelector = '[data-media-gallery]';
    const folderSelector = '[data-gallery-folders]';
    const desktop = matchMedia('(min-width: 64rem)');
    const scriptUrl = document.currentScript.src;

    function importOwnOrigin(value) {
        const url = new URL(value, scriptUrl);
        return url.origin === new URL(scriptUrl).origin
            ? import(url.href)
            : Promise.reject(new Error('Refusing a module from another origin.'));
    }
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    // Reduced motion as Appearance sets it (Reduced, Full or the system's), when the shell's motion helper is there.
    const motionReduced = () => window.hyvaAdminMotion ? window.hyvaAdminMotion.reduced() : reducedMotion.matches;
    const folderTrees = new WeakMap();

    // Where each card sat when a refresh started, so the cards that stay can glide to their new place (FLIP) and
    // the ones that arrive fade in.
    const cardPositions = new WeakMap();
    const busyWatcher = new MutationObserver(records => {
        for (const { target } of records) {
            if (target.getAttribute('aria-busy') !== 'true') continue;
            const positions = new Map();
            for (const card of target.querySelectorAll('[data-gallery-card-id]')) {
                const { left, top, width } = card.getBoundingClientRect();
                if (width) positions.set(card.dataset.galleryCardId, { x: left + scrollX, y: top + scrollY });
            }
            cardPositions.set(target, positions);
        }
    });

    function animateCards(gallery, previous) {
        const before = previous && cardPositions.get(previous);
        if (!before || motionReduced() || previous.hasAttribute('data-gallery-highlight-new')) return;
        const cards = [...gallery.querySelectorAll('[data-gallery-card-id]')];
        const kept = cards.filter(card => before.has(card.dataset.galleryCardId));
        if (!kept.length) {
            cards.slice(0, 24).forEach((card, index) => {
                card.style.setProperty('--ha-gallery-delay', `${Math.min(index, 8) * 20}ms`);
                card.classList.add('ha-gallery-enter');
            });
            return;
        }
        const style = getComputedStyle(gallery);
        const options = {
            duration: parseFloat(style.getPropertyValue('--duration-slow')) || 280,
            easing: style.getPropertyValue('--ease-out').trim() || 'ease-out',
        };
        for (const card of cards) {
            const old = before.get(card.dataset.galleryCardId);
            if (!old) {
                card.classList.add('ha-gallery-enter');
                continue;
            }
            const { left, top } = card.getBoundingClientRect();
            const dx = old.x - (left + scrollX);
            const dy = old.y - (top + scrollY);
            if (Math.abs(dx) < 1 && Math.abs(dy) < 1) continue;
            card.animate([{ transform: `translate(${dx}px, ${dy}px)` }, { transform: 'none' }], options);
        }
    }
    let folderBranchId = 0;
    function bindFolderTree(gallery, folders, previous) {
        const tree = folders.querySelector('[data-gallery-folder-tree][data-directories-url]');
        if (!tree) return;

        const controls = folders.querySelector('[data-gallery-folder-controls]');
        const expand = controls.querySelector('[data-gallery-expand-all]');
        const collapse = controls.querySelector('[data-gallery-collapse-all]');
        const status = folders.querySelector('[data-gallery-folder-status]');
        const template = folders.querySelector('[data-gallery-folder-template]');
        const baseUrl = folders.querySelector('#ha-gallery-all-folders').href;
        const endpoint = tree.dataset.directoriesUrl;
        const toggleSelector = '[data-gallery-folder-toggle]';
        const roots = new Set([...tree.querySelectorAll(':scope > li > a')].map(link => link.dataset.galleryFolderLink));
        const state = folderTrees.get(previous) ?? { children: new Map(), expanded: new Map(), defaultExpanded: null };
        let bulkRequest;

        folderTrees.set(gallery, state);
        gallery.addEventListener('hyva:admin-grid:refresh', () => folderTrees.delete(gallery));

        function createNode({ path, text, children }) {
            const node = template.content.firstElementChild.cloneNode(true);
            const link = node.querySelector('a');
            const toggle = node.querySelector(toggleSelector);
            const branch = node.querySelector('[data-gallery-folder-children]');
            const url = new URL(baseUrl);
            url.searchParams.set('filters[path]', path);
            link.href = url.href;
            link.removeAttribute('id');
            link.dataset.gridFocusKey = 'media-folder:' + path;
            link.dataset.galleryFolderLink = path;
            if (roots.has(path)) {
                link.draggable = false;
                link.removeAttribute('data-gallery-drag-folder');
            }
            if (path === gallery.dataset.galleryFolder) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
            link.querySelector('span').textContent = text;

            if (children === true || children?.length) {
                branch.id = 'ha-gallery-loaded-branch-' + ++folderBranchId;
                toggle.setAttribute('aria-controls', branch.id);
                toggle.setAttribute('aria-label', tree.dataset.toggleLabel.replace('%1', () => text));
            } else {
                toggle.remove();
                branch.remove();
            }
            return node;
        }

        function applyBranch(node) {
            const toggle = node.querySelector(':scope > ' + toggleSelector);
            if (!toggle) return;
            const path = node.querySelector(':scope > a').dataset.galleryFolderLink;
            const branch = node.querySelector(':scope > [data-gallery-folder-children]');
            const children = state.children.get(path);
            const expanded = state.expanded.get(path) ?? state.defaultExpanded ?? !branch.hidden;
            toggle.hidden = false;
            if (expanded && children && !branch.childElementCount) {
                branch.append(...children.map(createNode));
            }
            branch.hidden = !expanded || !branch.childElementCount;
            toggle.setAttribute('aria-expanded', String(!branch.hidden));
            if (!branch.hidden) [...branch.children].forEach(applyBranch);
        }

        function showStatus(message = '', error = false) {
            status.textContent = message;
            status.toggleAttribute('data-error', error);
        }

        function rememberTree(nodes) {
            for (const { path, children } of nodes) {
                state.children.set(path, children);
                rememberTree(children);
            }
        }

        expand.addEventListener('click', async () => {
            if (bulkRequest) return;
            if (!state.complete) {
                const controller = new AbortController();
                bulkRequest = controller;
                expand.setAttribute('aria-disabled', 'true');
                tree.setAttribute('aria-busy', 'true');
                showStatus(status.dataset.loading);
                try {
                    const { getMediaFolderTree } = await importOwnOrigin(gallery.dataset.galleryLibraryModule);
                    const signal = AbortSignal.any([controller.signal, AbortSignal.timeout(15000)]);
                    const nodes = await getMediaFolderTree(endpoint, signal);
                    if (!tree.isConnected || signal.aborted) return;
                    rememberTree(nodes);
                    state.complete = true;
                } catch {
                    if (!controller.signal.aborted) showStatus(status.dataset.errorMessage, true);
                    return;
                } finally {
                    bulkRequest = undefined;
                    expand.removeAttribute('aria-disabled');
                    tree.removeAttribute('aria-busy');
                }
            }
            showStatus();
            state.expanded.clear();
            state.defaultExpanded = true;
            [...tree.children].forEach(applyBranch);
        });

        collapse.addEventListener('click', () => {
            bulkRequest?.abort();
            showStatus();
            state.expanded.clear();
            state.defaultExpanded = false;
            for (const toggle of tree.querySelectorAll(toggleSelector)) {
                toggle.setAttribute('aria-expanded', 'false');
                toggle.parentElement.querySelector(':scope > [data-gallery-folder-children]').hidden = true;
            }
        });

        tree.addEventListener('click', async event => {
            const toggle = event.target.closest(toggleSelector);
            if (!toggle || bulkRequest || toggle.hasAttribute('aria-busy')) return;
            const node = toggle.parentElement;
            const link = node.querySelector(':scope > a');
            const path = link.dataset.galleryFolderLink;
            const branch = node.querySelector(':scope > [data-gallery-folder-children]');
            const expanded = toggle.getAttribute('aria-expanded') === 'true';
            state.expanded.set(path, !expanded);
            if (expanded || branch.childElementCount || state.children.has(path)) {
                applyBranch(node);
                if (!expanded) reveal(branch);
                return;
            }

            toggle.setAttribute('aria-busy', 'true');
            showStatus();
            try {
                const { getMediaFolderChildren } = await importOwnOrigin(gallery.dataset.galleryLibraryModule);
                const children = await getMediaFolderChildren(endpoint, path, AbortSignal.timeout(15000));
                if (!tree.isConnected || state.complete) return;
                state.children.set(path, children);
                if (children.length) {
                    applyBranch(node);
                    reveal(branch);
                } else {
                    if (document.activeElement === toggle) link.focus();
                    toggle.remove();
                    branch.remove();
                }
            } catch {
                if (state.expanded.get(path) && !state.complete) showStatus(status.dataset.errorMessage, true);
            } finally {
                toggle.removeAttribute('aria-busy');
            }
        });

        controls.hidden = false;
        [...tree.children].forEach(applyBranch);
    }

    // A branch that opens eases in (the shared enter animation honours reduced motion).
    function reveal(branch) {
        if (branch.hidden) return;
        branch.classList.remove('ha-gallery-enter');
        void branch.offsetWidth;
        branch.classList.add('ha-gallery-enter');
        branch.addEventListener('animationend', () => branch.classList.remove('ha-gallery-enter'), { once: true });
    }

    function refresh(gallery, href) {
        gallery.dispatchEvent(new CustomEvent('hyva:admin-grid:refresh', { bubbles: true, detail: { href } }));
    }

    // Folder tiles behave like files in a desktop file manager: a click selects, a double-click or Enter opens.
    // Keyboard and touch activation (no mouse click count) open at once.
    function bindFolderTiles(gallery) {
        const tiles = gallery.querySelector('[data-gallery-folder-tiles]');
        if (!tiles) return;
        const activate = link => {
            for (const tile of tiles.querySelectorAll('[data-gallery-tile-active]')) tile.removeAttribute('data-gallery-tile-active');
            link?.setAttribute('data-gallery-tile-active', '');
        };
        tiles.addEventListener('click', event => {
            const link = event.target.closest('a[data-gallery-folder-link]');
            if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            if (event.detail === 0 || (event.pointerType && event.pointerType !== 'mouse')) return;
            event.preventDefault();
            activate(link);
            link.focus({ preventScroll: true });
        });
        tiles.addEventListener('dblclick', event => {
            const link = event.target.closest('a[data-gallery-folder-link]');
            if (!link) return;
            event.preventDefault();
            refresh(gallery, link.href);
        });
        tiles.addEventListener('focusout', event => {
            if (!tiles.contains(event.relatedTarget)) activate(null);
        });
    }

    // "This folder only" / "Include sub-folders": the choice reloads the view and is remembered for the session.
    function bindScope(gallery) {
        gallery.querySelectorAll('[data-gallery-scope]').forEach(button => button.addEventListener('click', () => {
            if (button.getAttribute('aria-pressed') !== 'true') refresh(gallery, button.dataset.url);
        }));
    }

    // Grid or list: the layout changes at once and the choice is saved for the session in the background.
    function bindView(gallery) {
        const options = [...gallery.querySelectorAll('[data-gallery-view-option]')];
        options.forEach(option => option.addEventListener('click', () => {
            const view = option.dataset.galleryViewOption;
            if (gallery.dataset.galleryView === view) return;
            gallery.dataset.galleryView = view;
            options.forEach(other => other.setAttribute('aria-pressed', String(other === option)));
            fetch(option.dataset.url, {
                headers: { 'X-Hyva-Admin-Grid': 'fragment', 'X-Requested-With': 'XMLHttpRequest' },
                mode: 'same-origin',
                redirect: 'error',
            }).catch(() => {});
        }));
    }

    // A filter chip opens the Filters dialog (grid-filters.js) at its field, and focus comes back to the chip when it
    // closes. The grids' one-at-a-time filter editor is not on this page.
    function bindFilterChips(gallery) {
        const dialog = gallery.querySelector('[data-grid-filters]');
        gallery.querySelector('[data-grid-chips]')?.addEventListener('click', event => {
            // Removing a filter (or all of them) takes its chip away: focus waits on the Filters button meanwhile.
            if (event.target.closest('a[data-grid-request]')) {
                gallery.querySelector('[data-grid-open-filters]')?.focus({ preventScroll: true });
                return;
            }
            const chip = event.target.closest('[data-grid-edit-filter]');
            if (!chip || !dialog || dialog.open) return;
            gallery.querySelector('[data-grid-open-filters]')?.click();
            if (!dialog.open) return;
            const field = dialog.querySelector(`[data-grid-filter-key="${CSS.escape(chip.dataset.gridEditFilter)}"]`);
            const control = field && [...field.querySelectorAll('input, select, button:not([data-grid-filter-clear])')]
                .find(item => item.type !== 'hidden' && item.tabIndex !== -1 && !item.disabled && item.checkVisibility());
            field?.scrollIntoView({ block: 'nearest' });
            control?.focus();
            chip.setAttribute('aria-expanded', 'true');
            dialog.addEventListener('close', () => {
                chip.setAttribute('aria-expanded', 'false');
                if (chip.isConnected) chip.focus({ preventScroll: true });
            }, { once: true });
        });
    }

    // After an upload, the images that were not there before rise in and stay highlighted for a moment.
    // Images that just arrived (an upload): they scale and fade in one after another, keep a highlight ring for
    // about two seconds, and the first is scrolled into view when it landed off-screen. Without motion they simply
    // appear, highlighted.
    function highlightNew(gallery, previous) {
        if (!previous?.hasAttribute('data-gallery-highlight-new')) return;
        const before = new Set([...previous.querySelectorAll('[data-gallery-card-id]')].map(card => card.dataset.galleryCardId));
        const fresh = [...gallery.querySelectorAll('[data-gallery-card-id]')].filter(card => !before.has(card.dataset.galleryCardId));
        if (!fresh.length) return;
        const reduced = motionReduced();
        const style = getComputedStyle(gallery);
        const duration = parseFloat(style.getPropertyValue('--duration-slow')) || 280;
        const easing = style.getPropertyValue('--ease-out').trim() || 'ease-out';
        fresh.forEach((card, index) => {
            card.setAttribute('data-gallery-new', '');
            if (reduced || typeof card.animate !== 'function') return;
            card.animate([
                { opacity: 0, transform: 'translateY(0.5rem) scale(0.92)' },
                { opacity: 1, transform: 'none' },
            ], { duration, delay: Math.min(index, 12) * 60, easing, fill: 'backwards' });
        });
        setTimeout(() => fresh.forEach(card => card.removeAttribute('data-gallery-new')), 2000);
        fresh[0].scrollIntoView({ block: 'nearest', behavior: reduced ? 'auto' : 'smooth' });
    }

    function enhance(gallery, previous) {
        busyWatcher.observe(gallery, { attributes: true, attributeFilter: ['aria-busy'] });
        highlightNew(gallery, previous);
        animateCards(gallery, previous);
        bindFolderTiles(gallery);
        bindScope(gallery);
        bindView(gallery);
        bindFilterChips(gallery);
        const folders = gallery.querySelector(folderSelector);
        if (!folders) return;
        folders.open = desktop.matches || previous?.querySelector(folderSelector)?.open === true;
        bindFolderTree(gallery, folders, previous);
    }

    document.querySelectorAll(gallerySelector).forEach(gallery => enhance(gallery));
    document.addEventListener('hyva:admin-grid:updated', event => {
        if (event.target.matches(gallerySelector)) enhance(event.target, event.detail.previous);
    });
    desktop.addEventListener('change', () => {
        document.querySelectorAll(folderSelector).forEach(folders => {
            folders.open = desktop.matches;
        });
    });
})();
