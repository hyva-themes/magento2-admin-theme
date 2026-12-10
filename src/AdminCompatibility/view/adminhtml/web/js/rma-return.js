/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Adobe Commerce Returns: the New Return and Return pages. The forms post Magento's own field names to Magento's own
 * controllers; this script does what Magento_Rma/rma.js does on the original pages: the "other" reason field, Split
 * and Delete Line, new return lines, tracking numbers and Magento's client validation of the item fields.
 */
(() => {
    const page = document.querySelector('[data-rma-return], [data-rma-create]');
    const form = page?.querySelector('[data-rma-form]');
    if (!form) return;

    const formKey = form.elements.namedItem('form_key')?.value ?? '';
    const error = form.querySelector('[data-rma-form-error]');

    function toggleOther(select) {
        const other = select.closest('td')?.querySelector('[data-rma-reason-other]');
        if (!other) return;
        const shown = select.value === 'other';
        other.hidden = !shown;
        // Magento_Rma disables the hidden field, so only an "other" reason posts reason_other.
        other.disabled = !shown;
    }

    // Magento's required-entry and validate-greater-than-zero, which skips an empty value.
    function invalid(field) {
        const value = field.value.trim();
        const rules = (field.dataset.rmaRules ?? '').split(' ');
        if (rules.includes('required') && value === '') return 'required';
        if (rules.includes('positive') && value !== '' && !(Number(value.replace(',', '.')) > 0)) return 'positive';
        return '';
    }

    const messages = {
        required: page.dataset.rmaRequired || 'This is a required field.',
        positive: page.dataset.rmaPositive || 'Please enter a number greater than 0 in this field.',
    };

    form.querySelectorAll('[data-rma-reason]').forEach(toggleOther);
    form.addEventListener('change', event => {
        if (event.target.matches('[data-rma-reason]')) toggleOther(event.target);
        if (event.target.matches('[data-rma-rules]')) {
            event.target.setCustomValidity('');
            event.target.removeAttribute('aria-invalid');
        }
    });

    form.addEventListener('submit', event => {
        let first = null;
        for (const field of form.querySelectorAll('[data-rma-rules]')) {
            if (field.disabled) continue;
            const rule = invalid(field);
            field.setCustomValidity(rule ? messages[rule] : '');
            field.toggleAttribute('aria-invalid', rule !== '');
            first ??= rule ? field : null;
        }
        if (first) {
            event.preventDefault();
            if (error) {
                error.textContent = first.validationMessage;
                error.hidden = false;
            }
            first.reportValidity();
            first.focus();
            return;
        }
        if (form.dataset.rmaSubmitting) {
            event.preventDefault();
            return;
        }
        form.dataset.rmaSubmitting = '1';
        document.querySelectorAll(`[form="${CSS.escape(form.id)}"][data-rma-submit]`).forEach(button => {
            button.setAttribute('aria-disabled', 'true');
        });
    });

    // Return page: Split loads the line with every field editable and adds an empty copy (Magento's LoadSplitLine).
    form.addEventListener('click', event => {
        const split = event.target.closest('[data-rma-split]');
        if (split) {
            const id = split.dataset.rmaSplit;
            const template = form.querySelector(`template[data-rma-split-template="${CSS.escape(id)}"]`);
            const row = split.closest('tr');
            if (!template || !row) return;
            const suffix = `${id}_${Date.now()}`;
            row.replaceChildren(template.content.cloneNode(true));
            const added = document.createElement('tr');
            added.className = row.className;
            added.dataset.rmaItem = suffix;
            added.append(template.content.cloneNode(true));
            for (const field of added.querySelectorAll('input, select')) {
                field.name = field.name.replace(`[${id}]`, `[${suffix}]`);
                if (field.type !== 'hidden') field.value = '';
            }
            const remove = form.querySelector('template[data-rma-delete-line]')?.content.firstElementChild;
            added.querySelectorAll('[data-rma-split]').forEach(button => button.replaceWith(remove.cloneNode(true)));
            row.after(added);
            row.querySelectorAll('[data-rma-reason]').forEach(toggleOther);
            added.querySelectorAll('[data-rma-reason]').forEach(toggleOther);
            return;
        }
        if (event.target.closest('[data-rma-delete-line]')) {
            event.target.closest('tr')?.remove();
        }
    });

    // New Return: each order item added becomes a line items[newN][...], as Magento's form numbers them.
    const lines = form.querySelector('[data-rma-lines]');
    const lineTemplate = form.querySelector('template[data-rma-line]');
    let next = 0;
    function updateEmpty() {
        const empty = lines?.querySelector('[data-rma-empty]');
        if (empty) empty.hidden = lines.querySelector('[data-rma-line-row]') !== null;
    }
    form.addEventListener('click', event => {
        const add = event.target.closest('[data-rma-add-item]');
        if (add && lines && lineTemplate) {
            const line = `new${next++}`;
            const row = lineTemplate.content.firstElementChild.cloneNode(true);
            for (const field of row.querySelectorAll('[name]')) field.name = field.name.replace('__line__', line);
            row.querySelector('[data-rma-line-name]').textContent = add.dataset.rmaName;
            row.querySelector('[data-rma-line-sku]').textContent = add.dataset.rmaSku;
            row.querySelector('[data-rma-line-remaining]').textContent = add.dataset.rmaRemaining;
            row.querySelector('[data-rma-line-item]').value = add.dataset.rmaAddItem;
            lines.append(row);
            updateEmpty();
            row.querySelector('input:not([type="hidden"])')?.focus();
            return;
        }
        const remove = event.target.closest('[data-rma-line-delete]');
        if (remove) {
            remove.closest('tr')?.remove();
            updateEmpty();
        }
    });

    // Tracking numbers: Magento's addTrack and removeTrack answer with the refreshed block or a JSON error.
    const tracking = page.querySelector('[data-rma-tracking]');
    async function post(url, body, message) {
        body.set('form_key', formKey);
        try {
            const response = await fetch(url, {
                method: 'POST', body, mode: 'same-origin', redirect: 'error',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error();
            if (response.headers.get('Content-Type')?.includes('application/json')) {
                const result = await response.json();
                if (result.error) {
                    message.textContent = String(result.message ?? '');
                    message.hidden = false;
                    return;
                }
            }
            location.reload();
        } catch {
            message.textContent = tracking.dataset.rmaTrackFailed || 'Could not update the tracking numbers. Reload the page to check them.';
            message.hidden = false;
        }
    }
    tracking?.addEventListener('change', event => {
        if (!event.target.matches('[data-rma-carrier]')) return;
        const option = event.target.selectedOptions[0];
        const title = tracking.querySelector('[name="title"]');
        title.value = option && option.value !== 'custom' ? option.text : '';
    });
    tracking?.addEventListener('click', event => {
        const message = tracking.querySelector('[data-rma-track-error]');
        const add = event.target.closest('[data-rma-track-submit]');
        if (add) {
            const area = add.closest('[data-rma-track-add]');
            const body = new URLSearchParams();
            for (const field of area.querySelectorAll('[name]')) body.set(field.name, field.value);
            add.disabled = true;
            post(area.dataset.rmaTrackAdd, body, message).finally(() => { add.disabled = false; });
            return;
        }
        const remove = event.target.closest('[data-rma-track-remove]');
        if (remove && window.confirm(remove.dataset.rmaConfirm)) {
            remove.disabled = true;
            post(remove.dataset.rmaTrackRemove, new URLSearchParams(), message).finally(() => { remove.disabled = false; });
        }
    });
})();
