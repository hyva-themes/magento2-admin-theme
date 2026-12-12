/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(initialize => {
    initialize(document.getElementById('hyva-admin-product-attribute'));
    document.addEventListener('hyva:admin-product-attribute:mounted', ({ target }) => initialize(target));
})(form => {
    'use strict';

    if (!form) return;
    const get = name => form.elements.namedItem(name);
    const type = get('frontend_input');
    const panels = new Map([...form.querySelectorAll('[data-attribute-options]')].map(panel => [panel.dataset.mode, panel]));
    const panelStates = new Map([...panels.values()].map(panel => [panel, {
        removed: [...(panel.querySelector('[data-option-removed]')?.content.children ?? [])],
        changedOrder: false,
        resetDefault: panel.dataset.resetDefault === '1',
    }]));
    const status = form.querySelector('[data-attribute-status]');
    const typeHidden = window.hyvaAdminUtils.json(status, 'typeHidden', {});
    const storefront = get('is_searchable')?.closest('fieldset');
    const apply = form.querySelector('[data-attribute-apply]');
    const defaults = new Map(Array.from(form.elements, element => [element, element.disabled]));
    const buttons = [...form.querySelectorAll('button[type="submit"]')];
    let sequence = [...form.querySelectorAll('[data-option-row]')].reduce((highest, row) => {
        const match = /^option_(\d+)$/.exec(row.dataset.key);
        return match ? Math.max(highest, Number(match[1])) : highest;
    }, 0);
    let options;
    let running = false;
    let approved = false;
    let dragged;

    function setField(name, visible, enabled = visible) {
        const field = get(name);
        if (!field) return;
        field.closest('[data-product-field]').hidden = !visible;
        field.disabled = defaults.get(field) || !enabled;
    }

    function rows(panel = options) {
        return [...panel.querySelector('[data-option-list]').children];
    }

    function displayOptions(panel = options) {
        const current = rows(panel);
        panel.querySelector('[data-option-empty]').hidden = current.length !== 0;
        panel.querySelector('[data-option-clear]')?.toggleAttribute('disabled',
            !current.some(row => row.querySelector('[data-option-default]').checked));
        current.forEach((row, index) => {
            const radio = row.querySelector('[data-option-default]');
            const mode = panel.dataset.mode === 'select' && type.value === 'multiselect' ? 'checkbox' : 'radio';
            if (radio.type !== mode) radio.type = mode;
            const controls = row.querySelectorAll('[data-option-store], [data-swatch-store], [data-option-control]');
            const readOnly = panel.dataset.readOnly === '1';
            controls.forEach(control => { control.disabled = panel.hidden || readOnly || panel.dataset.defaultOnly === '1'; });
            radio.disabled = panel.hidden || readOnly;
            row.setAttribute('role', 'group');
            row.setAttribute('aria-label', panel.dataset.optionPosition.replace('%1', index + 1));
            row.querySelector('[data-option-action="up"]')?.setAttribute('aria-disabled', String(index === 0));
            row.querySelector('[data-option-action="down"]')?.setAttribute('aria-disabled', String(index === current.length - 1));
        });
    }

    function synchronize() {
        const current = type.value;
        const swatch = ['swatch_text', 'swatch_visual'].includes(current);
        const hidden = swatch ? [] : typeHidden[current] || [];
        const filterable = swatch || ['boolean', 'select', 'multiselect', 'price'].includes(current);
        const searchable = get('is_searchable')?.value === '1';
        options = panels.get(current === 'multiselect' ? 'select' : current);
        for (const panel of panels.values()) {
            panel.hidden = panel !== options;
            displayOptions(panel);
        }
        // A form that borrows only the option list (a discovered attribute editor) keeps its own field rules.
        if (form.hasAttribute('data-attribute-options-only')) return;
        const hasDefault = !hidden.includes('_default_value');
        setField('default_value_text', hasDefault && ['text', 'price', 'texteditor'].includes(current));
        setField('default_value_yesno', hasDefault && current === 'boolean');
        setField('default_value_date', hasDefault && current === 'date');
        setField('default_value_datetime', hasDefault && current === 'datetime');
        setField('default_value_textarea', hasDefault && current === 'textarea');
        setField('is_required', current !== 'media_image', current !== 'media_image');
        setField('is_unique', current !== 'media_image', current !== 'media_image');
        setField('is_global', current !== 'price' && !hidden.includes('_scope'), true);
        setField('frontend_class', current !== 'media_image' && !hidden.includes('frontend_class'), current === 'text');
        setField('is_html_allowed_on_front', ['text', 'textarea', 'select', 'multiselect'].includes(current));
        setField('is_wysiwyg_enabled', current === 'textarea');
        setField('update_product_preview_image', swatch);
        setField('use_product_image_for_swatch', current === 'swatch_visual');
        setField('is_filterable', true, filterable);
        setField('is_filterable_in_search', searchable, filterable && searchable);
        setField('is_visible_in_advanced_search', searchable);
        setField('position', true, filterable && get('is_filterable')?.value !== '0');
        setField('used_for_sort_by', true, !['multiselect', 'gallery', 'textarea'].includes(current));
        if (apply) {
            setField('apply_to[]', apply.value === '1');
        }
        if (storefront) storefront.hidden = current === 'media_image' || hidden.includes('_front_fieldset');
        for (const name of hidden.filter(name => !name.startsWith('_') && name !== 'frontend_class')) {
            setField(name, false, true);
        }
    }

    function sort(row, target, after) {
        if (!row || !target || row === target) return;
        if (after) target.after(row);
        else target.before(row);
        panelStates.get(options).changedOrder = true;
        displayOptions();
        options.querySelector('[data-option-announcement]').textContent =
            options.dataset.optionMoved.replace('%1', rows().indexOf(row) + 1);
    }

    form.addEventListener('click', event => {
        if (!options?.contains(event.target)) return;
        const state = panelStates.get(options);
        if (event.target.closest('[data-option-add]')) {
            const row = options.querySelector('[data-option-template]').content.firstElementChild.cloneNode(true);
            row.dataset.key = 'option_' + (++sequence);
            options.querySelector('[data-option-list]').append(row);
            state.changedOrder = true;
            displayOptions();
            (row.querySelector('[data-swatch-store="0"]') || row.querySelector('[data-option-store="0"]')).focus();
        } else if (event.target.closest('[data-option-clear]')) {
            rows().forEach(row => { row.querySelector('[data-option-default]').checked = false; });
            state.resetDefault = true;
            displayOptions();
        }

        const button = event.target.closest('[data-option-action]');
        const row = button?.closest('[data-option-row]');
        if (!row || button.getAttribute('aria-disabled') === 'true') return;
        if (button.dataset.optionAction === 'remove') {
            const next = row.nextElementSibling || row.previousElementSibling;
            state.resetDefault ||= row.querySelector('[data-option-default]').checked;
            if (/^[0-9]+$/.test(row.dataset.key)) state.removed.push(row);
            row.remove();
            state.changedOrder = true;
            displayOptions();
            (next?.querySelector('[data-option-store="0"]') || options.querySelector('[data-option-add]')).focus();
        } else {
            const down = button.dataset.optionAction === 'down';
            sort(row, down ? row.nextElementSibling : row.previousElementSibling, down);
            button.focus();
        }
    });
    form.addEventListener('dragstart', event => {
        if (!event.target.closest('[data-option-action="up"]')) return;
        dragged = event.target.closest('[data-option-row]');
        event.dataTransfer.setData('text/plain', dragged.dataset.key);
        event.dataTransfer.effectAllowed = 'move';
    });
    form.addEventListener('dragover', event => {
        if (dragged && options?.contains(event.target)) event.preventDefault();
    });
    form.addEventListener('drop', event => {
        if (!dragged || !options?.contains(event.target)) return;
        event.preventDefault();
        const target = event.target.closest('[data-option-row]');
        sort(dragged, target, rows().indexOf(dragged) < rows().indexOf(target));
        dragged = null;
    });
    form.addEventListener('dragend', () => { dragged = null; });

    function serialize(row, order, deleted) {
        const key = row.dataset.key;
        const params = new URLSearchParams();
        const suffix = options.dataset.mode === 'select' ? '' : options.dataset.mode.slice(7);
        const option = `option${suffix}`;
        if (options.dataset.defaultOnly !== '1') {
            params.set(`${option}[order][${key}]`, String(order));
            for (const label of row.querySelectorAll('[data-option-store]')) {
                params.set(`${option}[value][${key}][${label.dataset.optionStore}]`, label.value);
            }
            for (const swatch of row.querySelectorAll('[data-swatch-store]')) {
                params.set(`swatchtext[value][${key}][${swatch.dataset.swatchStore}]`, swatch.value);
            }
            const visual = row.querySelector('[data-swatch-value]');
            if (visual) params.set(`swatchvisual[value][${key}]`, visual.value);
        }
        params.set(`${option}[delete][${key}]`, deleted ? '1' : '');
        if (!deleted && row.querySelector('[data-option-default]:checked:not(:disabled)')) {
            params.set(suffix ? `default${suffix}[0]` : `default[${key}]`, key);
        }
        return params.toString();
    }

    form.addEventListener('formdata', ({formData}) => {
        if (options) formData.delete(`hyva_attribute_default_${options.dataset.mode}`);
        if (apply?.value === '0' && !apply.disabled) {
            formData.delete('apply_to[]');
            formData.set('apply_to', '');
        }
        if (options && options.dataset.readOnly !== '1') {
            const {removed, changedOrder, resetDefault} = panelStates.get(options);
            const current = rows();
            const payload = current.map((row, index) => serialize(row, changedOrder ? index + 1 : row.dataset.order, false));
            payload.push(...removed.map(row => serialize(row, row.dataset.order, true)));
            formData.set('serialized_options', JSON.stringify(payload));
            if (resetDefault && !current.some(row => row.querySelector('[data-option-default]').checked)) {
                formData.set('reset_is-default_option', '1');
            }
        }
        if (type.disabled) formData.set('frontend_input', type.value);
    });

    const labels = form.querySelectorAll('[data-attribute-plain-label] input');
    for (const label of labels) {
        label.addEventListener('input', () => {
            label.setCustomValidity(/<[^>]+>/.test(label.value) ? status.dataset.labelError : '');
        });
    }
    if (get('attribute_code')) get('attribute_code').pattern = '[a-z][a-z0-9_]*';
    form.addEventListener('change', synchronize);
    synchronize();

    function announce(text, error = false) {
        status.textContent = text;
        status.hidden = !text;
        status.toggleAttribute('data-error', error);
        if (error) status.focus();
    }

    form.addEventListener('submit', async event => {
        if (approved || event.defaultPrevented) return;
        event.preventDefault();
        if (running) return;
        if (options?.querySelector('[data-colour-field-uploading]')) {
            announce(status.dataset.waitForSwatch, true);
            return;
        }
        if (options?.dataset.mode === 'swatch_text') {
            const seen = new Set();
            const duplicates = new Set();
            for (const input of options.querySelectorAll('[data-swatch-store="0"]:not(:disabled)')) {
                if (seen.has(input.value)) duplicates.add(input.value);
                seen.add(input.value);
            }
            if (duplicates.size) {
                announce(status.dataset.swatchesUnique.replace('%1', [...duplicates].join(', ')), true);
                return;
            }
        }
        if (options && type.value === 'select' && get('is_required')?.value === '1' && !rows().length
            && options.dataset.defaultOnly !== '1' && options.dataset.readOnly !== '1') {
            announce(status.dataset.optionsRequired, true);
            return;
        }
        const submitter = event.submitter;
        running = true;
        buttons.forEach(button => { button.disabled = true; });
        announce(status.dataset.saving);
        form.inert = true;
        form.setAttribute('data-attribute-busy', '');
        let failure;
        try {
            const response = await fetch(status.dataset.url, {
                method: 'POST',
                headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'},
                mode: 'same-origin',
                redirect: 'error',
                body: new FormData(form),
                signal: AbortSignal.timeout(15000),
            });
            const result = response.ok ? await response.json() : null;
            if (result?.error !== false) {
                failure = resultMessage(result) || status.dataset.error;
            } else if (form.hasAttribute('data-attribute-embedded')) {
                const saved = await fetch(form.action, {
                    method: 'POST',
                    headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'},
                    mode: 'same-origin', redirect: 'error',
                    body: new FormData(form), signal: AbortSignal.timeout(20000),
                });
                const response = saved.ok ? await saved.json() : null;
                if (response?.error !== false || !response.params?.attribute) {
                    failure = resultMessage(response) || status.dataset.saveError;
                }
            }
        } catch {
            failure = status.dataset.error;
        } finally {
            form.inert = false;
            form.removeAttribute('data-attribute-busy');
            running = false;
            buttons.forEach(button => { button.disabled = false; });
        }
        announce(failure || '', Boolean(failure));
        if (!failure) {
            if (form.hasAttribute('data-attribute-embedded')) {
                form.dispatchEvent(new CustomEvent('hyva:admin-product-attribute:saved', {
                    bubbles: true, detail: { code: get('attribute_code').value },
                }));
            } else {
                approved = true;
                form.requestSubmit(submitter);
                approved = false;
            }
        }
    });

    function resultMessage(result) {
        if (typeof result?.message === 'string') return result.message;
        const content = Array.isArray(result?.messages) ? result.messages.filter(value => typeof value === 'string') : [];
        const markup = document.createElement('template');
        markup.innerHTML = content.join(' ');
        return markup.content.textContent.trim();
    }
});
