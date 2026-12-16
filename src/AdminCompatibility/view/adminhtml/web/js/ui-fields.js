/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// Shared behaviour of record fields (product/field.phtml and any template using the same data attributes):
// - [data-input-addon]: a unit, currency or address joined to an input; a click on it puts the caret in the input.
// - [data-ui-count="60"]: a recommended length; [data-ui-count-for="<input id>"] shows "43 of 60" (data-ui-count-text)
//   and gets data-over past it. Screen readers hear only the crossing of the recommendation, through the polite
//   [data-ui-count-status] region, never every keystroke; the count itself is part of the field's description.
(() => {
    'use strict';

    const format = window.hyvaAdminUtils.fill;
    const length = (value) => [...value].length;

    const count = (input) => {
        const max = Number(input.dataset.uiCount);
        const n = length(input.value);
        const over = n > max;
        const target = document.querySelector('[data-ui-count-for="' + CSS.escape(input.id) + '"]');
        if (!target) {
            return;
        }
        target.textContent = format(input.dataset.uiCountText || '%1 of %2', n, max);
        const wasOver = target.hasAttribute('data-over');
        target.toggleAttribute('data-over', over);
        const status = document.querySelector('[data-ui-count-status="' + CSS.escape(input.id) + '"]');
        if (status && wasOver !== over) {
            status.textContent = over ? format(input.dataset.uiCountOver || '%1 of %2', n, max) : '';
        }
    };

    document.addEventListener('input', (event) => {
        if (event.target instanceof HTMLElement && event.target.matches('[data-ui-count]')) {
            count(event.target);
        }
    });
    // Values set by scripts (drafts, Use Default Value, attribute-set refreshes) announce themselves with change.
    document.addEventListener('change', (event) => {
        if (event.target instanceof HTMLElement && event.target.matches('[data-ui-count]')) {
            count(event.target);
        }
    });

    // [data-ui-search-preview] (templates/ui/search-preview.phtml): the record as a search result, from the fields of
    // its form named by field code (data-preview-title/-text/-key, the first filled one wins).
    const previews = new Set();
    const fieldValue = (form, codes) => {
        for (const code of (codes || '').split(' ').filter(Boolean)) {
            const control = form.querySelector('[data-product-field-code="' + CSS.escape(code) + '"]'
                + ' :is(input:not([type="hidden"], [type="checkbox"]), textarea)');
            const value = control && !control.disabled ? control.value.trim() : '';
            if (value) {
                return value;
            }
        }
        return '';
    };
    const slug = (text) => text.normalize('NFKD').replace(/[̀-ͯ]/g, '').toLowerCase()
        .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    // Runs on every keystroke, so the text changes in place (hyvaAdminUtils.setText).
    const { setText } = window.hyvaAdminUtils;
    const preview = (root) => {
        const form = root.closest('form') || document;
        const title = fieldValue(form, root.dataset.previewTitle);
        const text = fieldValue(form, root.dataset.previewText);
        const key = fieldValue(form, root.dataset.previewKey) || slug(fieldValue(form, 'name title'));
        const url = root.querySelector('[data-preview-url]');
        const description = root.querySelector('[data-preview-description]');
        setText(url, [url.dataset.previewBase, key].filter(Boolean).join(' › '));
        setText(root.querySelector('[data-preview-heading]'), title);
        setText(description, text || description.dataset.previewEmpty || '');
        description.classList.toggle('italic', !text);
    };
    const refresh = (event) => {
        const form = event?.target instanceof Element ? event.target.closest('form') : null;
        previews.forEach((root) => {
            if (!root.isConnected) {
                previews.delete(root);
            } else if (!form || root.closest('form') === form) {
                preview(root);
            }
        });
    };
    const mount = () => {
        joinAllDates();
        document.querySelectorAll('[data-ui-search-preview]').forEach((root) => {
            if (!previews.has(root)) {
                previews.add(root);
                preview(root);
            }
        });
    };
    // [data-ui-date-range="<end field code>"] on a date field: Magento's from/to pair (New from/to, Special price
    // from/to) shown as one field, "first day – last day", under one label. Both real inputs stay in the form with
    // their names and values; the end field's own wrapper is hidden. Pairs with a scope's Use Default Value, help or
    // anything else of their own stay two fields.
    const joinDates = (start) => {
        if ('uiDateJoined' in start.dataset) {
            return;
        }
        const form = start.closest('form') || document;
        const end = form.querySelector('[data-product-field-code="' + CSS.escape(start.dataset.uiDateRange) + '"]');
        const from = start.querySelector('input[type="date"]');
        const to = end?.querySelector('input[type="date"]');
        const plain = (field) => !field.querySelector('[data-product-inherit], [data-product-config-flag]');
        if (!end || !from || !to || !plain(start) || !plain(end) || end.querySelector('.ha-help, [data-scope-aside]')) {
            return;
        }
        start.dataset.uiDateJoined = '';
        const label = document.getElementById(from.id + '-label');
        const words = label && [...label.childNodes].find((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim());
        if (words && start.dataset.uiDateRangeLabel) {
            words.textContent = start.dataset.uiDateRangeLabel + ' ';
        }
        const box = from.parentElement !== start ? from.parentElement : null;
        const pill = box?.querySelector('[data-scope-aside]');
        if (pill && label?.parentElement) {
            const slot = document.createElement('span');
            slot.className = 'ms-auto flex shrink-0 items-center gap-2';
            slot.append(pill);
            label.parentElement.append(slot);
        }
        const range = document.createElement('div');
        range.className = 'grid min-w-0 grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2'
            + ' max-sm:grid-cols-1';
        range.dataset.uiDateRangeControl = '';
        const dash = document.createElement('span');
        dash.className = 'text-muted max-sm:hidden';
        dash.setAttribute('aria-hidden', 'true');
        dash.textContent = '–';
        (box || from).replaceWith(range);
        range.append(from, dash, to);
        from.setAttribute('aria-label', start.dataset.uiDateRangeFrom || '');
        to.setAttribute('aria-label', start.dataset.uiDateRangeTo || '');
        if (start.dataset.uiDateRangeHint && !start.querySelector('.ha-help')) {
            const hint = document.createElement('p');
            hint.className = window.hyvaAdminStyles?.get('control.help') ?? 'ha-help';
            hint.id = from.id + '-range-help';
            hint.textContent = start.dataset.uiDateRangeHint;
            range.after(hint);
            for (const input of [from, to]) {
                input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), hint.id].filter(Boolean).join(' '));
            }
        }
        // The joined field keeps the start field's column, as the design's date fields do (half a card beside
        // another short field); a narrow card's single column still gives it the full width.
        // A class, not [hidden]: the field search and conditions set [hidden] on every field again.
        end.classList.add('hidden!');
        end.dataset.uiDateJoinedInto = start.dataset.productFieldCode || '';
    };
    const joinAllDates = () => document.querySelectorAll('[data-ui-date-range]').forEach(joinDates);

    let queued = 0;
    const schedule = (event) => {
        cancelAnimationFrame(queued);
        queued = requestAnimationFrame(() => refresh(event));
    };
    document.addEventListener('input', schedule);
    document.addEventListener('change', (event) => {
        mount();
        schedule(event);
    });
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mount, { once: true });
    } else {
        mount();
    }
    // Sections that arrive later (attribute-set refreshes) bring their own preview.
    let mounting = 0;
    new MutationObserver(() => {
        cancelAnimationFrame(mounting);
        mounting = requestAnimationFrame(mount);
    }).observe(document.body, { childList: true, subtree: true });

    // A card summary (ui/card-summary.phtml): its action shows the fields folded under the line and moves focus to
    // the first; a field that turns out invalid while folded shows them too, so the browser can point at it.
    const unfold = (body, focus) => {
        if (!body?.hidden) return;
        body.hidden = false;
        const summary = body.previousElementSibling?.matches('[data-card-summary]') ? body.previousElementSibling : null;
        summary?.querySelector('[data-card-summary-open]')?.setAttribute('aria-expanded', 'true');
        if (summary) summary.hidden = true;
        if (focus) body.querySelector('input:not([type="hidden"]), select, textarea, button')?.focus();
    };
    document.addEventListener('click', (event) => {
        const action = event.target instanceof Element ? event.target.closest('[data-card-summary-open]') : null;
        if (action) unfold(document.getElementById(action.getAttribute('aria-controls')), true);
    });
    document.addEventListener('invalid', (event) => {
        if (event.target instanceof Element) unfold(event.target.closest('[data-card-summary-body]'), false);
    }, true);

    // Errors on the field, not in the browser's bubble (design system Input): an invalid text field gets
    // aria-invalid (its red edge) and the message in one line under it, linked with aria-describedby. Checked on
    // save and when a changed field is left; the line goes as soon as the value is valid. On save the first
    // invalid field takes focus. Controls that show their own message (the date picker, the colour field, file
    // fields: an error element of their own, named in aria-errormessage once shown) are left to it. A required set of
    // checkboxes or radios ([data-ui-required-group], product/field.phtml) is one field: its line goes under the set,
    // and each box or radio gets aria-invalid and the link, so the one that takes focus announces the error.
    const choiceGroup = (control) => control instanceof HTMLInputElement && ['checkbox', 'radio'].includes(control.type)
        ? control.closest('[data-ui-required-group]') : null;
    const textControl = (control) => control instanceof HTMLElement && control.closest('.ha-field')
        && (control instanceof HTMLTextAreaElement || choiceGroup(control) !== null
            || (control instanceof HTMLInputElement && !['checkbox', 'radio', 'hidden', 'file'].includes(control.type)))
        && !control.hasAttribute('aria-errormessage')
        && !control.closest('.ha-field').querySelector('[id$="-error"]:not([data-ui-error])');
    const alertIcon = () => {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '1.75');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('class', 'mt-0.5 size-3.5 flex-none');
        svg.innerHTML = '<circle cx="12" cy="12" r="9"/><path d="M12 8v4m0 4h.01"/>';
        return svg;
    };
    const showError = (control, clear = false) => {
        const group = choiceGroup(control);
        const controls = group ? [...group.querySelectorAll('input[type="checkbox"], input[type="radio"]')] : [control];
        // A checkbox set keeps its state on its first box (legacy-form.js); radios share theirs.
        const lead = controls[0];
        const id = (group?.id || control.id || control.name.replace(/\W+/g, '-')) + '-ui-error';
        let line = document.getElementById(id);
        const valid = clear || lead.validity.valid;
        if (valid) {
            line?.remove();
        } else {
            if (!line) {
                line = document.createElement('p');
                line.id = id;
                line.className = (window.hyvaAdminStyles?.get('control.help-error') ?? 'ha-help ha-help-error')
                    + ' flex items-start gap-1';
                line.setAttribute('data-ui-error', '');
                line.append(alertIcon(), document.createElement('span'));
                const field = control.closest('.ha-field');
                const row = [...field.children].find((child) => child.contains(control)) ?? control;
                row.after(line);
            }
            // Radios use the browser's own required check: their message is the set's, not the browser's.
            line.lastElementChild.textContent = (group && lead.validity.valueMissing && group.dataset.uiRequiredGroup)
                || lead.validationMessage;
        }
        for (const item of controls) {
            if (valid) item.removeAttribute('aria-invalid');
            else item.setAttribute('aria-invalid', 'true');
            const others = (item.getAttribute('aria-describedby') || '').split(/\s+/).filter((ref) => ref && ref !== id);
            if (!valid) others.push(id);
            if (others.length) item.setAttribute('aria-describedby', others.join(' '));
            else item.removeAttribute('aria-describedby');
        }
    };
    let focusedInvalid = false;
    document.addEventListener('invalid', (event) => {
        const control = event.target;
        if (!textControl(control)) return;
        event.preventDefault();
        showError(control);
        if (!focusedInvalid) {
            focusedInvalid = true;
            queueMicrotask(() => control.focus());
            setTimeout(() => { focusedInvalid = false; });
        }
    }, true);
    // A set of choices is checked on save only; a change can clear its error.
    document.addEventListener('change', (event) => {
        const control = event.target;
        if (textControl(control) && (!choiceGroup(control) || control.hasAttribute('aria-invalid'))) showError(control);
    });
    document.addEventListener('input', (event) => {
        if (textControl(event.target) && event.target.hasAttribute('aria-invalid')) showError(event.target);
    });
    // Reset puts the values back as printed: their errors go until the next save.
    document.addEventListener('reset', (event) => setTimeout(() => {
        if (event.defaultPrevented || !(event.target instanceof HTMLFormElement)) return;
        event.target.querySelectorAll('[aria-invalid="true"]').forEach((control) => {
            if (textControl(control)) showError(control, true);
        });
    }));

    // Two fields side by side keep their controls on one line: when one label wraps to two lines, the label rows of
    // the fields beside it grow to the same height and their labels sit at the bottom, by their controls. Fields in a
    // grid (.ha-field: product/field.phtml and the forms sharing it); the label row is the field's first child, or the
    // first child of its store-view fieldset. Switch rows (label beside the switch) are left alone. Measured again
    // whenever a field grid changes size.
    const labelRow = (field) => {
        const first = field.firstElementChild?.tagName === 'FIELDSET' ? field.firstElementChild.firstElementChild : field.firstElementChild;
        if (!first || !first.querySelector(':scope > label, :scope > legend, :scope > .ha-label')) return null;
        // A switch row has its label beside the switch, not above a control: it has nothing to line up.
        const beside = getComputedStyle(first.parentElement).gridTemplateColumns.trim().split(/\s+/).length > 1;
        return beside ? null : first;
    };
    const grids = new Set();
    const align = (grid) => {
        const rows = new Map();
        for (const field of grid.children) {
            if (!field.classList.contains('ha-field') || field.hidden) continue;
            const head = labelRow(field);
            if (!head) continue;
            head.style.minHeight = '';
            head.style.alignItems = '';
            if (!field.offsetParent) continue;
            const top = Math.round(field.offsetTop);
            rows.set(top, [...(rows.get(top) ?? []), head]);
        }
        for (const heads of rows.values()) {
            if (heads.length < 2) continue;
            const heights = heads.map(head => head.getBoundingClientRect().height);
            const tallest = Math.max(...heights);
            heads.forEach((head, index) => {
                if (tallest - heights[index] < 1) return;
                head.style.minHeight = tallest + 'px';
                head.style.alignItems = 'flex-end';
            });
        }
    };
    let aligning = 0;
    const resized = new ResizeObserver((entries) => {
        cancelAnimationFrame(aligning);
        aligning = requestAnimationFrame(() => entries.forEach(entry => align(entry.target)));
    });
    const watchGrids = () => {
        for (const field of document.querySelectorAll('.ha-field')) {
            const grid = field.parentElement;
            if (grid && !grids.has(grid)) {
                grids.add(grid);
                resized.observe(grid);
            }
        }
    };
    watchGrids();
    let watching = 0;
    new MutationObserver(() => {
        cancelAnimationFrame(watching);
        watching = requestAnimationFrame(watchGrids);
    }).observe(document.body, { childList: true, subtree: true });

    document.addEventListener('click', (event) => {
        const addon = event.target instanceof Element ? event.target.closest('[data-input-addon]') : null;
        const input = addon?.parentElement?.querySelector('input:not([type="hidden"])');
        if (input && !input.disabled) {
            input.focus();
        }
    });
})();
