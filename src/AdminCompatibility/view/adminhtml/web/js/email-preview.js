/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const preview = document.querySelector('[data-email-preview], [data-newsletter-preview]');
    if (!preview) return;

    const form = preview.querySelector('#preview_form');
    const frame = preview.querySelector('#preview_iframe');
    const status = preview.querySelector('[data-email-preview-status], [data-newsletter-preview-status]');
    if (!form || !frame || !status) return;
    frame.addEventListener('load', () => {
        if (frame.contentDocument?.URL !== 'about:blank') status.hidden = true;
    });
    form.target = frame.name;
    HTMLFormElement.prototype.submit.call(form);

    const scope = preview.querySelector('[data-newsletter-preview-scope]');
    if (!scope) return;
    const original = scope.value;
    const confirm = preview.querySelector('[data-newsletter-preview-confirm]');
    scope.addEventListener('change', () => {
        if (scope.value === original) return;
        if (!confirm) {
            window.location.assign(scope.value);
            return;
        }
        requestAnimationFrame(() => {
            confirm.returnValue = '';
            confirm.showModal();
        });
    });
    confirm?.addEventListener('close', () => {
        if (confirm.returnValue === 'continue') {
            window.location.assign(scope.value);
            return;
        }
        scope.value = original;
        scope.dispatchEvent(new Event('change', { bubbles: true }));
        scope.focus();
    });
})();
