/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-cms-form]');
    if (!form) return;

    const editor = form.closest('[data-cms-editor]');
    const toolbar = editor.querySelector('[data-cms-toolbar]');
    const save = toolbar.querySelector('[data-cms-save]');
    const submitButtons = toolbar.querySelectorAll('[data-cms-save], [data-cms-save-option]');
    const options = toolbar.querySelector('[data-cms-save-options]');
    const optionsToggle = options?.querySelector('summary');
    const deleteTrigger = toolbar.querySelector('[data-cms-delete]');
    const deleteDialog = deleteTrigger && document.getElementById(deleteTrigger.getAttribute('aria-controls'));
    const deleteButton = deleteDialog?.querySelector('button[type=submit]');
    const dirty = toolbar.querySelector('[data-cms-dirty]');
    const error = toolbar.querySelector('[data-cms-error]');
    const state = toolbar.querySelector('[data-cms-state]');
    const enabled = form.querySelector('input[type=checkbox][name=is_active]');
    const content = form.querySelector('[data-rich-source][name=content]');
    const original = content?.value;
    const block = form.hasAttribute('data-cms-block');
    const duplicateFields = JSON.parse(form.dataset.duplicateFields || '{}');
    const dates = Object.entries(JSON.parse(form.dataset.dates));
    const dateFormatter = new Intl.DateTimeFormat(form.dataset.dateLocale, {
        dateStyle: 'short', timeZone: 'UTC', calendar: 'gregory'
    });
    const yearFormatter = new Intl.NumberFormat(form.dataset.dateLocale, { useGrouping: false });
    let submitting = false;
    let prepared = false;
    let edited = Boolean(dirty.textContent.trim());

    function updateStatus() {
        dirty.textContent = submitting ? dirty.dataset.saving : (edited ? dirty.dataset.message : '');
    }

    function setSubmitting(value, submitter = null) {
        submitting = value;
        editor.toggleAttribute('data-cms-submitting', value);
        updateStatus();
        submitButtons.forEach(button => { button.disabled = value && button !== submitter; });
        if (deleteTrigger) deleteTrigger.disabled = value;
        if (deleteButton) deleteButton.disabled = value;
        if (options) {
            if (value) {
                optionsToggle.setAttribute('aria-disabled', 'true');
                options.open = false;
            } else {
                optionsToggle.removeAttribute('aria-disabled');
            }
        }
    }

    if (state && enabled) {
        enabled.addEventListener('change', () => {
            state.dataset.gridTone = enabled.checked ? 'success' : 'neutral';
            state.textContent = enabled.checked ? state.dataset.enabled : state.dataset.disabled;
        });
    }

    if (deleteDialog) {
        deleteTrigger.addEventListener('click', () => deleteDialog.showModal());
        deleteDialog.querySelector('[data-cms-delete-cancel]').addEventListener('click', () => deleteDialog.close());
        deleteDialog.addEventListener('close', () => {
            if (!submitting) deleteTrigger.focus({ preventScroll: true });
        });
        deleteDialog.querySelector('form').addEventListener('submit', event => {
            if (submitting) {
                event.preventDefault();
                return;
            }
            setSubmitting(true);
        });
    }

    if (options) {
        document.addEventListener('click', ({ target }) => {
            if (options.open && !options.contains(target)) options.open = false;
        });
        optionsToggle.addEventListener('click', event => {
            if (submitting) event.preventDefault();
        });
        options.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || !options.open) return;
            options.open = false;
            optionsToggle.focus({ preventScroll: true });
            event.stopPropagation();
        });
        form.addEventListener('invalid', () => { options.open = false; }, true);
    }

    const { cmsEditorField, cmsPreviewField } = form.dataset;
    const liveview = cmsEditorField
        && form.querySelector(`input[type="checkbox"][name="${CSS.escape(cmsEditorField)}"]`);
    const preview = cmsPreviewField ? form.elements.namedItem(cmsPreviewField) : null;
    if (liveview) {
        const updateEditor = () => {
            form.querySelectorAll('[data-cms-stock-editor]').forEach(field => {
                field.hidden = liveview.checked;
                if (field instanceof HTMLFieldSetElement) field.disabled = liveview.checked;
            });
            form.querySelectorAll('[data-cms-external-editor]').forEach(field => { field.hidden = !liveview.checked; });
            if (preview) {
                preview.disabled = !liveview.checked;
                preview.setCustomValidity(!preview.value || /^[a-z0-9_/-]+(.html)?$/.test(preview.value)
                    ? '' : form.dataset.invalidPreview);
            }
        };
        liveview.addEventListener('change', updateEditor);
        preview?.addEventListener('input', updateEditor);
        updateEditor();
    }

    const validateWhitespace = input => input.setCustomValidity(
        input.value.trim() === input.value ? '' : form.dataset.invalidWhitespace
    );
    for (const input of form.querySelectorAll('[data-product-no-marginal-whitespace]')) {
        input.addEventListener('input', () => validateWhitespace(input));
        validateWhitespace(input);
    }

    for (const [name, start] of dates) {
        if (!start) continue;
        const end = form.elements.namedItem(name);
        const from = form.elements.namedItem(start);
        if (end?.type === 'date' && from) {
            const min = () => { end.min = from.value; };
            from.addEventListener('input', min);
            min();
        }
    }

    const warnBeforeLeaving = event => {
        if (!submitting) event.preventDefault();
    };
    function setEdited(value) {
        edited = value;
        editor.toggleAttribute('data-cms-edited', value);
        updateStatus();
        if (edited) window.addEventListener('beforeunload', warnBeforeLeaving);
        else window.removeEventListener('beforeunload', warnBeforeLeaving);
    }
    setEdited(edited);
    const markEdited = () => {
        if (!edited) setEdited(true);
    };
    form.addEventListener('input', markEdited);
    form.addEventListener('change', markEdited);
    toolbar.querySelector('[data-cms-reset]')?.addEventListener('click', event => {
        if (!event.defaultPrevented && event.button === 0 && !event.altKey && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
            setEdited(false);
        }
    });
    form.addEventListener('formdata', event => {
        if (event.formData.get('back') === 'duplicate') {
            for (const [name, value] of Object.entries(duplicateFields)) {
                if (!event.formData.has(name)) event.formData.set(name, value);
            }
        } else if (block && !event.formData.has('content') && Object.hasOwn(duplicateFields, 'content')) {
            event.formData.set('content', duplicateFields.content);
        } else if (!block && form.dataset.creating !== '1' && form.dataset.contentDraft !== '1' && content?.value === original) {
            event.formData.delete('content');
        }
        for (const [name] of dates) {
            const value = event.formData.get(name);
            if (!value) continue;
            const date = new Date(value + 'T00:00:00Z');
            const localized = dateFormatter.formatToParts(date).map(part =>
                part.type === 'year' ? yearFormatter.format(date.getUTCFullYear()) : part.value
            ).join('');
            event.formData.set(name, localized);
        }
    });
    form.addEventListener('submit', async event => {
        if (submitting) {
            event.preventDefault();
            return;
        }
        if (content && !content.matches(':disabled') && content.value !== original && form.dataset.pageBuilder !== '1'
            && /<[^>]+\sdata-content-type\s*=/i.test(content.value)) {
            event.preventDefault();
            content.setCustomValidity(form.dataset.invalidContent);
            content.reportValidity();
            content.setCustomValidity('');
            return;
        }
        const submitter = event.submitter;
        if (!submitter) {
            event.preventDefault();
            form.requestSubmit(save);
            return;
        }
        const pending = [];
        if (!prepared) {
            form.dispatchEvent(new CustomEvent('hyva:admin-cms:prepare-save', {
                detail: {
                    duplicate: submitter.value === 'duplicate',
                    waitUntil: promise => pending.push(promise),
                },
            }));
        }
        setSubmitting(true, submitter);
        error.hidden = true;
        if (!pending.length) return;

        event.preventDefault();
        try {
            await Promise.all(pending);
            setSubmitting(false);
            prepared = true;
            form.requestSubmit(submitter);
        } catch (failure) {
            error.textContent = failure.message;
            error.hidden = false;
            error.focus();
        } finally {
            prepared = false;
            if (!error.hidden) setSubmitting(false);
        }
    });
    window.addEventListener('pageshow', () => setSubmitting(false));
})();
