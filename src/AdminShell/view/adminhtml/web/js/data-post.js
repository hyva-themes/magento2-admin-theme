/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// Magento marks links that must POST with data-post='{"action": url, "data": {...}}' (mage/dataPost), for example
// "Generate new code pool here" in a Gift Card Accounts notice. The original page handles them with RequireJS; native
// pages submit the same form here: the action, its fields and the form key, after any confirmation Magento asks for.
(() => {
    const formKey = document.currentScript?.dataset.formKey ?? '';

    // On window, after page scripts that handle their own data-post links on the document (and cancel the click).
    window.addEventListener('click', event => {
        const link = event.target instanceof Element ? event.target.closest('a[data-post]') : null;
        if (!link || event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        let post;
        try {
            post = JSON.parse(link.dataset.post);
        } catch {
            return;
        }
        let action;
        try {
            action = new URL(post?.action, location.href);
        } catch {
            return;
        }
        const data = post.data && typeof post.data === 'object' && !Array.isArray(post.data) ? { ...post.data } : null;
        if (action.origin !== location.origin || !['http:', 'https:'].includes(action.protocol) || !data || !formKey) return;
        event.preventDefault();

        const confirmation = data.confirmation;
        const message = data.confirmationMessage;
        delete data.confirmation;
        delete data.confirmationMessage;
        if (confirmation && !window.confirm(typeof message === 'string' && message ? message : link.textContent.trim())) return;

        const form = document.createElement('form');
        form.method = 'post';
        form.action = action.href;
        form.hidden = true;
        for (const [name, value] of Object.entries({ ...data, form_key: formKey })) {
            if (value === null || typeof value === 'object') continue;
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = String(value);
            form.append(input);
        }
        document.body.append(form);
        form.submit();
    });
})();
