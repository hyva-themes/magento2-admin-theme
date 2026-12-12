/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const { post } = window.hyvaAdminUtils;
    const root = document.querySelector('[data-inline-translation]');
    if (!root) return;

    const open = root.querySelector('[data-inline-translation-open]');
    const dialog = root.querySelector('dialog');
    const form = root.querySelector('form');
    const search = form.querySelector('[data-inline-translation-search]');
    const phrases = form.querySelector('[data-inline-translation-phrases]');
    const empty = form.querySelector('[data-inline-translation-empty]');
    const value = form.querySelector('[data-inline-translation-value]');
    const error = form.querySelector('[data-inline-translation-error]');
    const success = form.querySelector('[data-inline-translation-success]');
    const submit = form.querySelector('[type=submit]');
    const close = form.querySelector('[data-inline-translation-close]');
    const items = new Map();
    const saved = new Map();
    let pending = false;

    function readPage() {
        items.clear();
        for (const target of document.querySelectorAll('[data-translate]')) {
            if (root.contains(target)) continue;

            let prepared;
            try {
                prepared = JSON.parse(target.dataset.translate);
            } catch {
                continue;
            }
            if (!Array.isArray(prepared)) continue;
            for (const entry of prepared) {
                if (typeof entry?.original === 'string' && entry.original.trim()
                    && typeof entry.translated === 'string' && !items.has(entry.original)) {
                    items.set(entry.original, {
                        translated: saved.get(entry.original) ?? entry.translated,
                        shown: typeof entry.shown === 'string' ? entry.shown : entry.original,
                    });
                }
            }
        }
    }

    function setControls() {
        const selected = items.has(phrases.value);
        submit.disabled = pending || !selected;
        value.disabled = pending || !selected;
        phrases.disabled = pending || !phrases.length;
        search.disabled = pending;
        close.disabled = pending;
        form.setAttribute('aria-busy', String(pending));
    }

    function openEditor() {
        readPage();
        search.value = '';
        error.hidden = true;
        success.hidden = true;
        filterPhrases();
        dialog.showModal();
        search.focus();
    }

    function selectedPhrase() {
        value.value = items.get(phrases.value)?.translated ?? '';
        setControls();
    }

    function filterPhrases() {
        const current = phrases.value;
        const query = search.value.trim().toLocaleLowerCase();
        const options = [];
        for (const [original, entry] of items) {
            if (original.toLocaleLowerCase().includes(query) || entry.shown.toLocaleLowerCase().includes(query)) {
                options.push(new Option(entry.shown || original, original));
            }
        }
        phrases.replaceChildren(...options);
        phrases.value = options.some(option => option.value === current) ? current : options[0]?.value ?? '';
        empty.hidden = options.length > 0;
        if (phrases.value === current) {
            setControls();
        } else {
            selectedPhrase();
        }
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        const original = phrases.value;
        if (pending || !items.has(original)) return;

        const translation = value.value;
        const body = new URLSearchParams({
            form_key: form.elements.namedItem('form_key').value,
            'translate[0][original]': original,
            'translate[0][custom]': translation,
        });
        pending = true;
        error.hidden = true;
        success.hidden = true;
        setControls();
        try {
            const result = await post(form.action, body, { timeout: 0 }).catch(problem => {
                if (!problem.response) throw problem;
                throw new Error(typeof problem.body?.message === 'string' ? problem.body.message : form.dataset.error);
            });
            if (!result || typeof result !== 'object'
                || result.error === 'true' || result.inline === 'not allowed') {
                throw new Error(typeof result?.message === 'string' ? result.message : form.dataset.error);
            }
            const persisted = typeof result[original] === 'string' ? result[original] : translation;
            saved.set(original, persisted);
            items.get(original).translated = persisted;
            selectedPhrase();
            success.textContent = form.dataset.saved;
            success.hidden = false;
        } catch (problem) {
            error.textContent = problem.message || form.dataset.error;
            error.hidden = false;
        } finally {
            pending = false;
            setControls();
        }
    });

    search.addEventListener('input', filterPhrases);
    phrases.addEventListener('change', selectedPhrase);
    open.addEventListener('click', openEditor);
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;

        event.preventDefault();
        event.stopPropagation();
        if (!pending) dialog.close();
    });
    dialog.addEventListener('cancel', event => {
        if (pending) event.preventDefault();
    });
    dialog.addEventListener('close', () => open.focus());
    open.hidden = false;
})();
