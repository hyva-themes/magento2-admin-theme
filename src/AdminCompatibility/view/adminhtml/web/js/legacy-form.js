/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    for (const form of document.querySelectorAll('form[data-legacy-form]')) {
        for (const select of form.querySelectorAll('select[data-ui-multiselect-order]')) {
            const initial = JSON.parse(select.dataset.uiMultiselectOrder);
            let changed = false;
            select.addEventListener('change', () => { changed = true; });
            form.addEventListener('reset', event => queueMicrotask(() => {
                if (!event.defaultPrevented) changed = false;
            }));
            form.addEventListener('formdata', ({ formData }) => {
                if (changed) return;
                const submitted = formData.getAll(select.name);
                if (submitted.length !== initial.length || !initial.every(value => submitted.includes(value))) return;

                formData.delete(select.name);
                for (const value of initial) formData.append(select.name, value);
            });
        }

        const save = form.querySelector('[data-legacy-save]');
        if (!save) continue;
        const toolbar = form.querySelector('[data-legacy-form-toolbar]');
        const state = form.querySelector('[data-legacy-edit-state]');
        const pane = toolbar?.closest('.ha-main');
        const deleteTrigger = form.querySelector('[data-legacy-open-delete]');
        const deleteDialog = deleteTrigger && document.getElementById(deleteTrigger.getAttribute('aria-controls'));
        const dialog = form.querySelector('[data-legacy-confirm-dialog]');
        const confirmation = dialog ? JSON.parse(form.dataset.legacyConfirmation) : null;
        let approved = false;
        let submitting = false;
        let dirty = false;

        const syncState = () => {
            if (state) state.textContent = submitting ? state.dataset.saving : (dirty ? state.dataset.unsaved : '');
        };
        const trackChange = event => {
            // The field search sits in the form; looking for a field is not an edit.
            if (event?.target instanceof Element && event.target.closest('[data-editor-sections]')) return;
            dirty = true;
            syncState();
        };
        form.addEventListener('input', trackChange);
        form.addEventListener('change', trackChange);
        form.addEventListener('reset', event => queueMicrotask(() => {
            if (event.defaultPrevented) return;
            dirty = false;
            syncState();
        }));
        pane?.addEventListener('scroll', () => toolbar.toggleAttribute('data-scrolled', pane.scrollTop > 0), { passive: true });

        const blankMessage = form.dataset.legacyRejectBlankText;
        if (blankMessage) {
            for (const control of form.querySelectorAll('input[type=text][required], textarea[required]')) {
                const validate = () => control.setCustomValidity(control.value && !control.value.trim() ? blankMessage : '');
                control.addEventListener('input', validate);
                validate();
            }
        }

        if (deleteDialog) {
            deleteTrigger.addEventListener('click', () => deleteDialog.showModal());
            deleteDialog.querySelector('[data-legacy-cancel-delete]').addEventListener('click', () => deleteDialog.close());
            const deleteButton = deleteDialog.querySelector('button[type=submit]');
            deleteDialog.querySelector('form').addEventListener('submit', event => {
                if (deleteButton.disabled) event.preventDefault();
                deleteButton.disabled = true;
            });
            window.addEventListener('pageshow', () => { deleteButton.disabled = false; });
        }
        if (dialog) {
            dialog.querySelector('[data-legacy-confirm-cancel]').addEventListener('click', () => dialog.close());
            dialog.querySelector('[data-legacy-confirm-accept]').addEventListener('click', () => {
                dialog.close();
                approved = true;
                form.requestSubmit(save);
                approved = false;
            });
        }
        form.addEventListener('submit', event => {
            if (event.defaultPrevented) return;
            if (submitting) {
                event.preventDefault();
                return;
            }
            if (confirmation && !approved) {
                const values = new FormData(form);
                const changed = Object.entries(confirmation.values).some(([name, value]) => values.has(name) && values.get(name) !== value);
                if (confirmation.always || changed) {
                    event.preventDefault();
                    if (!dialog.open) dialog.showModal();
                    return;
                }
            }
            submitting = true;
            save.disabled = true;
            syncState();
        });
        window.addEventListener('pageshow', () => {
            submitting = false;
            save.disabled = false;
            syncState();
        });
    }
})();

(() => {
    // The toolbar's More menu closes on a click elsewhere, after choosing an entry, or with Escape.
    document.addEventListener('click', event => {
        for (const menu of document.querySelectorAll('details[data-toolbar-more][open]')) {
            if (!menu.contains(event.target) || event.target.closest('[role="menuitem"]')) menu.open = false;
        }
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const menu = document.querySelector('details[data-toolbar-more][open]');
        if (!menu) return;
        menu.open = false;
        menu.querySelector('summary').focus();
    });
})();
