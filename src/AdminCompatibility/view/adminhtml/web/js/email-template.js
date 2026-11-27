/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.getElementById('hyva-admin-email-template');
    if (!form) return;

    const fields = form.elements;
    const content = fields.namedItem('template_text');
    const usage = form.querySelector('[data-email-template-usage]');
    const paths = usage.querySelector('[data-email-usage-paths]');
    const loader = form.querySelector('[data-email-template-load]');
    const insert = form.querySelector('[data-email-insert-variable]');
    const dialog = document.getElementById('hyva-email-template-variables');
    const choices = dialog.querySelector('[data-email-variable-options]');

    function parseList(input) {
        try {
            const value = JSON.parse(input);
            return Array.isArray(value) ? value : [];
        } catch {
            return [];
        }
    }

    function showUsage(value) {
        paths.replaceChildren();
        for (const path of Array.isArray(value) ? value : []) {
            if (!Array.isArray(path)) continue;
            const item = document.createElement('li');
            const parts = path.filter(part => part && typeof part.title === 'string');
            for (const [index, part] of parts.entries()) {
                if (index) item.append(' › ');
                let url;
                try {
                    if (part.url) url = new URL(part.url, location.href);
                } catch {
                    // Malformed source links are displayed as text.
                }
                const label = part.title + (part.scope ? ' (' + part.scope + ')' : '');
                if (url?.origin === location.origin) {
                    const link = document.createElement('a');
                    link.href = url.href;
                    link.textContent = label;
                    link.className = 'underline underline-offset-2 hover:text-ink';
                    item.append(link);
                } else {
                    item.append(label);
                }
            }
            if (parts.length) paths.append(item);
        }
        usage.hidden = !paths.children.length;
    }

    function variableOptions(parent, values) {
        for (const entry of values) {
            if (!entry || typeof entry.label !== 'string') continue;
            if (Array.isArray(entry.value)) {
                const group = document.createElement('optgroup');
                group.label = entry.label;
                variableOptions(group, entry.value);
                if (group.children.length) parent.append(group);
            } else if (typeof entry.value === 'string' && entry.value) {
                parent.append(new Option(entry.label, entry.value));
            }
        }
    }

    insert.addEventListener('click', () => {
        choices.replaceChildren();
        const general = parseList(fields.namedItem('variables')?.value);
        const loaded = parseList(fields.namedItem('template_variables')?.value);
        variableOptions(choices, [...general, ...loaded]);
        if (!choices.options.length) return;
        dialog.returnValue = '';
        dialog.showModal();
    });
    dialog.addEventListener('close', () => {
        if (dialog.returnValue !== 'insert' || !choices.value) return;
        content.setRangeText(choices.value, content.selectionStart, content.selectionEnd, 'end');
        content.dispatchEvent(new Event('input', { bubbles: true }));
        content.focus();
    });
    insert.hidden = false;
    showUsage(parseList(usage.dataset.emailTemplateUsage));
    if (!loader) return;

    const button = loader.querySelector('[data-email-load-button]');
    const select = loader.querySelector('select');
    const status = loader.querySelector('[data-email-load-status]');
    button.hidden = false;
    button.addEventListener('click', async () => {
        status.hidden = false;
        if (!select.value) {
            status.textContent = loader.dataset.missing;
            return;
        }
        status.textContent = '';
        button.disabled = true;
        try {
            const response = await fetch(loader.dataset.emailTemplateLoad, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new URLSearchParams({ code: select.value, form_key: fields.namedItem('form_key').value }),
            });
            if (!response.ok) throw new Error();
            const template = await response.json();
            if (typeof template.template_text !== 'string' || !template.orig_template_code) throw new Error();
            for (const name of ['template_code', 'template_subject', 'template_text', 'template_styles',
                'orig_template_code', 'orig_template_variables', 'template_variables']) {
                const field = fields.namedItem(name);
                if (field && Object.hasOwn(template, name)) field.value = template[name] ?? '';
            }
            const preview = document.querySelector('[data-newsletter-preview-form]');
            fields.namedItem('_change_type_flag').value = String(template.template_type) === preview.dataset.textType ? '1' : '';
            form.dispatchEvent(new Event('hyva:email-template-loaded'));
            showUsage(template.orig_template_currently_used_for);
            status.textContent = loader.dataset.loaded;
        } catch {
            status.textContent = loader.dataset.error;
        } finally {
            button.disabled = false;
        }
    });
})();
