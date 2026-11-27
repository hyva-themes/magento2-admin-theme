/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const dialog = document.querySelector('[data-inline-widget]');
    if (!dialog) return;

    const type = dialog.querySelector('[data-inline-widget-type]');
    const title = dialog.querySelector('[data-inline-widget-title]');
    const description = dialog.querySelector('[data-inline-widget-description]');
    const status = dialog.querySelector('[data-inline-widget-status]');
    const fallback = dialog.querySelector('[data-inline-widget-magento]');
    const legacy = document.querySelector('[data-inline-widget-legacy]');
    const source = dialog.querySelector('[data-inline-widget-source]');
    const options = dialog.querySelector('[data-inline-widget-options]');
    const template = dialog.querySelector('[data-inline-widget-form]');
    const headers = { 'X-Requested-With': 'XMLHttpRequest' };
    let editor;
    let request;

    function message(text = '', error = false) {
        status.textContent = text;
        status.hidden = !text;
        status.toggleAttribute('data-error', error);
    }

    function clearOptions() {
        request?.abort();
        options.dispatchEvent(new CustomEvent('hyva:admin-picker:unmounting', { bubbles: true }));
        options.replaceChildren();
    }

    function mountFields(html) {
        const form = template.content.firstElementChild.cloneNode(true);
        const fields = form.querySelector('[data-inline-widget-fields]');
        const submit = form.querySelector('button[type=submit]');
        const editing = Boolean(editor.directive);
        if (editing) submit.textContent = dialog.dataset.applyLabel;
        form.elements.namedItem('form_key').value = editor.formKey;
        form.elements.namedItem('widget_type').value = type.value;
        const fragment = document.createElement('template');
        fragment.innerHTML = html;
        fields.replaceChildren(fragment.content);
        options.replaceChildren(form);
        form.dispatchEvent(new CustomEvent('hyva:admin-rule-conditions:mount', { bubbles: true }));
        options.dispatchEvent(new CustomEvent('hyva:admin-picker:mounted', { bubbles: true }));
        for (const picker of fields.querySelectorAll('[data-widget-entity]')) {
            picker.dispatchEvent(new CustomEvent('hyva-admin-widget-entity-added', { bubbles: true }));
        }
        const dependencies = [...fields.querySelectorAll('[data-widget-dependency]')].map(group => ({
            group,
            rules: JSON.parse(group.dataset.widgetDependency),
            controls: [...group.querySelectorAll('[name]')].filter(control => !control.disabled),
        }));
        function updateVisibility() {
            for (const { group, rules, controls } of dependencies) {
                const visible = Object.entries(rules).every(([name, values]) => values.includes(form.elements.namedItem(name)?.value));
                group.hidden = !visible;
                controls.forEach(control => { control.disabled = !visible; });
            }
        }
        updateVisibility();
        const serialize = () => new URLSearchParams(new FormData(form));
        const initial = editing ? serialize().toString() : null;
        form.addEventListener('change', updateVisibility);
        form.addEventListener('submit', async event => {
            if (event.defaultPrevented) return;
            event.preventDefault();
            if (submit.disabled) return;
            const body = serialize();
            if (initial !== null && body.toString() === initial) {
                dialog.close('insert');
                return;
            }
            const current = request = new AbortController();
            const active = editor;
            type.disabled = fields.disabled = submit.disabled = true;
            form.setAttribute('aria-busy', 'true');
            message();
            try {
                const response = await fetch(form.action, {
                    method: 'POST', headers, body, redirect: 'error',
                    signal: AbortSignal.any([current.signal, AbortSignal.timeout(15000)]),
                });
                const value = response.ok ? (await response.text()).trim() : '';
                if (current.signal.aborted) return;
                if (!/^\{\{widget\b/i.test(value) || !(await active.insert(value))) throw new Error();
                if (!current.signal.aborted) dialog.close('insert');
            } catch {
                if (!current.signal.aborted) message(dialog.dataset.insertError, true);
            } finally {
                if (request === current) type.disabled = editing;
                fields.disabled = submit.disabled = false;
                form.removeAttribute('aria-busy');
            }
        });
    }

    function describeType() {
        description.textContent = type.selectedOptions[0]?.dataset.description || '';
        description.hidden = !description.textContent;
    }

    async function loadOptions() {
        clearOptions();
        fallback.hidden = true;
        source.hidden = true;
        describeType();
        message();
        const directive = editor?.directive;
        const editInSource = Boolean(directive && editor.openSource);
        const hasLegacyEditor = Boolean(legacy || editor?.openLegacy);
        if (!directive && !type.value) return;

        const current = request = new AbortController();
        const url = new URL(dialog.dataset.optionsUrl);
        const requestOptions = directive ? {
            method: 'POST', body: new URLSearchParams({ directive, form_key: editor.formKey }),
        } : {};
        if (!directive) url.searchParams.set('type', type.value);
        message(dialog.dataset.loading);
        try {
            const response = await fetch(url, {
                ...requestOptions,
                headers: { ...headers, Accept: 'application/json' }, redirect: 'error',
                signal: AbortSignal.any([current.signal, AbortSignal.timeout(15000)]),
            });
            if (current.signal.aborted) return;
            if (response.status === 422) {
                message(editInSource ? dialog.dataset.editUnsupported : dialog.dataset.unsupported);
                fallback.hidden = editInSource || !hasLegacyEditor;
                source.hidden = !editInSource;
                return;
            }
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (current.signal.aborted) return;
            if (typeof data.html !== 'string') throw new Error();
            if (directive) {
                type.value = data.type;
                if (!type.value) throw new Error();
                type.dispatchEvent(new Event('change'));
                describeType();
            }
            mountFields(data.html);
            message();
        } catch {
            if (!current.signal.aborted) {
                message(dialog.dataset.optionsError, true);
                source.hidden = !editInSource;
                fallback.hidden = !directive || editInSource || !hasLegacyEditor;
            }
        }
    }

    type.addEventListener('change', () => {
        if (!editor?.directive) loadOptions();
    });

    function openLegacy(active) {
        if (active.openLegacy) {
            active.openLegacy();
            return;
        }
        if (!legacy) return;
        const frame = legacy.querySelector('iframe');
        const url = new URL(legacy.dataset.url, window.location.href);
        if (url.origin !== window.location.origin) return;
        legacy.returnValue = '';
        const onMessage = event => {
            if (event.origin !== url.origin || event.source !== frame.contentWindow || !legacy.open) return;
            const { type, directive } = event.data ?? {};
            if (type === 'hyva-admin:widget-close') legacy.close();
            if (type === 'hyva-admin:widget-insert' && typeof directive === 'string'
                && /^\{\{widget\b/i.test(directive) && active.insert(directive)) legacy.close('insert');
        };
        legacy.addEventListener('close', () => {
            window.removeEventListener('message', onMessage);
            frame.removeAttribute('src');
            if (legacy.returnValue === 'insert') active.focus();
            else active.trigger.focus({ preventScroll: true });
        }, { once: true });
        window.addEventListener('message', onMessage);
        frame.src = url.href;
        legacy.showModal();
    }

    dialog.addEventListener('hyva:admin-rich-text:open-widget', event => {
        event.preventDefault();
        editor = event.detail;
        type.disabled = Boolean(editor.directive);
        title.textContent = editor.directive ? dialog.dataset.editLabel : dialog.dataset.insertLabel;
        dialog.returnValue = '';
        editor.trigger.focus({ preventScroll: true });
        dialog.showModal();
        if (editor.directive) loadOptions();
        else (document.getElementById(type.id + '-trigger') ?? type).focus();
    });
    dialog.querySelector('[data-inline-widget-close]').addEventListener('click', () => dialog.close());
    fallback.addEventListener('click', () => dialog.close('legacy'));
    source.addEventListener('click', () => dialog.close('source'));
    dialog.addEventListener('close', () => {
        if (dialog.open || !editor) return;
        const active = editor;
        editor = undefined;
        type.disabled = false;
        type.value = '';
        type.dispatchEvent(new Event('change', { bubbles: true }));
        if (dialog.returnValue === 'legacy') openLegacy(active);
        else if (dialog.returnValue === 'source') active.openSource();
        else if (dialog.returnValue === 'insert') active.focus();
        else if (active.cancel) active.cancel();
        else active.trigger.focus({ preventScroll: true });
    });
})();
