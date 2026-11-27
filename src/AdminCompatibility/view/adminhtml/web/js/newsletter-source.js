/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const content = document.querySelector('[data-newsletter-source="text"] textarea');
    const form = content?.form;
    if (!form) return;

    const widget = form.querySelector('[data-newsletter-widget]');
    const widgets = document.getElementById('hyva-admin-inline-widget');
    const variable = form.querySelector('[data-newsletter-variable]');
    const variables = document.getElementById('ha-newsletter-variables');
    const media = form.querySelector('[data-newsletter-media]');
    const mediaDialog = document.getElementById('ha-newsletter-media');
    const mediaError = form.querySelector('[data-newsletter-media-error]');
    if (!widget && !variable && !media) return;

    const script = document.currentScript.src;
    const formKey = form.elements.namedItem('form_key').value;
    const alternate = form.querySelector('[data-template-alternate-source]');
    const mode = alternate ? form.elements.namedItem(alternate.dataset.toggleName) : null;
    const change = form.elements.namedItem('_change_type_flag');
    let openMedia;
    let insertImage;
    let variablesReady = false;

    function updateMode() {
        const html = !mode?.checked && !change?.value && !content.disabled;
        if (widget) widget.hidden = !html || !widgets;
        if (variable) variable.hidden = !html || !variablesReady;
        if (media) media.hidden = !html || !mediaDialog;
        if (mediaError) mediaError.hidden = true;
    }

    function editorInsertion(trigger) {
        const { selectionStart, selectionEnd } = content;
        const value = content.value;
        return markup => {
            if (trigger.hidden || content.value !== value || content.disabled) return false;
            content.setRangeText(markup, selectionStart, selectionEnd, 'end');
            content.dispatchEvent(new Event('input', { bubbles: true }));
            return true;
        };
    }

    function focusSource() {
        content.focus({ preventScroll: true });
    }

    widget?.addEventListener('click', () => {
        widgets?.dispatchEvent(new CustomEvent('hyva:admin-rich-text:open-widget', {
            cancelable: true,
            detail: {
                formKey,
                insert: editorInsertion(widget),
                focus: focusSource,
                trigger: widget,
            },
        }));
    });

    if (variable && variables) {
        import(new URL('variable-picker.js', script).href).then(({ bindVariablePicker }) => {
            let insertVariable;
            bindVariablePicker(variable, variables, {
                available() {
                    if (variable.hidden || content.disabled) return false;
                    insertVariable = editorInsertion(variable);
                    return true;
                },
                insert: markup => insertVariable(markup),
                focus: focusSource,
            });
            variablesReady = true;
            updateMode();
        }).catch(() => { variable.hidden = true; });
    }

    media?.addEventListener('click', async () => {
        if (!mediaDialog || media.disabled) return;
        insertImage = editorInsertion(media);
        media.disabled = true;
        if (mediaError) mediaError.hidden = true;
        try {
            const { createMediaPicker, isImageMarkup } = await import(new URL('media-picker.js', script).href);
            openMedia ??= createMediaPicker(mediaDialog, {
                formKey,
                selectImage: markup => isImageMarkup(markup) && insertImage(markup),
                afterSelect: focusSource,
            });
            media.disabled = false;
            if (!media.hidden) {
                media.focus({ preventScroll: true });
                openMedia();
            }
        } catch {
            if (mediaError) mediaError.hidden = false;
        } finally {
            media.disabled = false;
        }
    });

    form.addEventListener('hyva:admin-newsletter:mode', updateMode);
    updateMode();
})();
