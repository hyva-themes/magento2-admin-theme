/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-bulk-attribute-form]');
    if (!form) return;

    const save = form.querySelector('[data-bulk-save]');
    const errors = form.querySelector('[data-bulk-error]');
    const scope = form.querySelector('[data-bulk-scope]');
    const discardLinks = form.querySelectorAll('[data-bulk-discard]');
    const back = form.querySelector('[data-bulk-back]');
    const originalScope = scope?.value;
    const changes = [...form.querySelectorAll('[data-bulk-change]')];
    const websites = [...form.querySelectorAll('[data-bulk-website-operation]')];
    let saving = false;

    const hasChanges = () => changes.some(control => control.checked && !control.disabled)
        || websites.some(control => control.value && !control.disabled);
    const serialized = () => new URLSearchParams(new FormData(form)).toString();
    // The page asked or saved already: leave-guard.js lets it go without asking again.
    const leave = () => document.dispatchEvent(new Event('hyva:admin-editor:leave'));

    function sync() {
        for (const change of changes) {
            const row = change.closest('[data-bulk-row]');
            row.querySelector('[data-bulk-control]').disabled = !change.checked;
            const useConfig = row.querySelector('[data-bulk-use-config]');
            if (useConfig) row.querySelector('[data-bulk-value]').disabled = useConfig.checked;
        }
        for (const operation of websites) {
            for (const value of operation.closest('[data-bulk-website]').querySelectorAll('[data-bulk-website-value]')) {
                value.disabled = operation.disabled || value.dataset.bulkWebsiteValue !== operation.value;
            }
        }
        for (const timestamp of form.querySelectorAll('[data-bulk-timestamp]')) {
            const value = document.getElementById(timestamp.dataset.bulkTimestamp).value;
            timestamp.value = value.length === 16 ? `${value.replace('T', ' ')}:00` : value.replace('T', ' ');
        }
        const changed = hasChanges();
        save.disabled = saving || !changed;
        // The form's data-leave-guard: leave-guard.js asks before a page with changes is left.
        if (form.hasAttribute('data-dirty') !== changed) form.toggleAttribute('data-dirty', changed);
        save.setAttribute('aria-busy', String(saving));
        if (scope) scope.disabled = saving;
        for (const link of [...discardLinks, back].filter(Boolean)) link.setAttribute('aria-disabled', String(saving));
    }

    function notify(message) {
        errors.textContent = message;
        errors.hidden = false;
        errors.focus();
    }

    form.addEventListener('change', sync);
    form.addEventListener('input', sync);
    // With changes the scope goes back and the shared dialog asks (leave-guard.js), with Save; it goes on to the
    // chosen store view from there. Without leave-guard.js, the browser's confirm asks.
    scope?.addEventListener('change', () => {
        if (scope.value === originalScope) return;
        const url = scope.value;
        const guard = window.hyvaAdminLeaveGuard;
        if (saving || (hasChanges() && (guard || !window.confirm(form.dataset.discard)))) {
            scope.value = originalScope;
            scope.dispatchEvent(new Event('change', { bubbles: true }));
            if (!saving && guard) guard.ask(url);
            return;
        }
        leave();
        location.assign(url);
    });
    // Products is an ordinary link: leave-guard.js asks on it, with Save. Without it, the browser's confirm asks.
    back?.addEventListener('click', event => {
        if (saving || (hasChanges() && !window.hyvaAdminLeaveGuard && !window.confirm(form.dataset.discard))) event.preventDefault();
    });
    for (const link of discardLinks) {
        link.addEventListener('click', event => {
            // Confirmed (or nothing to lose): its data-discard-changes lets leave-guard.js go without asking again.
            if (saving || (hasChanges() && !window.confirm(form.dataset.discard))) event.preventDefault();
        });
    }
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving || !hasChanges()) return;
        sync();
        const body = serialized();
        saving = true;
        sync();
        errors.hidden = true;
        let submitted = false;
        try {
            // An answer with `error: true` is the validation message, not a failure.
            const result = await window.hyvaAdminUtils.post(form.dataset.validateUrl, new URLSearchParams(body), { timeout: 0 })
                .catch(failure => { if (failure.response?.ok) return failure.body; throw failure; });
            if (result.error !== false) {
                notify(typeof result.message === 'string' ? result.message : form.dataset.validationError);
                return;
            }
            if (body !== serialized()) {
                notify(form.dataset.changesError);
                return;
            }
            if (!form.reportValidity()) return;
            leave();
            HTMLFormElement.prototype.submit.call(form);
            submitted = true;
        } catch {
            notify(form.dataset.validationError);
        } finally {
            if (!submitted) {
                saving = false;
                sync();
            }
        }
    });
    window.addEventListener('pageshow', () => {
        saving = false;
        sync();
    });
    sync();
})();
