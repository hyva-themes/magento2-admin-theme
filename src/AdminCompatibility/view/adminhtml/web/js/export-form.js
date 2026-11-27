/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-export-form]');
    if (!form) return;

    const entity = form.elements.namedItem('entity');
    const container = form.querySelector('[data-export-attributes]');
    const status = form.querySelector('[data-export-status]');
    const submit = form.querySelector('[data-export-submit]');
    let pending;
    let activeEntity;

    function announce(message) {
        status.textContent = message;
        status.hidden = !message;
    }

    function notifyRows(row, remove = false) {
        container.dispatchEvent(new CustomEvent('hyva-admin-config-rows-changed', { bubbles: true, detail: { row, remove } }));
    }

    async function load() {
        pending?.abort();
        submit.hidden = true;
        activeEntity = null;
        notifyRows(container, true);
        container.replaceChildren();
        if (!entity.value) {
            announce('');
            return;
        }

        const request = new AbortController();
        const current = entity.value;
        const params = new URLSearchParams({ entity: current, form_key: form.elements.namedItem('form_key').value });
        pending = request;
        announce(form.dataset.exportLoading);
        try {
            const response = await fetch(form.dataset.exportAttributesUrl, {
                method: 'POST', body: params, signal: request.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Hyva-Admin-Export': 'attributes' },
            });
            if (!response.ok || response.headers.get('X-Hyva-Admin-Export') !== 'attributes') throw new Error();
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (request.signal.aborted) return;
            const fields = doc.querySelector('[data-export-attribute-list]');
            if (!fields) throw new Error();

            container.replaceChildren(fields);
            notifyRows(fields);
            activeEntity = current;
            submit.hidden = false;
            announce('');
        } catch {
            if (!request.signal.aborted) announce(form.dataset.exportError);
        }
    }

    entity.addEventListener('change', load);
    form.addEventListener('submit', event => {
        if (!activeEntity || activeEntity !== entity.value) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);
    form.addEventListener('formdata', ({ formData }) => {
        for (const range of container.querySelectorAll('[data-export-date-format]')) {
            const dates = range.querySelectorAll('input[type="date"]');
            const name = dates[0].name;
            const format = range.dataset.exportDateFormat;
            formData.delete(name);
            for (const { value } of dates) {
                const [year, month, day] = value.split('-');
                const parts = { y: year, M: month, d: day };
                formData.append(name, value ? format.replace(/y+|M+|d+/g, token =>
                    token === 'd' ? String(Number(day)) : parts[token[0]]
                ) : '');
            }
        }
    });
    container.addEventListener('input', event => {
        if (!event.target.matches('[data-export-attribute-search]')) return;
        const query = event.target.value.trim().toLocaleLowerCase();
        for (const row of container.querySelectorAll('[data-export-attribute]')) {
            row.hidden = !row.dataset.exportAttribute.toLocaleLowerCase().includes(query);
        }
    });
    container.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.matches('[data-export-attribute-search]')) event.preventDefault();
    });
    load();
})();
