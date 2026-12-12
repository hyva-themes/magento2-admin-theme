/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const editor = document.querySelector('[data-widget-editor]');
    const form = editor?.querySelector('#hyva-admin-widget-form');
    const placements = form?.querySelector('[data-widget-placements]');
    if (!placements) return;

    const config = JSON.parse(placements.dataset.widgetPlacements);
    const rows = placements.querySelector('[data-widget-layout-rows]');
    const empty = placements.querySelector('[data-widget-empty]');
    const add = placements.querySelector('[data-widget-add]');
    const prototype = placements.querySelector('[data-widget-row]');
    const targetTemplates = new Map([...placements.querySelectorAll('[data-widget-target-source]')]
        .map(template => [template.dataset.widgetTargetSource, template]));
    const error = placements.querySelector('[data-widget-error]');
    const dependencies = [...form.querySelectorAll('[data-widget-dependency]')].map(group => ({
        group,
        rules: JSON.parse(group.dataset.widgetDependency),
        controls: [...group.querySelectorAll('input:not([type="hidden"]), select, textarea')].filter(control => !control.disabled),
    }));
    const parser = new DOMParser();
    const serialize = () => new URLSearchParams(new FormData(form)).toString();
    let sequence = 0;
    let validating = false;
    let approved = false;

    function message(text) {
        error.textContent = text;
        error.hidden = !text;
        if (text) error.focus();
    }

    function optionsFragment(options, selected) {
        const fragment = document.createDocumentFragment();
        for (const { label, value, disabled } of options) {
            if (Array.isArray(value)) {
                const group = document.createElement('optgroup');
                group.label = label;
                group.append(optionsFragment(value, selected));
                fragment.append(group);
            } else {
                const option = new Option(label, value, false, String(value) === selected);
                option.disabled = Boolean(disabled);
                fragment.append(option);
            }
        }
        return fragment;
    }

    function replaceChoices(row, field, options, selected = '') {
        const before = row.querySelector('[data-widget-' + field + ']');
        const control = before.cloneNode(false);
        control.replaceChildren(optionsFragment(options, selected));
        control.disabled = options.length === 0;
        row.querySelector('[data-widget-' + field + '-wrap]').hidden = control.disabled;
        before.replaceWith(control);
        form.dispatchEvent(new CustomEvent('hyva-admin-config-control-replaced', {
            bubbles: true,
            detail: { previous: before, control },
        }));
        return control;
    }

    async function request(url, fields, signal) {
        if (new URL(url, location.href).origin !== location.origin) throw new Error('Unexpected widget endpoint');
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            redirect: 'error',
            body: new URLSearchParams(fields),
            signal,
        });
        if (!response.ok) throw new Error('Widget request failed');
        return response;
    }

    function choices(select) {
        return [...select.options].map(option => ({
            label: option.label,
            value: option.value,
            disabled: option.disabled,
        }));
    }

    function addRow(record = {}) {
        const row = prototype.content.firstElementChild.cloneNode(true);
        const index = ++sequence;
        const kind = row.querySelector('[data-widget-kind]');
        const fixed = row.querySelector('[data-widget-fixed-handle]');
        const retry = row.querySelector('[data-widget-retry]');
        const remove = row.querySelector('[data-widget-remove]');
        const status = row.querySelector('[data-widget-layout-status]');
        const get = field => row.querySelector('[data-widget-' + field + ']');
        const targetMode = get('target-mode');
        const targetMount = get('target-mount');
        const target = () => targetMount.querySelector('[data-widget-entity-value]');
        let operation;
        let retryOperation;

        for (const field of ['kind', 'handle', 'block', 'template', 'target-mode']) {
            const select = get(field);
            select.id = 'widget-layout-' + index + '-' + field;
            row.querySelector('[data-widget-for="' + field + '"]').htmlFor = select.id;
        }
        kind.name = 'widget_instance[' + index + '][page_group]';
        kind.value = record.kind || '';
        get('page-id').value = record.id || '';

        function names() {
            const prefix = 'widget_instance[' + index + '][' + kind.value + ']';
            for (const [field, name] of Object.entries({
                'page-id': 'page_id', 'for-all': 'for', 'fixed-handle': 'layout_handle',
                handle: 'layout_handle', block: 'block', template: 'template',
                'product-type': 'product_type_id', 'anchor-only': 'is_anchor_only',
            })) {
                get(field).name = prefix + '[' + name + ']';
            }
            if (target()) target().name = prefix + '[entities]';
        }

        function state(ready, notice = '', retryFn = null) {
            row.dataset.widgetReady = ready ? 'yes' : 'no';
            status.textContent = notice;
            retryOperation = retryFn;
            retry.hidden = retryFn === null;
        }

        async function load(field, input) {
            operation?.abort();
            let url;
            let fields;
            if (field === 'block') {
                replaceChoices(row, 'block', []);
                url = config.containerUrl;
                fields = { layout: input };
            } else {
                url = config.templateUrl;
                fields = { block: input };
            }
            replaceChoices(row, 'template', []);
            if (!input) {
                state(false);
                return;
            }
            state(false, placements.dataset.widgetPending);
            const current = new AbortController();
            operation = current;
            try {
                const response = await request(url, {
                    ...fields, form_key: form.elements.namedItem('form_key').value,
                }, current.signal);
                const html = await response.text();
                // The stock container select carries an inline handler, even when parsed off-page.
                const chooser = field === 'block' ? html.replace(/\s+onchange="[^"]*"/, '') : html;
                const doc = parser.parseFromString(chooser, 'text/html');
                if (current.signal.aborted) return;
                const select = doc.querySelector('select[name="' + field + '"]');
                const single = doc.querySelector('input[type="hidden"][name="template"]');
                let options;
                if (select) {
                    options = choices(select);
                } else if (field === 'template' && single) {
                    options = [{ value: single.value, label: doc.body.textContent.trim() }];
                } else if (field === 'template' && doc.querySelector('p.nm > small') && doc.body.children.length === 1) {
                    options = [];
                } else {
                    throw new Error('Unexpected widget options');
                }
                const control = replaceChoices(row, field, options);
                const useful = options.some(option => option.value && !option.disabled);
                if (field === 'block' && useful && control.value) {
                    load('template', control.value);
                } else if (field === 'block' && !useful) {
                    state(false, placements.dataset.widgetOptionsError, () => load(field, input));
                } else {
                    state(field === 'template');
                }
            } catch {
                if (!current.signal.aborted) {
                    state(false, placements.dataset.widgetOptionsError, () => load(field, input));
                }
            }
        }

        function updateTarget() {
            const specific = !targetMode.disabled && targetMode.value === 'specific';
            get('for-all').value = specific ? 'specific' : 'all';
            targetMount.hidden = !specific;
            get('product-type').disabled = !specific;
            get('anchor-only').disabled = !specific;
            if (target()) target().disabled = !specific;
        }

        function setTarget(next, saved) {
            const template = targetTemplates.get(next?.source);
            get('target-wrap').hidden = !template;
            targetMode.disabled = !template;
            targetMode.value = saved?.for || 'all';
            targetMount.replaceChildren();
            if (template) {
                const picker = template.content.firstElementChild.cloneNode(true);
                const url = new URL(picker.dataset.widgetEntityUrl, location.href);
                url.searchParams.set(config.targetParameter, '1');
                url.searchParams.set('product_type_id', next.product_type_id);
                url.searchParams.set('is_anchor_only', next.is_anchor_only);
                picker.dataset.widgetEntityUrl = url.href;
                for (const attr of ['id', 'aria-labelledby', 'aria-describedby']) {
                    for (const node of picker.querySelectorAll('[' + attr + ']')) {
                        node.setAttribute(attr, node.getAttribute(attr) + '-' + index);
                    }
                }
                get('product-type').value = next.product_type_id;
                get('anchor-only').value = next.is_anchor_only;
                targetMount.append(picker);
                target().value = saved?.entities || '';
                picker.dispatchEvent(new Event('hyva-admin-widget-entity-added', { bubbles: true }));
            }
            updateTarget();
            targetMode.dispatchEvent(new Event('change'));
        }

        function setKind(saved = null) {
            const next = config.kinds[kind.value];
            fixed.value = next?.handle || '';
            fixed.disabled = !fixed.value;
            setTarget(next, saved);
            const handle = replaceChoices(row, 'handle', next?.options || [], saved?.handle);
            if (saved) {
                replaceChoices(row, 'block', saved.containers, saved.block);
                replaceChoices(row, 'template', saved.templates, saved.template);
                state(true);
            } else {
                load('block', fixed.value || handle.value);
            }
            names();
        }

        row.addEventListener('change', event => {
            if (event.target === kind) {
                setKind();
            } else if (event.target === targetMode) {
                updateTarget();
            } else if (event.target === get('handle')) {
                load('block', event.target.value);
            } else if (event.target === get('block')) {
                load('template', event.target.value);
            }
        });
        retry.addEventListener('click', () => retryOperation?.());
        remove.addEventListener('click', () => {
            operation?.abort();
            row.dispatchEvent(new CustomEvent('hyva-admin-config-rows-changed', {
                bubbles: true, detail: { row, remove: true },
            }));
            row.remove();
            empty.hidden = rows.childElementCount > 0;
            add.focus();
        });
        rows.append(row);
        setKind(record.kind ? record : null);
        empty.hidden = true;
        row.dispatchEvent(new CustomEvent('hyva-admin-config-rows-changed', { bubbles: true, detail: { row } }));
        return kind;
    }

    function updateDependencies() {
        for (const { group, rules, controls } of dependencies) {
            const visible = Object.entries(rules).every(([name, values]) => values.includes(form.elements.namedItem(name)?.value));
            group.hidden = !visible;
            controls.forEach(control => { control.disabled = !visible; });
        }
    }

    for (const row of config.rows) addRow(row);
    add.addEventListener('click', () => {
        const kind = addRow();
        (document.getElementById(kind.id + '-trigger') || kind).focus();
    });
    form.addEventListener('change', updateDependencies);
    updateDependencies();

    form.addEventListener('submit', async event => {
        if (approved || event.defaultPrevented) return;
        event.preventDefault();
        if (validating) return;
        if (rows.querySelector('[data-widget-ready="no"]')) {
            message(placements.dataset.widgetInvalid);
            return;
        }
        const emptyTarget = [...rows.querySelectorAll('[data-widget-target-mount] [data-widget-entity-value]:enabled')]
            .find(input => !input.value);
        if (emptyTarget) {
            message(placements.dataset.widgetTargetRequired);
            emptyTarget.closest('[data-widget-entity]').querySelector('[data-widget-entity-open]').focus();
            return;
        }
        const payload = serialize();
        message('');
        validating = true;
        form.setAttribute('aria-busy', 'true');
        try {
            const response = await request(placements.dataset.widgetValidate, payload);
            const result = await response.json();
            if (result.error !== false) {
                const doc = parser.parseFromString(result.html_message || '', 'text/html');
                message(doc.querySelector('.message-error, .error-msg')?.textContent.trim() || placements.dataset.widgetValidationError);
                return;
            }
            if (serialize() !== payload) {
                message(placements.dataset.widgetChanged);
                return;
            }
            approved = true;
            form.requestSubmit(event.submitter || undefined);
        } catch {
            message(placements.dataset.widgetValidationError);
        } finally {
            approved = validating = false;
            form.removeAttribute('aria-busy');
        }
    });
    editor.disabled = false;
})();
