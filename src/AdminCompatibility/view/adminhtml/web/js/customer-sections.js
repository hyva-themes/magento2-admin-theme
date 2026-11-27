/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const editor = document.querySelector('[data-customer-editor]');
    const panels = editor?.querySelector('[data-customer-panels]');
    const actions = editor?.querySelector('[data-customer-toolbar-actions]');
    let current = panels?.querySelector('[data-customer-section]');
    if (!current) return;

    const controls = new WeakMap();
    function mount(panel) {
        const buttons = panel.querySelector('[data-customer-section-actions]');
        if (buttons && actions) {
            buttons.hidden = panel !== current;
            actions.append(buttons);
            controls.set(panel, buttons);
        }
    }

    mount(current);
    const nav = editor.querySelector('[data-customer-sections]');
    if (!nav) return;

    const header = 'X-Hyva-Admin-Customer-Section';
    const tabs = [...nav.querySelectorAll('[role="tab"]')];
    const label = editor.querySelector('[data-customer-section-label]');
    const error = editor.querySelector('[data-customer-section-alert]');
    const loading = new Map();
    let requested;

    function show(tab, panel) {
        if (panel !== current) {
            current.hidden = true;
            const previousButtons = controls.get(current);
            if (previousButtons) previousButtons.hidden = true;
            panel.hidden = false;
            const buttons = controls.get(panel);
            if (buttons) buttons.hidden = false;
            current = panel;
            editor.closest('.ha-main')?.scrollTo({ top: 0 });
        }

        for (const item of tabs) {
            item.setAttribute('aria-selected', String(item === tab));
            item.tabIndex = item === tab ? 0 : -1;
        }
        if (label) label.textContent = tab.textContent.trim();
    }

    async function fetchPanel(tab, placeholder) {
        const response = await fetch(tab.dataset.sectionUrl, {
            headers: { [header]: 'fragment' },
            cache: 'no-store',
            mode: 'same-origin',
            redirect: 'error',
        });
        if (!response.ok || response.headers.get(header) !== 'fragment') throw new Error('Customer section unavailable');

        const template = document.createElement('template');
        template.innerHTML = (await response.text()).trim();
        const panel = template.content.firstElementChild;
        if (template.content.childNodes.length !== 1 || panel?.id !== placeholder.id
            || panel.dataset.customerSection !== tab.dataset.customerSectionTarget
            || panel.querySelector('script, iframe, object, embed')
        ) {
            throw new Error('Unexpected customer section');
        }

        panel.hidden = true;
        placeholder.replaceWith(panel);
        mount(panel);
        panel.dispatchEvent(new CustomEvent('hyva:admin-customer-section:mounted', { bubbles: true }));
        panel.dispatchEvent(new CustomEvent('hyva:admin-picker:mounted', { bubbles: true }));
        for (const grid of panel.querySelectorAll('[data-admin-grid]')) {
            grid.dispatchEvent(new CustomEvent('hyva:admin-grid:mount', { bubbles: true }));
        }
        return panel;
    }

    async function activate(tab) {
        const selection = {};
        requested = selection;
        error.hidden = true;
        const placeholder = document.getElementById(tab.getAttribute('aria-controls'));
        try {
            let panel = placeholder;
            if (!panel.hasAttribute('data-customer-section')) {
                if (!loading.has(tab)) {
                    tab.setAttribute('aria-busy', 'true');
                    loading.set(tab, fetchPanel(tab, placeholder).finally(() => {
                        tab.removeAttribute('aria-busy');
                        loading.delete(tab);
                    }));
                }
                panel = await loading.get(tab);
            }
            if (selection === requested) show(tab, panel);
        } catch {
            if (selection === requested) {
                error.textContent = editor.dataset.customerSectionError;
                error.hidden = false;
            }
        }
    }

    editor.addEventListener('click', event => {
        const trigger = event.target.closest('[data-customer-section-target]');
        if (!trigger || event.defaultPrevented) return;
        const tab = tabs.find(item => item.dataset.customerSectionTarget === trigger.dataset.customerSectionTarget);
        if (!tab) return;
        if (trigger !== tab) tab.focus();
        activate(tab);
    });

    nav.addEventListener('keydown', event => {
        const index = tabs.indexOf(event.target);
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || index === -1) return;
        const next = {
            ArrowUp: (index + tabs.length - 1) % tabs.length,
            ArrowLeft: (index + tabs.length - 1) % tabs.length,
            ArrowDown: (index + 1) % tabs.length,
            ArrowRight: (index + 1) % tabs.length,
            Home: 0,
            End: tabs.length - 1,
        }[event.key];
        if (next === undefined) return;
        event.preventDefault();
        tabs[index].tabIndex = -1;
        tabs[next].tabIndex = 0;
        tabs[next].focus();
    });
})();
