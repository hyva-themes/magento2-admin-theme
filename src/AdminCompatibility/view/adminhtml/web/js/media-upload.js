/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

export function bindMediaDropTarget(target, { canDrop, receive, indicator }) {
    let depth = 0;
    const carriesFiles = event => event.dataTransfer?.types.includes('Files');
    const show = active => {
        target.toggleAttribute('data-dragging', active);
        if (indicator) indicator.hidden = !active;
    };

    target.addEventListener('dragenter', event => {
        if (!carriesFiles(event) || !canDrop()) return;
        event.preventDefault();
        depth++;
        show(true);
    });
    target.addEventListener('dragover', event => {
        if (!carriesFiles(event)) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = canDrop() ? 'copy' : 'none';
    });
    target.addEventListener('dragleave', () => {
        depth = Math.max(0, depth - 1);
        if (depth === 0) show(false);
    });
    target.addEventListener('drop', event => {
        if (!carriesFiles(event)) return;
        event.preventDefault();
        depth = 0;
        show(false);
        const files = [...event.dataTransfer.files];
        if (files.length && canDrop()) receive(files);
    });
}

export function stageMediaFiles(input, files) {
    const transfer = new DataTransfer();
    const staged = input.multiple ? [...input.files, ...files] : files;
    for (const file of staged) transfer.items.add(file);
    input.files = transfer.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

export async function uploadMediaImages(files, { url, folder, formKey, limit, extensions, messages, progress }) {
    const endpoint = new URL(url, location.href);
    endpoint.searchParams.set('isAjax', '1');
    const errors = [];
    let uploaded = 0;

    for (const [index, file] of files.entries()) {
        progress(index + 1, files.length);
        const extension = file.name.includes('.') ? file.name.split('.').at(-1).toLowerCase() : '';
        let error = !extensions.includes(extension) ? messages.uploadTypeError
            : file.name.length > 90 ? messages.uploadNameError
                : limit > 0 && file.size > limit ? messages.uploadSizeError : '';
        if (!error) {
            const body = new FormData();
            body.set('form_key', formKey);
            body.set('target_folder', folder);
            body.set('image', file);
            try {
                const response = await fetch(endpoint, {
                    method: 'POST', body, mode: 'same-origin', redirect: 'error', cache: 'no-store',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: AbortSignal.timeout(60000),
                });
                const result = await response.json();
                if (response.ok && result?.success === true) {
                    uploaded++;
                } else {
                    const detail = result?.message ?? result?.error;
                    error = typeof detail === 'string' && detail ? detail : messages.uploadError;
                }
            } catch {
                error = messages.uploadError;
            }
        }
        if (error) errors.push(`${file.name} — ${error}`);
    }

    return { uploaded, errors };
}
