/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    function bindSessionSize(row, widget) {
        const input = row.querySelector('[data-config-input]');
        const dialog = row.querySelector('[data-session-size-warning]');
        let approved = input.value;
        let submitter;

        function review() {
            if (input.disabled || !/^\d+$/.test(input.value) || Number(input.value) >= widget.minimum
                || input.value === approved) {
                return false;
            }
            if (!dialog.open) dialog.showModal();
            return true;
        }

        input.addEventListener('change', () => review());
        input.form.addEventListener('submit', event => {
            if (!review()) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            submitter = event.submitter;
        }, true);

        function cancel() {
            submitter = undefined;
            input.value = String(widget.minimum);
            input.dispatchEvent(new Event('change', { bubbles: true }));
            dialog.close();
            input.focus({ preventScroll: true });
        }
        dialog.addEventListener('cancel', event => {
            event.preventDefault();
            cancel();
        });
        dialog.querySelector('[data-session-size-cancel]').addEventListener('click', cancel);
        dialog.querySelector('[data-session-size-accept]').addEventListener('click', () => {
            approved = input.value;
            dialog.close();
            if (submitter !== undefined) {
                const button = submitter;
                submitter = undefined;
                input.form.requestSubmit(button || undefined);
            } else {
                input.focus({ preventScroll: true });
            }
        });
    }

    function bindMediaStorage(row, widget) {
        const button = row.querySelector('[data-config-media-sync]');
        const status = row.querySelector('[data-config-media-status]');
        const storage = document.getElementById(widget.storageId);
        const database = document.getElementById(widget.databaseId);
        const form = button.form;
        const formKey = form.elements.namedItem('form_key');
        const startUrl = new URL(widget.startUrl, document.baseURI);
        const statusUrl = new URL(widget.statusUrl, document.baseURI);
        if (!storage || !database || !formKey || startUrl.origin !== location.origin || statusUrl.origin !== location.origin) {
            return;
        }

        let timer;
        let reading = false;
        let posting = false;
        let running = false;
        let verifying;
        let lastVerified;

        function selection() {
            const connection = storage.value === widget.databaseType ? database.value : '';
            return {
                storage: storage.value,
                connection,
                valid: storage.value === widget.databaseType ? connection !== '' : storage.value !== '',
                key: storage.value + ':' + connection,
            };
        }

        const original = selection().key;
        const locked = storage.hasAttribute('data-config-locked');
        const root = form.closest('.ha-config');

        function updateControls() {
            const selected = selection();
            const busy = running || posting;
            if (storage.hasAttribute('data-config-unavailable') !== busy) {
                for (const control of [storage, database]) {
                    control.toggleAttribute('data-config-unavailable', busy);
                    if (busy) control.disabled = true;
                }
                root.dispatchEvent(new CustomEvent('hyva-admin-config-field-state'));
            }
            button.disabled = locked || busy || !selected.valid || selected.key === original || selected.key === lastVerified;
            button.setAttribute('aria-busy', String(busy));
        }

        function schedule(delay) {
            clearTimeout(timer);
            timer = setTimeout(inspect, delay);
        }

        async function inspect() {
            if (reading) {
                schedule(250);
                return;
            }
            reading = true;
            const selected = selection();
            const url = new URL(statusUrl);
            url.searchParams.set('storage', selected.storage);
            url.searchParams.set('connection', selected.connection);
            try {
                const response = await fetch(url, {
                    cache: 'no-store',
                    credentials: 'same-origin',
                    redirect: 'error',
                    headers: { Accept: 'application/json', 'X-Hyva-Media-Storage': 'status' },
                });
                if (!response.ok) throw new Error('Media status unavailable');
                const result = await response.json();
                running = Number(result.state) === widget.runningState;
                if (running || posting) {
                    status.textContent = result.message || widget.running;
                    return;
                }
                if (selected.key !== selection().key) {
                    schedule(0);
                    return;
                }

                const verified = response.headers.get('X-Hyva-Media-Storage') === 'synchronized';
                lastVerified = verified ? selected.key : null;
                if (verified && selected.key !== original) {
                    status.textContent = widget.complete;
                } else if (verifying === selected.key) {
                    status.textContent = widget.failure;
                }
                verifying = undefined;
            } catch {
                if (verifying && !posting) status.textContent = widget.failure;
                running = false;
            } finally {
                reading = false;
                updateControls();
                if (posting || running) schedule(1500);
            }
        }

        function changeTarget() {
            status.textContent = '';
            verifying = undefined;
            updateControls();
            schedule(0);
        }

        for (const control of [storage, database]) {
            control.addEventListener('change', changeTarget);
        }
        button.addEventListener('click', async () => {
            const selected = selection();
            if (button.disabled || !window.confirm(widget.confirm)) return;
            posting = true;
            verifying = selected.key;
            status.textContent = widget.running;
            updateControls();
            schedule(1000);
            try {
                const response = await fetch(startUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    redirect: 'error',
                    body: new URLSearchParams({
                        storage: selected.storage,
                        connection: selected.connection,
                        form_key: formKey.value,
                    }),
                });
                if (!response.ok || (await response.text()).trim() !== '') throw new Error('Media sync failed');
            } catch {
                status.textContent = widget.failure;
            } finally {
                posting = false;
                schedule(0);
            }
        });

        form.addEventListener('submit', event => {
            const selected = selection();
            if (!posting && !running && (selected.key === original || (selected.valid && selected.key === lastVerified))) {
                return;
            }
            event.preventDefault();
            event.stopImmediatePropagation();
            status.textContent = posting || running ? widget.running : selected.valid ? widget.required : widget.selectDatabase;
            status.focus({ preventScroll: true });
        }, true);

        inspect();
    }

    for (const row of document.querySelectorAll('[data-config-widget]')) {
        const widget = JSON.parse(row.dataset.configWidget);
        if (widget.kind === 'sessionSize') bindSessionSize(row, widget);
        if (widget.kind === 'mediaSynchronization') bindMediaStorage(row, widget);
    }
})();
