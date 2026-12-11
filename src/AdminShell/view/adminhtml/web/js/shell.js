/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/* Page width queries: like matchMedia, but they follow the page's own width (.ha-main) instead of the window's, so
   a docked second menu level that narrows the page also switches layouts. The page-lg and max-page-lg variants
   (host.css) are the CSS side: pass the same width, 47rem, which is the page's width in a 64rem (Tailwind lg)
   window with the menu closed. The result has matches and change events, like a MediaQueryList. */
(() => {
    const queries = new Map();
    let observer = null;
    let observed = null;

    const remToPx = value => parseFloat(value) * (String(value).endsWith('rem')
        ? parseFloat(getComputedStyle(document.documentElement).fontSize) || 16 : 1);

    function pageWidth(page) {
        if (!page) return window.innerWidth;
        const style = getComputedStyle(page);
        return page.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
    }

    function update(width) {
        queries.forEach(query => {
            const matches = width >= remToPx(query.media);
            if (matches === query.matches) return;
            query.matches = matches;
            query.listeners.forEach(listener => listener.call(query, { matches, media: query.media }));
        });
    }

    function watch() {
        const page = document.querySelector('.ha-main');
        if (!page || page === observed || typeof ResizeObserver !== 'function') return page;
        observer?.disconnect();
        observed = page;
        observer = new ResizeObserver(entries => update(entries[entries.length - 1].contentRect.width));
        observer.observe(page);
        return page;
    }

    window.hyvaAdminPageQuery = (minWidth = '47rem') => {
        const page = watch();
        if (!queries.has(minWidth)) {
            const listeners = new Set();
            queries.set(minWidth, {
                media: minWidth,
                matches: pageWidth(page) >= remToPx(minWidth),
                listeners,
                addEventListener: (type, listener) => type === 'change' && listeners.add(listener),
                removeEventListener: (type, listener) => type === 'change' && listeners.delete(listener),
                addListener: listener => listeners.add(listener),
                removeListener: listener => listeners.delete(listener),
            });
        }
        const query = queries.get(minWidth);
        if (page) query.matches = pageWidth(page) >= remToPx(minWidth);
        return query;
    };
})();

(() => {
    const shell = document.currentScript.closest('.ha-shell');
    const menu = shell.querySelector('.ha-navigation');
    const sidebar = shell.querySelector('.ha-sidebar');
    const appearance = window.hyvaAdminAppearance;
    const editorSession = document.querySelector('[data-admin-notices]')?.dataset.session;
    try {
        for (const name of Object.keys(sessionStorage).filter(key => key.startsWith('hyva-admin:pending-edit:'))) {
            const draft = JSON.parse(sessionStorage.getItem(name));
            if (!draft || draft.expires <= Date.now() || (draft.afterSave && draft.session === editorSession)) {
                sessionStorage.removeItem(name);
            }
        }
    } catch { /* Storage is optional on restricted browsers. */ }
    const desktop = window.matchMedia('(min-width: 48rem)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const scope = document.querySelector('meta[name="hyva-admin-appearance-scope"]')?.content;

    const storageKey = name => (scope ? `hyva-admin:${name}:${scope}` : null);
    const MAX_PINS = 12;
    let appearanceScript = null;

    // appearance-dialog.js binds the dialog the first time it opens, from the URL the dialog carries.
    function loadAppearanceDialog(dialog) {
        if (appearance.openDialog) return Promise.resolve();
        appearanceScript ??= new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = dialog.dataset.appearanceScript || '';
            script.addEventListener('load', () => (appearance.openDialog ? resolve() : reject(new Error('The Appearance dialog did not start.'))), { once: true });
            script.addEventListener('error', () => {
                script.remove();
                reject(new Error(`The Appearance dialog could not be loaded from ${script.src}.`));
            }, { once: true });
            document.head.append(script);
        }).catch(error => {
            // The next try loads it again.
            appearanceScript = null;
            throw error;
        });

        return appearanceScript;
    }

    function showError(text) {
        const host = document.querySelector('.ha-page-messages');
        if (!host || !text) return;
        const message = document.createElement('div');
        message.className = 'message message-error error';
        message.setAttribute('role', 'alert');
        message.append(document.createElement('div'));
        message.firstChild.textContent = text;
        host.prepend(message);
    }

    // Pinned (the default) keeps the panel open from page to page; unpinned, each page starts with it closed.
    function readPanelPinned() {
        try {
            return storageKey('navigation-panel') === null
                || window.localStorage.getItem(storageKey('navigation-panel')) !== 'unpinned';
        } catch {
            return true;
        }
    }

    function readList(name) {
        try {
            const value = JSON.parse(window.localStorage.getItem(storageKey(name)) ?? '[]');
            return Array.isArray(value) ? value.filter(id => typeof id === 'string') : [];
        } catch {
            return [];
        }
    }

    function store(name, value) {
        try {
            if (storageKey(name) !== null) window.localStorage.setItem(storageKey(name), value);
        } catch {
            // Keep navigation usable when browser storage is unavailable.
        }
    }

    // The Appearance motion setting overrides the system preference.
    function motionAllowed() {
        const motion = document.documentElement.dataset.motion;
        return motion === 'full' || (motion !== 'reduced' && !reducedMotion.matches);
    }

    // Groups you folded or unfolded yourself in a Flex panel, by menu item ID.
    function readGroupChoices() {
        try {
            const value = JSON.parse(window.localStorage.getItem(storageKey('navigation-groups')) ?? '{}');
            return value && typeof value === 'object' && !Array.isArray(value)
                ? Object.fromEntries(Object.entries(value).filter(([, open]) => typeof open === 'boolean')) : {};
        } catch {
            return {};
        }
    }

    function animatePanel(panel) {
        if (reducedMotion.matches || typeof panel.animate !== 'function') return;
        panel.animate([
            { transform: 'translateY(6px)', opacity: 0 },
            { transform: 'translateY(0)', opacity: 1 },
        ], { duration: 240, easing: 'cubic-bezier(.22, 1, .36, 1)' });
    }

    const panelPinned = readPanelPinned();
    const state = {
        navigationOpen: false,
        desktopNavigation: desktop.matches,
        panelPinned,
        navigationCollapsed: !panelPinned,
        navigationCompact: (() => {
            try {
                return storageKey('navigation-compact') !== null
                    && window.localStorage.getItem(storageKey('navigation-compact')) === 'compact';
            } catch {
                return false;
            }
        })(),
        pins: readList('navigation-pins'),
        recentMenus: readList('navigation-recent'),
        recent: null,
        // Tree unfolds menus inside the list; Flex docks the open menu beside it (Appearance setting).
        navigationModel: document.documentElement.dataset.navigationModel === 'tree' ? 'tree' : 'flex',
        treeOpen: new Set(readList('navigation-tree')),
        groupChoices: readGroupChoices(),
        groupsToggledHere: new Set(),
        panelHome: null,
        navigationInteracted: false,
        currentPane: '',
        panes: new Map(),
        forwardButtons: new Map(),
        viewportChanged: null,

        init() {
            this.viewportChanged = () => this.syncNavigationViewport();
            desktop.addEventListener('change', this.viewportChanged);
            this.$nextTick(() => {
                this.watchSidePops();
                this.syncNavigationViewport();
            });
        },

        destroy() {
            desktop.removeEventListener('change', this.viewportChanged);
        },

        get navigationExpanded() {
            return String(this.desktopNavigation ? !this.navigationCompact : this.navigationOpen);
        },

        // The panel beside the rail is closed when collapsed, or when no menu has been chosen yet.
        get panelClosed() {
            return this.navigationCollapsed || !this.currentPane;
        },

        // Tree needs room for the labels, so a collapsed (icon) menu and the mobile drawer dock panels instead.
        get navigationLayout() {
            return this.desktopNavigation && !this.navigationCompact && this.navigationModel === 'tree' ? 'tree' : 'flex';
        },

        get collapseLabel() {
            const labels = shell.querySelector('.ha-side-collapse')?.dataset;
            return this.navigationCompact ? labels?.labelExpand : labels?.labelCollapse;
        },

        get navigationViewport() {
            return this.desktopNavigation ? 'desktop' : 'mobile';
        },

        get drawerState() {
            return this.desktopNavigation ? null : this.navigationExpanded;
        },

        // The labelled list shrinks to the icon rail on request, and always inside the mobile drawer.
        get sidebarCompact() {
            return String(!this.desktopNavigation || this.navigationCompact);
        },

        get sidebarCollapsed() {
            return String(this.desktopNavigation && (this.navigationLayout === 'tree' || this.panelClosed));
        },

        get sidebarUsed() {
            return String(this.navigationInteracted);
        },

        get navigationToggleLabel() {
            const labels = this.$refs.navigationToggle?.dataset;
            return this.navigationExpanded === 'true' ? labels?.labelClose : labels?.labelOpen;
        },

        get navigationRole() {
            return this.navigationOpen ? 'dialog' : null;
        },

        get navigationModal() {
            return this.navigationOpen ? 'true' : null;
        },

        initialiseMenu() {
            if (!menu) {
                return;
            }

            for (const button of menu.querySelectorAll('button[data-nav-forward]')) {
                const pane = menu.querySelector('#' + CSS.escape(button.dataset.navForward));
                if (pane) {
                    this.panes.set(pane.id, pane);
                    this.forwardButtons.set(pane.id, button);
                }
            }
            this.currentPane = menu.querySelector('button[data-current-ancestor]')?.dataset.navForward ?? '';
            this.panelHome = menu.querySelector('.ha-nav-panels');
            // The open Flex panel refits its groups when the window's height (and so the panel's) changes.
            if (this.panelHome && typeof ResizeObserver === 'function') {
                new ResizeObserver(() => this.fitGroups()).observe(this.panelHome);
            }
            // Tree opens the current page's menu; the others keep the state you left them in.
            if (this.currentPane) this.treeOpen.add(this.currentPane);
            this.layoutMenu();
            menu.setAttribute('data-navigation-ready', '');
            // Measured again now that the open panel scrolls on its own.
            this.fitGroups();
            this.initialiseSearch();
            this.recordRecent();
            this.renderShortcuts();
            this.renderPanelPin();
        },

        // The real menu link for a stored item ID; stored URLs would carry an expired secret key.
        menuLink(id) {
            return menu.querySelector(`.ha-nav-panel:not([data-nav-shortcuts]) a[data-nav-item="${CSS.escape(id)}"]:not([data-nav-copy]),`
                + ` [data-nav-rail-list] a[data-nav-item="${CSS.escape(id)}"]:not([data-nav-copy])`);
        },

        recordRecent() {
            this.recent = menu.dataset.navRecent ? JSON.parse(menu.dataset.navRecent) : {
                current: menu.querySelector('a[data-nav-item][aria-current="page"]')?.dataset.navItem,
                entries: [],
            };
            const id = this.recent.current;
            if (!id || !this.menuLink(id)) return;
            this.recentMenus = [id, ...this.recentMenus.filter(item => item !== id)].slice(0, this.recentLimit);
            store('navigation-recent', JSON.stringify(this.recentMenus));
        },

        get recentLimit() {
            return Number(menu.dataset.navRecentLimit ?? 8);
        },

        shortcut(destination, pinned, inPinnedList = false) {
            const page = typeof destination === 'string' ? null : destination;
            const link = page ? null : this.menuLink(destination);
            if (!link && !page) return null;
            let href = link?.href;
            if (page) {
                try {
                    const url = new URL(String(page.url ?? ''), location.href);
                    if (url.origin !== location.origin || url.username || url.password) return null;
                    href = url.href;
                } catch {
                    return null;
                }
            }
            const item = document.createElement('li');
            item.className = 'relative min-w-0';
            item.dataset.navEntry = '';
            const copy = document.createElement('a');
            copy.className = 'ha-nav-item';
            copy.href = href;
            copy.dataset.navCopy = '';
            if (link) {
                copy.dataset.navItem = destination;
                for (const name of ['target', 'rel']) {
                    if (link.hasAttribute(name)) copy.setAttribute(name, link.getAttribute(name));
                }
            }
            if (inPinnedList ? link?.hasAttribute('aria-current') : this.recent.current === (page?.id ?? destination)) {
                copy.setAttribute('aria-current', 'page');
            }
            const label = document.createElement('span');
            label.className = 'min-w-0 truncate';
            label.textContent = page?.label ?? link.textContent.trim();
            // The menu it came from is only a hover hint, which also reveals a label cut short by the ellipsis.
            const context = page?.context ?? link.closest('.ha-nav-panel')?.getAttribute('aria-label');
            copy.title = context ? `${label.textContent} · ${context}` : label.textContent;
            copy.append(label);
            item.append(copy);
            const pin = link?.parentElement.querySelector(':scope > [data-nav-pin]');
            if (pin) {
                const button = pin.cloneNode(true);
                button.setAttribute('aria-pressed', String(pinned));
                // In the Pinned block the pin leads the row, so it reads as the way to unpin.
                if (inPinnedList) item.prepend(button);
                else item.append(button);
            }
            return item;
        },

        renderShortcuts() {
            this.pins = this.pins.filter(id => this.menuLink(id));
            const icon = menu.querySelector('template[data-nav-pin-icon]')?.content.firstElementChild;
            for (const button of menu.querySelectorAll('[data-nav-pin]')) {
                if (icon && !button.firstElementChild) button.append(icon.cloneNode(true));
                const id = button.parentElement.querySelector(':scope > a[data-nav-item]')?.dataset.navItem;
                const pinned = this.pins.includes(id);
                button.setAttribute('aria-pressed', String(pinned));
                button.setAttribute('aria-label', pinned ? button.dataset.labelUnpin : button.dataset.labelPin);
            }

            const pinList = menu.querySelector('[data-nav-pin-list]');
            if (pinList) {
                pinList.replaceChildren(...this.pins.map(id => this.shortcut(id, true, true)).filter(Boolean));
                menu.querySelector('[data-nav-pin-empty]').hidden = pinList.children.length > 0;
            }
            const recentList = menu.querySelector('[data-nav-recent-list]');
            if (recentList) {
                const entries = [...new Set([...this.recent.entries, ...this.recentMenus])];
                const shortcuts = entries.map(entry => {
                    const id = typeof entry === 'string' ? entry : entry.id;
                    return this.shortcut(entry, this.pins.includes(id));
                }).filter(Boolean);
                recentList.replaceChildren(...shortcuts.slice(0, this.recentLimit));
                menu.querySelector('[data-nav-recent-empty]').hidden = recentList.children.length > 0;
            }
        },

        togglePin(button) {
            const id = button.parentElement.querySelector(':scope > a[data-nav-item]')?.dataset.navItem;
            if (!id) return;
            const pinned = this.pins.includes(id);
            this.pins = pinned ? this.pins.filter(item => item !== id) : [...this.pins, id].slice(-MAX_PINS);
            store('navigation-pins', JSON.stringify(this.pins));
            const inPinList = button.closest('[data-nav-pin-list]');
            this.renderShortcuts();
            // Keep focus on the control that was used, or on the list when it vanished with an unpin.
            const replacement = inPinList
                ? menu.querySelector('[data-nav-pin-list] [data-nav-pin]')
                : [...menu.querySelectorAll('[data-nav-pin]')].find(control =>
                    control.closest('.ha-nav-panel') === button.closest('.ha-nav-panel')
                    && control.parentElement.querySelector(':scope > a')?.dataset.navItem === id);
            (replacement ?? this.forwardButtons.get(this.currentPane) ?? menu.querySelector('.ha-rail-item'))
                ?.focus({ preventScroll: true });
        },

        toggleCompact() {
            this.navigationCompact = !this.navigationCompact;
            this.navigationInteracted = true;
            store('navigation-compact', this.navigationCompact ? 'compact' : 'expanded');
            this.layoutMenu();
        },

        // Tree puts each menu's panel right under its button; Flex keeps them together beside the list.
        layoutMenu() {
            if (!this.panes.size || !this.panelHome) return;
            const tree = this.navigationLayout === 'tree';
            menu.dataset.navigationLayout = this.navigationLayout;
            for (const [id, pane] of this.panes) {
                const button = this.forwardButtons.get(id);
                const home = tree ? button.parentElement : this.panelHome;
                if (pane.parentElement !== home) home.append(pane);
            }
            this.refreshMenu();
        },

        applyNavigationModel() {
            const model = document.documentElement.dataset.navigationModel === 'tree' ? 'tree' : 'flex';
            if (model === this.navigationModel) return;
            this.navigationModel = model;
            this.navigationInteracted = true;
            this.layoutMenu();
        },

        initialiseSearch() {
            const search = shell.querySelector('[data-admin-menu-find]');
            if (search && typeof HTMLDialogElement !== 'undefined' && 'showModal' in HTMLDialogElement.prototype) {
                search.hidden = false;
            }
        },

        // Notifications, Needs attention and the account menu open beside the menu, level with their row.
        watchSidePops() {
            const pops = [...sidebar.querySelectorAll('details[data-side-pop]')];
            const place = details => {
                const pop = details.querySelector('.ha-side-pop');
                if (!pop || !details.open) return;
                if (!desktop.matches) {
                    pop.style.removeProperty('--side-pop-x');
                    pop.style.removeProperty('--side-pop-y');
                    return;
                }
                const row = details.querySelector('summary').getBoundingClientRect();
                const column = menu?.querySelector('.ha-rail') ?? sidebar;
                const edge = column.getBoundingClientRect();
                const height = pop.offsetHeight;
                const top = details.dataset.sidePopAlign === 'end' ? row.bottom - height : row.top;
                pop.style.setProperty('--side-pop-x', `${Math.round(edge.right + 8)}px`);
                pop.style.setProperty('--side-pop-y', `${Math.round(Math.min(Math.max(8, top), innerHeight - height - 8))}px`);
            };
            // The panels open in the browser's top layer (popover), so the page, which sits above the menu so
            // Flex's panel can tuck under it, never covers them.
            for (const details of pops) {
                const pop = details.querySelector('.ha-side-pop');
                details.addEventListener('toggle', () => {
                    if (!details.open) {
                        // Asked only where popovers exist: elsewhere the selector itself throws.
                        if (pop?.hidePopover && pop.matches(':popover-open')) pop.hidePopover();
                        return;
                    }
                    pops.forEach(other => { if (other !== details) other.open = false; });
                    if (pop?.showPopover && !pop.matches(':popover-open')) pop.showPopover();
                    place(details);
                    requestAnimationFrame(() => place(details));
                });
            }
            window.addEventListener('resize', () => pops.forEach(place));
            document.addEventListener('click', event => {
                pops.forEach(details => { if (details.open && !details.contains(event.target)) details.open = false; });
            });
            document.addEventListener('keydown', event => {
                if (event.key !== 'Escape') return;
                const open = pops.find(details => details.open);
                if (!open) return;
                open.open = false;
                open.querySelector('summary').focus();
            });
        },

        // Mobile drawers always show a panel; desktop shows one only while it is open.
        defaultPane() {
            return this.currentPane || this.forwardButtons.keys().next().value || '';
        },

        refreshMenu(animate = false, focus = null) {
            if (!this.panes.size) {
                return;
            }

            if (!this.desktopNavigation && !this.currentPane) {
                this.currentPane = this.defaultPane();
            }
            if (this.navigationLayout === 'tree') {
                for (const [id, pane] of this.panes) {
                    const open = this.treeOpen.has(id);
                    pane.classList.toggle('is-shown', open);
                    pane.inert = !open;
                    this.forwardButtons.get(id).setAttribute('aria-expanded', String(open));
                }
                if (animate && this.panes.get(this.currentPane)?.classList.contains('is-shown')) {
                    animatePanel(this.panes.get(this.currentPane));
                }
                focus?.focus({ preventScroll: true });
                return;
            }
            const closed = this.desktopNavigation && this.panelClosed;
            for (const [id, pane] of this.panes) {
                const shown = id === this.currentPane;
                pane.classList.toggle('is-shown', shown);
                pane.inert = !shown || closed;
                this.forwardButtons.get(id).setAttribute('aria-expanded', String(shown && !closed));
            }
            if (!closed) this.fitGroups();
            if (animate && !closed) {
                animatePanel(this.panes.get(this.currentPane));
            }
            focus?.focus({ preventScroll: true });
        },

        // Flex: when every titled group of the open panel fits without scrolling, they all open. Otherwise only the
        // first group and the current page's stay open, as in the design. A group you folded or unfolded keeps your
        // choice, except that the current page's group opens again on each page.
        fitGroups() {
            const pane = this.panes.get(this.currentPane);
            if (!pane || this.navigationLayout === 'tree' || !pane.classList.contains('is-shown') || !pane.clientHeight) {
                return;
            }
            const groups = [...pane.querySelectorAll('[data-nav-group]')];
            if (!groups.length) return;
            const first = pane.querySelector('.ha-nav-group');
            const fixed = group => {
                const id = group.dataset.navGroup;
                if (!this.groupsToggledHere.has(id) && group.querySelector('a[aria-current="page"]')) return true;
                return this.groupChoices[id];
            };
            groups.forEach(group => this.setGroupOpen(group, fixed(group) ?? true));
            if (pane.scrollHeight <= pane.clientHeight + 1) return;
            groups.forEach(group => {
                if (group !== first && fixed(group) === undefined) this.setGroupOpen(group, false);
            });
        },

        setGroupOpen(group, open) {
            group.toggleAttribute('data-nav-group-shut', !open);
            group.querySelector('[data-nav-group-toggle]')?.setAttribute('aria-expanded', String(open));
        },

        toggleGroup(group) {
            const id = group.dataset.navGroup;
            const open = group.hasAttribute('data-nav-group-shut');
            this.groupChoices = { ...this.groupChoices, [id]: open };
            this.groupsToggledHere.add(id);
            store('navigation-groups', JSON.stringify(this.groupChoices));
            clearTimeout(Number(group.dataset.navGroupMoving));
            delete group.dataset.navGroupMoving;
            if (motionAllowed()) {
                group.dataset.navGroupMoving = String(setTimeout(() => delete group.dataset.navGroupMoving, 400));
            }
            this.setGroupOpen(group, open);
        },

        setCollapsed(collapsed) {
            this.navigationCollapsed = collapsed;
            this.navigationInteracted = true;
        },

        togglePanelPin() {
            this.panelPinned = !this.panelPinned;
            store('navigation-panel', this.panelPinned ? 'pinned' : 'unpinned');
            this.renderPanelPin();
        },

        renderPanelPin() {
            for (const button of menu?.querySelectorAll('button[data-nav-keep]') ?? []) {
                button.setAttribute('aria-pressed', String(this.panelPinned));
            }
        },

        toggleSidebar() {
            const opening = this.panelClosed;
            if (opening && !this.currentPane) {
                this.currentPane = this.defaultPane();
            }
            this.setCollapsed(!opening);
            this.refreshMenu(opening);
        },

        toggleNavigation() {
            if (this.desktopNavigation) {
                this.toggleCompact();
                return;
            }
            if (this.navigationOpen) {
                this.closeNavigation();
                return;
            }

            this.setNavigationOpen(true);
            this.$nextTick(() => this.$refs.navigationClose.focus());
        },

        closeNavigation() {
            this.setNavigationOpen(false);
            this.$nextTick(() => {
                this.$refs.navigationToggle?.focus();
            });
        },

        setNavigationOpen(open) {
            this.navigationOpen = open;
            this.$refs.skipLink.inert = open;
            this.$refs.pageHeader.inert = open;
            this.$refs.pageContent.inert = open;
            sidebar.inert = !desktop.matches && !open;
        },

        syncNavigationViewport() {
            this.desktopNavigation = desktop.matches;
            this.layoutMenu();
            if (desktop.matches && this.navigationOpen) {
                this.closeNavigation();
            } else {
                const hideSidebar = !desktop.matches && !this.navigationOpen;
                if (hideSidebar && sidebar.contains(document.activeElement)) {
                    this.$nextTick(() => this.$refs.navigationToggle.focus());
                }
                sidebar.inert = hideSidebar;
            }
            this.refreshMenu();
        },

        handleNavigationClick(event) {
            if (event.target.closest('button[data-nav-keep]')) {
                this.togglePanelPin();
                return;
            }

            const pin = event.target.closest('button[data-nav-pin]');
            if (pin) {
                this.togglePin(pin);
                return;
            }

            if (event.target.closest('button[data-nav-close]')) {
                const button = this.forwardButtons.get(this.currentPane);
                if (this.desktopNavigation) {
                    this.setCollapsed(true);
                    this.refreshMenu(false, button);
                } else {
                    this.closeNavigation();
                }
                return;
            }

            const fold = event.target.closest('button[data-nav-group-toggle]');
            if (fold) {
                this.toggleGroup(fold.closest('[data-nav-group]'));
                return;
            }

            const forward = event.target.closest('button[data-nav-forward]');
            if (forward && this.navigationLayout === 'tree') {
                const pane = forward.dataset.navForward;
                const opening = !this.treeOpen.has(pane);
                if (opening) this.treeOpen.add(pane);
                else this.treeOpen.delete(pane);
                store('navigation-tree', JSON.stringify([...this.treeOpen]));
                this.currentPane = pane;
                this.refreshMenu(opening);
                return;
            }
            if (forward) {
                const pane = forward.dataset.navForward;
                if (this.desktopNavigation && !this.panelClosed && this.currentPane === pane) {
                    this.setCollapsed(true);
                    this.refreshMenu();
                    return;
                }
                const changed = this.currentPane !== pane || this.panelClosed;
                this.currentPane = pane;
                this.setCollapsed(false);
                this.refreshMenu(changed);
                return;
            }

            const link = event.target.closest('a[href]');
            if (this.navigationOpen && link && (!link.target || link.target === '_self')
                && !event.metaKey && !event.ctrlKey && !event.altKey && !event.shiftKey && !event.defaultPrevented) {
                this.setNavigationOpen(false);
            }
        },

        keepNavigationFocus(event) {
            if (!this.navigationOpen) {
                return;
            }

            const focusable = [...sidebar.querySelectorAll('a[href], summary, button:not(:disabled)')]
                .filter(element => {
                    const summary = element.closest('summary');
                    const container = summary ? summary.parentElement.parentElement : element;
                    return element.tabIndex >= 0
                        && !element.closest('[inert]')
                        && !container.closest('details:not([open])')
                        && element.getClientRects().length > 0;
                });
            const first = focusable[0];
            const last = focusable.at(-1);
            const from = event.shiftKey ? first : last;
            if (from === document.activeElement) {
                event.preventDefault();
                (event.shiftKey ? last : first)?.focus();
            }
        },

        handleEscape(event) {
            if (document.querySelector('dialog[open]')) {
                return;
            }

            if (this.navigationOpen) {
                event.preventDefault();
                this.closeNavigation();
                return;
            }

            if (this.desktopNavigation && !this.panelClosed && menu?.contains(event.target)) {
                event.preventDefault();
                const button = this.forwardButtons.get(this.currentPane);
                this.setCollapsed(true);
                this.refreshMenu(false, button);
            }
        },

        // The dialog is bound by appearance-dialog.js, loaded here the first time; the shell only opens it and
        // follows the navigation setting.
        openAppearance() {
            const dialog = document.querySelector('[data-appearance-dialog]');
            if (!appearance || !dialog || (appearanceScript && !appearance.openDialog)) return;
            sidebar.querySelectorAll('details[data-side-pop][open]').forEach(details => {
                // The menu item hides with its menu; its button takes focus so closing the dialog returns there.
                if (details.contains(document.activeElement)) details.querySelector('summary').focus();
                details.open = false;
            });
            loadAppearanceDialog(dialog).then(() => appearance.openDialog(), error => {
                console.error(error);
                showError(dialog.dataset.appearanceError);
            });
        },

        syncAppearance() {
            this.applyNavigationModel();
        },
    };

    // Settle the complete menu before the workspace is parsed. Alpine takes over the same state.
    state.initialiseMenu();
    Object.assign(shell.dataset, {
        navigationViewport: state.navigationViewport,
        sidebarCompact: state.sidebarCompact,
        sidebarCollapsed: state.sidebarCollapsed,
        sidebarUsed: state.sidebarUsed,
        navigationLayout: state.navigationLayout,
    });
    if (!state.desktopNavigation) {
        sidebar.dataset.navigationOpen = state.drawerState;
        sidebar.inert = true;
    }
    document.addEventListener('alpine:init', () => Alpine.data('hyvaAdminShell', () => state));

    // Keep the menu (and the open Flex panel) scrolled where it was.
    const scrollKey = scope ? `hyva-admin:navigation-scroll:${scope}` : null;
    const rail = menu?.querySelector('.ha-rail');
    const openPanel = () => menu?.querySelector(':scope[data-navigation-layout="flex"] .ha-nav-panel.is-shown');
    try {
        const saved = scrollKey && JSON.parse(sessionStorage.getItem(scrollKey) ?? 'null');
        if (Array.isArray(saved)) {
            const [railTop, panelTop, panelId] = saved;
            if (rail) rail.scrollTop = railTop ?? 0;
            const panel = openPanel();
            if (panel && panel.id === panelId) panel.scrollTop = panelTop ?? 0;
        }
    } catch {}
    addEventListener('pagehide', () => {
        if (!scrollKey) return;
        try {
            const panel = openPanel();
            sessionStorage.setItem(scrollKey, JSON.stringify([rail?.scrollTop ?? 0, panel?.scrollTop ?? 0, panel?.id]));
        } catch {}
    });
})();
