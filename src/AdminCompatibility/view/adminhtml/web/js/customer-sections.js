(() => {
    // Customer sections switch without a page load, like Magento's own customer tabs. A section that is already on
    // the page is shown straight away; a read-only one is fetched the first time and kept for later; Account and
    // Newsletter (forms) load as a normal page when they are not on the page yet.
    const editor = document.querySelector('[data-customer-editor]');
    const nav = editor?.querySelector('[data-customer-sections]');
    const panels = editor?.querySelector('[data-customer-panels]');
    if (!nav || !panels || !('fetch' in window)) return;

    const links = () => [...nav.querySelectorAll('[data-customer-section-target]')];
    const panel = section => panels.querySelector(`[data-customer-section="${CSS.escape(section)}"]`);
    const current = () => panels.querySelector('[data-customer-section]:not([hidden])')?.dataset.customerSection;
    const loading = new Map();

    function show(section, { focus = true } = {}) {
        const target = panel(section);
        if (!target) return false;
        for (const element of panels.querySelectorAll('[data-customer-section]')) element.hidden = element !== target;
        for (const link of links()) {
            if (link.dataset.customerSectionTarget === section) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        }
        const label = editor.querySelector('[data-customer-section-label]');
        const active = links().find(link => link.dataset.customerSectionTarget === section);
        if (label && active) label.textContent = active.textContent.trim();
        if (focus) (target.querySelector('h2, h3') ?? target).focus?.({ preventScroll: true });
        editor.closest('.ha-main')?.scrollTo({ top: 0 });
        return true;
    }

    async function load(section, url) {
        if (!loading.has(section)) {
            loading.set(section, (async () => {
                const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
                if (!response.ok || new URL(response.url).pathname !== new URL(url, location.href).pathname) throw new Error();
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const fresh = page.querySelector(`[data-customer-section="${CSS.escape(section)}"]`);
                if (!fresh || fresh.querySelector('script, form[data-customer-form]')) throw new Error();
                const element = document.importNode(fresh, true);
                element.hidden = true;
                panels.append(element);
                // Grids bind themselves on page load; tell grid.js about the ones that arrived later.
                element.querySelectorAll('[data-admin-grid]').forEach(grid =>
                    grid.dispatchEvent(new CustomEvent('hyva:admin-grid:mount', { bubbles: true })));
                return element;
            })().finally(() => loading.delete(section)));
        }
        return loading.get(section);
    }

    history.replaceState({ ...history.state, hyvaCustomerSection: current() }, '');

    editor.addEventListener('click', async event => {
        const link = event.target.closest('[data-customer-section-target]');
        if (!link || event.defaultPrevented || event.button || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const section = link.dataset.customerSectionTarget;
        if (show(section)) {
            event.preventDefault();
            history.pushState({ ...history.state, hyvaCustomerSection: section }, '', link.href);
            return;
        }
        if (!link.hasAttribute('data-customer-inline')) {
            // A real page load: keep the usual warning about unsaved changes.
            const form = editor.querySelector('[data-customer-form]');
            if (editor.hasAttribute('data-customer-dirty') && form && !window.confirm(form.dataset.leaveMessage)) event.preventDefault();
            return;
        }
        event.preventDefault();
        link.setAttribute('aria-busy', 'true');
        try {
            await load(section, link.href);
            show(section);
            history.pushState({ ...history.state, hyvaCustomerSection: section }, '', link.href);
        } catch {
            location.assign(link.href);
        } finally {
            link.removeAttribute('aria-busy');
        }
    });

    window.addEventListener('popstate', event => {
        const section = event.state?.hyvaCustomerSection;
        if (section && !show(section, { focus: false })) location.reload();
    });
})();
