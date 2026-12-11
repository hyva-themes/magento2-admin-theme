/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const editor = document.querySelector('[data-product-editor]');
    const form = editor?.querySelector('[data-product-form]');
    const dialog = editor?.querySelector('[data-product-attributes]');
    if (!form || !dialog) return;

    const search = dialog.querySelector('[data-attribute-search]');
    const save = dialog.querySelector('[data-attribute-save]');
    const more = dialog.querySelector('[data-attribute-more]');
    const status = dialog.querySelector('[data-attribute-message]');
    const list = dialog.querySelector('[data-attribute-results]');
    const row = dialog.querySelector('[data-attribute-row]');
    const count = dialog.querySelector('[data-attribute-count]');
    const close = dialog.querySelector('[data-attribute-close]');
    const create = dialog.querySelector('[data-attribute-create]');
    const selectView = dialog.querySelector('[data-attribute-select-view]');
    const createView = dialog.querySelector('[data-attribute-create-view]');
    const createBack = dialog.querySelector('[data-attribute-create-back]');
    const createContent = dialog.querySelector('[data-attribute-create-content]');
    const createStatus = dialog.querySelector('[data-attribute-create-status]');
    const attributes = new Map();
    const selected = new Map();
    const pageSize = 30;
    const requestOptions = { mode: 'same-origin', redirect: 'error' };
    const json = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' };
    let pending;
    let saving = false;
    let requestTimer;
    let page;

    function message(text = '', error = false) {
        status.textContent = text;
        status.hidden = !text;
        status.toggleAttribute('data-error', error);
    }

    function selection() {
        count.textContent = dialog.dataset.selected.replace('%1', selected.size);
        save.disabled = !selected.size || saving;
    }

    function busy(state) {
        saving = state;
        close.disabled = search.disabled = list.inert = more.disabled = state;
        if (create) create.disabled = state;
        if (createBack) createBack.disabled = state;
        selection();
    }

    async function loadPage(filter, term, number, signal) {
        const url = new URL(dialog.dataset.listingUrl, window.location.href);
        url.searchParams.set('namespace', 'product_attributes_grid');
        url.searchParams.set('template_id', dialog.dataset.set);
        url.searchParams.set('paging[current]', number);
        url.searchParams.set('paging[pageSize]', pageSize);
        if (term) url.searchParams.set(`filters[${filter}]`, term);
        const response = await fetch(url, { ...requestOptions, headers: json, signal });
        if (!response.ok) throw new Error();
        const result = await response.json();
        if (!Array.isArray(result.items)) throw new Error();
        return result;
    }

    async function load(number = 1) {
        pending?.abort();
        const request = new AbortController();
        pending = request;
        if (number === 1) {
            attributes.clear();
            list.replaceChildren();
            message(dialog.dataset.loading);
        }
        more.hidden = true;
        const term = search.value.trim();
        try {
            const signal = AbortSignal.any([request.signal, AbortSignal.timeout(15000)]);
            const pages = await Promise.all((term ? ['frontend_label', 'attribute_code'] : ['']).map(
                filter => loadPage(filter, term, number, signal),
            ));
            if (pending !== request || !dialog.open) return;
            for (const item of pages.flatMap(result => result.items)) {
                const { attribute_id: id, attribute_code: code, frontend_label: label } = item;
                if (!/^[1-9]\d*$/.test(id) || !/^[a-z][a-z0-9_]*$/.test(code) || attributes.has(String(id))) continue;
                const node = row.content.firstElementChild.cloneNode(true);
                const checkbox = node.querySelector('[data-attribute-check]');
                checkbox.value = id;
                checkbox.checked = selected.has(String(id));
                node.querySelector('[data-attribute-label]').textContent = label || code;
                node.querySelector('[data-attribute-code]').textContent = code;
                attributes.set(String(id), code);
                list.append(node);
            }
            page = number;
            message(attributes.size ? '' : dialog.dataset.empty);
            more.hidden = !pages.some(result => Number(result.totalRecords) > page * pageSize);
        } catch {
            if (pending === request && dialog.open) message(dialog.dataset.loadError, true);
        }
    }

    function fieldCode(field) {
        return field.dataset.productFieldCode.split('.').at(-1);
    }

    function insertSection(source, freshEditor) {
        const section = source.cloneNode(true);
        section.querySelector('[data-product-section-fields]').replaceChildren();
        let next = source.nextElementSibling;
        while (next && (!next.id || !form.querySelector('#' + CSS.escape(next.id)))) next = next.nextElementSibling;
        form.insertBefore(section, next ? form.querySelector('#' + CSS.escape(next.id)) : form.querySelector('[data-product-no-results]'));
        for (const selector of ['[data-product-section-link]', '[data-product-toolbar-link]']) {
            const links = [...freshEditor.querySelectorAll(selector)];
            const index = links.findIndex(item => item.getAttribute('href') === '#' + source.id);
            const host = editor.querySelector(selector)?.parentElement;
            if (index === -1 || !host) continue;
            const following = new Set(links.slice(index + 1).map(link => link.getAttribute('href')));
            const next = [...host.querySelectorAll(selector)].find(link => following.has(link.getAttribute('href')));
            host.insertBefore(links[index].cloneNode(true), next ?? null);
        }
        return section;
    }

    async function refreshFields(codes) {
        const url = new URL(editor.dataset.productFieldsUrl || window.location.href);
        url.hash = '';
        const response = await fetch(url, { ...requestOptions, signal: AbortSignal.timeout(20000) });
        if (!response.ok) return false;
        const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
        const freshEditor = fresh.querySelector('[data-product-editor]');
        const freshForm = freshEditor?.querySelector('[data-product-form]');
        if (!freshForm) return false;
        const existing = new Set([...form.querySelectorAll('[data-product-field-code]')].map(fieldCode));
        const desired = new Set(codes.filter(code => !existing.has(code)));
        const fields = [];
        const structure = window.hyvaAdminProductStructure;
        for (const source of freshForm.querySelectorAll(structure ? '[data-product-fields]' : '[data-product-section]')) {
            const additions = [...source.querySelectorAll('[data-product-field-code]')].filter(field =>
                desired.has(fieldCode(field)) && !field.matches('[data-product-condition]')
                && !field.querySelector('[data-product-mask]'),
            );
            if (!additions.length) continue;
            // The product page's section frames: fields go into the matching card's fields (product-form.js).
            const container = structure ? structure.ensureContainer(source)
                : (form.querySelector('#' + CSS.escape(source.id)) ?? insertSection(source, freshEditor))
                    .querySelector('[data-product-section-fields]');
            if (!container) continue;
            for (const field of additions) {
                container.append(field);
                desired.delete(fieldCode(field));
                fields.push(field);
            }
        }
        structure?.syncLists(freshEditor);
        form.dispatchEvent(new CustomEvent('hyva:admin-product:fields-inserted', { bubbles: true, detail: { fields } }));
        return !desired.size;
    }

    editor.addEventListener('click', ({ target }) => {
        const trigger = target.closest('[data-product-attributes-open]');
        if (!trigger) return;
        const navigation = trigger.closest('[data-product-toolbar-navigation]');
        if (navigation) {
            navigation.open = false;
            navigation.querySelector('summary').focus({ preventScroll: true });
        }
        selected.clear();
        search.value = '';
        selection();
        dialog.showModal();
        load();
    });
    close.addEventListener('click', () => dialog.close());
    const createBusy = () => Boolean(createContent?.querySelector('[data-attribute-busy]'));
    dialog.addEventListener('cancel', event => { if (saving || createBusy()) event.preventDefault(); });
    dialog.addEventListener('close', () => {
        pending?.abort();
        clearTimeout(requestTimer);
        showList();
    });
    search.addEventListener('input', () => {
        pending?.abort();
        clearTimeout(requestTimer);
        requestTimer = setTimeout(() => load(), 200);
    });
    more.addEventListener('click', () => load(page + 1));
    list.addEventListener('change', ({ target }) => {
        if (!target.matches('[data-attribute-check]')) return;
        if (target.checked) selected.set(target.value, attributes.get(target.value));
        else selected.delete(target.value);
        selection();
    });
    save.addEventListener('click', async () => {
        if (saving || !selected.size) return;
        pending?.abort();
        clearTimeout(requestTimer);
        const params = new FormData();
        params.set('form_key', form.elements.namedItem('form_key').value);
        params.set('templateId', dialog.dataset.set);
        params.set('groupCode', dialog.dataset.groupCode);
        params.set('groupName', dialog.dataset.groupName);
        params.set('groupSortOrder', dialog.dataset.groupSortOrder);
        params.set('productId', dialog.dataset.product);
        params.set('componentJson', '1');
        selected.forEach((_, id) => params.append('attributeIds[selected][]', id));
        busy(true);
        message(dialog.dataset.saving);
        try {
            const response = await fetch(dialog.dataset.saveUrl, {
                ...requestOptions, method: 'POST', headers: json, body: params, signal: AbortSignal.timeout(20000),
            });
            const result = response.ok ? await response.json() : null;
            if (result?.error !== false) {
                message(typeof result?.message === 'string' ? result.message : dialog.dataset.saveError, true);
                return;
            }
            await apply([...selected.values()]);
        } catch {
            message(dialog.dataset.saveError, true);
        } finally {
            busy(false);
        }
    });

    async function apply(codes) {
        const removed = new Set(codes);
        for (const checkbox of list.querySelectorAll('[data-attribute-check]')) {
            if (removed.has(attributes.get(checkbox.value))) {
                attributes.delete(checkbox.value);
                checkbox.closest('li').remove();
            }
        }
        selected.clear();
        selection();
        message(dialog.dataset.loading);
        const updated = await refreshFields(codes).catch(() => false);
        if (updated) dialog.close();
        else message(dialog.dataset.refresh, true);
    }

    function showList() {
        if (!createView || createView.hidden) return;
        const previous = createContent.querySelector('#hyva-admin-product-attribute');
        if (previous) {
            previous.dispatchEvent(new CustomEvent('hyva:admin-product-attribute:unmounting', { bubbles: true }));
            previous.remove();
        }
        selectView.hidden = false;
        createView.hidden = true;
        dialog.setAttribute('aria-labelledby', 'hyva-admin-product-attributes-title');
    }

    createBack?.addEventListener('click', () => {
        if (createBusy()) return;
        showList();
        create.focus();
    });
    create?.addEventListener('click', async () => {
        busy(true);
        selectView.hidden = true;
        createView.hidden = false;
        dialog.setAttribute('aria-labelledby', 'hyva-admin-product-attribute-create-title');
        createStatus.textContent = dialog.dataset.loading;
        createStatus.hidden = false;
        createStatus.removeAttribute('data-error');
        try {
            const response = await fetch(dialog.dataset.createUrl, { ...requestOptions, signal: AbortSignal.timeout(20000) });
            const fresh = response.ok ? new DOMParser().parseFromString(await response.text(), 'text/html') : null;
            const popup = fresh?.querySelector('form#hyva-admin-product-attribute');
            const toolbar = popup?.querySelector('[data-legacy-form-toolbar]');
            const submit = toolbar?.querySelector('[data-legacy-save]');
            const status = popup?.querySelector('[data-attribute-status]');
            if (!submit || !status) throw new Error();
            popup.action = dialog.dataset.createSave;
            status.dataset.url = dialog.dataset.createValidate;
            popup.setAttribute('data-attribute-embedded', '');
            toolbar.replaceWith(submit);
            submit.classList.add('sticky', 'top-0', 'z-4', 'justify-self-end');
            createStatus.hidden = true;
            createContent.append(popup);
            popup.dispatchEvent(new CustomEvent('hyva:admin-product-attribute:mounted', { bubbles: true }));
            popup.elements.namedItem('frontend_label[0]')?.focus();
        } catch {
            createStatus.textContent = dialog.dataset.createError;
            createStatus.setAttribute('data-error', '');
        } finally {
            busy(false);
        }
    });
    dialog.addEventListener('hyva:admin-product-attribute:saved', async ({ detail: { code } }) => {
        showList();
        busy(true);
        try {
            await apply([code]);
        } finally {
            busy(false);
        }
    });
})();
