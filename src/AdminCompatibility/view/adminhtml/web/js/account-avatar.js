/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Profile picture on Account settings: chosen or dropped, it uploads on its own request (not with Save Account) and
 * every avatar of this admin on the page ([data-admin-avatar="<user id>"], the side menu included) follows.
 */
(() => {
    'use strict';

    const root = document.querySelector('[data-admin-avatar-upload]');
    if (!root) return;

    const script = document.currentScript;
    const input = root.querySelector('[data-admin-avatar-file]');
    const choose = root.querySelector('[data-admin-avatar-choose]');
    const remove = root.querySelector('[data-admin-avatar-remove]');
    const status = root.querySelector('[data-admin-avatar-message]');
    const formKey = root.closest('form')?.elements.namedItem('form_key')?.value || window.FORM_KEY || '';
    // The input lists the types the server accepts (WebP only where Magento's image adapter reads it).
    const types = new Set(input.accept.split(',').map(type => type.trim()).filter(Boolean));
    const maxBytes = Number(root.dataset.maxBytes);
    const selector = `[data-admin-avatar="${CSS.escape(root.dataset.userId)}"]`;
    let pending = false;
    let current = root.querySelector(`${selector} img`)?.src || null;

    function message(text = '', error = false) {
        status.textContent = text;
        status.hidden = !text;
        status.toggleAttribute('data-error', error);
    }

    function imageUrl(raw) {
        if (typeof raw !== 'string' || !raw || !URL.canParse(raw, location.origin)) return null;
        const url = new URL(raw, location.origin);
        return ['http:', 'https:', 'blob:'].includes(url.protocol) && !url.username && !url.password ? url.href : null;
    }

    // Only this card's avatar while a preview is showing; every avatar once the server has the picture.
    function paint(url, everywhere = true) {
        const avatars = everywhere ? document.querySelectorAll(selector) : root.querySelectorAll(selector);
        for (const avatar of avatars) {
            let image = avatar.querySelector('img');
            if (!url) {
                image?.remove();
                continue;
            }
            if (!image) {
                image = document.createElement('img');
                image.className = root.dataset.imageClass;
                image.alt = '';
                image.decoding = 'async';
                avatar.append(image);
            }
            image.src = url;
        }
    }

    function busy(state) {
        pending = state;
        choose.disabled = remove.disabled = state;
        root.toggleAttribute('aria-busy', state);
    }

    async function send(body) {
        body.set('form_key', formKey);
        const response = await fetch(root.dataset.url, {
            method: 'POST', body, mode: 'same-origin', redirect: 'error', cache: 'no-store',
            headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'},
            signal: AbortSignal.timeout(30000),
        });
        const result = await response.json().catch(() => null);
        if (!response.ok || !result?.ok) {
            throw new Error(typeof result?.message === 'string' && result.message ? result.message : root.dataset.saveError);
        }
        return result;
    }

    async function upload(file) {
        if (!file || pending) return;
        if (!types.has(file.type)) {
            message(root.dataset.typeError, true);
            return;
        }
        if (file.size > maxBytes) {
            message(root.dataset.sizeError, true);
            return;
        }
        const preview = URL.createObjectURL(file);
        const body = new FormData();
        body.set('action', 'upload');
        body.set('avatar', file);
        busy(true);
        paint(preview, false);
        message(root.dataset.uploading);
        try {
            const result = await send(body);
            current = imageUrl(result.url);
            paint(current);
            remove.hidden = !current;
            message(root.dataset.uploaded);
        } catch (error) {
            paint(current, false);
            message(error.message || root.dataset.saveError, true);
        } finally {
            URL.revokeObjectURL(preview);
            busy(false);
        }
    }

    choose.addEventListener('click', () => input.click());
    input.addEventListener('change', event => {
        // Not one of the account form's fields: keep it out of the form's own change handling.
        event.stopPropagation();
        const [file] = input.files;
        input.value = '';
        upload(file);
    });
    input.addEventListener('input', event => event.stopPropagation());

    remove.addEventListener('click', async () => {
        if (pending) return;
        const body = new FormData();
        body.set('action', 'remove');
        busy(true);
        message();
        try {
            await send(body);
            current = null;
            paint(null);
            remove.hidden = true;
            message(root.dataset.removed);
            choose.focus();
        } catch (error) {
            message(error.message || root.dataset.saveError, true);
        } finally {
            busy(false);
        }
    });

    import(new URL('media-upload.js', script.src).href).then(({bindMediaDropTarget}) => {
        bindMediaDropTarget(root, {
            indicator: root.querySelector('[data-media-drop-indicator]'),
            canDrop: () => !pending,
            receive(files) {
                if (files.length === 1) upload(files[0]);
                else message(root.dataset.countError, true);
            },
        });
    }).catch(() => {});
})();
