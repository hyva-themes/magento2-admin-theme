/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const editor = document.querySelector('[data-product-editor]');
    const frame = editor?.querySelector('[data-product-frame]');
    if (!frame) return;

    const navigation = editor.querySelector('[data-product-frame-navigation]');
    const search = editor.querySelector('[data-product-search]');
    const status = editor.querySelector('[data-product-search-status]');
    const disclosure = editor.querySelector('[data-product-section-nav]');
    const frameUrl = new URL(frame.src);
    const palette = {
        canvas: '--color-canvas',
        surface: '--color-surface',
        ink: '--color-ink',
        line: '--color-line',
    };
    const controls = 'input:not([type="hidden"]):not([type="password"]):not([type="file"]), select, textarea';
    let frameDocument;
    let observer;
    let anchorResize;
    let registry;
    let groups = [];
    let activeGroup;
    let initialSection = window.location.hash.slice(1);

    function syncPalette() {
        if (!frameDocument?.body?.classList.contains('ha-product-frame')) return;
        const styles = getComputedStyle(document.documentElement);
        for (const [color, property] of Object.entries(palette)) {
            frameDocument.documentElement.style.setProperty('--ha-frame-' + color, styles.getPropertyValue(property));
        }
        frameDocument.documentElement.dataset.haFramePalette = '';
    }

    function scrollToTarget(target) {
        const childWindow = target.ownerDocument.defaultView;
        childWindow.scrollBy({
            top: target.getBoundingClientRect().top - childWindow.innerHeight / 2,
            behavior: 'instant',
        });
    }

    function releaseAnchor() {
        anchorResize?.disconnect();
        anchorResize = null;
    }

    function showGroup(group, getTarget = () => group.heading) {
        releaseAnchor();
        if (group.toggle?.dataset.stateCollapsible === 'closed') group.toggle.click();
        if (disclosure.querySelector('summary').getClientRects().length) disclosure.open = false;
        activeGroup = group.id;
        for (const button of navigation.querySelectorAll('[data-product-frame-group]')) {
            if (button.dataset.productFrameGroup === group.id) {
                button.setAttribute('aria-current', 'location');
            } else {
                button.removeAttribute('aria-current');
            }
        }
        requestAnimationFrame(() => {
            const target = getTarget() ?? group.heading;
            scrollToTarget(target);
            target.focus({ preventScroll: true });
        });
    }

    function addButton(text, onClick) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = navigation.dataset.linkClass;
        button.textContent = text;
        button.addEventListener('click', onClick);
        navigation.append(button);
        return button;
    }

    function fieldsIn(group) {
        if (registry && typeof registry.filter === 'function') {
            const prefix = 'product_form.product_form.' + group.id + '.';
            return registry.filter(component => typeof component.name === 'string' && component.name.startsWith(prefix)
                && typeof component.uid === 'string' && typeof component.label === 'string' && component.label
                && typeof component.value === 'function' && !['hidden', 'password', 'file'].includes(component.inputType)
                && (typeof component.visible === 'function' ? component.visible() : component.visible !== false)).map(component => {
                const value = component.value();
                const options = typeof component.options === 'function' ? component.options() : null;
                const selected = [].concat(value).map(String);
                const values = [value, ...(Array.isArray(options) ? options : [])
                    .filter(option => option && selected.includes(String(option.value)))
                    .map(option => option.label)];
                return {
                    label: component.label,
                    name: component.inputName,
                    values: values.flat().filter(value => typeof value === 'string' || typeof value === 'number'),
                    target: () => frameDocument.getElementById(component.uid),
                };
            });
        }

        return [...group.element.querySelectorAll('.admin__field')].flatMap(field => {
            const label = field.querySelector(':scope > .admin__field-label')?.textContent.trim();
            const control = field.querySelector(controls);
            if (!label || !control || field.style.display === 'none') return [];
            return [{
                label,
                name: control.name,
                values: control.selectedOptions
                    ? [...control.selectedOptions].flatMap(option => [option.value, option.label])
                    : control.value,
                target: () => control,
            }];
        });
    }

    function render() {
        navigation.replaceChildren();
        const words = search.value.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean);
        if (words.length === 0) {
            for (const group of groups) {
                const button = addButton(group.label, () => showGroup(group));
                button.dataset.productFrameGroup = group.id;
                if (group.id === activeGroup) button.setAttribute('aria-current', 'location');
            }
            status.textContent = '';
            return;
        }

        let count = 0;
        for (const group of groups) {
            for (const { label, name, values, target } of fieldsIn(group)) {
                const text = [group.label, label, name, values].flat().join(' ').toLocaleLowerCase();
                if (!words.every(word => text.includes(word))) continue;
                count++;
                addButton(label, () => showGroup(group, target));
            }
        }
        if (count === 0) {
            const empty = document.createElement('p');
            empty.className = navigation.dataset.emptyClass;
            empty.textContent = navigation.dataset.noResults;
            navigation.append(empty);
        }
        status.textContent = status.dataset.matches.replace('%1', count);
    }

    function readGroups() {
        const next = [];
        for (const element of frameDocument.querySelectorAll('.fieldset-wrapper[data-index]')) {
            if (element.parentElement.closest('.fieldset-wrapper[data-index]') || element.style.display === 'none') continue;
            const toggle = element.querySelector(':scope > .fieldset-wrapper-title');
            const heading = toggle?.querySelector('strong > span:first-child');
            const id = element.dataset.index;
            const label = heading?.textContent.trim() || (id === 'product-details' ? navigation.dataset.productDetails : '');
            if (label) {
                if (!toggle) element.tabIndex = -1;
                next.push({ element, toggle, heading: toggle ?? element, id, label });
            }
        }
        if (next.length === 0 && groups.length === 0) return;
        const changed = next.length !== groups.length || next.some((group, index) => group.element !== groups[index]?.element);
        groups = next;
        if (!groups.some(({ id }) => id === activeGroup)) activeGroup = groups[0]?.id;
        if (changed || search.value) render();
        if (initialSection) {
            const group = groups.find(({ id }) => id === initialSection || id === 'block_' + initialSection);
            if (group) {
                initialSection = '';
                showGroup(group);
                anchorResize = new ResizeObserver(() => scrollToTarget(group.heading));
                anchorResize.observe(frameDocument.body);
            }
        }
    }

    function load() {
        observer?.disconnect();
        releaseAnchor();
        try {
            const url = new URL(frame.contentWindow.location.href);
            if (url.origin !== frameUrl.origin) return;
            frameDocument = frame.contentDocument;
            if (!frameDocument.body.classList.contains('ha-product-frame')) {
                window.location.assign(url);
                return;
            }
        } catch {
            return;
        }

        delete editor.dataset.productDirty;
        groups = [];
        activeGroup = null;
        registry = null;
        render();
        syncPalette();
        const markDirty = event => {
            if (event.isTrusted && event.target.closest(controls)) editor.dataset.productDirty = '';
        };
        frameDocument.addEventListener('input', markDirty);
        frameDocument.addEventListener('change', markDirty);
        for (const event of ['wheel', 'pointerdown', 'keydown']) {
            frameDocument.addEventListener(event, releaseAnchor, { passive: true });
        }
        frameDocument.addEventListener('submit', () => { delete editor.dataset.productDirty; });
        let update;
        observer = new MutationObserver(() => {
            if (update) return;
            update = requestAnimationFrame(() => {
                update = null;
                readGroups();
            });
        });
        observer.observe(frameDocument.body, { childList: true, subtree: true });
        readGroups();
        frame.contentWindow.require?.(['uiRegistry'], instance => {
            registry = instance;
            if (search.value) render();
        });
        editor.querySelector('[data-product-search-wrap]').hidden = false;
    }

    search.addEventListener('input', () => {
        if (search.value.trim()) disclosure.open = true;
        render();
    });
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape' && search.value) {
            search.value = '';
            render();
        }
        if (event.key === 'Enter') {
            event.preventDefault();
            navigation.querySelector('button')?.click();
        }
    });
    frame.addEventListener('load', load);
    if (frame.contentDocument?.readyState === 'complete') load();
    new MutationObserver(syncPalette).observe(document.documentElement, { attributes: true });
})();
