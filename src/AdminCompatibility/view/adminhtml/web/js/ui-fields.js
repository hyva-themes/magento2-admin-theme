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
        document.querySelectorAll('[data-ui-search-preview]').forEach((root) => {
            if (!previews.has(root)) {
                previews.add(root);
                preview(root);
            }
        });
    };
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
