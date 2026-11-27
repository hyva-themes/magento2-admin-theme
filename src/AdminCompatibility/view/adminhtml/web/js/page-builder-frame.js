/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const params = new URLSearchParams(window.location.search);
    const field = params.get('hyva_admin_page_builder');
    const isRootField = ['hyva_admin_category_frame', 'hyva_admin_cms_frame'].some(name => params.get(name) === '1');
    const inputName = isRootField ? field : 'product[' + field + ']';
    if (window.parent === window || !/^[a-zA-Z0-9_]+$/.test(field || '')) return;

    const origin = window.location.origin;
    const send = (type, data = {}) => window.parent.postMessage({ ...data, type }, origin);
    document.body.classList.add('ha-page-builder-frame');

    let opened = false;
    let apply;
    let applyTemplate;
    let templateFocus;
    let stockChooser;
    let templateSave;
    let blockChooser;
    let htmlPicker;
    let uploaderPicker;
    let editorPicker;
    let editorWidgetPicker;
    let variablePicker;
    let productConditionPicker;
    let linkPicker;
    function fieldPicker(kind) {
        if (kind === 'file') return uploaderPicker;
        if (kind === 'editor-image') return editorPicker;
        if (kind === 'editor-widget') return editorWidgetPicker;
        if (kind === 'variable') return variablePicker;
        if (kind === 'sku' || kind === 'category_ids') return productConditionPicker;
        if (['product-link', 'category-link', 'page-link'].includes(kind)) return linkPicker;
        return htmlPicker;
    }
    window.addEventListener('message', event => {
        if (event.source !== window.parent || event.origin !== origin) return;
        if (event.data?.type === 'hyva:page-builder:apply') {
            apply?.();
        } else if (event.data?.type === 'hyva:page-builder:apply-template') {
            applyTemplate?.(event.data.id);
        } else if (event.data?.type === 'hyva:page-builder:template-focus') {
            templateFocus?.focus();
        } else if (event.data?.type === 'hyva:page-builder:stock-templates') {
            stockChooser?.();
        } else if (event.data?.type === 'hyva:page-builder:save-template') {
            templateSave?.submit(event.data);
        } else if (event.data?.type === 'hyva:page-builder:close-template-save') {
            templateSave?.close();
        } else if (event.data?.type === 'hyva:page-builder:choose-block') {
            blockChooser?.select(event.data);
        } else if (event.data?.type === 'hyva:page-builder:close-block-choice') {
            blockChooser?.close();
        } else if (event.data?.type === 'hyva:page-builder:insert-field-value') {
            fieldPicker(event.data.kind)?.insert(event.data);
        } else if (event.data?.type === 'hyva:page-builder:release-field-picker') {
            fieldPicker(event.data.kind)?.release(event.data);
        } else if (!opened && event.data?.type === 'hyva:page-builder:open' && typeof event.data.html === 'string') {
            opened = true;
            open(event.data);
        }
    });
    send('hyva:page-builder:connected');

    function mountContentTypes(host, stageId, translate) {
        const observer = new MutationObserver(() => {
            const header = host.querySelector('.pagebuilder-header');
            const panel = host.querySelector('.pagebuilder-panel-wrapper');
            if (!header || !panel) return;
            observer.disconnect();

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'ha-page-builder-content-types';
            button.textContent = translate('Content types');
            panel.id = 'ha-page-builder-content-types-' + stageId;
            button.setAttribute('aria-controls', panel.id);
            button.setAttribute('aria-expanded', 'false');
            header.append(button);

            const expanded = () => button.getAttribute('aria-expanded') === 'true';
            button.addEventListener('click', () => {
                const show = !expanded();
                button.setAttribute('aria-expanded', String(show));
                if (show) panel.scrollIntoView({ block: 'center', inline: 'nearest' });
            });
            host.addEventListener('keydown', event => {
                if (event.key !== 'Escape' || !expanded() || !button.getClientRects().length
                    || (event.target !== button && !panel.contains(event.target))) return;
                event.preventDefault();
                event.stopPropagation();
                button.setAttribute('aria-expanded', 'false');
                button.focus({ preventScroll: true });
            });
        });
        observer.observe(host, { childList: true, subtree: true });
    }

    function mountTemplateSave(editor, config, events, capture, registry) {
        const types = Object.entries(config.stage_config?.template_types || {});
        let url;
        try {
            if (typeof config.template_save_url === 'string') url = new URL(config.template_save_url, origin);
        } catch {
            return;
        }
        if (typeof capture !== 'function' || url?.origin !== origin || !window.FORM_KEY || !types.length
            || types.some(([key, label]) => !key || typeof label !== 'string' || !label)) return;

        let active;
        let focus;
        let sequence = 0;
        editor.saveAsTemplate = async (_, event) => {
            if (active) return;
            focus = event?.currentTarget || document.activeElement;
            const stage = editor.stage;
            const request = active = { id: ++sequence };
            send('hyva:page-builder:begin-template-save', { id: request.id, types });
            try {
                events.trigger('stage:updateAfter', { stageId: stage.id });
                const render = stage.renderingLocks.at(-1);
                const canvas = document.getElementById(stage.id)?.querySelector('.pagebuilder-canvas');
                if (!render || !canvas) throw new Error();
                const signal = AbortSignal.timeout(12000);
                const expires = new Promise((_, reject) => signal.addEventListener('abort', reject, { once: true }));
                request.content = await Promise.race([render, expires]);
                if (active !== request) return;
                if (typeof request.content !== 'string') throw new Error();
                const preview = await Promise.race([capture(canvas, {
                    scale: 1, useCORS: true, height: Math.min(4096, Math.ceil(canvas.getBoundingClientRect().height)),
                    onclone(clone) {
                        const clonedStage = clone.getElementById(stage.id);
                        clonedStage.classList.add('capture', 'interacting');
                        for (const row of clonedStage.querySelectorAll('[data-jarallax-original-styles]')) {
                            row.style.cssText = row.getAttribute('data-jarallax-original-styles');
                            const parallax = row.querySelector('[id*="jarallax-container"]');
                            if (parallax) parallax.style.display = 'none';
                        }
                        clonedStage.querySelector('.pagebuilder-canvas').scrollIntoView({ block: 'start' });
                    },
                }), expires]);
                request.image = preview.toDataURL('image/jpeg', 0.85);
                if (!request.image.startsWith('data:image/jpeg;base64,')) throw new Error();
                if (active === request) send('hyva:page-builder:template-preview', { id: request.id, image: request.image });
            } catch {
                if (active === request) send('hyva:page-builder:template-preview-failed', { id: request.id });
            }
        };

        templateSave = {
            close() {
                if (active?.busy) return;
                active = undefined;
                focus?.focus();
            },
            async submit({ id, name, createdFor }) {
                const request = active;
                if (!request?.image || request.id !== id || request.busy || request.saved || typeof name !== 'string'
                    || !name.trim() || name.length > 255 || !types.some(([key]) => key === createdFor)) return;
                request.busy = true;
                try {
                    const response = await fetch(url, {
                        method: 'POST', redirect: 'error', cache: 'no-store', signal: AbortSignal.timeout(15000),
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: new URLSearchParams({
                            form_key: window.FORM_KEY, name, createdFor, template: request.content, previewImage: request.image,
                        }),
                    });
                    if (!response.ok) throw new Error();
                    const result = await response.json();
                    if (result.status !== 'ok' && result.status !== 'error') throw new Error();
                    request.saved = result.status === 'ok';
                    send('hyva:page-builder:template-save-result', { id, saved: request.saved, message: result.message });
                    if (request.saved) {
                        const grid = registry.get('pagebuilder_stage_template_grid.pagebuilder_stage_template_grid_data_source');
                        grid?.storage().clearRequests();
                        grid?.reload();
                    }
                } catch {
                    if (!request.saved) send('hyva:page-builder:template-save-result', { id, saved: false });
                } finally {
                    request.busy = false;
                }
            },
        };
    }

    function mountEditorPicker(registry, adapter, imagePicker) {
        const prototype = adapter?.getAdapterPrototype?.()?.prototype;
        const openOriginal = prototype?.openFileBrowser;
        if (typeof openOriginal !== 'function') return;

        const filesystem = imagePicker === 'filesystem';
        const route = filesystem ? '/cms/wysiwyg_images/index/' : '/media_gallery/index/index/';
        const folder = 'wysiwyg';
        const folderId = btoa(folder).replaceAll('=', '-');
        const initial = filesystem ? { id: folderId, label: folder } : undefined;
        const preparedRoute = route + 'current_tree_path/' + folderId + '/';
        let active;
        let sequence = 0;

        function supportsEditor(editor, body) {
            return body?.isConnected && (editor.getElement?.()?.closest('.ha-page-builder-stage .inline-wysiwyg')
                || isPageBuilderEditor(registry, editor, body));
        }

        function isCurrent({ editor, body, source }) {
            return editor.getElement()?.isConnected && editor.getBody() === body && supportsEditor(editor, body)
                && source.isConnected && source.getClientRects().length;
        }

        prototype.openFileBrowser = function (payload) {
            const original = () => openOriginal.call(this, payload);
            const editor = this.activeEditor?.();
            const body = editor?.getBody?.();
            const url = this.config?.files_browser_window_url;
            const store = String(this.config?.store_id || 0);
            if (payload?.meta?.filetype !== 'image' || typeof payload.callback !== 'function'
                || editor?.id !== this.getId?.() || !supportsEditor(editor, body) || !/^\d{1,10}$/.test(store)
                || typeof url !== 'string' || !URL.canParse(url, origin)) return original();

            const prepared = new URL(url, origin);
            if (prepared.origin !== origin || prepared.search || prepared.hash || !prepared.pathname.includes(preparedRoute)
                || !/^key\/[a-f0-9]+\/$/i.test(prepared.pathname.split(preparedRoute)[1])) return original();

            let dialog = document.activeElement?.closest('.tox-dialog');
            if (!dialog) {
                const visible = [...document.querySelectorAll('.tox-dialog')].filter(element =>
                    element.getClientRects().length && element.querySelector('.tox-browse-url')
                );
                if (visible.length === 1) dialog = visible[0];
            }
            const source = dialog?.querySelector('input[type="url"]');
            if (!source) return original();
            if (active) return;
            const trigger = source.parentElement.querySelector('.tox-browse-url') ?? source;
            active = { id: ++sequence, editor, body, trigger, source, value: source.value, callback: payload.callback, original };
            send('hyva:page-builder:open-field-picker', {
                id: active.id, kind: 'editor-image', initial, store: Number(store) > 0 ? store : undefined,
            });
        };

        return {
            insert({ id, value }) {
                let inserted = false;
                if (active?.id === id && isCurrent(active) && active.source.value === active.value
                    && typeof value?.url === 'string'
                    && /^(?:\/(?!\/)|https?:\/\/)/i.test(value.url) && !/[\\\x00-\x1f\x7f]/.test(value.url)
                    && URL.canParse(value.url, origin)) {
                    const url = new URL(value.url, origin);
                    if (['http:', 'https:'].includes(url.protocol) && !url.username && !url.password) {
                        try {
                            const { callback } = active;
                            callback(value.url, { text: typeof value.title === 'string' ? value.title : '' });
                            inserted = true;
                        } catch {
                            inserted = false;
                        }
                    }
                }
                send('hyva:page-builder:field-inserted', { id, kind: 'editor-image', inserted });
            },
            release({ id, outcome }) {
                if (active?.id !== id) return;
                const current = active;
                const { trigger, source, original, value } = current;
                active = undefined;
                if (outcome === 'legacy') {
                    if (isCurrent(current) && source.value === value) original();
                } else if (source.isConnected) {
                    (trigger.isConnected ? trigger : source).focus({ preventScroll: true });
                }
            },
        };
    }

    const settingsEditors = {
        pagebuilder_text_form_content: 'pagebuilder_text_form.pagebuilder_text_form.general.content',
        pagebuilder_banner_form_message: 'pagebuilder_banner_form.pagebuilder_banner_form.contents.message',
        pagebuilder_slide_form_content: 'pagebuilder_slide_form.pagebuilder_slide_form.general.content',
    };

    function isPageBuilderEditor(registry, editor, body) {
        if (!body?.isConnected) return false;
        if (body.matches('.ha-page-builder-stage .inline-wysiwyg')) {
            const tile = body.closest('.pagebuilder-content-type');
            return ['text', 'banner', 'slide'].includes(tile?.dataset.contentType);
        }

        const textarea = editor.getElement();
        const frame = body.ownerDocument.defaultView?.frameElement;
        const container = textarea?.closest('.modal-slide.pagebuilder_modal_form_pagebuilder_modal_form_modal._show .admin__control-wysiwig');
        if (!frame || !container?.contains(frame) || textarea.tagName !== 'TEXTAREA'
            || !Object.hasOwn(settingsEditors, textarea.id)) return false;

        const field = registry.get(settingsEditors[textarea.id]);
        return field?.component === 'Magento_Ui/js/form/element/wysiwyg'
            && field.wysiwygId === textarea.id && field.inputName === textarea.name
            && field.visible?.() === true && field.disabled?.() === false;
    }

    function mountWysiwygPicker(registry, { kind, plugin, method, prepare, apply }) {
        const openOriginal = plugin?.[method];
        if (typeof openOriginal !== 'function') return;
        let active;
        let sequence = 0;

        function matches({ editor, body, html, range, placeholder }) {
            return editor.getBody() === body && isPageBuilderEditor(registry, editor, body)
                && editor.getContent() === html && body.contains(range.commonAncestorContainer)
                && (!placeholder || body.contains(placeholder));
        }

        plugin[method] = function (...args) {
            const original = () => openOriginal.apply(this, args);
            const target = prepare(this, ...args);
            const editor = target?.editor;
            const body = editor?.getBody();
            if (!isPageBuilderEditor(registry, editor, body)) return original();
            const range = editor.selection.getRng().cloneRange();
            if (!body.contains(range.commonAncestorContainer) || (target.placeholder && !body.contains(target.placeholder))) {
                return original();
            }
            if (active) return this;
            active = { ...target, id: ++sequence, original, body, range, html: editor.getContent() };
            send('hyva:page-builder:open-field-picker', { id: active.id, kind, initial: target.initial });
            return this;
        };

        return {
            insert({ id, value }) {
                let inserted = false;
                if (active?.id === id && matches(active) && !active.editor.mode?.isReadOnly?.() && typeof value === 'string') {
                    try {
                        active.editor.focus();
                        active.editor.selection.setRng(active.range);
                        inserted = apply(active, value);
                    } catch {
                        inserted = false;
                    }
                }
                send('hyva:page-builder:field-inserted', { id, kind, inserted });
            },
            release({ id, outcome }) {
                if (active?.id !== id) return;
                const current = active;
                active = undefined;
                const { original, editor, body, trigger, range, restore } = current;
                if (!isPageBuilderEditor(registry, editor, body)) return;
                const canRestore = outcome !== 'insert' && matches(current);
                editor.focus();
                if (canRestore) editor.selection.setRng(range);
                if (outcome === 'legacy') {
                    if (canRestore) {
                        restore?.();
                        original();
                    }
                } else if (outcome === 'cancel' && trigger?.getClientRects().length) {
                    trigger.focus({ preventScroll: true });
                }
            },
        };
    }

    function variableProvider(url) {
        if (typeof url !== 'string' || !URL.canParse(url, origin)) return;
        const expected = new URL(url, origin);
        if (expected.origin !== origin || expected.hash
            || !/\/mui\/index\/render\/(?:namespace\/variables_modal\/)?key\/[a-f0-9]+\/$/i.test(expected.pathname)
            || (expected.search ? expected.search !== '?namespace=variables_modal' : !expected.pathname.includes('/namespace/variables_modal/'))) return;
        return expected.href;
    }

    function isVariableDirective(value) {
        return typeof value === 'string'
            && /^\{\{(?:config path="[a-zA-Z0-9_./:-]+"|customVar code=[a-zA-Z0-9_./:-]+)}}$/.test(value);
    }

    function mountVariablePicker(registry, adapter, expectedUrl) {
        const { MagentovariablePlugin: plugin, Variables: variables } = window;
        if (typeof variables?.insertVariable !== 'function') return;
        return mountWysiwygPicker(registry, {
            kind: 'variable', plugin, method: 'loadChooser',
            prepare(owner, url, textareaId, element) {
                const editor = owner.editor;
                if (!editor || editor.id !== textareaId || !URL.canParse(url, origin)
                    || new URL(url, origin).href !== expectedUrl) return;
                const initial = editor.getBody()?.contains(element) ? owner.getElementVariablePath(element) : '';
                return {
                    editor, initial, textareaId, placeholder: initial ? element : null,
                    trigger: document.activeElement?.closest('[data-mce-name="magentovariable"]'),
                };
            },
            apply({ editor, textareaId, placeholder }, value) {
                if (!isVariableDirective(value)
                    || adapter.activeEditor() !== editor || adapter.get(textareaId) !== editor) return false;
                const previous = { textareaElementId: variables.textareaElementId, selectedPlaceholder: variables.selectedPlaceholder };
                variables.textareaElementId = textareaId;
                variables.selectedPlaceholder = placeholder;
                try {
                    variables.insertVariable(value);
                    return true;
                } finally {
                    Object.assign(variables, previous);
                }
            },
        });
    }

    function mountEditorWidgetPicker(registry, adapter) {
        return mountWysiwygPicker(registry, {
            kind: 'editor-widget', plugin: window.widgetTools, method: 'openDialog',
            prepare(tools, url) {
                if (tools.dialogOpened || !URL.canParse(url, origin)) return;
                const prepared = new URL(url, origin);
                const target = prepared.pathname.match(/\/widget\/index\/key\/[a-f0-9]+\/widget_target_id\/([a-z0-9_-]+)\/$/i)?.[1];
                const editor = adapter.activeEditor();
                if (prepared.origin !== origin || prepared.search || prepared.hash || !target || editor?.id !== target) return;

                const placeholder = tools.getActiveSelectedNode();
                const editing = tools.editMode;
                let initial = '';
                if (editing || placeholder) {
                    if (placeholder?.nodeType !== Node.ELEMENT_NODE || !placeholder.closest('.magento-widget')) return;
                    const image = placeholder.matches('img[id]') ? placeholder : placeholder.querySelector('img[id]');
                    if (!image) return;
                    try {
                        initial = window.Base64.idDecode(image.id);
                    } catch {
                        return;
                    }
                    if (!/^\{\{widget\s[\s\S]+}}$/i.test(initial)) return;
                }
                return {
                    editor, initial, placeholder,
                    trigger: document.activeElement?.closest('[data-mce-name="magentowidget"]'),
                    restore() {
                        tools.setActiveSelectedNode(placeholder);
                        tools.setEditMode(editing);
                    },
                };
            },
            apply({ editor, placeholder }, value) {
                if (!/^\{\{widget\s[\s\S]+}}$/i.test(value) || adapter.activeEditor() !== editor || adapter.get(editor.id) !== editor) return false;
                if (placeholder) {
                    editor.selection.select(placeholder);
                    editor.selection.setContent(value);
                    editor.fire('Change');
                } else {
                    adapter.insertContent(value, false);
                }
                return true;
            },
        });
    }

    function mountBlockChooser(registry, ko) {
        const prefix = 'pagebuilder_block_form.pagebuilder_block_form.general.';
        let active;
        let sequence = 0;

        document.addEventListener('click', event => {
            const button = event.target instanceof Element ? event.target.closest('.chooser-button button') : null;
            if (!button || ko.contextFor(button)?.$data?.name !== prefix + 'block_chooser_button') return;
            const chooser = registry.get(prefix + 'block_chooser');
            const field = registry.get(prefix + 'block_id');
            if (chooser?.component !== 'Magento_PageBuilder/js/form/element/block-chooser'
                || chooser.requestParameter !== 'block_id' || !ko.isObservable(chooser.meta)
                || !ko.isObservable(chooser.errorMessage) || !ko.isWriteableObservable(field?.value)) return;

            event.preventDefault();
            event.stopImmediatePropagation();
            if (active) return;
            active = { id: ++sequence, button, chooser, field };
            send('hyva:page-builder:begin-block-choice', { id: active.id, current: String(field.value() || '') });
        }, true);

        return {
            close() {
                if (active?.busy) return;
                active?.button.focus();
                active = undefined;
            },
            select({ id, blockId }) {
                const choice = active;
                if (choice?.id !== id || choice?.busy || typeof blockId !== 'string' || !/^[1-9][0-9]{0,9}$/.test(blockId)) return;
                const { chooser, field } = choice;
                const previous = String(field.value() || '');
                if (previous === blockId) {
                    send('hyva:page-builder:block-choice-result', { id, selected: true });
                    return;
                }

                choice.busy = true;
                const received = chooser.meta.subscribe(meta => {
                    if (String(meta?.block_id) === blockId) finish(true);
                });
                const failed = chooser.errorMessage.subscribe(error => {
                    if (error) finish(false);
                });
                const timeout = setTimeout(() => finish(false), 10000);
                function finish(selected) {
                    clearTimeout(timeout);
                    received.dispose();
                    failed.dispose();
                    choice.busy = false;
                    if (!selected) field.value(previous);
                    send('hyva:page-builder:block-choice-result', { id, selected });
                }
                field.value(blockId);
            },
        };
    }

    function mountHtmlPicker(ko, canInsertWidget, imagePicker, variables) {
        const defaultFolder = 'wysiwyg';
        const folderId = btoa(defaultFolder).replaceAll('=', '-');
        const mediaRoute = imagePicker === 'filesystem' ? '/cms/wysiwyg_images/index/' : '/media_gallery/index/index/';
        const choosers = {
            'action-add-widget': {
                enabled: canInsertWidget === true,
                kind: 'widget', method: 'clickInsertWidget', url: 'widgetUrl',
                route: /\/widget\/index\/widget_target_id\/HTML_ID_PLACEHOLDER\/key\/[a-f0-9]+\/$/i,
            },
            'action-add-image': {
                enabled: imagePicker === 'gallery' || imagePicker === 'filesystem',
                kind: 'image', method: 'clickInsertImage', url: 'imageUrl',
                route: new RegExp(mediaRoute + 'current_tree_path/' + folderId + '/target_element_id/HTML_ID_PLACEHOLDER/key/[a-f0-9]+/$'),
                initial: imagePicker === 'filesystem' ? { id: folderId, label: defaultFolder } : undefined,
            },
            'add-variable': {
                enabled: Boolean(variables),
                kind: 'html-variable', method: 'clickInsertVariable', url: 'variableUrl',
            },
        };
        const launchers = Object.keys(choosers).map(name => 'button.' + name).join(',');
        let active;
        let sequence = 0;

        document.addEventListener('click', event => {
            const button = event.target instanceof Element ? event.target.closest(launchers) : null;
            if (!button) return;
            const chooser = choosers[Object.keys(choosers).find(name => button.classList.contains(name))];
            if (!chooser.enabled) return;
            const field = ko.contextFor(button)?.$data;
            if (field?.component !== 'Magento_PageBuilder/js/form/element/html-code' || field.inputName !== 'html'
                || !ko.isWriteableObservable(field.value) || typeof field[chooser.method] !== 'function'
                || typeof field[chooser.url] !== 'string') return;

            const textarea = document.getElementById(field.uid);
            if (!(textarea instanceof HTMLTextAreaElement) || textarea.disabled || textarea.readOnly) return;
            const panel = button.closest('.pagebuilder_modal_form_pagebuilder_modal_form_modal._show');
            if (chooser.kind === 'html-variable' && !panel?.contains(textarea)) return;
            if (chooser.kind === 'image' && textarea.hasAttribute('data-force_static_path')) return;
            let prepared;
            try {
                prepared = new URL(field[chooser.url], origin);
            } catch {
                return;
            }
            if (chooser.kind === 'html-variable' ? prepared.href !== variables
                : prepared.origin !== origin || prepared.search || !chooser.route.test(prepared.pathname)) return;

            event.preventDefault();
            event.stopImmediatePropagation();
            if (active) return;
            active = {
                id: ++sequence, chooser, button, field, textarea, panel, value: textarea.value,
                start: textarea.selectionStart, end: textarea.selectionEnd,
            };
            send('hyva:page-builder:open-field-picker', { id: active.id, kind: chooser.kind, initial: chooser.initial });
        }, true);

        function currentField({ chooser, button, field, textarea, panel }) {
            return textarea.isConnected && !textarea.disabled && !textarea.readOnly
                && (chooser.kind !== 'html-variable' || (panel.classList.contains('_show') && panel.contains(textarea)
                    && panel.contains(button) && ko.contextFor(button)?.$data === field));
        }

        return {
            insert({ id, kind, value: markup }) {
                const canInsert = active && active.id === id && active.chooser.kind === kind && currentField(active)
                    && active.textarea.value === active.value && typeof markup === 'string'
                    && (kind === 'html-variable' ? isVariableDirective(markup)
                        : kind === 'widget' ? /^\{\{widget\b/i.test(markup) : /^<img\s/i.test(markup));
                if (canInsert) {
                    const { field, value, start, end } = active;
                    field.value(value.slice(0, start) + markup + value.slice(kind === 'image' ? start : end));
                    active.selection = [start + markup.length, (kind === 'image' ? end : start) + markup.length];
                }
                send('hyva:page-builder:field-inserted', { id, kind, inserted: Boolean(canInsert) });
            },
            release({ id, kind, outcome }) {
                if (!active || active.id !== id || active.chooser.kind !== kind) return;
                const { chooser, button, field, textarea, start, end, selection } = active;
                const current = kind !== 'html-variable' || currentField(active);
                active = undefined;
                if (!current) return;
                if (outcome === 'legacy') {
                    textarea.setSelectionRange(start, end);
                    field[chooser.method]();
                } else if (outcome === 'insert' && selection) {
                    textarea.focus({ preventScroll: true });
                    textarea.setSelectionRange(...selection);
                } else {
                    button.focus({ preventScroll: true });
                }
            },
        };
    }

    function mountUploaderPicker(ko, $, imagePicker) {
        const filesystem = imagePicker === 'filesystem';
        const route = filesystem ? '/cms/wysiwyg_images/index/' : '/media_gallery/index/index/';
        const folder = 'wysiwyg';
        const initial = filesystem ? { id: btoa(folder).replaceAll('=', '-'), label: folder } : undefined;
        const launchers = 'label[data-force_static_path="1"]';
        let active;
        let sequence = 0;

        document.addEventListener('click', event => {
            const button = event.target instanceof Element ? event.target.closest(launchers) : null;
            if (!button) return;
            const field = ko.contextFor(button)?.$data;
            const preview = button.closest('.ha-page-builder-stage .pagebuilder-image-uploader-container');
            const tile = preview?.closest('.pagebuilder-content-type');
            const panelField = field?.component === 'Magento_Ui/js/form/element/image-uploader'
                && button.closest('.pagebuilder_modal_form_pagebuilder_modal_form_modal');
            const previewField = field?.component === 'Magento_PageBuilder/js/form/element/image-uploader'
                && field.template === 'Magento_PageBuilder/form/element/uploader/preview/image'
                && tile && ko.contextFor(tile)?.$data?.contentType?.id === field.id;
            const gallery = field?.mediaGallery;
            if ((!panelField && !previewField) || button.id !== field.mediaGalleryUid
                || ko.unwrap(field.disabled) || field.isMultipleFiles || !ko.isWriteableObservable(field.value)
                || typeof field.openMediaBrowserDialog !== 'function' || typeof field.addFileFromMediaGallery !== 'function'
                || gallery?.initialOpenSubpath !== folder || !/^\d{1,10}$/.test(gallery.storeId)
                || !Array.isArray(field.value())) return;
            let prepared;
            try {
                prepared = new URL(gallery.openDialogUrl, origin);
            } catch {
                return;
            }
            if (prepared.origin !== origin || prepared.search || !prepared.pathname.includes(route)
                || !/^key\/[a-f0-9]+\/$/i.test(prepared.pathname.split(route)[1] ?? '')) return;

            event.preventDefault();
            event.stopImmediatePropagation();
            if (active) return;
            if (!button.hasAttribute('tabindex')) button.tabIndex = -1;
            active = { id: ++sequence, button, field, tile: previewField ? tile : null, files: field.value().slice() };
            send('hyva:page-builder:open-field-picker', { id: active.id, kind: 'file', initial, store: String(gallery.storeId) });
        }, true);

        return {
            insert({ id, value }) {
                let inserted = false;
                if (active?.id === id && active.button.isConnected && !ko.unwrap(active.field.disabled)
                    && typeof value?.url === 'string' && /^\/(?!\/)[^?#\\\x00-\x1f\x7f]+$/.test(value.url)
                    && Number.isSafeInteger(value.size) && value.size > 0 && /^image\/[a-z0-9.+-]+$/i.test(value.type)) {
                    const { button, field, files } = active;
                    const current = field.value();
                    if (Array.isArray(current) && current.length === files.length && current.every((file, index) => file === files[index])) {
                        $(button).val(value.url).data('size', value.size).data('mime-type', value.type).trigger('change');
                        inserted = field.value()[0]?.url?.replace(/\?rand=\d+$/, '') === value.url;
                    }
                }
                send('hyva:page-builder:field-inserted', { id, kind: 'file', inserted });
            },
            release({ id, outcome }) {
                if (active?.id !== id) return;
                const { button, field, tile } = active;
                active = undefined;
                if (outcome === 'legacy') {
                    if (button.isConnected) field.openMediaBrowserDialog(field, { target: button });
                    return;
                }

                const canFocusButton = button.getClientRects().length && getComputedStyle(button).visibility === 'visible';
                const target = tile && (outcome === 'insert' || !canFocusButton) ? tile : button;
                if (!target?.isConnected) return;
                if (!target.hasAttribute('tabindex')) target.tabIndex = -1;
                target.focus({ preventScroll: true });
            },
        };
    }

    function mountProductConditionPicker(kinds) {
        let active;
        let bypass;
        let sequence = 0;

        document.addEventListener('click', event => {
            const trigger = event.target instanceof Element ? event.target.closest('a.rule-chooser-trigger') : null;
            if (!trigger || trigger === bypass) return;
            const field = trigger?.closest('.rule-param');
            const input = field?.querySelector('input.input-text.element-value-changer');
            const namespace = input?.dataset.formPart;
            const row = field?.closest('li');
            const apply = field?.querySelector('.rule-param-apply');
            const href = row?.querySelector('.rule-chooser')?.getAttribute('url');
            const attribute = row?.querySelector('input[name$="[attribute]"]');
            const kind = attribute?.value;
            if (!['pagebuilder_products_form', 'pagebuilder_products_carousel_form'].includes(namespace)
                || !kinds.includes(kind)
                || !apply || !href || !input.id.endsWith('__value') || input.disabled || input.readOnly) return;
            if (kind === 'category_ids' && input.value.trim()
                && !input.value.split(',').every(id => /^[1-9][0-9]{0,9}$/.test(id.trim()))) return;

            let endpoint;
            try {
                endpoint = new URL(href, origin);
            } catch {
                return;
            }
            const tail = '/catalog_rule/promo_widget/chooser/attribute/' + kind + '/form/' + namespace + '_condition_source/';
            if (endpoint.origin !== origin || endpoint.search || !endpoint.pathname.includes(tail)
                || !/^(?:key\/[a-f0-9]+\/)?$/i.test(endpoint.pathname.split(tail)[1])) return;

            event.preventDefault();
            event.stopImmediatePropagation();
            if (active) return;
            active = { id: ++sequence, trigger, apply, field, input, attribute, kind, value: input.value };
            send('hyva:page-builder:open-field-picker', {
                id: active.id, kind, initial: { url: endpoint.href, value: active.value },
            });
        }, true);

        return {
            insert({ id, kind, value: selection }) {
                const categories = kind === 'category_ids';
                const valid = active?.id === id && active.kind === kind && active.input.isConnected && active.apply.isConnected
                    && !active.input.disabled && !active.input.readOnly && active.input.value === active.value
                    && active.attribute.isConnected && active.attribute.value === kind
                    && Array.isArray(selection) && selection.every(value => typeof value === 'string' && value
                        && (!categories || /^[1-9][0-9]{0,9}$/.test(value)));
                if (valid) {
                    active.input.value = categories
                        ? [...new Set(selection)].sort((a, b) => Number(a) - Number(b)).join(',')
                        : selection.join(', ');
                    active.apply.click();
                }
                send('hyva:page-builder:field-inserted', { id, kind, inserted: Boolean(valid) });
            },
            release({ id, kind, outcome }) {
                if (active?.id !== id || active.kind !== kind) return;
                const { field, trigger } = active;
                active = undefined;
                if (outcome === 'legacy') {
                    bypass = trigger;
                    try {
                        trigger.click();
                    } finally {
                        bypass = undefined;
                    }
                } else {
                    (outcome === 'insert' ? field.querySelector('a.label') : trigger)?.focus({ preventScroll: true });
                }
            },
        };
    }

    function preparedLinkOptions(child, kind) {
        if (!Array.isArray(child.cacheOptions?.tree) || child.searchOptions || child.separator !== 'optgroup'
            || typeof child.isLabelDecoration !== 'function') return;
        const choices = new Map();
        function collect(options, ancestors) {
            for (const option of options) {
                if (!option) continue;
                const label = typeof option.label === 'string' ? option.label : '';
                const value = String(option.value ?? '');
                const children = option.optgroup;
                if (label && /^[1-9][0-9]{0,9}$/.test(value)
                    && !(children && child.lastSelectable) && !child.isLabelDecoration(option)) {
                    const path = kind === 'page-link' && typeof option.identifier === 'string' ? option.identifier : ancestors;
                    choices.set(value, { option, value, label, path });
                }
                if (Array.isArray(children)) {
                    collect(children, [ancestors, label].filter(Boolean).join(' / '));
                }
            }
        }
        collect(child.cacheOptions.tree, '');
        return choices;
    }

    function mountLinkPicker(registry, ko, kinds) {
        const names = new Set([
            'pagebuilder_image_form.pagebuilder_image_form.general.link_url',
            'pagebuilder_banner_form.pagebuilder_banner_form.contents.link_url',
            'pagebuilder_slide_form.pagebuilder_slide_form.general.link_url',
            'pagebuilder_button_item_form.pagebuilder_button_item_form.content.button_link',
        ]);
        const components = {
            product: 'Magento_Catalog/js/components/product-ui-select',
            category: 'Magento_Ui/js/form/element/ui-select',
            page: 'Magento_PageBuilder/js/form/element/page-ui-select',
        };
        const selector = '.pagebuilder_modal_form_pagebuilder_modal_form_modal._show .url-input-element-linked-element .action-select-wrap';
        let active;
        let sequence = 0;

        function current(trigger) {
            if (!trigger.isConnected || !trigger.matches(selector)) return;
            const child = ko.contextFor(trigger)?.$data;
            const type = child?.name?.match(/\.(product|category|page)$/)?.[1];
            const kind = type + '-link';
            if (!type || !kinds.includes(kind) || child.component !== components[type] || child.uid !== trigger.id
                || child.multiple !== false || ko.unwrap(child.disabled) || !ko.isWriteableObservable(child.value)) return;
            const name = child.name.slice(0, -type.length - 1);
            if (!names.has(name)) return;
            const field = registry.get(name);
            if (field?.component !== 'Magento_Ui/js/form/element/url-input' || typeof field.getLinkedElementName !== 'function'
                || !ko.isObservable(field.linkType) || field.linkType() !== type || field.getLinkedElementName()?.() !== child) return;
            return { child, kind };
        }

        function open(event) {
            if (!(event.target instanceof Element)) return;
            const trigger = event.target.closest(selector);
            if (!trigger || (event.type === 'click'
                ? !event.target.closest('[data-role="advanced-select"]') || event.target.closest('[data-action="remove-selected-item"]')
                : event.target !== trigger || !['Enter', ' '].includes(event.key))) return;
            const { child, kind } = current(trigger) ?? {};
            if (!child || child.listVisible()) return;
            const value = String(child.value() ?? '');
            if (value && !/^[1-9][0-9]{0,9}$/.test(value)) return;
            let initial;
            if (kind === 'product-link') {
                if (typeof child.searchUrl !== 'string' || typeof child.validationUrl !== 'string') return;
                initial = { search: child.searchUrl, validation: child.validationUrl, value };
            } else {
                const choices = preparedLinkOptions(child, kind);
                if (!choices) return;
                initial = { options: Array.from(choices.values(), ({ value, label, path }) => ({ value, label, path })), value };
            }

            event.preventDefault();
            event.stopImmediatePropagation();
            if (active) return;
            active = { id: ++sequence, trigger, child, kind, value };
            send('hyva:page-builder:open-field-picker', { id: active.id, kind, initial });
        }
        document.addEventListener('click', open, true);
        document.addEventListener('keydown', open, true);

        return {
            insert({ id, kind, value: selection }) {
                let inserted = false;
                const isProduct = kind === 'product-link';
                const value = String(isProduct ? selection?.value ?? '' : selection ?? '');
                if (active?.id === id && active.kind === kind && current(active.trigger)?.child === active.child
                    && String(active.child.value() ?? '') === active.value && /^[1-9][0-9]{0,9}$/.test(value)) {
                    const { child } = active;
                    const option = isProduct ? selection : preparedLinkOptions(child, kind)?.get(value)?.option;
                    if (typeof option?.label === 'string') {
                        if (value !== active.value) {
                            if (isProduct) child.success({ options: [option], total: 1 });
                            child.toggleOptionSelected(option);
                        }
                        inserted = String(child.value()) === value;
                    }
                }
                send('hyva:page-builder:field-inserted', { id, kind, inserted });
            },
            release({ id, kind, outcome }) {
                if (active?.id !== id || active.kind !== kind) return;
                const { trigger, child } = active;
                active = undefined;
                if (current(trigger)?.child !== child) return;
                trigger.focus({ preventScroll: true });
                if (outcome === 'legacy') child.toggleListVisible();
            },
        };
    }

    function resolveEditorAsset(src, matches) {
        if (typeof src !== 'string' || !URL.canParse(src, origin)) return src;
        const url = new URL(src, origin);
        const path = url.pathname.match(/\/static\/(?:version\d+\/)?adminhtml\/_view\/[a-z0-9_]+\/(.+)$/i)?.[1];
        return url.origin === origin && !url.search && !url.hash && path && matches(path) ? window.require.toUrl(path) : src;
    }

    function resolveEditorPluginAssets(contentTypes) {
        const isWidgetImage = path => /^[a-z0-9]+_[a-z0-9_]+\/(?:[a-z0-9_-]+\/)*[a-z0-9_-]+\.(?:png|gif|jpe?g|svg|webp)$/i.test(path);
        for (const type of Object.values(contentTypes)) {
            const plugins = type.additional_data?.wysiwygConfig?.wysiwygConfigData?.adapter?.plugins;
            if (!Array.isArray(plugins)) continue;
            for (const plugin of plugins) {
                if (!['magentowidget', 'magentovariable'].includes(plugin?.name)) continue;
                const asset = 'mage/adminhtml/wysiwyg/tiny_mce/plugins/' + plugin.name + '/editor_plugin.js';
                plugin.src = resolveEditorAsset(plugin.src, path => path === asset);
                if (plugin.name === 'magentowidget' && plugin.options) {
                    const options = plugin.options;
                    options.error_image_url = resolveEditorAsset(options.error_image_url, isWidgetImage);
                    for (const [name, src] of Object.entries(options.placeholders ?? {})) {
                        options.placeholders[name] = resolveEditorAsset(src, isWidgetImage);
                    }
                }
            }
        }
    }

    function open({ html: initial, templates, canSaveTemplate, canChooseBlock, canInsertWidget, imagePicker, variableUrl,
        canChooseSkus, canChooseCategories, linkPickers }) {
        if (typeof window.require !== 'function') {
            send('hyva:page-builder:failed');
            return;
        }
        window.require([
            'uiRegistry', 'knockout', 'Magento_PageBuilder/js/page-builder', 'Magento_PageBuilder/js/events',
            'Magento_PageBuilder/js/stage-builder', 'Magento_PageBuilder/js/acl', 'html2canvas', 'jquery', 'mage/translate'
        ], (registry, ko, PageBuilder, events, buildStage, acl, capture, $, translate) => {
            const find = () => registry.filter(component =>
                typeof component.pageBuilderEditButtonClick === 'function'
                && component.inputName === inputName)[0];
            const started = Date.now();
            const wait = setInterval(() => {
                const component = find();
                if (component) {
                    clearInterval(wait);
                    start(component);
                } else if (Date.now() - started > 16000) {
                    clearInterval(wait);
                    send('hyva:page-builder:failed');
                }
            }, 80);

            function start(component) {
                try {
                    const config = component.wysiwygConfigData();
                    if (!config?.content_types || config.acl?.widget === false) {
                        send('hyva:page-builder:failed');
                        return;
                    }
                    resolveEditorPluginAssets(config.content_types);

                    const editor = new PageBuilder({
                        ...config, isFullScreen: true, pagebuilder_content_snapshot: false, pagebuilder_button: false
                    }, initial);
                    const id = editor.id;
                    let baseline;
                    let current = initial;
                    let requested = false;
                    events.on('stage:' + id + ':masterFormatRenderAfter', ({ value }) => {
                        current = value;
                        if (baseline === undefined) {
                            baseline = value;
                            send('hyva:page-builder:ready');
                        }
                        if (requested) {
                            requested = false;
                            send('hyva:page-builder:output', { html: value === baseline ? initial : value });
                        }
                    });
                    apply = () => {
                        if (baseline === undefined || requested) return;
                        requested = true;
                        events.trigger('stage:updateAfter', { stageId: id });
                    };
                    if (typeof templates === 'string' && templates && acl.isAllowed(acl.resources.TEMPLATE_APPLY)) {
                        const endpoint = new URL(templates, origin);
                        if (endpoint.origin === origin) {
                            stockChooser = editor.toggleTemplateManger.bind(editor);
                            editor.toggleTemplateManger = () => {
                                templateFocus = document.activeElement;
                                send('hyva:page-builder:browse-templates');
                            };
                            let busy = false;
                            applyTemplate = async templateId => {
                                if (busy || !Number.isSafeInteger(templateId) || templateId < 1) return;
                                busy = true;
                                try {
                                    endpoint.searchParams.set('id', templateId);
                                    const response = await fetch(endpoint, {
                                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                                        cache: 'no-store', redirect: 'error', signal: AbortSignal.timeout(10000),
                                    });
                                    if (!response.ok) throw new Error();
                                    const { id: recordId, template } = await response.json();
                                    if (recordId !== templateId || typeof template !== 'string' || !template) throw new Error();
                                    const original = current;
                                    editor.destroy();
                                    try {
                                        await buildStage(editor.stage, template);
                                    } catch (error) {
                                        editor.destroy();
                                        await buildStage(editor.stage, original);
                                        throw error;
                                    }
                                    send('hyva:page-builder:template-applied', { id: templateId });
                                } catch {
                                    send('hyva:page-builder:template-failed', { id: templateId });
                                } finally {
                                    busy = false;
                                }
                            };
                        }
                    }
                    if (canSaveTemplate === true && acl.isAllowed(acl.resources.TEMPLATE_SAVE)) {
                        mountTemplateSave(editor, config, events, capture, registry);
                    }
                    if (canChooseBlock === true) {
                        blockChooser = mountBlockChooser(registry, ko);
                    }
                    const variables = variableProvider(variableUrl);
                    if (canInsertWidget === true || imagePicker || variables) {
                        htmlPicker = mountHtmlPicker(ko, canInsertWidget, imagePicker, variables);
                    }
                    if (imagePicker === 'gallery' || imagePicker === 'filesystem') {
                        uploaderPicker = mountUploaderPicker(ko, $, imagePicker);
                        window.require(['wysiwygAdapter'], adapter => { editorPicker = mountEditorPicker(registry, adapter, imagePicker); });
                    }
                    if (variables) {
                        window.require(['Magento_Variable/variables', 'wysiwygAdapter'], (_, adapter) => {
                            variablePicker = mountVariablePicker(registry, adapter, variables);
                        });
                    }
                    if (canInsertWidget === true) {
                        window.require(['mage/adminhtml/wysiwyg/widget', 'wysiwygAdapter'], (_, adapter) => {
                            editorWidgetPicker = mountEditorWidgetPicker(registry, adapter);
                        });
                    }
                    if (canChooseSkus === true || canChooseCategories === true) {
                        productConditionPicker = mountProductConditionPicker([
                            ...(canChooseSkus === true ? ['sku'] : []),
                            ...(canChooseCategories === true ? ['category_ids'] : []),
                        ]);
                    }
                    if (Array.isArray(linkPickers) && linkPickers.length) {
                        linkPicker = mountLinkPicker(registry, ko, linkPickers);
                    }

                    const host = document.createElement('div');
                    host.className = 'ha-page-builder-stage';
                    const mount = document.createElement('div');
                    mount.setAttribute('data-bind', 'scope: provideEditor');
                    const template = document.createElement('div');
                    template.setAttribute('data-bind', 'template: { name: template }');
                    mount.append(template);
                    host.append(mount);
                    document.body.append(host);
                    mountContentTypes(host, id, translate);
                    ko.applyBindings({ provideEditor: callback => callback(editor) }, mount);
                } catch {
                    send('hyva:page-builder:failed');
                }
            }
        }, () => send('hyva:page-builder:failed'));
    }
})();
