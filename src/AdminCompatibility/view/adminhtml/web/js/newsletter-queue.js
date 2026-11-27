/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.getElementById('hyva-admin-newsletter-queue');
    if (!form) return;

    function dateFormatter(locale, samples) {
        const format = new Intl.DateTimeFormat(locale, {
            dateStyle: 'medium', timeStyle: 'medium', timeZone: 'UTC', calendar: 'gregory',
        });
        const [example, expected] = samples[0];
        const parts = format.formatToParts(new Date(example + 'Z'));
        const normalizeSpaces = text => text.replace(/[\u00a0\u202f]/g, ' ');
        if (normalizeSpaces(parts.map(part => part.value).join('')) !== normalizeSpaces(expected)) return null;

        let offset = 0;
        const literals = parts.map(part => {
            const end = offset + part.value.length;
            const literal = part.type === 'literal' ? expected.slice(offset, end) : null;
            offset = end;
            return literal;
        });
        const serialize = value => format.formatToParts(new Date(value + 'Z'))
            .map((part, index) => part.type === 'literal' ? (literals[index] ?? part.value) : part.value).join('');

        return samples.every(([sample, serverValue]) => serialize(sample) === serverValue) ? serialize : null;
    }

    for (const date of form.querySelectorAll('[data-queue-datetime]')) {
        const value = date.querySelector('[data-queue-date-value]');
        const local = date.querySelector('[data-queue-date-control]');
        const label = date.querySelector('label');
        const serialize = dateFormatter(date.dataset.dateLocale, Object.entries(JSON.parse(date.dataset.dateSamples)));
        if (!serialize) continue;
        const initial = local.value;
        const original = value.value;
        const update = () => {
            value.value = local.value === initial ? original : (local.value ? serialize(local.value) : '');
        };
        local.required = value.required;
        local.disabled = value.disabled;
        local.hidden = false;
        value.type = 'hidden';
        label.htmlFor = local.id;
        local.addEventListener('input', update);
        local.addEventListener('change', update);
        form.addEventListener('submit', update);
    }

    const preview = document.querySelector('[data-newsletter-queue-preview-form]');
    const previewButton = form.querySelector('[data-newsletter-queue-preview]');
    if (preview && previewButton) {
        previewButton.hidden = false;
        previewButton.addEventListener('click', () => {
            const message = form.elements.namedItem('text');
            if (!message.reportValidity()) return;
            preview.elements.namedItem('text').value = message.value;
            preview.elements.namedItem('styles').value = form.elements.namedItem('styles').value;
            preview.requestSubmit();
        });
    }

    const resume = form.querySelector('[data-newsletter-queue-resume]');
    const dialog = document.getElementById('hyva-newsletter-queue-resume');
    if (resume && dialog) {
        resume.hidden = false;
        resume.addEventListener('click', () => {
            if (form.reportValidity()) dialog.showModal();
        });
        dialog.querySelector('[data-newsletter-queue-resume-submit]').addEventListener('click', () => dialog.close());
    }
})();
