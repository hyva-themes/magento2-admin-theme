/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('#hyva-admin-newsletter-template, #hyva-admin-email-template');
    if (!form) return;

    const content = form.elements.namedItem('text') ?? form.elements.namedItem('template_text');
    const styles = form.elements.namedItem('styles') ?? form.elements.namedItem('template_styles');
    const change = form.elements.namedItem('_change_type_flag');
    const copy = form.elements.namedItem('_save_as_flag');
    const code = form.elements.namedItem('code');
    const preview = document.querySelector('[data-newsletter-preview-form]');
    const previewButton = form.querySelector('[data-newsletter-preview]');
    const convert = form.querySelector('[data-newsletter-convert]');
    const restore = form.querySelector('[data-newsletter-restore]');
    const convertDialog = document.getElementById('hyva-newsletter-convert');
    const copyButton = form.querySelector('[data-newsletter-copy]');
    const copyDialog = document.getElementById('hyva-newsletter-copy');
    const alternate = form.querySelector('[data-template-alternate-source]');
    const mode = alternate ? form.elements.namedItem(alternate.dataset.toggleName) : null;
    const source = content.closest('[data-newsletter-source]');
    const stylesheet = styles?.closest('[data-newsletter-source]');
    const requireContent = content.required;
    let originalSource = null;

    function updateMode() {
        const useAlternate = Boolean(mode?.checked);
        source.hidden = useAlternate;
        content.required = requireContent && !useAlternate;
        if (stylesheet) stylesheet.hidden = useAlternate || Boolean(change.value);
        if (alternate) alternate.hidden = !useAlternate;
        if (convert && restore && stylesheet) {
            convert.hidden = useAlternate || Boolean(change.value);
            restore.hidden = useAlternate || originalSource === null;
        }
        previewButton.hidden = useAlternate && !alternate?.dataset.previewUrl;
        form.dispatchEvent(new Event('hyva:admin-newsletter:mode'));
    }

    previewButton.addEventListener('click', () => {
        if (mode?.checked && alternate?.dataset.previewUrl) {
            window.open(alternate.dataset.previewUrl, '_blank', 'noopener');
            return;
        }
        preview.elements.namedItem('type').value = change.value ? preview.dataset.textType : preview.dataset.templateType;
        preview.elements.namedItem('text').value = content.value;
        preview.elements.namedItem('styles').value = change.value ? '' : (styles?.value ?? '');
        preview.requestSubmit();
    });
    if (convert && restore && stylesheet) {
        convert.addEventListener('click', () => {
            convertDialog.returnValue = '';
            convertDialog.showModal();
        });
        convertDialog.addEventListener('close', () => {
            if (convertDialog.returnValue !== 'convert') return;
            originalSource = content.value;
            content.value = originalSource
                .replace(/<script[^>]*>[\s\S]*?<\/script\s*>/gi, '')
                .replace(/<style[^>]*>[\s\S]*?<\/style\s*>/gi, '')
                .replace(/<\/?[A-Za-z](?:[^>"']|"[^"]*"|'[^']*')*>/g, '');
            change.value = '1';
            updateMode();
            restore.focus();
        });
        restore.addEventListener('click', () => {
            content.value = originalSource;
            originalSource = null;
            change.value = '';
            updateMode();
            convert.focus();
        });
    }
    form.addEventListener('hyva:email-template-loaded', () => {
        originalSource = null;
        updateMode();
    });
    if (copyButton && copyDialog) {
        copyButton.hidden = false;
        copyButton.addEventListener('click', () => {
            copyDialog.returnValue = '';
            copyDialog.showModal();
        });
        copyDialog.addEventListener('close', () => {
            if (copyDialog.returnValue !== 'copy') return;
            code.value = copyDialog.querySelector('input').value;
            if (!form.reportValidity()) return;
            copy.value = '1';
            form.requestSubmit(form.querySelector('[data-legacy-save]'));
        });
    }
    mode?.addEventListener('change', updateMode);
    updateMode();
})();
