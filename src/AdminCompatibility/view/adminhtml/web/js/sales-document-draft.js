/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    // Binds a new-document form: the full page's, or the one the order page loads into its dialog (order-actions.js
    // calls window.hyvaAdminSalesDraft.bind(form) and sends `hyva:admin-sales-draft:reset` when a save it sent failed).
    function bind(form) {
        if (form.dataset.salesDraftBound !== undefined) return;
        form.dataset.salesDraftBound = '';
        const amounts = [...form.querySelectorAll('[data-draft-amount]')];
        const submits = [...form.querySelectorAll('[data-draft-submit]')];
        const update = form.querySelector('[data-draft-update]');
        const error = form.querySelector('[data-draft-error]');
        const status = form.querySelector('[data-draft-status]');
        const totalList = form.querySelector('[data-draft-totals-list]');
        const totalTemplate = form.querySelector('[data-draft-total-template]');
        const taxTemplate = form.querySelector('[data-draft-tax-template]');
        const email = form.querySelector('[data-draft-email]');
        const notify = form.querySelector('[data-draft-notify]');
        const ship = form.querySelector('[data-draft-ship]');
        const tracking = form.querySelector('[data-draft-tracking]');
        const tracks = form.querySelector('[data-draft-tracks]');
        const addTrack = form.querySelector('[data-draft-add-track]');
        const trackTemplate = form.querySelector('[data-draft-track-template]');
        const shipment = form.dataset.salesDraft === 'shipment';
        const label = form.querySelector('[data-draft-package-label]');
        const quantities = [...form.querySelectorAll('[data-draft-qty]')];
        let shippingRow = 0;
        let busy = false;
        let submitted = false;
        let packagingSubmitted = false;
        let needsPreview = form.hasAttribute('data-draft-needs-preview');
        let canSubmit = submits.some(button => !button.disabled);

        function message(node, text) {
            node.textContent = text;
            node.hidden = !text;
        }

        const dirty = () => !!update && (needsPreview || amounts.some(field => field.value !== field.defaultValue));
        const canSend = () => canSubmit && (!shipment || (
            quantities.every(field => field.validity.valid)
            && quantities.some(field => (field.type !== 'checkbox' || field.checked) && Number(field.value) > 0)
        ));
        const sync = () => {
            if (update) {
                update.disabled = busy || submitted || !dirty() || amounts.some(field => !field.validity.valid);
            }
            // A refund to store credit is offline only, as Magento's form and save controller require.
            const offlineOnly = [...form.querySelectorAll('[data-draft-offline-only]')].some(field => field.checked);
            for (const button of submits) {
                button.disabled = busy || submitted || !canSend() || dirty()
                    || (offlineOnly && button.name === 'creditmemo[do_offline]' && button.value === '0');
            }
        };
        // Declared refund controls enable their amount field while their checkbox is checked.
        const syncControls = () => {
            for (const toggle of form.querySelectorAll('[data-draft-enables]')) {
                const target = form.querySelector(`#${CSS.escape(toggle.dataset.draftEnables)}`);
                if (target) target.disabled = !toggle.checked;
            }
        };
        const syncRelated = () => {
            if (email && !shipment) notify.disabled = !email.checked;
            if (tracking && ship) tracking.disabled = tracking.hidden = !ship.checked;
        };

        function renderTotals(totals) {
            totalList.replaceChildren(...totals.map(({ label, value, strong, details = [] }) => {
                const row = totalTemplate.content.firstElementChild.cloneNode(true);
                row.toggleAttribute('data-strong', Boolean(strong));
                row.querySelector('[data-total-label]').textContent = label;
                row.querySelector('[data-total-value]').textContent = value;
                if (details.length) {
                    const tax = row.querySelector('[data-totals-tax]');
                    tax.hidden = false;
                    tax.querySelector('dl').append(...details.map(detail => {
                        const breakdown = taxTemplate.content.firstElementChild.cloneNode(true);
                        breakdown.querySelector('dt').textContent = detail.label;
                        breakdown.querySelector('dd').textContent = detail.value;
                        return breakdown;
                    }));
                }
                return row;
            }));
        }

        function renderPreview(data) {
            const rows = new Map(data.items.map(row => [String(row.orderItemId), row]));
            for (const element of form.querySelectorAll('[data-draft-item]')) {
                const row = rows.get(element.dataset.draftItem);
                const qty = element.querySelector('[data-draft-qty]');
                const displayQty = element.querySelector('[data-draft-qty-display]');
                if (qty) qty.value = qty.defaultValue = row?.qty || '0';
                if (displayQty) displayQty.textContent = row?.qty || '0';
                for (const cell of element.querySelectorAll('[data-draft-cell]')) {
                    cell.textContent = row?.[cell.dataset.draftCell] ?? '—';
                }
            }
            for (const [key, field] of Object.entries(data.adjustments)) {
                const control = form.elements.namedItem(`creditmemo[${key}]`);
                if (control) control.value = control.defaultValue = field.value;
            }
            for (const element of form.querySelectorAll('[data-draft-control]')) {
                element.innerHTML = data.controls?.[element.dataset.draftControl] ?? '';
            }
            syncControls();
            renderTotals(data.totals);
            form.dispatchEvent(new CustomEvent('hyva:admin-sales-draft-preview', { detail: data }));
            needsPreview = false;
            canSubmit = data.canSubmit === true;
        }

        for (const amount of shipment ? quantities : amounts) {
            amount.addEventListener('input', () => {
                message(status, dirty() ? form.dataset.previewRequired : '');
                message(error, '');
                sync();
            });
        }
        email?.addEventListener('change', syncRelated);
        form.addEventListener('change', ({ target }) => {
            if (!target.matches('[data-draft-enables], [data-draft-offline-only]')) return;
            syncControls();
            sync();
        });
        ship?.addEventListener('change', syncRelated);
        // A carrier other than Custom Value names the track; the dialog's first row shows Title only for Custom Value.
        function wireTrackingRow(row) {
            const carrier = row.querySelector('select');
            const title = row.querySelector('[data-track-name="title"]');
            const titleField = row.querySelector('[data-track-title-field]');
            carrier.addEventListener('change', () => {
                title.value = carrier.value === 'custom' ? '' : carrier.selectedOptions[0].label;
                if (titleField) titleField.hidden = carrier.value !== 'custom';
            });
            return carrier;
        }
        function addTrackingRow(values = {}) {
            const row = trackTemplate.content.firstElementChild.cloneNode(true);
            const index = ++shippingRow;
            for (const field of row.querySelectorAll('[data-track-name]')) {
                const name = field.dataset.trackName;
                field.name = `tracking[${index}][${name}]`;
                if (Object.hasOwn(values, name)) field.value = values[name];
            }
            const carrier = wireTrackingRow(row);
            row.querySelector('[data-draft-remove-track]').addEventListener('click', () => {
                row.remove();
                addTrack.focus();
            });
            tracks.append(row);
            return carrier;
        }
        if (tracking) {
            // Rows the server printed (the dialog's first row) keep their numbers; added rows follow them.
            for (const row of tracks.querySelectorAll(':scope > [data-draft-track]')) {
                wireTrackingRow(row);
                shippingRow++;
            }
            // An optional row left without a number sends nothing, as when no tracking was added.
            form.addEventListener('formdata', ({ formData }) => {
                for (const row of tracks.querySelectorAll(':scope > [data-draft-track-optional]')) {
                    if (row.querySelector('[data-track-name="number"]').value.trim() !== '') continue;
                    for (const field of row.querySelectorAll('[name]')) formData.delete(field.name);
                }
            });
            JSON.parse(tracking.dataset.initialTracks).forEach(addTrackingRow);
            addTrack.addEventListener('click', () => addTrackingRow().focus());
        }

        update?.addEventListener('click', async () => {
            if (busy || !dirty()) return;
            const data = new URLSearchParams(new FormData(form));
            const requested = amounts.map(field => field.value);
            busy = true;
            form.setAttribute('aria-busy', 'true');
            sync();
            message(error, '');
            try {
                // A refused preview answers `error` with its message, whatever the status.
                const result = await window.hyvaAdminUtils.post(form.dataset.previewUrl, data, {
                    timeout: 0, headers: { 'X-Hyva-Admin-Document': 'preview' },
                }).catch(failure => {
                    if (failure.body?.error) return failure.body;
                    throw failure;
                });
                if (result.error) {
                    message(error, result.message || form.dataset.previewError);
                    return;
                }
                if (amounts.some((field, index) => field.value !== requested[index])) return;
                renderPreview(result);
                message(status, form.dataset.previewSuccess);
                form.querySelector('[data-order-totals] h2')?.focus({ preventScroll: true });
            } catch {
                message(error, form.dataset.previewError);
            } finally {
                busy = false;
                form.removeAttribute('aria-busy');
                sync();
            }
        });

        form.addEventListener('submit', event => {
            if (event.defaultPrevented) return;
            if (busy || submitted || !canSend() || dirty()) {
                event.preventDefault();
                if (dirty() && !busy) message(status, form.dataset.previewRequired);
                return;
            }
            if (label?.checked) {
                event.preventDefault();
                form.dispatchEvent(new CustomEvent('hyva:admin-shipment:pack', { detail: { trigger: event.submitter } }));
                return;
            }
            submitted = true;
            // Keep the clicked refund button enabled through form serialization.
            for (const button of submits) button.setAttribute('aria-disabled', 'true');
        });
        form.addEventListener('hyva:admin-shipment:package-error', ({ detail }) => message(error, detail));
        form.addEventListener('hyva:admin-shipment:package-submitted', () => {
            packagingSubmitted = submitted = true;
            sync();
        });
        const reset = () => {
            submitted = packagingSubmitted;
            for (const button of submits) button.removeAttribute('aria-disabled');
            sync();
        };
        addEventListener('pageshow', reset);
        form.addEventListener('hyva:admin-sales-draft:reset', reset);
        syncRelated();
        syncControls();
        if (needsPreview) message(status, form.dataset.previewRequired);
        sync();
    }

    window.hyvaAdminSalesDraft = { bind };
    document.querySelectorAll('[data-sales-draft]').forEach(bind);
})();
