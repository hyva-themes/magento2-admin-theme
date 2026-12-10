/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-import-form]');
    if (!form) return;

    const entity = form.elements.namedItem('entity');
    const groups = [...form.querySelectorAll('[data-import-behavior]')];
    const upload = form.querySelector('[data-import-upload]');
    const check = form.querySelector('[data-import-check]');
    const start = form.querySelector('[data-import-commit]');
    const sample = form.querySelector('[data-import-sample]');
    const status = form.querySelector('[data-import-status]');
    const messages = form.querySelector('[data-import-messages]');
    const report = form.querySelector('[data-import-report]');
    const entities = JSON.parse(form.dataset.importEntities);
    let validated;
    let working = false;
    let finished = false;
    let currentGroup;
    let revision = 0;

    function show(message) {
        status.textContent = message;
        status.hidden = !message;
    }

    function sameOriginUrl(value) {
        if (!value) return null;
        try {
            const url = new URL(value, location.href);
            return url.origin === location.origin ? url.href : null;
        } catch {
            return null;
        }
    }

    function updateNote() {
        if (!currentGroup) return;
        const note = currentGroup.querySelector('[data-import-behavior-note]');
        const control = currentGroup.querySelector('[name=behavior]');
        const value = entities[entity.value].notes[control.value];
        note.textContent = value || '';
        note.hidden = !value;
    }

    function updateEntity() {
        const settings = entities[entity.value];
        for (const group of groups) {
            const active = group.dataset.importBehavior === settings?.behavior;
            group.hidden = !active;
            group.disabled = !active;
            if (active) currentGroup = group;
            else group.querySelector('[name=behavior]').selectedIndex = 0;
        }
        if (!settings) currentGroup = null;
        upload.hidden = upload.disabled = check.hidden = !settings;
        const sampleUrl = settings ? sameOriginUrl(settings.sample) : null;
        sample.hidden = !sampleUrl;
        if (sampleUrl) sample.href = sampleUrl;
        updateNote();
    }

    function renderMessages(items) {
        for (const { type, text, rows } of items) {
            const line = document.createElement('li');
            line.textContent = text;
            if (type === 'error') line.className = 'text-danger';
            if (type === 'success') line.className = 'text-ink font-medium';
            if (rows?.length) {
                const list = document.createElement('ul');
                list.className = 'm-0 grid list-none gap-1 p-0 pt-1 break-words';
                for (const row of rows) {
                    const item = document.createElement('li');
                    item.textContent = row.text;
                    if (row.detailLabel && row.details) {
                        const details = document.createElement('details');
                        const label = document.createElement('summary');
                        const body = document.createElement('p');
                        // The shared disclosure (ControlClasses::DISCLOSURE and DISCLOSURE_CHEVRON) with Icons' chevron-down.
                        label.className = 'flex w-fit cursor-pointer list-none items-center gap-2 underline underline-offset-4'
                            + ' [&::-webkit-details-marker]:hidden';
                        label.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"'
                            + ' stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"'
                            + ' aria-hidden="true" class="size-4 shrink-0 -rotate-90 text-muted motion-safe:transition-transform'
                            + ' rtl:rotate-90 [[open]>summary>&]:rotate-0"><path d="m6 9 6 6 6-6"/></svg>';
                        label.append(row.detailLabel);
                        body.textContent = row.details;
                        details.append(label, body);
                        item.append(details);
                    }
                    list.append(item);
                }
                line.append(list);
            }
            messages.append(line);
        }
    }

    async function submit(validate) {
        if (working || finished || !form.reportValidity() || !validate && !validated) return;

        const submittedRevision = revision;
        const url = new URL(validate ? form.action : form.dataset.importStart);
        let data = new FormData(form);
        if (validate) {
            url.searchParams.set('form_key', data.get('form_key'));
            validated = null;
        } else {
            data.delete('import_file');
            Object.entries(validated).forEach(([name, value]) => data.set(name, value));
            data = new URLSearchParams(data);
            finished = true;
        }

        working = check.disabled = start.disabled = true;
        form.setAttribute('aria-busy', 'true');
        messages.replaceChildren();
        report.hidden = true;
        show(validate ? form.dataset.importChecking : form.dataset.importWorking);
        try {
            const response = await fetch(url, {
                method: 'POST', body: data,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Hyva-Admin-Import': 'result' },
            });
            const resultType = response.headers.get('X-Hyva-Admin-Import');
            if (!validate && response.status === 409 && resultType === 'stale-check') {
                finished = false;
                validated = null;
                show(form.dataset.importRecheck);
                return;
            }
            if (!response.ok || resultType !== 'result') throw new Error();
            const result = await response.json();
            if (validate && submittedRevision !== revision) {
                show('');
                return;
            }
            renderMessages(result.messages);
            if (result.report) {
                const source = new URL(result.report, location.href);
                if (source.origin === location.origin && /\/history\/download\//i.test(source.pathname) && source.pathname.includes('/key/')) {
                    report.href = source.href;
                    report.hidden = false;
                }
            }
            if (validate) validated = result.validated;
            show('');
        } catch {
            show(validate ? form.dataset.importValidationError : form.dataset.importError);
        } finally {
            form.removeAttribute('aria-busy');
            working = false;
            check.disabled = start.disabled = false;
            check.hidden = finished || !entity.value;
            start.hidden = !validated || finished;
            if (finished) {
                entity.disabled = true;
                upload.disabled = true;
                if (currentGroup) currentGroup.disabled = true;
            } else if (!validate) {
                check.focus({ preventScroll: true });
            }
        }
    }

    form.addEventListener('change', event => {
        if (event.target === entity) updateEntity();
        if (event.target.matches('[name=behavior]')) updateNote();
    });
    function clearValidation() {
        revision++;
        validated = null;
        start.hidden = true;
        messages.replaceChildren();
        report.hidden = true;
        if (!working) show('');
    }
    form.addEventListener('input', clearValidation);
    form.addEventListener('change', clearValidation);
    form.addEventListener('submit', event => {
        event.preventDefault();
        submit(true);
    });
    start.addEventListener('click', () => submit(false));
    updateEntity();
})();
