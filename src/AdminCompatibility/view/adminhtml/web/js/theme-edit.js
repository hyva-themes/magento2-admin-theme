/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-virtual-theme] form[data-legacy-form]');
    if (!form) return;

    async function uploadFile(endpoint, name, file) {
        const url = new URL(endpoint, window.location.href);
        if (url.origin !== window.location.origin) throw new Error();
        const data = new FormData();
        data.set(name, file);
        data.set('form_key', form.elements.namedItem('form_key').value);
        data.set('isAjax', 'true');
        const response = await fetch(url, {
            method: 'POST', body: data, redirect: 'error',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok) throw new Error();
        return response.json();
    }

    function show(status, message) {
        status.textContent = message;
        status.hidden = !message;
    }

    function bindCss(css) {
        const field = css.querySelector('textarea');
        const input = css.querySelector('[data-theme-css-file]');
        const upload = css.querySelector('[data-theme-css-upload]');
        const status = css.querySelector('[data-theme-css-status]');
        let uploading = false;

        input.addEventListener('change', () => {
            upload.disabled = uploading || !input.files.length;
            show(status, '');
        });

        upload.addEventListener('click', async () => {
            const file = input.files[0];
            if (uploading || !file) return;
            const original = field.value;
            uploading = input.disabled = upload.disabled = true;
            show(status, css.dataset.uploading);

            try {
                const result = await uploadFile(css.dataset.uploadUrl, 'css_file_uploader', file);
                if (result.error === false && typeof result.content === 'string') {
                    if (field.value === original) {
                        field.value = result.content;
                        input.value = '';
                        show(status, css.dataset.loaded);
                    } else {
                        show(status, css.dataset.edited);
                    }
                } else {
                    show(status, typeof result.message === 'string' && result.message || css.dataset.uploadError);
                }
            } catch {
                show(status, css.dataset.uploadError);
            } finally {
                input.disabled = uploading = false;
                upload.disabled = !input.files.length;
            }
        });
    }

    function bindJavaScript(section) {
        const input = section.querySelector('[data-theme-js-file]');
        const upload = section.querySelector('[data-theme-js-upload]');
        const list = section.querySelector('[data-theme-js-list]');
        const template = section.querySelector('[data-theme-js-template]');
        const status = section.querySelector('[data-theme-js-status]');
        const empty = section.querySelector('[data-theme-js-empty]');
        let dragging;
        let uploading = false;
        let unconfirmed = false;

        function refreshOrder() {
            const rows = [...list.children];
            empty.hidden = !!rows.length;
            rows.forEach((row, index) => {
                row.querySelector('[data-theme-js-move="up"]').disabled = index === 0;
                row.querySelector('[data-theme-js-move="down"]').disabled = index === rows.length - 1;
            });
        }

        function updateFiles(files) {
            if (!Array.isArray(files)) throw new Error();
            const seen = new Set();
            for (const file of files) {
                const id = String(file?.id);
                if (!/^[1-9][0-9]*$/.test(id) || typeof file.name !== 'string' || !file.name
                    || !/^[0-9]+$/.test(String(file.temporary)) || seen.has(id)
                ) {
                    throw new Error();
                }
                seen.add(id);
            }
            const rows = new Map([...list.children].map(row => [row.dataset.themeJsRow, row]));
            for (const [id, row] of rows) {
                if (!seen.has(id)) row.remove();
            }
            for (const file of files) {
                const id = String(file.id);
                const existing = rows.get(id);
                const row = existing ?? template.content.firstElementChild.cloneNode(true);
                row.dataset.themeJsRow = id;
                row.querySelector('[data-theme-js-name]').textContent = file.name;
                row.querySelector('[data-theme-js-order]').name = 'js_order[' + id + ']';
                row.querySelector('[data-theme-js-temporary]').value = file.temporary;
                row.querySelector('[name="js_removed_files[]"]').value = id;
                if (!existing) list.append(row);
            }
            refreshOrder();
        }

        input.addEventListener('change', () => {
            upload.disabled = uploading || unconfirmed || !input.files.length;
            if (!unconfirmed) show(status, '');
        });
        upload.addEventListener('click', async () => {
            const files = [...input.files];
            if (uploading || unconfirmed || !files.length) return;
            uploading = input.disabled = upload.disabled = true;
            show(status, section.dataset.uploading);
            let error = '';
            try {
                for (const file of files) {
                    const result = await uploadFile(section.dataset.uploadUrl, 'js_files_uploader', file);
                    if (result.error === false) {
                        updateFiles(result.files);
                    } else if (typeof result.message === 'string' && result.message) {
                        error ||= result.message;
                    } else {
                        throw new Error();
                    }
                }
                show(status, error || section.dataset.loaded);
            } catch {
                unconfirmed = true;
                show(status, section.dataset.uploadError);
            } finally {
                input.value = '';
                uploading = false;
                input.disabled = unconfirmed;
            }
        });
        form.addEventListener('submit', event => {
            if (uploading) event.preventDefault();
        }, true);

        list.addEventListener('click', event => {
            const button = event.target.closest('[data-theme-js-move]');
            if (!button || button.disabled) return;
            const row = button.closest('[data-theme-js-row]');
            if (button.dataset.themeJsMove === 'up') {
                row.previousElementSibling.before(row);
            } else {
                row.nextElementSibling.after(row);
            }
            refreshOrder();
            if (button.disabled) row.querySelector('[data-theme-js-move]:enabled')?.focus();
            else button.focus();
            show(status, section.dataset.orderChanged);
        });
        list.addEventListener('dragstart', event => {
            if (!event.target.closest('[data-theme-js-drag]')) return;
            dragging = event.target.closest('[data-theme-js-row]');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', dragging.dataset.themeJsRow);
        });
        list.addEventListener('dragover', event => {
            if (dragging) event.preventDefault();
        });
        list.addEventListener('drop', event => {
            const row = event.target.closest('[data-theme-js-row]');
            if (!dragging || !row || dragging === row) return;
            event.preventDefault();
            const bounds = row.getBoundingClientRect();
            if (event.clientY < bounds.top + bounds.height / 2) row.before(dragging);
            else row.after(dragging);
            refreshOrder();
            show(status, section.dataset.orderChanged);
        });
        list.addEventListener('dragend', () => { dragging = null; });
        refreshOrder();
    }

    const css = form.querySelector('[data-theme-css]');
    if (css) bindCss(css);
    const javascript = form.querySelector('[data-theme-js]');
    if (javascript) bindJavaScript(javascript);
})();
