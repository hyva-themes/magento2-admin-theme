/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-design-configuration]');
    if (!form) return;

    const script = document.currentScript.src;
    const dialog = document.querySelector('#design-config-media-gallery[data-media-picker]');
    const formKey = form.elements.namedItem('form_key').value;
    const request = {mode: 'same-origin', redirect: 'error', headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'}};
    const extension = name => name.split('.').at(-1).toLowerCase();
    let uploads = 0;
    function url(value) {
        if (typeof value !== 'string' || !value || !URL.canParse(value, window.location.origin)) return null;
        const address = new URL(value, window.location.origin);
        return ['http:', 'https:'].includes(address.protocol) && !address.username && !address.password ? address : null;
    }
    function message(element, text = '', error = false) {
        element.textContent = text;
        element.hidden = !text;
        element.toggleAttribute('data-error', error);
    }
    async function post(address, data) {
        data.set('form_key', formKey);
        const response = await fetch(address, {...request, method: 'POST', body: data, signal: AbortSignal.timeout(30000)});
        if (!response.ok) throw new Error();
        return response.json();
    }

    function gallery() {
        if (!dialog) return null;
        const bundle = new URL('media-picker.js', script).href;
        let field;
        let selected;
        let open;
        return async (target, callback) => {
            field = target;
            selected = callback;
            open ??= (await import(bundle)).createMediaPicker(dialog, {
                formKey,
                pathStore: () => field.store,
                acceptAsset: path => field.extensions.includes(extension(path)),
                selectImage(content, path) {
                    const base = url(field.mediaUrl);
                    const image = url(content);
                    if (!base || !image || typeof content !== 'string' || !content.startsWith('/') || content.startsWith('//')
                        || !image.pathname.startsWith(base.pathname) || image.search || image.hash) return false;
                    const name = path.split('/').at(-1);
                    selected({name, file: name, url: new URL(image.pathname, base.origin).href});
                    return true;
                },
            });
            open();
        };
    }
    const openGallery = gallery();

    for (const field of form.querySelectorAll('[data-design-image]')) {
        const config = JSON.parse(field.dataset.designImage);
        const file = field.querySelector('[data-design-image-file]');
        const upload = field.querySelector('[data-design-image-upload]');
        const browse = field.querySelector('[data-design-image-browse]');
        const remove = field.querySelector('[data-design-image-remove]');
        const reset = field.querySelector('[data-design-image-reset]');
        if (!remove) continue;
        const payload = field.querySelector('[data-design-image-payload]');
        const preview = field.querySelector('[data-design-image-preview]');
        const thumbnail = field.querySelector('[data-design-image-thumbnail]');
        const filename = field.querySelector('[data-design-image-name]');
        const empty = field.querySelector('[data-design-image-empty]');
        const status = field.querySelector('[data-design-image-status]');
        config.extensions = config.extensions.map(ext => ext.toLowerCase());
        function update(image) {
            const picture = url(image?.url);
            preview.hidden = !picture;
            empty.hidden = Boolean(picture);
            if (picture) thumbnail.src = picture.href;
            else thumbnail.removeAttribute('src');
            filename.textContent = image?.name || '';
            remove.hidden = !image;
            if (reset) reset.hidden = JSON.stringify(image) === JSON.stringify(config.default);
            payload.replaceChildren(...Object.entries(image || {}).map(([key, value]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = config.name + '[0][' + key + ']';
                input.value = typeof value === 'boolean' ? Number(value) : value;
                return input;
            }));
            message(status);
        }
        upload?.addEventListener('click', () => file.click());
        file?.addEventListener('change', async () => {
            const [image] = file.files;
            file.value = '';
            if (!image) return;
            if (!config.extensions.includes(extension(image.name))) return message(status, field.dataset.fileTypeError, true);
            if (image.size > config.maxSize) return message(status, field.dataset.fileSizeError, true);
            const body = new FormData();
            body.set(config.name, image);
            body.set('param_name', config.name);
            uploads++;
            const buttons = [upload, browse, remove, reset].filter(Boolean);
            buttons.forEach(button => { button.disabled = true; });
            message(status, field.dataset.uploading);
            try {
                const result = await post(config.uploadUrl, body);
                if (result?.error || typeof result?.file !== 'string' || !result.file
                    || !url(result.url)?.pathname.includes('/tmp/design/file/')) throw new Error(result?.error);
                update({name: result.file.split('/').at(-1), file: result.file, url: result.url});
            } catch (error) {
                message(status, error.message || field.dataset.uploadError, true);
            } finally {
                buttons.forEach(button => { button.disabled = false; });
                uploads--;
            }
        });
        browse?.addEventListener('click', () => openGallery?.(config, update)?.catch(() => message(status, field.dataset.uploadError, true)));
        remove.addEventListener('click', () => { update(null); (upload || browse || reset)?.focus(); });
        reset?.addEventListener('click', () => { update(config.default); (upload || browse || remove)?.focus(); });
    }

    form.addEventListener('submit', event => {
        const status = form.querySelector('[data-design-pending]');
        status.hidden = !uploads;
        if (uploads) {
            event.preventDefault();
            status.focus();
        }
    }, true);
})();
