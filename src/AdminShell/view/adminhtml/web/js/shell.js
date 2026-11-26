document.addEventListener('alpine:init', () => {
    const appearance = window.hyvaAdminAppearance;
    const desktop = window.matchMedia('(min-width: 48rem)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const scope = document.querySelector('meta[name="hyva-admin-appearance-scope"]')?.content;
    const navigationKey = scope ? `hyva-admin:navigation:${scope}` : null;

    function readCollapsed() {
        try {
            return navigationKey !== null && window.localStorage.getItem(navigationKey) === 'collapsed';
        } catch {
            return false;
        }
    }

    function animatePanel(panel) {
        if (reducedMotion.matches || typeof panel.animate !== 'function') return;
        panel.animate([
            { transform: 'translateY(6px)', opacity: 0 },
            { transform: 'translateY(0)', opacity: 1 },
        ], { duration: 240, easing: 'cubic-bezier(.22, 1, .36, 1)' });
    }

    Alpine.data('hyvaAdminShell', () => ({
        navigationOpen: false,
        desktopNavigation: desktop.matches,
        navigationCollapsed: readCollapsed(),
        navigationInteracted: false,
        currentPane: '',
        panes: new Map(),
        forwardButtons: new Map(),
        viewportChanged: null,

        init() {
            this.viewportChanged = () => this.syncNavigationViewport();
            desktop.addEventListener('change', this.viewportChanged);
            this.$nextTick(() => {
                this.initialiseMenu();
                this.syncNavigationViewport();
            });
        },

        destroy() {
            desktop.removeEventListener('change', this.viewportChanged);
        },

        get navigationExpanded() {
            return String(this.desktopNavigation ? !this.panelClosed : this.navigationOpen);
        },

        // The panel beside the rail is closed when collapsed, or when no menu has been chosen yet.
        get panelClosed() {
            return this.navigationCollapsed || !this.currentPane;
        },

        get navigationViewport() {
            return this.desktopNavigation ? 'desktop' : 'mobile';
        },

        get drawerState() {
            return this.desktopNavigation ? null : this.navigationExpanded;
        },

        get sidebarCollapsed() {
            return String(this.desktopNavigation && this.panelClosed);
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
            const menu = this.$refs.menu;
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
            menu.setAttribute('data-navigation-ready', '');
            this.refreshMenu();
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
            const closed = this.desktopNavigation && this.panelClosed;
            for (const [id, pane] of this.panes) {
                const shown = id === this.currentPane;
                pane.classList.toggle('is-shown', shown);
                pane.inert = !shown || closed;
                this.forwardButtons.get(id).setAttribute('aria-expanded', String(shown && !closed));
            }
            if (animate && !closed) {
                animatePanel(this.panes.get(this.currentPane));
            }
            focus?.focus({ preventScroll: true });
        },

        setCollapsed(collapsed) {
            this.navigationCollapsed = collapsed;
            this.navigationInteracted = true;
            try {
                if (navigationKey !== null) {
                    window.localStorage.setItem(navigationKey, collapsed ? 'collapsed' : 'expanded');
                }
            } catch {
                // Keep navigation usable when browser storage is unavailable.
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
                this.toggleSidebar();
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
            this.$refs.sidebar.inert = !desktop.matches && !open;
        },

        syncNavigationViewport() {
            this.desktopNavigation = desktop.matches;
            if (desktop.matches && this.navigationOpen) {
                this.closeNavigation();
            } else {
                const sidebar = this.$refs.sidebar;
                const hideSidebar = !desktop.matches && !this.navigationOpen;
                if (hideSidebar && sidebar.contains(document.activeElement)) {
                    this.$nextTick(() => this.$refs.navigationToggle.focus());
                }
                sidebar.inert = hideSidebar;
            }
            this.refreshMenu();
        },

        handleNavigationClick(event) {
            const forward = event.target.closest('button[data-nav-forward]');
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

            const focusable = [...this.$refs.sidebar.querySelectorAll('a[href], summary, button:not(:disabled)')]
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

            if (this.desktopNavigation && !this.panelClosed && this.$refs.menu?.contains(event.target)) {
                event.preventDefault();
                const button = this.forwardButtons.get(this.currentPane);
                this.setCollapsed(true);
                this.refreshMenu(false, button);
            }
        },

        openAppearance() {
            if (appearance && this.$refs.appearanceDialog) {
                this.syncAppearance();
                this.$refs.appearanceDialog.showModal();
            }
        },

        syncAppearance() {
            const dialog = this.$refs.appearanceDialog;
            if (!dialog) {
                return;
            }
            dialog.querySelectorAll('input[name="scheme"]').forEach(input => {
                input.checked = input.value === appearance.scheme;
            });
            dialog.querySelectorAll('input[type="color"]').forEach(input => {
                input.value = appearance.getColour(input.name);
            });
            dialog.querySelectorAll('[data-stock-threshold]').forEach(input => {
                if (document.activeElement !== input) input.value = appearance.stock[input.name];
            });
            const compatibilityStyles = dialog.querySelector('[name="compatibilityStyles"]');
            if (compatibilityStyles) compatibilityStyles.checked = appearance.compatibilityStyles;
            this.validateStock();
        },

        changeAppearanceSetting(event) {
            if (event.target.name === 'scheme') {
                appearance.setScheme(event.target.value);
            }
            if (event.target.name === 'compatibilityStyles') {
                appearance.setCompatibilityStyles(event.target.checked);
            }
            if (event.target.hasAttribute('data-stock-threshold')) {
                const stock = this.validateStock();
                if (stock) appearance.setStock(stock.low, stock.high);
            }
        },

        changeAppearanceColour(event) {
            if (event.target.type === 'color') {
                appearance.setColour(event.target.name, event.target.value);
            }
            if (event.target.hasAttribute('data-stock-threshold')) this.validateStock();
        },

        validateStock() {
            const [low, high] = this.$refs.appearanceDialog.querySelectorAll('[data-stock-threshold]');
            const error = this.$refs.appearanceDialog.querySelector('[data-stock-error]');
            if (!low || !high || !error) return null;
            const invalidOrder = Number.isFinite(low.valueAsNumber) && Number.isFinite(high.valueAsNumber)
                && low.valueAsNumber >= high.valueAsNumber;
            high.setCustomValidity(invalidOrder ? error.dataset.message : '');
            error.textContent = invalidOrder ? error.dataset.message : '';
            error.hidden = !invalidOrder;
            return low.validity.valid && high.validity.valid ? { low: low.valueAsNumber, high: high.valueAsNumber } : null;
        },

        resetAppearance() {
            appearance.reset();
        },
    }));
});
