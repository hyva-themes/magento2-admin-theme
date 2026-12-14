/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The Variants table's editing dialogs (a part of product-configurations.js), each staging a change until the product
 * is saved: a variant's price and quantity, a variant's quantity per source (with sources assigned or unassigned), and
 * "Edit all", the same status, price and quantity changes for every variant at once.
 */
(() => {
    'use strict';

    const ns = window.hyvaAdminConfigurable;
    const { json } = window.hyvaAdminUtils;

    ns.table.editors = t => {
        const { widget, rows, valueEditors, sourceEditors, state: s } = t;
        const sourceDialog = widget.querySelector('[data-variation-source-dialog]');
        const valueDialog = widget.querySelector('[data-variation-values-dialog]');
        const bulkDialog = widget.querySelector('[data-variation-bulk-dialog]');
        const byId = id => rows.querySelector('[data-variation-id="' + CSS.escape(id) + '"]');
        if (sourceDialog) bindSources();
        if (valueDialog) bindValues();
        if (bulkDialog) bindBulk();

        // The quantity per source of one variant; on sites with the source picker, sources can be added and removed.
        function bindSources() {
            const controls = sourceDialog.querySelector('[data-variation-source-controls]');
            const inputTemplate = widget.querySelector('[data-variation-source-input]');
            const pickerButton = sourceDialog.querySelector('[data-variation-source-picker-open]');
            const minimum = sourceDialog.querySelector('[data-variation-source-minimum]');
            let openPicker;
            let trigger;
            let currentRow;
            let additions = [];
            let removals = new Set();

            function updateRemovalButtons() {
                if (!minimum) return;
                const last = controls.querySelectorAll('input:not(:disabled)').length === 1;
                let protectedSource = false;
                for (const button of controls.querySelectorAll('[data-variation-dismiss-source]')) {
                    button.disabled = last && (button.hasAttribute('data-saved-source') || removals.size > 0);
                    protectedSource ||= !button.hidden && button.disabled;
                }
                minimum.hidden = !protectedSource;
            }

            function sourceField(source, quantity, assigned = true) {
                const field = inputTemplate.content.firstElementChild.cloneNode(true);
                field.querySelector('[data-variation-source-label]').textContent = source.source;
                const input = field.querySelector('input');
                const code = source.source_code;
                input.dataset.sourceCode = code;
                input.dataset.savedQuantity = assigned ? source.quantity_per_source : '';
                input.value = quantity;
                if (!pickerButton) return field;

                const remove = field.querySelector('[data-variation-dismiss-source]');
                remove.toggleAttribute('data-saved-source', assigned);
                const undo = field.querySelector('[data-variation-undo-source]');
                const note = field.querySelector('[data-variation-source-removal-note]');
                function showRemoval() {
                    input.disabled = removals.has(code);
                    remove.hidden = input.disabled;
                    undo.hidden = note.hidden = !input.disabled;
                }
                remove.setAttribute('aria-label', (assigned ? remove.dataset.savedLabel : remove.dataset.label)
                    .replace('%1', () => source.source));
                undo.setAttribute('aria-label', undo.dataset.label.replace('%1', () => source.source));
                remove.addEventListener('click', () => {
                    if (assigned) {
                        removals.add(code);
                        showRemoval();
                        undo.focus();
                    } else {
                        additions = additions.filter(row => row.source_code !== code);
                        field.remove();
                        pickerButton.focus();
                    }
                    updateRemovalButtons();
                });
                undo.addEventListener('click', () => {
                    removals.delete(code);
                    showRemoval();
                    updateRemovalButtons();
                    remove.focus();
                });
                showRemoval();
                return field;
            }

            function showSources(useDraft) {
                const id = Number(currentRow.dataset.variationId);
                const pending = useDraft && s.sourceDraft?.id === id;
                additions = pending ? [...s.draftAdditions] : [];
                removals = new Set(pending ? s.sourceDraft.removals : []);
                controls.replaceChildren(
                    ...sourceEditors[id].rows.map(source => sourceField(source,
                        (pending ? s.sourceDraft.changes[source.source_code] : undefined) ?? source.quantity_per_source)),
                    ...additions.map(source => sourceField(source, source.quantity_per_source, false))
                );
                updateRemovalButtons();
                (controls.querySelector('input:not(:disabled)') ?? pickerButton)?.focus({ preventScroll: true });
            }

            pickerButton?.addEventListener('click', () => {
                openPicker ??= window.hyvaAdminInventorySourcePicker(
                    widget, json(widget, 'variantSourcePicker'), json(widget, 'variantSourcePickerLabels'), {
                        isAssigned(code) {
                            const id = Number(currentRow.dataset.variationId);
                            return sourceEditors[id].rows.some(row => row.source_code === code)
                                || additions.some(row => row.source_code === code);
                        },
                        select(results) {
                            const next = results.map(({code, name}) => ({source_code: code, source: name, quantity_per_source: 0}));
                            additions.push(...next);
                            const fields = next.map(source => sourceField(source, 0, false));
                            controls.append(...fields);
                            updateRemovalButtons();
                            fields[0]?.querySelector('input')?.focus();
                        },
                    }
                );
                openPicker();
            });

            rows.addEventListener('click', event => {
                const button = event.target.closest('[data-variation-source-edit]');
                if (!button || button.disabled || sourceDialog.open) return;
                trigger = button;
                currentRow = button.closest('[data-variation-id]');
                sourceDialog.querySelector('[data-variation-source-name]').textContent = t.rowName(currentRow);
                sourceDialog.showModal();
                showSources(true);
            });
            sourceDialog.querySelector('[data-variation-source-reset]').addEventListener('click', () => showSources(false));
            sourceDialog.querySelectorAll('[data-variation-source-cancel], [data-variation-source-dismiss]')
                .forEach(button => button.addEventListener('click', () => sourceDialog.close()));
            sourceDialog.querySelector('[data-variation-source-apply]').addEventListener('click', () => {
                const fields = [...controls.querySelectorAll('input:not(:disabled)')];
                const changed = fields.filter(input => input.dataset.savedQuantity !== ''
                    && input.valueAsNumber !== Number(input.dataset.savedQuantity));
                const assigned = fields.filter(input => input.dataset.savedQuantity === '');
                if ([...changed, ...assigned].some(input => !input.reportValidity())) return;
                const id = Number(currentRow.dataset.variationId);
                const editor = sourceEditors[id];
                const changes = Object.fromEntries(changed.map(input => [input.dataset.sourceCode, input.valueAsNumber]));
                const assignments = Object.fromEntries(assigned.map(input => [input.dataset.sourceCode, input.valueAsNumber]));
                s.sourceDraft = changed.length || assigned.length || removals.size ? { id, proof: editor.proof, changes } : null;
                if (assigned.length) s.sourceDraft.assignments = assignments;
                if (removals.size) s.sourceDraft.removals = [...removals];
                s.draftAdditions = additions.map(source => ({
                    ...source, quantity_per_source: assignments[source.source_code],
                }));
                t.showSourceQuantities(currentRow, editor.rows);
                t.syncSourceControls();
                t.changed();
                sourceDialog.close();
            });
            sourceDialog.addEventListener('close', () => {
                if (sourceDialog.open) return;
                controls.replaceChildren();
                trigger?.focus({ preventScroll: true });
            });
            ns.isolate(sourceDialog);
        }

        // One variant's price (and quantity, where the product page may change it).
        function bindValues() {
            const controls = [...valueDialog.querySelectorAll('[data-variation-value]')];
            let trigger;
            let editingId;
            rows.addEventListener('click', event => {
                const button = event.target.closest('[data-variation-values-open]');
                const row = button?.closest('[data-variation-id]');
                const original = row && valueEditors[row.dataset.variationId];
                if (!original || valueDialog.open) return;
                trigger = t.closeMenu(button);
                editingId = row.dataset.variationId;
                const pending = s.valueEdits.get(editingId);
                valueDialog.querySelector('[data-variation-values-name]').textContent = t.rowName(row);
                for (const input of controls) {
                    const name = input.dataset.variationValue;
                    input.disabled = false;
                    input.value = pending?.[name] ?? original[name];
                }
                valueDialog.showModal();
                controls[0].focus({ preventScroll: true });
            });
            valueDialog.querySelector('[data-variation-values-reset]').addEventListener('click', () => {
                for (const input of controls) input.value = valueEditors[editingId][input.dataset.variationValue];
                controls[0].focus({ preventScroll: true });
            });
            valueDialog.querySelector('[data-variation-values-apply]').addEventListener('click', () => {
                if (controls.some(input => !input.reportValidity())) return;
                const original = valueEditors[editingId];
                const pending = Object.fromEntries(controls.filter(input => Number(original[input.dataset.variationValue]) !== input.valueAsNumber)
                    .map(input => [input.dataset.variationValue, input.value]));
                stageValues(editingId, pending);
                t.paintValues(byId(editingId));
                t.changed();
                valueDialog.close();
            });
            valueDialog.querySelectorAll('[data-variation-values-close], [data-variation-values-dismiss]')
                .forEach(button => button.addEventListener('click', () => valueDialog.close()));
            valueDialog.addEventListener('close', () => {
                if (valueDialog.open) return;
                for (const input of controls) input.disabled = true;
                trigger?.focus({ preventScroll: true });
            });
            ns.isolate(valueDialog);
        }

        function stageValues(id, pending) {
            if (Object.keys(pending).length) s.valueEdits.set(id, pending);
            else s.valueEdits.delete(id);
        }

        // The rows whose price and quantity this page may change ("Edit price" shown).
        function valueRows() {
            return t.editableRows().filter(row => valueEditors[row.dataset.variationId]
                && row.querySelector('[data-variation-values-open]')?.hidden === false);
        }

        // "Edit all": the same staged status and price or quantity edits as each row's own controls, for every linked
        // variation at once. Rows the configuration editor changed keep their values; Magento's Save applies the rest.
        function bindBulk() {
            const { bulkOpen, summary } = t;
            const fields = [...bulkDialog.querySelectorAll('[data-variation-bulk]')];
            const description = bulkDialog.querySelector('[data-variation-bulk-description]');
            const skipped = bulkDialog.querySelector('[data-variation-bulk-skipped]');
            const apply = bulkDialog.querySelector('[data-variation-bulk-apply]');
            const close = () => bulkDialog.close();

            bulkOpen.addEventListener('click', () => {
                const count = t.editableRows().length;
                if (!count || bulkDialog.open) return;
                const unchanged = fields.some(field => field.dataset.variationBulk !== 'status') ? count - valueRows().length : 0;
                description.textContent = description.dataset.label.replace('%1', count);
                skipped.textContent = skipped.dataset.label.replace('%1', unchanged);
                skipped.hidden = !unchanged;
                for (const field of fields) {
                    field.value = '';
                    field.removeAttribute('aria-invalid');
                }
                bulkDialog.showModal();
                fields[0].focus({ preventScroll: true });
            });
            bulkDialog.querySelectorAll('[data-variation-bulk-close]').forEach(button => button.addEventListener('click', close));
            apply.addEventListener('click', () => {
                if (fields.some(field => !field.reportValidity())) return;
                const values = Object.fromEntries(fields.filter(field => field.value !== '')
                    .map(field => [field.dataset.variationBulk, field.value]));
                if (!Object.keys(values).length) {
                    close();
                    return;
                }
                const { status, ...amounts } = values;
                if (Object.keys(amounts).length) {
                    for (const row of valueRows()) {
                        const id = row.dataset.variationId;
                        const original = valueEditors[id];
                        const pending = { ...s.valueEdits.get(id) };
                        for (const [name, value] of Object.entries(amounts)) {
                            if (!Object.hasOwn(original, name)) continue;
                            if (Number(original[name]) === Number(value)) delete pending[name];
                            else pending[name] = value;
                        }
                        stageValues(id, pending);
                        t.paintValues(row);
                    }
                }
                if (status) {
                    for (const row of t.editableRows()) {
                        if (row.dataset.variationStatus === status) s.statuses.delete(row.dataset.variationId);
                        else s.statuses.set(row.dataset.variationId, Number(status));
                    }
                }
                t.refreshRows();
                summary.textContent = bulkDialog.dataset.applied.replace('%1', t.editableRows().length);
                summary.hidden = false;
                close();
            });
            bulkDialog.addEventListener('close', () => bulkOpen.focus({ preventScroll: true }));
            ns.isolate(bulkDialog, 'input', () => apply.click());
        }
    };
})();
