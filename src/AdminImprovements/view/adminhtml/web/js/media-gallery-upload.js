/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/* The upload panel inside the gallery's upload dialog: one row per file with a thumbnail, size, progress and its
   own error with Retry; an overall ring and count; Cancel stops what is left. It posts each file to the gallery's
   own upload endpoint, one after another, with the same checks as before (type, name length, size limit). When
   everything arrives the ring fills, turns green and resolves into a drawn check (the dialog's
   data-gallery-upload-state="complete"). Reduced motion (the Appearance setting or the system's) keeps every state
   visible without movement. */

const sizeFormat = new Intl.NumberFormat(undefined, { maximumFractionDigits: 1 });

function formatSize(bytes) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${sizeFormat.format(bytes / 1024)} KB`;
    return `${sizeFormat.format(bytes / 1024 / 1024)} MB`;
}

// Thumbnails are drawn small on a canvas and kept as data URLs: the admin's image policy allows data:, not blob:.
async function thumbnail(file) {
    if (!file.type.startsWith('image/') || file.size > 25 * 1024 * 1024 || !window.createImageBitmap) return null;
    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, 96 / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(bitmap.width * scale));
        canvas.height = Math.max(1, Math.round(bitmap.height * scale));
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close?.();
        return canvas.toDataURL('image/png');
    } catch {
        return null;
    }
}

export function createUploadPanel(dialog, { url, formKey, limit, extensions, messages }) {
    const input = dialog.querySelector('input[type="file"][name="image"]');
    const list = dialog.querySelector('[data-gallery-upload-files]');
    const template = dialog.querySelector('template[data-gallery-upload-row]');
    const summary = dialog.querySelector('[data-gallery-upload-summary]');
    const ring = summary?.querySelector('[data-gallery-upload-ring]');
    const summaryText = summary?.querySelector('[data-gallery-upload-summary-text]');
    const submit = dialog.querySelector('[data-gallery-submit]');
    const picker = dialog.querySelector('[data-gallery-upload-drop]');
    const endpoint = new URL(url, location.href);
    endpoint.searchParams.set('isAjax', '1');
    let entries = [];
    let running = null;

    // The finishing touch once every file arrived: the check draws in, then the ring gives a small pulse. The end
    // state comes from the stylesheet, so nothing depends on these animations finishing.
    function celebrate() {
        const motion = window.hyvaAdminMotion;
        if (!summary || (motion ? motion.reduced() : matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
        const style = getComputedStyle(summary);
        const time = (name, fallback) => parseFloat(style.getPropertyValue(name)) || fallback;
        const base = time('--duration-base', 180);
        const slow = time('--duration-slow', 280);
        const easing = style.getPropertyValue('--ease-out').trim() || 'ease-out';
        const check = summary.querySelector('.ha-gallery-upload-check');
        // The ring's own fill transition runs first; the check follows once it is full.
        check?.animate([{ opacity: 0, transform: 'scale(0.6)' }, { opacity: 1, transform: 'none' }],
            { duration: slow, delay: base, easing: style.getPropertyValue('--ease-spring').trim() || easing, fill: 'backwards' });
        check?.querySelector('path')?.animate([
            { strokeDasharray: 24, strokeDashoffset: 24 },
            { strokeDasharray: 24, strokeDashoffset: 0 },
        ], { duration: slow, delay: base, easing, fill: 'backwards' });
        ring?.parentElement.animate([
            { transform: 'scale(1)' }, { transform: 'scale(0.88)', offset: 0.3 }, { transform: 'scale(1.08)', offset: 0.65 },
            { transform: 'scale(1)' },
        ], { duration: time('--duration-mark', 460), delay: base, easing });
    }

    function validate(file) {
        const extension = file.name.includes('.') ? file.name.split('.').at(-1).toLowerCase() : '';
        if (!extensions.includes(extension)) return messages.uploadTypeError;
        if (file.name.length > 90) return messages.uploadNameError;
        if (limit > 0 && file.size > limit) return messages.uploadSizeError;
        return '';
    }

    function render(entry) {
        const { row, state, error } = entry;
        row.dataset.state = state;
        row.querySelector('[data-upload-status]').textContent = {
            queued: messages.uploadQueued,
            uploading: messages.uploadSending,
            done: messages.uploadDone,
            error,
            canceled: messages.uploadCanceled,
        }[state] ?? '';
        const progress = row.querySelector('progress');
        progress.value = state === 'done' ? 100 : Math.round((entry.loaded / Math.max(1, entry.file.size)) * 100);
        progress.hidden = state !== 'uploading' && state !== 'done';
        row.querySelector('[data-upload-retry]').hidden = !(state === 'error' && entry.retryable || state === 'canceled');
        row.querySelector('[data-upload-remove]').hidden = Boolean(running) || state === 'done' || state === 'uploading';
    }

    function updateSummary() {
        const pending = entries.filter(entry => entry.state === 'queued');
        const active = running?.entries ?? [];
        const total = active.reduce((sum, entry) => sum + entry.file.size, 0);
        const loaded = active.reduce((sum, entry) => sum + (entry.state === 'done' ? entry.file.size : entry.loaded), 0);
        const done = active.filter(entry => entry.state === 'done').length;
        if (summary) {
            summary.hidden = !running && !entries.some(entry => entry.state === 'done');
            ring?.style.setProperty('--upload-progress', String(total ? Math.round((loaded / total) * 100) : 0));
            if (summaryText && running) {
                summaryText.textContent = messages.uploadProgress.replace('%1', Math.min(done + 1, active.length)).replace('%2', active.length);
            }
        }
        if (!running) {
            submit.disabled = !pending.length;
            submit.textContent = pending.length > 1
                ? messages.uploadSubmitMany.replace('%1', pending.length)
                : messages.uploadSubmit;
        }
        list.hidden = !entries.length;
        if (picker) picker.toggleAttribute('data-compact', entries.length > 0);
    }

    function syncInput() {
        const transfer = new DataTransfer();
        for (const entry of entries) {
            if (entry.state === 'queued') transfer.items.add(entry.file);
        }
        input.files = transfer.files;
    }

    function add(files) {
        for (const file of files) {
            if (entries.some(({ file: known }) => known === file
                || (known.name === file.name && known.size === file.size && known.lastModified === file.lastModified))) continue;
            const row = template.content.firstElementChild.cloneNode(true);
            const entry = { file, row, loaded: 0, state: 'queued', error: '', retryable: true };
            const problem = validate(file);
            if (problem) Object.assign(entry, { state: 'error', error: problem, retryable: false });
            row.querySelector('[data-upload-name]').textContent = file.name;
            row.querySelector('[data-upload-size]').textContent = formatSize(file.size);
            row.querySelector('[data-upload-remove]').addEventListener('click', () => {
                if (running) return;
                entries = entries.filter(item => item !== entry);
                row.remove();
                syncInput();
                updateSummary();
                (list.querySelector('[data-upload-remove]:not([hidden])') ?? input).focus({ preventScroll: true });
            });
            row.querySelector('[data-upload-retry]').addEventListener('click', () => {
                if (running) return;
                entry.state = 'queued';
                entry.loaded = 0;
                render(entry);
                updateSummary();
                submit.focus({ preventScroll: true });
            });
            thumbnail(file).then(source => {
                if (!source) return;
                const image = row.querySelector('img');
                image.src = source;
                image.hidden = false;
                row.querySelector('[data-upload-placeholder]').hidden = true;
            });
            entries.push(entry);
            list.append(row);
            render(entry);
        }
        syncInput();
        updateSummary();
    }

    function send(entry, folder, formKeyValue) {
        return new Promise(resolve => {
            const request = new XMLHttpRequest();
            entry.request = request;
            request.open('POST', endpoint.href);
            request.responseType = 'json';
            request.timeout = 120000;
            request.setRequestHeader('Accept', 'application/json');
            request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            request.upload.addEventListener('progress', event => {
                if (!event.lengthComputable) return;
                entry.loaded = Math.min(entry.file.size, (event.loaded / event.total) * entry.file.size);
                render(entry);
                updateSummary();
            });
            request.addEventListener('load', () => {
                const result = request.response;
                const detail = result?.message ?? result?.error;
                resolve(request.status >= 200 && request.status < 300 && result?.success === true
                    ? ''
                    : (typeof detail === 'string' && detail ? detail : messages.uploadError));
            });
            request.addEventListener('error', () => resolve(messages.uploadError));
            request.addEventListener('timeout', () => resolve(messages.uploadError));
            request.addEventListener('abort', () => resolve(null));
            const body = new FormData();
            body.set('form_key', formKeyValue);
            body.set('target_folder', folder);
            body.set('image', entry.file);
            request.send(body);
        });
    }

    return {
        add,
        get pending() {
            return entries.filter(entry => entry.state === 'queued').length;
        },
        get running() {
            return Boolean(running);
        },
        get uploaded() {
            return entries.filter(entry => entry.state === 'done').length;
        },
        reset() {
            running?.cancel();
            running = null;
            entries = [];
            list.replaceChildren();
            delete dialog.dataset.galleryUploadState;
            if (summaryText) summaryText.textContent = '';
            syncInput();
            updateSummary();
        },
        cancel() {
            running?.cancel();
        },
        async start(folder) {
            if (running || endpoint.origin !== location.origin) return null;
            const batch = entries.filter(entry => entry.state === 'queued');
            if (!batch.length) return null;
            let canceled = false;
            running = {
                entries: batch,
                cancel() {
                    canceled = true;
                    batch.forEach(entry => entry.request?.abort());
                },
            };
            delete dialog.dataset.galleryUploadState;
            batch.forEach(render);
            updateSummary();
            for (const entry of batch) {
                if (canceled) {
                    entry.state = 'canceled';
                    render(entry);
                    continue;
                }
                entry.state = 'uploading';
                entry.loaded = 0;
                render(entry);
                updateSummary();
                const error = await send(entry, folder, formKey);
                entry.request = undefined;
                if (error === null) {
                    entry.state = 'canceled';
                } else if (error) {
                    Object.assign(entry, { state: 'error', error, retryable: true });
                } else {
                    entry.state = 'done';
                }
                render(entry);
                updateSummary();
            }
            const result = {
                uploaded: batch.filter(entry => entry.state === 'done').length,
                failed: batch.filter(entry => entry.state === 'error').length,
                canceled: batch.filter(entry => entry.state === 'canceled').length,
            };
            running = null;
            entries.forEach(render);
            updateSummary();
            if (result.uploaded && !result.failed && !result.canceled) {
                ring?.style.setProperty('--upload-progress', '100');
                if (summaryText) summaryText.textContent = messages.uploadComplete.replace('%1', result.uploaded);
                dialog.dataset.galleryUploadState = 'complete';
                celebrate();
            } else if (summaryText) {
                summaryText.textContent = messages.uploadPartial.replace('%1', result.uploaded).replace('%2', result.failed + result.canceled);
            }
            return result;
        },
    };
}
