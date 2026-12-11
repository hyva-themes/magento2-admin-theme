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

    const format = (text, ...values) => values.reduce((out, value, index) => out.replace('%' + (index + 1), value), text);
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
    const preview = (root) => {
        const form = root.closest('form') || document;
        const title = fieldValue(form, root.dataset.previewTitle);
        const text = fieldValue(form, root.dataset.previewText);
        const key = fieldValue(form, root.dataset.previewKey) || slug(fieldValue(form, 'name title'));
        const url = root.querySelector('[data-preview-url]');
        const description = root.querySelector('[data-preview-description]');
        url.textContent = [url.dataset.previewBase, key].filter(Boolean).join(' › ');
        root.querySelector('[data-preview-heading]').textContent = title;
        description.textContent = text || description.dataset.previewEmpty || '';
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

    document.addEventListener('click', (event) => {
        const addon = event.target instanceof Element ? event.target.closest('[data-input-addon]') : null;
        const input = addon?.parentElement?.querySelector('input:not([type="hidden"])');
        if (input && !input.disabled) {
            input.focus();
        }
    });
})();
