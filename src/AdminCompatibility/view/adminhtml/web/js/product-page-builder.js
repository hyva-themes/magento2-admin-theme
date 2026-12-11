/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const origin = window.location.origin;
    const script = document.currentScript.src;

    function templateChooser(dialog, frame) {
        const browser = dialog.querySelector('[data-template-browser]');
        const confirm = dialog.querySelector('[data-template-confirm]');
        const query = dialog.querySelector('[data-template-query]');
        const types = dialog.querySelector('[data-template-type]');
        const status = dialog.querySelector('[data-template-status]');
        const results = dialog.querySelector('[data-template-results]');
        const more = dialog.querySelector('[data-template-more]');
        const retry = dialog.querySelector('[data-template-retry]');
        const back = dialog.querySelector('[data-template-back]');
        const apply = dialog.querySelector('[data-template-apply]');
        const template = dialog.querySelector('[data-template-item]');
        const error = dialog.querySelector('[data-template-error]');
        const send = (type, data = {}) => frame.contentWindow.postMessage({ ...data, type }, origin);
        let page = 1;
        let request;
        let debounce;
        let choice;

        function select(item, button) {
            choice = { id: item.id, button };
            dialog.querySelector('[data-template-name]').textContent = item.name;
            error.hidden = browser.hidden = true;
            confirm.hidden = false;
            back.focus();
        }

        function browse() {
            browser.hidden = false;
            confirm.hidden = true;
            choice?.button.focus();
            choice = undefined;
        }

        async function load(target = 1) {
            request?.abort();
            const controller = request = new AbortController();
            more.disabled = true;
            retry.hidden = true;
            status.textContent = status.dataset.loading;
            if (target === 1) results.replaceChildren();
            try {
                const url = new URL(dialog.dataset.pageBuilderTemplates);
                url.searchParams.set('search', query.value.trim());
                url.searchParams.set('created_for', types.value);
                url.searchParams.set('page', target);
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal, redirect: 'error', cache: 'no-store',
                });
                if (controller.signal.aborted || !dialog.open) return;
                if (response.status === 422) {
                    dialog.close('stock');
                    send('hyva:page-builder:stock-templates');
                    return;
                }
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (controller.signal.aborted || !dialog.open) return;
                const type = types.value;
                types.replaceChildren(types.options[0], ...data.types.map(({ value, label }) => new Option(label, value)));
                types.value = type;
                const labels = new Map(data.types.map(({ value, label }) => [value, label]));
                const rows = data.items.map(item => {
                    const entry = template.content.firstElementChild.cloneNode(true);
                    const image = entry.querySelector('img');
                    const button = entry.querySelector('button');
                    entry.querySelector('[data-template-label]').textContent = labels.has(item.type)
                        ? item.name + ' — ' + labels.get(item.type) : item.name;
                    if (item.thumbnail) {
                        image.src = item.thumbnail;
                        image.hidden = false;
                    }
                    button.addEventListener('click', () => select(item, button));
                    return entry;
                });
                results.append(...rows);
                more.hidden = !data.more;
                status.textContent = results.childElementCount ? '' : status.dataset.empty;
                page = target;
            } catch {
                if (controller.signal.aborted) return;
                status.textContent = status.dataset.error;
                retry.hidden = false;
            } finally {
                if (request === controller) more.disabled = false;
            }
        }

        function update() {
            request?.abort();
            results.replaceChildren();
            more.hidden = true;
            clearTimeout(debounce);
            debounce = setTimeout(() => load(), 180);
        }
        query.addEventListener('input', update);
        types.addEventListener('change', update);
        more.addEventListener('click', () => load(page + 1));
        retry.addEventListener('click', () => load());
        back.addEventListener('click', browse);
        dialog.querySelector('[data-template-close]').addEventListener('click', () => dialog.close());
        apply.addEventListener('click', () => {
            if (!choice) return;
            error.hidden = back.disabled = apply.disabled = true;
            send('hyva:page-builder:apply-template', { id: choice.id });
        });
        dialog.addEventListener('cancel', event => {
            if (confirm.hidden) return;
            event.preventDefault();
            if (!apply.disabled) browse();
        });
        dialog.addEventListener('close', () => {
            request?.abort();
            clearTimeout(debounce);
            if (dialog.returnValue !== 'stock') send('hyva:page-builder:template-focus');
        });

        return data => {
            if (data.type === 'hyva:page-builder:browse-templates' && !dialog.open) {
                browse();
                query.value = types.value = dialog.returnValue = '';
                dialog.showModal();
                load();
            } else if (dialog.open && choice?.id === data.id) {
                if (data.type === 'hyva:page-builder:template-applied') dialog.close();
                else if (data.type === 'hyva:page-builder:template-failed') error.hidden = false;
                back.disabled = apply.disabled = false;
                if (dialog.open) back.focus();
            }
        };
    }

    function templateSaver(dialog, frame) {
        const preview = dialog.querySelector('[data-save-template-preview]');
        const name = dialog.querySelector('[data-save-template-name]');
        const type = dialog.querySelector('[data-save-template-type]');
        const status = dialog.querySelector('[data-save-template-status]');
        const error = dialog.querySelector('[data-save-template-error]');
        const close = dialog.querySelector('[data-save-template-close]');
        const save = dialog.querySelector('[data-save-template-submit]');
        const send = (type, data = {}) => frame.contentWindow.postMessage({ ...data, type }, origin);
        let id;
        let busy = false;

        function submit() {
            if (save.disabled || !name.reportValidity()) return;
            if (!name.value.trim()) {
                name.value = '';
                name.reportValidity();
                return;
            }
            busy = save.disabled = close.disabled = name.disabled = type.disabled = true;
            error.textContent = '';
            status.textContent = status.dataset.saving;
            status.focus();
            send('hyva:page-builder:save-template', { id, name: name.value, createdFor: type.value });
        }

        save.addEventListener('click', submit);
        name.addEventListener('keydown', event => {
            if (event.key !== 'Enter' || event.isComposing) return;
            event.preventDefault();
            submit();
        });
        close.addEventListener('click', () => dialog.close());
        dialog.addEventListener('cancel', event => {
            if (busy) event.preventDefault();
        });
        dialog.addEventListener('close', () => {
            name.disabled = true;
            preview.removeAttribute('src');
            send('hyva:page-builder:close-template-save');
        });

        return data => {
            if (data.type === 'hyva:page-builder:begin-template-save' && !dialog.open) {
                id = data.id;
                save.hidden = name.disabled = type.disabled = close.disabled = busy = false;
                save.disabled = preview.hidden = true;
                name.value = error.textContent = '';
                type.replaceChildren(...data.types.map(([value, label]) => new Option(label, value)));
                status.textContent = status.dataset.loading;
                close.textContent = close.dataset.cancel;
                dialog.showModal();
            } else if (dialog.open && data.id === id) {
                switch (data.type) {
                    case 'hyva:page-builder:template-preview':
                        if (typeof data.image !== 'string' || !data.image.startsWith('data:image/jpeg;base64,')) return;
                        preview.src = data.image;
                        preview.hidden = save.disabled = false;
                        status.textContent = '';
                        break;
                    case 'hyva:page-builder:template-preview-failed':
                        status.textContent = '';
                        error.textContent = error.dataset.preview;
                        break;
                    case 'hyva:page-builder:template-save-result': {
                        const message = typeof data.message === 'string' ? data.message : '';
                        busy = close.disabled = false;
                        status.textContent = data.saved ? message || status.dataset.saved : '';
                        if (data.saved) {
                            save.hidden = true;
                            close.textContent = close.dataset.done;
                            close.focus();
                        } else {
                            name.disabled = type.disabled = save.disabled = false;
                            error.textContent = message || error.dataset.save;
                            name.focus();
                        }
                        break;
                    }
                }
            }
        };
    }

    function blockChooser(dialog, frame) {
        const query = dialog.querySelector('[data-block-query]');
        const status = dialog.querySelector('[data-block-status]');
        const error = dialog.querySelector('[data-block-error]');
        const results = dialog.querySelector('[data-block-results]');
        const more = dialog.querySelector('[data-block-more]');
        const retry = dialog.querySelector('[data-block-retry]');
        const close = dialog.querySelector('[data-block-close]');
        const template = dialog.querySelector('[data-block-item]');
        const send = (type, data = {}) => frame.contentWindow.postMessage({ ...data, type }, origin);
        let id;
        let current;
        let page;
        let request;
        let debounce;
        let choosing;

        async function load(target = 1) {
            request?.abort();
            const controller = request = new AbortController();
            retry.hidden = true;
            more.disabled = true;
            status.textContent = status.dataset.loading;
            error.textContent = '';
            if (target === 1) results.replaceChildren();
            try {
                const url = new URL(dialog.dataset.pageBuilderBlocks);
                const search = query.value.trim();
                const pageSize = 20;
                for (const [name, value] of Object.entries({
                    'sorting[field]': 'block_id', 'sorting[direction]': 'asc',
                    search, keywordUpdated: String(Boolean(search)), 'paging[pageSize]': pageSize, 'paging[current]': target,
                    isAjax: 'true',
                })) url.searchParams.set(name, value);
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal, cache: 'no-store', redirect: 'error',
                });
                if (!response.ok) throw new Error();
                const { items, totalRecords } = await response.json();
                if (controller.signal.aborted || !dialog.open) return;
                const rows = items.map(({ block_id, title, identifier, is_active_label }) => {
                    const blockId = String(block_id);
                    if (!/^[1-9][0-9]{0,9}$/.test(blockId) || typeof title !== 'string') throw new Error();
                    const row = template.content.firstElementChild.cloneNode(true);
                    const button = row.querySelector('button');
                    row.querySelector('[data-block-title]').textContent = title;
                    row.querySelector('[data-block-identifier]').textContent = identifier || '';
                    row.querySelector('[data-block-state]').textContent = is_active_label || '';
                    if (blockId === current) button.setAttribute('aria-current', 'true');
                    button.addEventListener('click', () => {
                        if (choosing) return;
                        choosing = button;
                        error.textContent = '';
                        query.disabled = close.disabled = more.disabled = true;
                        results.querySelectorAll('button').forEach(control => { control.disabled = true; });
                        send('hyva:page-builder:choose-block', { id, blockId });
                    });
                    return row;
                });
                results.append(...rows);
                more.hidden = totalRecords <= target * pageSize;
                status.textContent = results.childElementCount ? '' : status.dataset.empty;
                page = target;
            } catch {
                if (controller.signal.aborted) return;
                status.textContent = '';
                error.textContent = error.dataset.read;
                retry.hidden = false;
            } finally {
                if (request === controller && !choosing) more.disabled = false;
            }
        }

        query.addEventListener('input', () => {
            request?.abort();
            results.replaceChildren();
            more.hidden = true;
            clearTimeout(debounce);
            debounce = setTimeout(() => load(), 180);
        });
        more.addEventListener('click', () => load(page + 1));
        retry.addEventListener('click', () => load());
        close.addEventListener('click', () => dialog.close());
        dialog.addEventListener('cancel', event => { if (choosing) event.preventDefault(); });
        dialog.addEventListener('close', () => {
            request?.abort();
            clearTimeout(debounce);
            send('hyva:page-builder:close-block-choice');
        });

        return data => {
            if (data.type === 'hyva:page-builder:begin-block-choice' && !dialog.open) {
                id = data.id;
                current = data.current;
                choosing = undefined;
                query.disabled = close.disabled = false;
                query.value = '';
                more.hidden = true;
                dialog.showModal();
                load();
            } else if (dialog.open && data.type === 'hyva:page-builder:block-choice-result' && data.id === id && choosing) {
                if (data.selected) {
                    dialog.close();
                } else {
                    query.disabled = close.disabled = more.disabled = false;
                    results.querySelectorAll('button').forEach(control => { control.disabled = false; });
                    error.textContent = error.dataset.select;
                    choosing.focus();
                }
                choosing = undefined;
            }
        };
    }

    function stageFieldPicker(frame, kinds, open) {
        const send = (type, data) => frame.contentWindow.postMessage({ ...data, type }, origin);
        let active;
        let pending;

        function settle(inserted) {
            if (!pending) return;
            clearTimeout(pending.timeout);
            const { resolve } = pending;
            pending = undefined;
            resolve(inserted);
        }

        return async data => {
            const { id, kind, type } = data;
            if (!kinds.includes(kind)) return;
            if (type === 'hyva:page-builder:field-inserted' && pending?.id === id && pending.kind === kind) {
                settle(data.inserted === true);
                return;
            }
            if (type !== 'hyva:page-builder:open-field-picker' || !Number.isSafeInteger(id) || id < 1 || active) return;
            active = id;
            const release = outcome => {
                if (active !== id) return;
                active = undefined;
                settle(false);
                send('hyva:page-builder:release-field-picker', { id, kind, outcome });
            };
            try {
                const opened = await open({
                    initial: data.initial,
                    kind,
                    store: data.store,
                    cancel: () => release('cancel'),
                    focus: () => release('insert'),
                    openLegacy: () => release('legacy'),
                    insert: value => new Promise(resolve => {
                        const timeout = setTimeout(() => settle(false), 4000);
                        pending = { id, kind, resolve, timeout };
                        send('hyva:page-builder:insert-field-value', { id, kind, value });
                    }),
                });
                if (!opened) release('legacy');
            } catch {
                release('legacy');
            }
        };
    }

    function stageVariablePicker(dialog, frame) {
        let selection;
        let openPicker;
        function release(outcome) {
            const current = selection;
            selection = undefined;
            current?.[outcome]();
        }
        return stageFieldPicker(frame, ['variable', 'html-variable'], async context => {
            if (!openPicker) {
                const { bindVariablePicker } = await import(new URL('variable-picker.js', script).href);
                openPicker = bindVariablePicker(null, dialog, {
                    available: () => Boolean(selection),
                    insert: directive => selection?.insert(directive),
                    focus: () => release('focus'),
                    cancel: () => release('cancel'),
                });
            }
            selection = context;
            return openPicker(context.initial);
        });
    }

    function stageMediaPicker(dialog, frame, formKey) {
        let openPicker;
        let selection;
        dialog.addEventListener('close', () => {
            if (dialog.open) return;
            selection?.cancel();
            selection = undefined;
        });
        return stageFieldPicker(frame, ['image', 'file', 'editor-image'], async context => {
            if (context.kind === 'file' && !/^\d{1,10}$/.test(context.store)) return false;
            const { createMediaPicker, isImageMarkup } = await import(new URL('media-picker.js', script));
            openPicker ??= createMediaPicker(dialog, {
                formKey,
                selectImage(value, _path, { size, type, title }) {
                    if (selection?.kind === 'file') return selection.insert({ url: value, size, type });
                    if (selection?.kind === 'editor-image') return selection.insert({ url: value, title });
                    return isImageMarkup(value) && selection?.insert(value);
                },
                afterSelect() {
                    selection?.focus();
                    selection = undefined;
                },
                onInitialFolderMissing() {
                    const active = selection;
                    selection = undefined;
                    dialog.close();
                    active?.openLegacy();
                },
            });
            selection = context;
            openPicker(context.initial, context.kind === 'image' ? undefined : {
                store: context.store, forceStaticPath: context.kind === 'file',
            });
            return true;
        });
    }

    function stageProductConditionPicker(frame, pickers) {
        const params = { sku: 'hyva_admin_promo_skus', category_ids: 'hyva_admin_promo_categories' };
        return stageFieldPicker(frame, Object.keys(pickers), async context => {
            const picker = pickers[context.kind];
            const { url, value } = context.initial ?? {};
            if (!picker || typeof value !== 'string' || typeof url !== 'string') return false;
            const endpoint = new URL(url);
            if (endpoint.origin !== origin) return false;
            endpoint.searchParams.set(params[context.kind], '1');
            const { openConditionPicker } = await import(new URL('sku-picker.js', script));
            return openConditionPicker(picker, {
                url: endpoint,
                values: value.split(',').map(item => item.trim()).filter(Boolean),
                apply: context.insert,
                close: applied => applied ? context.focus() : context.cancel(),
                fallback: context.openLegacy,
            });
        });
    }

    function stageLinkPicker(frame, pickers) {
        const validId = value => typeof value === 'string' && /^[1-9][0-9]{0,9}$/.test(value);
        return stageFieldPicker(frame, Object.keys(pickers), async context => {
            const { search, validation, value, options } = context.initial ?? {};
            const dialog = pickers[context.kind];
            if (!dialog || (value !== '' && !validId(value))) return false;

            const { openConditionPicker } = await import(new URL('sku-picker.js', script));
            const callbacks = { single: true, close: applied => applied ? context.focus() : context.cancel() };
            if (context.kind !== 'product-link') {
                if (!Array.isArray(options) || !options.every(option => validId(option?.value)
                    && typeof option.label === 'string' && typeof option.path === 'string')) return false;
                return openConditionPicker(dialog, {
                    ...callbacks, options,
                    values: options.some(option => option.value === value) ? [value] : [],
                    apply: ([id]) => options.some(option => option.value === id) && context.insert(id),
                });
            }

            if (typeof search !== 'string' || typeof validation !== 'string') return false;
            const url = new URL(search);
            const candidate = new URL(validation);
            if (url.origin !== origin || candidate.origin !== origin || url.search || url.hash || candidate.search || candidate.hash
                || !/\/catalog\/product\/search\/key\/[a-f0-9]+\/$/i.test(url.pathname)
                || !/\/catalog\/product\/getSelected\/key\/[a-f0-9]+\/$/i.test(candidate.pathname)) return false;
            return openConditionPicker(dialog, {
                ...callbacks, url, values: value ? [value] : [],
                async apply([id], signal) {
                    if (!validId(id)) return false;
                    candidate.searchParams.set('productId', id);
                    const response = await fetch(candidate, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        cache: 'no-store', redirect: 'error', signal: AbortSignal.any([signal, AbortSignal.timeout(10000)]),
                    });
                    if (!response.ok) return false;
                    const product = await response.json();
                    if (signal.aborted || String(product?.value) !== id || typeof product.label !== 'string') return false;
                    return context.insert(product);
                },
            });
        });
    }

    // The editor row (ui/editor-row.phtml): its meta line and Edit/Add content follow the value; ⋯ opens the HTML
    // source or clears the value; another editor that takes the field over (Hyvä CMS) folds the row away, and a
    // [data-editor-fallback-toggle] (aria-controls = the fallback's id) shows it again.
    function editorRow(widget, input) {
        const fallback = widget.querySelector('[data-editor-fallback]');
        const source = widget.querySelector('[data-page-builder-source]');
        const meta = fallback?.querySelector('[data-editor-row-meta]');
        const open = fallback?.querySelector('[data-page-builder-open]');
        const clear = fallback?.querySelector('[data-page-builder-clear]');
        const more = fallback?.querySelector('[data-grid-actions-trigger]');
        const badge = fallback?.querySelector('[data-editor-row-badge]');
        let labels = {};
        try { labels = JSON.parse(widget.dataset.rowLabels || '{}'); } catch { labels = {}; }
        const saved = input.defaultValue.replace(/^\n/, '');

        function describe() {
            const value = input.value.trim();
            const rows = (value.match(/data-content-type="row"/g) || []).length;
            let text = !value ? labels.empty : rows === 0 ? labels.text : (rows === 1 ? labels.one : labels.many)?.replace('%1', rows);
            if (input.value.replace(/^\n/, '') !== saved && labels.unsaved) text = value ? text + ' · ' + labels.unsaved : labels.unsaved;
            if (meta && text) meta.textContent = text;
            if (open && labels.add && labels.edit) {
                open.textContent = value ? labels.edit : labels.add;
            }
            badge?.classList.toggle('hidden', !value);
            if (clear) {
                clear.hidden = !value;
                const rule = clear.previousElementSibling;
                if (rule?.tagName === 'HR') rule.hidden = !value;
            }
        }

        function setToggles(expanded) {
            if (!fallback?.id) return;
            document.querySelectorAll('[data-editor-fallback-toggle][aria-controls="' + CSS.escape(fallback.id) + '"]').forEach(toggle => {
                toggle.setAttribute('aria-expanded', String(expanded));
                const text = expanded ? toggle.dataset.labelExpanded : toggle.dataset.labelCollapsed;
                if (text) toggle.textContent = text;
            });
        }

        function reveal() {
            if (fallback?.hidden) {
                fallback.hidden = false;
                setToggles(true);
            }
        }

        input.addEventListener('invalid', () => {
            reveal();
            source.hidden = false;
            source.open = true;
        });
        input.addEventListener('input', describe);
        input.form?.addEventListener('reset', () => setTimeout(describe));
        source.addEventListener('toggle', () => {
            if (source.open) return;
            source.hidden = true;
            if (source.contains(document.activeElement) || document.activeElement === document.body) more?.focus();
        });
        fallback?.querySelector('[data-page-builder-source-open]')?.addEventListener('click', event => {
            event.currentTarget.closest('[popover]')?.hidePopover();
            source.hidden = false;
            source.open = true;
            input.focus();
        });
        clear?.addEventListener('click', () => {
            clear.closest('[popover]')?.hidePopover();
            input.value = '';
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            (open || more)?.focus();
        });
        widget.addEventListener('click', event => {
            const toggle = event.target.closest('[data-editor-fallback-toggle]');
            if (!toggle || !fallback || toggle.getAttribute('aria-controls') !== fallback.id) return;
            fallback.hidden = !fallback.hidden;
            setToggles(!fallback.hidden);
        });
        // Another editor took the field over or gave it back (detail.active).
        widget.addEventListener('hyva:admin-editor-row:takeover', event => {
            if (!fallback) return;
            const active = Boolean(event.detail?.active);
            fallback.hidden = active;
            setToggles(!fallback.hidden);
            if (badge && labels.live && labels.fallback) {
                badge.textContent = active ? labels.fallback : labels.live;
                badge.dataset.gridTone = active ? 'neutral' : 'success';
            }
        });
    }

    function mount(widget) {
        const button = widget.querySelector('[data-page-builder-open]');
        const input = widget.querySelector('[data-page-builder-value]');
        editorRow(widget, input);
        if (!button) return;

        const dialog = widget.querySelector('[data-page-builder-dialog]');
        const frame = widget.querySelector('[data-page-builder-frame]');
        const status = widget.querySelector('[data-page-builder-status]');
        const apply = widget.querySelector('[data-page-builder-apply]');
        const templates = widget.querySelector('[data-page-builder-templates]');
        const chooseTemplate = templates ? templateChooser(templates, frame) : null;
        const saveTemplate = widget.querySelector('[data-page-builder-save-template]');
        const handleTemplateSave = saveTemplate ? templateSaver(saveTemplate, frame) : null;
        const blocks = widget.querySelector('[data-page-builder-blocks]');
        const chooseBlock = blocks ? blockChooser(blocks, frame) : null;
        const inlineWidget = document.querySelector('[data-inline-widget]');
        const formKey = input.form?.elements.namedItem('form_key')?.value;
        const handleWidget = inlineWidget && formKey ? stageFieldPicker(frame, ['widget', 'editor-widget'], detail =>
            !inlineWidget.open && !inlineWidget.dispatchEvent(new CustomEvent('hyva:admin-rich-text:open-widget', {
                cancelable: true,
                detail: { ...detail, formKey, trigger: frame, directive: detail.kind === 'editor-widget' ? detail.initial : '' },
            }))) : null;
        const media = widget.querySelector('[data-media-picker]');
        const handleImage = media && formKey ? stageMediaPicker(media, frame, formKey) : null;
        const variables = widget.querySelector('[data-variable-picker]');
        const handleVariable = variables ? stageVariablePicker(variables, frame) : null;
        const skus = widget.querySelector('[data-page-builder-skus]');
        const categories = widget.querySelector('[data-page-builder-categories]');
        const chooseProductCondition = stageProductConditionPicker(frame, { sku: skus, category_ids: categories });
        const links = Object.fromEntries(['product-link', 'category-link', 'page-link']
            .map(kind => [kind, widget.querySelector('[data-page-builder-' + kind + ']')]).filter(([, picker]) => picker));
        const chooseLink = stageLinkPicker(frame, links);
        let timeout;

        function fail() {
            clearTimeout(timeout);
            status.textContent = status.dataset.error;
            status.hidden = false;
            apply.disabled = true;
        }

        function message(event) {
            if (!dialog.open || event.origin !== origin || event.source !== frame.contentWindow) return;
            switch (event.data?.type) {
                case 'hyva:page-builder:connected':
                    frame.contentWindow.postMessage({
                        type: 'hyva:page-builder:open', html: input.value, templates: templates?.dataset.pageBuilderTemplates,
                        canSaveTemplate: Boolean(saveTemplate), canChooseBlock: Boolean(blocks),
                        canInsertWidget: Boolean(handleWidget),
                        imagePicker: handleImage ? widget.dataset.pageBuilderMedia : null,
                        variableUrl: handleVariable ? variables.dataset.url : null,
                        canChooseSkus: Boolean(skus), canChooseCategories: Boolean(categories),
                        linkPickers: Object.keys(links),
                    }, origin);
                    break;
                case 'hyva:page-builder:ready':
                    clearTimeout(timeout);
                    status.hidden = true;
                    apply.disabled = false;
                    break;
                case 'hyva:page-builder:failed':
                    fail();
                    break;
                case 'hyva:page-builder:output':
                    if (typeof event.data.html !== 'string') break;
                    if (input.value !== event.data.html) {
                        input.value = event.data.html;
                        input.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                    dialog.close();
                    break;
                default:
                    chooseTemplate?.(event.data ?? {});
                    handleTemplateSave?.(event.data ?? {});
                    chooseBlock?.(event.data ?? {});
                    handleWidget?.(event.data ?? {});
                    handleImage?.(event.data ?? {});
                    handleVariable?.(event.data ?? {});
                    chooseProductCondition(event.data ?? {});
                    chooseLink(event.data ?? {});
            }
        }

        button.addEventListener('click', () => {
            status.hidden = false;
            status.textContent = status.dataset.loading;
            apply.disabled = true;
            timeout = setTimeout(fail, 25000);
            window.addEventListener('message', message);
            frame.src = button.dataset.url;
            dialog.showModal();
        });
        apply.addEventListener('click', () => {
            apply.disabled = true;
            timeout = setTimeout(fail, 15000);
            frame.contentWindow.postMessage({ type: 'hyva:page-builder:apply' }, origin);
        });
        widget.querySelector('[data-page-builder-cancel]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => {
            clearTimeout(timeout);
            window.removeEventListener('message', message);
            frame.removeAttribute('src');
        });
    }
    const initialize = container => container.querySelectorAll('[data-product-page-builder]').forEach(mount);
    initialize(document);
    document.addEventListener('hyva:admin-product:fields-inserted', ({ detail: { fields } }) => fields.forEach(initialize));
})();
