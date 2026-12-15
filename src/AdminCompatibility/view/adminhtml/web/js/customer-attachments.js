/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    window.hyvaAdminCustomerAttachments = form => {
        const uploads = new Set();
        for (const attachment of form.querySelectorAll('[data-customer-attachment]')) {
            const input = attachment.querySelector('[data-attachment-input]');
            const value = attachment.querySelector('[data-attachment-value]');
            const current = attachment.querySelector('[data-attachment-current]');
            const link = attachment.querySelector('[data-attachment-link]');
            const remove = attachment.querySelector('[data-attachment-remove]');
            const status = attachment.querySelector('[data-attachment-status]');
            const { attachmentName: name, uploadUrl, attachmentViewPath } = attachment.dataset;
            const extensions = attachment.dataset.attachmentExtensions.split(' ').filter(Boolean);
            const setStatus = (text, error = false) => {
                status.textContent = text;
                status.toggleAttribute('data-error', error);
            };
            const display = (file = '', label = '', url = '') => {
                value.name = file ? `${name}[0][file]` : name;
                value.value = file;
                current.hidden = !file;
                link.textContent = label;
                if (url) link.href = url;
                else link.removeAttribute('href');
                input.required = !file && attachment.hasAttribute('data-attachment-required');
            };

            remove.addEventListener('click', () => {
                display();
                setStatus('');
                input.focus();
            });
            input.addEventListener('change', async () => {
                const file = input.files[0];
                if (!file) return;
                input.value = '';
                if (file.size > Number(attachment.dataset.attachmentLimit)) {
                    setStatus(attachment.dataset.attachmentSizeError, true);
                    return;
                }
                if (extensions.length && !extensions.includes(file.name.split('.').pop().toLowerCase())) {
                    setStatus(attachment.dataset.attachmentTypeError, true);
                    return;
                }

                const data = new FormData();
                data.append('form_key', form.elements.namedItem('form_key').value);
                data.append('param_name', name);
                data.append('isAjax', 'true');
                data.append(name, file);
                uploads.add(input);
                input.disabled = remove.disabled = true;
                setStatus(attachment.dataset.attachmentUploading);
                try {
                    let ok = true;
                    const result = await window.hyvaAdminUtils.post(uploadUrl, data, { timeout: 0 }).catch(failure => {
                        if (!failure.response) throw failure;
                        ok = failure.response.ok;
                        return failure.body;
                    });
                    if (typeof result.error === 'string' && result.error) {
                        setStatus(result.error.replace(/<\/?br\s*\/?>/gi, ' '), true);
                        return;
                    }
                    const url = new URL(result.url);
                    if (!ok || typeof result.file !== 'string' || !/^\/?[a-z0-9_.-]+$/i.test(result.file)
                        || result.file.includes('..')
                        || typeof result.name !== 'string' || result.name !== result.file.replace(/^\//, '')
                        || url.origin !== window.location.origin || !url.pathname.startsWith(attachmentViewPath)) {
                        throw new Error('Customer attachment upload failed');
                    }
                    display(result.file, result.name, url.href);
                    setStatus(attachment.dataset.attachmentUploaded);
                } catch {
                    setStatus(attachment.dataset.attachmentUploadError, true);
                } finally {
                    uploads.delete(input);
                    input.disabled = remove.disabled = false;
                }
            });
        }

        return () => uploads.size > 0;
    };
})();
