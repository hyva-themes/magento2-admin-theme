/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Find a field or value in an editor, as on the product page. The input names its form with data-editor-find; the
 * form's sections carry data-editor-find-section and their fields sit in a data-editor-find-fields container. A field
 * matches on its label, help text or current value; a section whose title matches shows all its fields. Sections
 * without a match hide, so the section list (which skips hidden sections) follows.
 */
(() => {
    'use strict';

    const normalize = value => value.toLocaleLowerCase().normalize('NFKD').replace(/\p{M}/gu, '').replace(/\s+/g, ' ').trim();

    const textOf = field => {
        const parts = [];
        for (const element of field.querySelectorAll('label, legend, .ha-help, [id$="-label"], p')) parts.push(element.textContent);
        for (const control of field.querySelectorAll('input, textarea, select')) {
            if (control.type === 'hidden' || control.type === 'checkbox' || control.type === 'radio') continue;
            if (control instanceof HTMLSelectElement) {
                for (const option of control.selectedOptions) parts.push(option.textContent);
            } else {
                parts.push(control.value.slice(0, 500));
            }
        }
        return normalize(parts.join(' '));
    };

    for (const input of document.querySelectorAll('[data-editor-find]')) {
        const form = document.querySelector(input.dataset.editorFind);
        if (!form) continue;
        const status = document.getElementById(input.getAttribute('aria-describedby') ?? '');
        const empty = form.querySelector('[data-editor-find-empty]');
        let frame = 0;

        const apply = () => {
            frame = 0;
            const query = normalize(input.value);
            let matches = 0;
            let shown = 0;
            for (const section of form.querySelectorAll(['[data-editor-find-section]', input.dataset.editorFindSections].filter(Boolean).join(', '))) {
                const title = normalize(section.querySelector('h2, summary, legend')?.textContent ?? '');
                const whole = query === '' || title.includes(query);
                const fields = section.querySelector('[data-editor-find-fields]');
                let found = 0;
                if (fields) {
                    for (const field of fields.children) {
                        if (field.matches('input[type=hidden], template, script')) continue;
                        const hit = whole || textOf(field).includes(query);
                        field.classList.toggle('ha-find-miss', !hit);
                        if (hit) found++;
                    }
                }
                const visible = whole || found > 0;
                // A collapsed section opens to show what matched.
                if (visible && query !== '' && section instanceof HTMLDetailsElement) section.open = true;
                section.classList.toggle('ha-find-miss', !visible);
                if (visible) shown++;
                if (query !== '') matches += whole && fields ? 0 : found;
                if (query !== '' && whole && fields) matches += [...fields.children].filter(field => !field.matches('input[type=hidden]')).length;
            }
            if (empty) empty.hidden = query === '' || shown > 0;
            if (status) {
                status.textContent = query === ''
                    ? ''
                    : (matches === 1 ? status.dataset.one : (status.dataset.matches ?? '%1').replace('%1', String(matches)));
            }
            // Layout changed: let the section list and its scroll tracking catch up.
            form.dispatchEvent(new CustomEvent('hyva:editor-find', { bubbles: true, detail: { query } }));
        };

        input.addEventListener('input', () => {
            if (!frame) frame = requestAnimationFrame(apply);
        });
        input.addEventListener('keydown', event => {
            if (event.key === 'Escape' && input.value !== '') {
                event.preventDefault();
                input.value = '';
                apply();
            }
        });
    }
})();
