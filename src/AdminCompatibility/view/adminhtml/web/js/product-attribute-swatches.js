/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(initialize => {
    initialize(document.getElementById('hyva-admin-product-attribute'));
    document.addEventListener('hyva:admin-product-attribute:mounted', ({ target }) => initialize(target));
})(form => {
    'use strict';

    if (!form) return;

    const colorPattern = /^#(?:[a-f\d]{3}|[a-f\d]{6})$/i;
    const imagePattern = /^\/(?!\/)[^?#]*\.(?:jpe?g|gif|png|webp|avif)$/i;
    const uploads = new WeakMap();

    function render(swatch, syncHex = true) {
        const value = swatch.querySelector('[data-swatch-value]').value;
        const preview = swatch.querySelector('[data-swatch-preview]');
        const image = swatch.querySelector('[data-swatch-image]');
        const color = colorPattern.test(value) ? value : '';
        preview.style.backgroundColor = color;
        image.hidden = !imagePattern.test(value);
        if (image.hidden) image.removeAttribute('src');
        else image.setAttribute('src', swatch.dataset.mediaUrl + value);
        const picker = swatch.querySelector('[data-swatch-color]');
        if (picker) {
            picker.value = color.length === 4 ? '#' + [...color.slice(1)].map(char => char.repeat(2)).join('') : color || '#000000';
            if (syncHex) swatch.querySelector('[data-swatch-hex]').value = color;
            swatch.querySelector('[data-swatch-clear]').disabled = !value && !uploads.has(swatch);
        }
    }

    function announce(swatch, message = '', error = false) {
        const status = swatch.querySelector('[data-swatch-status]');
        status.textContent = message;
        status.hidden = !message;
        status.toggleAttribute('data-error', error);
    }

    function finishUpload(swatch) {
        uploads.get(swatch)?.abort();
        uploads.delete(swatch);
        swatch.removeAttribute('data-swatch-uploading');
        const button = swatch.querySelector('[data-swatch-upload]');
        if (button) button.disabled = false;
    }

    function updateValue(swatch, value, syncHex = true) {
        finishUpload(swatch);
        announce(swatch);
        swatch.querySelector('[data-swatch-value]').value = value;
        render(swatch, syncHex);
    }

    form.querySelectorAll('[data-visual-swatch]').forEach(swatch => render(swatch));

    form.addEventListener('click', event => {
        const swatch = event.target.closest('[data-visual-swatch]');
        if (!swatch) return;
        if (event.target.closest('[data-swatch-upload]')) swatch.querySelector('[data-swatch-file]').click();
        else if (event.target.closest('[data-swatch-clear]')) updateValue(swatch, '');
    });

    form.addEventListener('input', event => {
        const swatch = event.target.closest('[data-visual-swatch]');
        if (!swatch) return;
        if (event.target.matches('[data-swatch-color]')) {
            updateValue(swatch, event.target.value);
        } else if (event.target.matches('[data-swatch-hex]')) {
            const value = event.target.value;
            if (colorPattern.test(value) || (!value && swatch.querySelector('[data-swatch-value]').value.startsWith('#'))) {
                updateValue(swatch, value, false);
            }
        }
    });

    form.addEventListener('change', async event => {
        const fileInput = event.target;
        if (!fileInput.matches('[data-swatch-file]') || !fileInput.files.length) return;
        const swatch = fileInput.closest('[data-visual-swatch]');
        const upload = new AbortController();
        const data = new FormData();
        data.set('form_key', form.elements.namedItem('form_key').value);
        data.set('datafile', fileInput.files[0]);
        fileInput.value = '';
        uploads.set(swatch, upload);
        swatch.setAttribute('data-swatch-uploading', '');
        swatch.querySelector('[data-swatch-upload]').disabled = true;
        swatch.querySelector('[data-swatch-clear]').disabled = false;
        announce(swatch, swatch.dataset.uploadingLabel);

        try {
            const response = await fetch(swatch.dataset.uploadUrl, {
                method: 'POST',
                body: data,
                headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'},
                mode: 'same-origin',
                redirect: 'error',
                signal: AbortSignal.any([upload.signal, AbortSignal.timeout(30000)]),
            });
            const result = response.ok ? await response.json() : null;
            if (uploads.get(swatch) !== upload) return;
            if (!imagePattern.test(result?.file_path ?? '')) {
                finishUpload(swatch);
                render(swatch);
                announce(swatch, result?.error || swatch.dataset.uploadError, true);
                return;
            }
            updateValue(swatch, result.file_path);
        } catch {
            if (uploads.get(swatch) !== upload) return;
            finishUpload(swatch);
            render(swatch);
            announce(swatch, swatch.dataset.uploadError, true);
        }
    });
});
