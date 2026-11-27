/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const editor = document.querySelector('[data-review-ratings]');
    const url = editor?.dataset.reviewRatings;
    const form = editor?.closest('form');
    const stores = form?.querySelector('select[name="stores[]"], select[name="select_stores[]"]');
    if (!url || !stores) return;

    const groups = editor.querySelector('[data-rating-groups]');
    const empty = editor.querySelector('[data-rating-empty]');
    const message = editor.querySelector('[data-rating-message]');
    const retry = editor.querySelector('[data-rating-retry]');
    const validation = editor.querySelector('[data-rating-validation]');
    const group = editor.querySelector('[data-rating-group-template]');
    const choice = editor.querySelector('[data-rating-option-template]');
    const selection = new Map();
    let active;
    let failed = false;

    function render(ratings) {
        const fields = ratings.map(rating => {
            const field = group.content.firstElementChild.cloneNode(true);
            field.querySelector('legend').textContent = rating.label;
            const radios = field.querySelector('[data-rating-options]');
            const name = 'ratings[' + rating.id + ']';
            const remembered = selection.get(name);
            const selected = rating.options.some(option => String(option.value) === remembered)
                ? remembered : String(rating.selected);
            for (const option of rating.options) {
                const label = choice.content.firstElementChild.cloneNode(true);
                const radio = label.querySelector('input');
                radio.name = name;
                radio.value = String(option.value);
                radio.checked = radio.value === selected;
                label.querySelector('span').textContent = option.label;
                radios.append(label);
            }
            return field;
        });

        groups.replaceChildren(...fields);
        empty.hidden = fields.length > 0;
        validation.disabled = fields.length === 0;
    }

    async function refresh() {
        for (const checked of groups.querySelectorAll('input:checked')) {
            selection.set(checked.name, checked.value);
        }
        active?.abort();
        const request = new AbortController();
        active = request;
        failed = false;
        retry.hidden = true;
        editor.setAttribute('aria-busy', 'true');
        message.textContent = editor.dataset.loading;
        try {
            const target = new URL(url, window.location.href);
            if (target.origin !== window.location.origin) throw new Error();
            for (const option of stores.selectedOptions) {
                target.searchParams.append('stores[]', option.value);
            }
            const response = await fetch(target, {
                headers: { Accept: 'application/json' },
                signal: request.signal,
                redirect: 'error',
            });
            if (!response.ok) throw new Error();
            const ratings = await response.json();
            if (active !== request) return;
            render(ratings);
            message.textContent = '';
        } catch {
            if (active !== request) return;
            failed = true;
            message.textContent = editor.dataset.error;
            retry.hidden = false;
        } finally {
            if (active === request) {
                active = null;
                editor.removeAttribute('aria-busy');
            }
        }
    }

    stores.addEventListener('change', refresh);
    retry.addEventListener('click', refresh);
    form.addEventListener('submit', event => {
        if (!(active || failed)) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (failed) retry.focus();
    }, true);
})();
