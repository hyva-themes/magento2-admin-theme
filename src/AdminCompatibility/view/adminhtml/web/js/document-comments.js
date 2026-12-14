/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const { get, post } = window.hyvaAdminUtils;
    const documentView = document.querySelector('[data-sales-document]');
    const status = documentView?.querySelector('[data-document-comment-status]');
    if (!status) return;

    const add = documentView.querySelector('[data-document-comment-form]');
    const dialog = documentView.querySelector('[data-document-comment-dialog]');
    const edit = dialog?.querySelector('form');
    const editSelector = '[data-document-comment-edit]';
    const listSelector = '[data-document-comment-list]';
    let trigger;
    let saving = false;
    let uncertain = false;

    function parse(html) {
        const fragment = document.createElement('template');
        fragment.innerHTML = html;
        return fragment.content;
    }

    // Magento's own comments block carries inline styles, which the page's Content Security Policy reports as
    // blocked as soon as any parser reads them; it is only checked for its marker, so it is read as text.
    function hasMarker(html, marker) {
        const id = marker.replace(/^#/, '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        return new RegExp(`\\sid\\s*=\\s*["']?${id}["'\\s>]`).test(html);
    }

    function updateControls() {
        for (const form of [add, edit]) {
            if (!form) continue;
            if (saving) form.setAttribute('aria-busy', 'true');
            else form.removeAttribute('aria-busy');
            form.querySelector('[type="submit"]').disabled = saving || uncertain;
        }
        for (const button of documentView.querySelectorAll(editSelector)) {
            button.disabled = saving || uncertain;
        }
    }

    async function refreshList() {
        const replacement = parse(await get(location.href, null, { as: 'text', ajax: false })).querySelector('[data-sales-document]');
        const list = replacement?.querySelector(listSelector);
        if (!list || replacement.dataset.salesDocument !== documentView.dataset.salesDocument
            || replacement.dataset.salesDocumentId !== documentView.dataset.salesDocumentId
            || list.querySelector('script, iframe, object, embed')) throw new Error();

        documentView.querySelector(listSelector).replaceWith(list);
    }

    updateControls();
    documentView.addEventListener('click', event => {
        if (event.target.closest('[data-document-comment-cancel]')) {
            if (!saving) dialog.close();
            return;
        }
        const button = event.target.closest(editSelector);
        if (!button || !edit || saving || uncertain) return;
        trigger = button;
        edit.elements.namedItem('comment[comment_id]').value = button.dataset.documentCommentEdit;
        edit.elements.namedItem('comment[comment]').value = button.dataset.documentCommentText;
        edit.querySelector('[data-document-comment-error]').hidden = true;
        dialog.showModal();
    });
    dialog?.addEventListener('cancel', event => {
        if (saving) event.preventDefault();
    });
    dialog?.addEventListener('close', () => trigger?.focus({ preventScroll: true }));

    documentView.addEventListener('submit', async event => {
        const form = event.target;
        if (form !== add && form !== edit) return;
        event.preventDefault();
        if (saving || uncertain || (form === edit && !dialog.open)) return;

        const data = new URLSearchParams(new FormData(form));
        const error = form.querySelector('[data-document-comment-error]');
        let saved = false;
        saving = true;
        error.hidden = status.hidden = true;
        updateControls();
        try {
            const response = await post(form.action, data, { as: 'response', timeout: 0 });
            if (!response.ok) throw new Error();
            if (response.headers.get('Content-Type')?.includes('application/json')) {
                const result = await response.json();
                if (!result.error || typeof result.message !== 'string') throw new Error();
                error.textContent = result.message;
                error.hidden = false;
                return;
            }
            // Magento answers with its refreshed comments block: sales documents print #comments_block.
            const marker = documentView.dataset.documentCommentMarker || '#comments_block';
            if (!hasMarker(await response.text(), marker)) throw new Error();
            await refreshList();
            form.reset();
            if (form === edit) dialog.close();
            status.textContent = status.dataset.saved;
            status.hidden = false;
            saved = true;
        } catch {
            uncertain = true;
            error.textContent = status.dataset.uncertain;
            error.hidden = false;
        } finally {
            saving = false;
            updateControls();
            if (saved) {
                const focus = form === add ? form.elements.namedItem('comment[comment]')
                    : documentView.querySelector(`[data-document-comment-edit="${CSS.escape(trigger.dataset.documentCommentEdit)}"]`);
                focus?.focus({ preventScroll: true });
            }
        }
    });
})();
