/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const bundle = new URL('tiptap.js', document.currentScript.src);
    const mediaBundle = new URL('media-picker.js', document.currentScript.src);
    const variableBundle = new URL('variable-picker.js', document.currentScript.src);
    const directivePattern = /\{\{(widget|media|store|config|customvar|block|trans)\b(?:"[^"]*"|'[^']*'|[^"'{}])*\}\}/gi;

    async function mount(root) {
        const source = root.querySelector('[data-rich-source]');
        if (source.disabled) return;

        if (root.dataset.unicodeRule) {
            const validate = () => {
                const invalid = root.dataset.unicodeRule === 'utf8mb4'
                    ? source.value.match(/[\uD800-\uDFFF]/gu)?.map(char => 'U+' + char.charCodeAt(0).toString(16).toUpperCase())
                    : source.value.match(/[\u{10000}-\u{10FFFF}]/gu);
                source.setCustomValidity(invalid?.length
                    ? root.dataset.invalidCharacters.replace('{characters}', [...new Set(invalid)].join(', '))
                    : '');
            };
            source.addEventListener('input', validate);
            validate();
        }
        if (!root.dataset.visualMode) return;

        const mode = root.querySelector('[data-rich-mode]');
        const status = root.querySelector('[data-rich-status]');
        const panel = root.querySelector('[data-rich-panel]');
        const buttons = [...root.querySelectorAll('[data-rich-command]')];
        const blockStyle = root.querySelector('[data-rich-block-style]');
        const textAlignment = root.querySelector('[data-rich-text-alignment]');
        const dialog = root.querySelector('[data-rich-dialog]');
        const insert = root.querySelector('[data-rich-insert]');
        const insertError = root.querySelector('[data-rich-insert-error]');
        const browseMedia = root.querySelector('[data-rich-browse-media]');
        const mediaDialog = root.querySelector('[data-media-picker]');
        const variable = root.querySelector('[data-rich-variable]');
        const variableDialog = root.querySelector('[data-variable-picker]');
        const table = root.querySelector('[data-rich-table]');
        const tableDialog = root.querySelector('[data-rich-table-dialog]');
        const widget = root.querySelector('[data-rich-widget]');
        const widgetDialog = root.querySelector('[data-rich-widget-dialog]');
        const widgetFrame = widgetDialog?.querySelector('[data-rich-widget-frame]');
        const nativeWidget = widget && document.getElementById('hyva-admin-inline-widget');
        const tokens = new Map();
        const tableMetadata = new Map();
        let tables;
        let markup;
        let editor;
        let original = '';
        let initialDoc = '';
        let activeCommand;
        let updatingFormats = false;
        let cancelDeferredOpen = () => {};
        const isLocked = () => source.matches(':disabled');

        function syncEditable() {
            if (!editor) return;
            const editable = !isLocked();
            if (editor.isEditable !== editable) editor.setEditable(editable, false);
            editor.view.dom.setAttribute('aria-readonly', String(!editable));
            updateToolbar();
        }

        const disabledObserver = new MutationObserver(syncEditable);
        disabledObserver.observe(source, { attributeFilter: ['disabled'] });
        for (let ancestor = source.parentElement; ancestor; ancestor = ancestor.parentElement) {
            if (ancestor.matches('fieldset')) {
                disabledObserver.observe(ancestor, { attributeFilter: ['disabled'] });
            }
        }

        function remember(raw, label) {
            const id = String(tokens.size);
            tokens.set(id, { raw, label });
            return id;
        }

        function encode(html) {
            const template = markup.parse(html, true);
            if (!template) return null;
            if (tables && !tables.prepare(template.content, tableMetadata)) return null;
            markup.prepareAlignment(template.content);
            const widgets = new Map();
            const fragment = document.createElement('template');
            for (const [markup, kind] of html.matchAll(directivePattern)) {
                if (kind.toLowerCase() !== 'widget') continue;
                fragment.innerHTML = markup;
                const text = fragment.content.textContent;
                if (!widgets.has(text)) widgets.set(text, []);
                widgets.get(text).push(markup);
            }
            const nodes = document.createTreeWalker(template.content, NodeFilter.SHOW_TEXT);
            const matches = [];
            while (nodes.nextNode()) {
                if (!nodes.currentNode.parentElement?.closest('code,pre')) {
                    matches.push(nodes.currentNode);
                }
            }
            for (const text of matches) {
                const contents = document.createDocumentFragment();
                let offset = 0;
                for (const match of text.data.matchAll(directivePattern)) {
                    const tag = document.createElement('span');
                    tag.dataset.hyvaDirective = remember(widgets.get(match[0])?.shift() ?? match[0], match[1]);
                    tag.textContent = match[1];
                    contents.append(text.data.slice(offset, match.index), tag);
                    offset = match.index + match[0].length;
                }
                if (offset > 0) {
                    contents.append(text.data.slice(offset));
                    text.replaceWith(contents);
                }
            }
            if (template.content.childNodes.length && [...template.content.childNodes].every(node =>
                node.nodeType === Node.TEXT_NODE || node instanceof HTMLElement && node.hasAttribute('data-hyva-directive')
            )) {
                const paragraph = document.createElement('p');
                paragraph.append(template.content);
                template.content.append(paragraph);
            }
            return template.innerHTML;
        }

        function saveContent() {
            const content = JSON.stringify(editor.getJSON());
            const value = content === initialDoc ? original : authoredContent();
            if (source.value !== value) {
                source.value = value;
                source.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }

        function authoredContent() {
            if (editor.isEmpty) return '';
            const html = editor.getHTML();
            const restored = tables && html.includes('data-hyva-table-') ? tables.restore(html, tableMetadata) : html;
            return markup.restoreAlignment(restored).replace(/<span data-hyva-directive="(\d+)">[^<]*<\/span>/g,
                (token, id) => tokens.get(id)?.raw ?? token);
        }

        function setSourceMode() {
            editor?.destroy();
            editor = null;
            panel.hidden = true;
            source.hidden = false;
            mode.textContent = root.dataset.readyLabel;
            mode.setAttribute('aria-pressed', 'false');
        }

        async function openEditor(moveFocus) {
            cancelDeferredOpen();
            mode.disabled = true;
            try {
                const { Editor, Node: TiptapNode, StarterKit, Image, AdminTables,
                    AdminTextAlignment, parseEditorMarkup, prepareTables, compareTableMarkup, restoreTables,
                    prepareTextAlignment, restoreTextAlignment } = await import(bundle.href);
                if (!moveFocus && document.activeElement === source) return;
                original = source.value;
                tokens.clear();
                tableMetadata.clear();
                markup = { parse: parseEditorMarkup, prepareAlignment: prepareTextAlignment, restoreAlignment: restoreTextAlignment };
                tables = tableDialog ? {
                    prepare: prepareTables, compare: compareTableMarkup, restore: restoreTables,
                } : null;
                const directive = TiptapNode.create({
                    name: 'magentoDirective',
                    inline: true,
                    group: 'inline',
                    atom: true,
                    addAttributes: () => ({ token: { default: null, rendered: false } }),
                    parseHTML: () => [{
                        tag: 'span[data-hyva-directive]',
                        getAttrs: tag => tokens.has(tag.dataset.hyvaDirective) ? { token: tag.dataset.hyvaDirective } : false
                    }],
                    renderHTML: ({ node }) => [
                        'span', { 'data-hyva-directive': node.attrs.token }, tokens.get(node.attrs.token)?.label ?? ''
                    ]
                });
                const encoded = encode(original);
                if (encoded === null) {
                    setSourceMode();
                    status.textContent = root.dataset.unsafeHtml;
                    return;
                }
                editor = new Editor({
                    element: root.querySelector('[data-rich-mount]'),
                    content: encoded,
                    parseOptions: { preserveWhitespace: true },
                    editable: !isLocked(),
                    injectCSS: false,
                    extensions: [
                        StarterKit.configure({
                            trailingNode: false,
                            link: { openOnClick: false, autolink: false, HTMLAttributes: { target: null, rel: null } }
                        }),
                        root.dataset.richMediaUrl ? mediaImage(Image) : Image,
                        ...(tables ? [AdminTables] : []),
                        AdminTextAlignment,
                        directive
                    ],
                    editorProps: {
                        attributes: {
                            role: 'textbox',
                            'aria-multiline': 'true',
                            'aria-labelledby': source.id + '-label',
                            'aria-required': String(source.required)
                        }
                    }
                });
                const normalize = tableMetadata.size ? tables.compare : value => value;
                if (original.trim() && normalize(editor.getHTML()) !== normalize(encoded)) {
                    setSourceMode();
                    status.textContent = root.dataset.unsafeHtml;
                    return;
                }
                initialDoc = JSON.stringify(editor.getJSON());
                syncEditable();
                editor.on('update', saveContent);
                editor.on('transaction', updateToolbar);
                panel.hidden = false;
                source.hidden = true;
                status.textContent = '';
                mode.textContent = root.dataset.sourceLabel;
                mode.setAttribute('aria-pressed', 'true');
                if (moveFocus) editor.commands.focus();
            } catch {
                setSourceMode();
                status.textContent = root.dataset.editorError;
            } finally {
                mode.disabled = false;
            }
        }

        const format = {
            bold: 'toggleBold',
            italic: 'toggleItalic',
            underline: 'toggleUnderline',
            bulletList: 'toggleBulletList',
            orderedList: 'toggleOrderedList',
            blockquote: 'toggleBlockquote'
        };

        function updateToolbar() {
            for (const button of buttons) {
                const command = button.dataset.richCommand;
                if (command in format) button.setAttribute('aria-pressed', String(editor.isActive(command)));
            }
            if (nativeWidget) widget.textContent = widgetSelection() ? widget.dataset.editLabel : widget.dataset.insertLabel;

            const heading = editor.isActive('heading');
            const block = heading ? 'heading' : (editor.isActive('paragraph') ? 'paragraph' : null);
            const style = heading ? String(editor.getAttributes('heading').level) : (block ?? '');
            let canAlign = Boolean(block);
            const { from, to } = editor.state.selection;
            if (!canAlign && from !== to) {
                editor.state.doc.nodesBetween(from, to, node => {
                    canAlign ||= ['paragraph', 'heading'].includes(node.type.name);
                    return !canAlign;
                });
            }
            updatingFormats = true;
            updateFormatControl(blockStyle, style, isLocked());
            updateFormatControl(textAlignment, block ? editor.getAttributes(block).textAlignment ?? '' : '', isLocked() || !canAlign);
            updatingFormats = false;
        }

        function updateFormatControl(control, value, disabled) {
            if (!control) return;
            control.disabled = disabled;
            if (control.value !== value) {
                control.value = value;
                control.dispatchEvent(new Event('change'));
            }
        }

        blockStyle?.addEventListener('change', () => {
            if (!editor || updatingFormats || isLocked()) return;
            const value = blockStyle.value;
            const command = editor.chain().focus();
            if (value === 'paragraph') command.setParagraph().run();
            else if (/^[1-6]$/.test(value)) command.setHeading({ level: Number(value) }).run();
        });

        textAlignment?.addEventListener('change', () => {
            if (!editor || updatingFormats || isLocked()) return;
            editor.chain().focus().setAdminTextAlignment(textAlignment.value || null).run();
        });

        for (const button of buttons) {
            button.addEventListener('mousedown', event => event.preventDefault());
            button.addEventListener('click', () => {
                if (!editor) return;
                const command = button.dataset.richCommand;
                if (command in format) {
                    editor.chain().focus()[format[command]]().run();
                    return;
                }
                activeCommand = command;
                root.querySelector('[data-rich-insert-label]').textContent = button.getAttribute('aria-label') || button.textContent.trim();
                insert.value = command === 'link' ? editor.getAttributes('link').href ?? '' : '';
                insert.setCustomValidity('');
                insertError.textContent = '';
                if (browseMedia) browseMedia.hidden = command !== 'image';
                dialog.showModal();
            });
        }

        function applyInsert() {
            if (!editor) return;
            const value = insert.value.trim();
            if (activeCommand === 'directive') {
                if (!insertDirective(value)) {
                    insertError.textContent = root.dataset.directiveError;
                    return;
                }
            } else if (activeCommand === 'image') {
                if (!imageUrlAllowed(value) || !editor.commands.setImage({ src: value })) {
                    insert.setCustomValidity(root.dataset.linkError);
                    insert.reportValidity();
                    return;
                }
            } else if (value) {
                if (!editor.chain().extendMarkRange('link').setLink({ href: value }).run()) {
                    insert.setCustomValidity(root.dataset.linkError);
                    insert.reportValidity();
                    return;
                }
                if (editor.state.selection.empty) {
                    editor.commands.insertContent({ type: 'text', text: value });
                }
            } else {
                editor.chain().extendMarkRange('link').unsetLink().run();
            }
            dialog.close();
            editor.commands.focus();
        }

        function insertDirective(value, label, target) {
            const match = [...value.matchAll(directivePattern)].find(candidate => candidate[0] === value);
            if (!match || (target && (editor !== target.editor || editor.state.doc !== target.doc))) return false;
            const content = {
                type: 'magentoDirective',
                attrs: { token: remember(value, label ?? match[1]) }
            };
            return target ? editor.commands.insertContentAt({ from: target.from, to: target.to }, content)
                : editor.commands.insertContent(content);
        }

        function widgetSelection() {
            const { node, from, to } = editor.state.selection;
            const raw = node?.type.name === 'magentoDirective' ? tokens.get(node.attrs.token)?.raw : '';
            return /^\{\{widget\s/i.test(raw) ? { raw, editor, doc: editor.state.doc, from, to } : null;
        }

        if (variable && variableDialog) {
            import(variableBundle.href).then(({ bindVariablePicker }) => {
                bindVariablePicker(variable, variableDialog, {
                    available: () => !!editor && !isLocked(),
                    insert: (value, label) => !!editor && !isLocked() && insertDirective(value, label),
                    focus: () => editor?.commands.focus(),
                });
            }).catch(() => { variable.hidden = true; });
        }

        if (table && tableDialog) {
            const title = tableDialog.querySelector('[data-table-title]');
            const insertPanel = tableDialog.querySelector('[data-table-insert]');
            const editPanel = tableDialog.querySelector('[data-table-edit]');
            const rowCount = tableDialog.querySelector('[data-table-rows]');
            const columnCount = tableDialog.querySelector('[data-table-columns]');
            const header = tableDialog.querySelector('[data-table-header]');
            const tableCommands = [...tableDialog.querySelectorAll('[data-table-command]')];

            function insertTable() {
                if (!editor || isLocked() || !rowCount.reportValidity() || !columnCount.reportValidity()) return;
                if (editor.commands.insertTable({ rows: rowCount.valueAsNumber, cols: columnCount.valueAsNumber,
                    withHeaderRow: header.checked })) tableDialog.close('apply');
            }

            table.addEventListener('mousedown', event => event.preventDefault());
            table.addEventListener('click', () => {
                if (!editor || isLocked()) return;
                const editing = editor.isActive('table');
                title.textContent = editing ? tableDialog.dataset.editTitle : tableDialog.dataset.insertTitle;
                insertPanel.hidden = editing;
                editPanel.hidden = !editing;
                rowCount.disabled = columnCount.disabled = editing;
                for (const button of tableCommands) button.disabled = !editing || !editor.can()[button.dataset.tableCommand]();
                table.focus();
                tableDialog.returnValue = '';
                tableDialog.showModal();
                (editing ? tableCommands.find(button => !button.disabled) : rowCount)?.focus();
            });
            tableDialog.querySelector('[data-table-close]').addEventListener('click', () => tableDialog.close());
            tableDialog.querySelector('[data-table-apply]').addEventListener('click', insertTable);
            tableDialog.addEventListener('close', () => {
                rowCount.disabled = columnCount.disabled = true;
                if (tableDialog.returnValue === 'apply') editor?.commands.focus();
                else table.focus();
            });
            for (const input of [rowCount, columnCount]) {
                input.addEventListener('keydown', event => {
                    if (event.key !== 'Enter' || event.isComposing) return;
                    event.preventDefault();
                    insertTable();
                });
            }
            for (const button of tableCommands) {
                button.addEventListener('click', () => {
                    if (editor && !isLocked() && editor.commands[button.dataset.tableCommand]()) tableDialog.close('apply');
                });
            }
        }

        function imageUrlAllowed(value) {
            if (!value) return false;
            try {
                return ['https:', 'http:'].includes(new URL(value, window.location.href).protocol);
            } catch {
                return false;
            }
        }

        function mediaPreview(sourceUrl) {
            const match = /^\{\{media\s+url=(?:"([^"]+)"|'([^']+)')\s*\}\}$/.exec(sourceUrl);
            if (!match) return null;
            const path = match[1] ?? match[2];
            if (path.startsWith('/') || path.includes('\\')) return null;
            try {
                const base = new URL(root.dataset.richMediaUrl);
                const image = new URL(path, base);
                return ['https:', 'http:'].includes(base.protocol) && image.origin === base.origin
                    && image.pathname.startsWith(base.pathname) && !image.hash && !image.search ? image.href : null;
            } catch {
                return null;
            }
        }

        function mediaImage(Image) {
            return Image.extend({
                addNodeView() {
                    return ({ node }) => {
                        const dom = document.createElement('img');
                        // Resolve the preview without changing the saved Magento directive.
                        const src = mediaPreview(node.attrs.src) ?? node.attrs.src;
                        if (src && !src.startsWith('{{') && imageUrlAllowed(src)) dom.src = src;
                        for (const name of ['alt', 'title', 'width', 'height']) {
                            if (node.attrs[name] != null) dom.setAttribute(name, node.attrs[name]);
                        }
                        return { dom };
                    };
                },
            });
        }

        if (browseMedia && mediaDialog) {
            let openMedia;
            let opening = false;
            browseMedia.addEventListener('click', async () => {
                if (!editor || isLocked() || opening) return;
                opening = true;
                insertError.textContent = '';
                try {
                    const { createMediaPicker } = await import(mediaBundle.href);
                    openMedia ??= createMediaPicker(mediaDialog, {
                        formKey: source.form.elements.namedItem('form_key').value,
                        selectImage(content) {
                            if (!editor || isLocked() || typeof content !== 'string') return false;
                            const template = document.createElement('template');
                            template.innerHTML = content;
                            const image = template.content.firstElementChild;
                            if (image?.tagName !== 'IMG' || template.content.children.length !== 1) return false;
                            const src = image.getAttribute('src') ?? '';
                            if (!mediaPreview(src) && (!/^https?:\/\//i.test(src) || !imageUrlAllowed(src))) return false;
                            return editor.commands.setImage({ src, alt: image.getAttribute('alt') });
                        },
                        afterSelect() {
                            dialog.close();
                            editor?.commands.focus();
                        },
                    });
                    if (dialog.open && activeCommand === 'image' && !isLocked()) {
                        browseMedia.focus();
                        openMedia();
                    }
                } catch {
                    insertError.textContent = browseMedia.dataset.loadError;
                } finally {
                    opening = false;
                }
            });
        }

        if (widget && widgetFrame) {
            if (nativeWidget) widget.setAttribute('aria-controls', nativeWidget.id);
            const onWidgetMessage = event => {
                if (event.origin !== window.location.origin || event.source !== widgetFrame.contentWindow
                    || !widgetDialog.open || !editor) return;
                const { type, directive } = event.data ?? {};
                if (type === 'hyva-admin:widget-close'
                    || (type === 'hyva-admin:widget-insert' && typeof directive === 'string'
                        && /^\{\{widget\b/i.test(directive) && insertDirective(directive))) {
                    widgetDialog.close();
                    editor.commands.focus();
                }
            };
            const openLegacy = () => {
                widgetFrame.src = widgetDialog.dataset.url;
                window.addEventListener('message', onWidgetMessage);
                widgetDialog.showModal();
            };
            widget.addEventListener('mousedown', event => event.preventDefault());
            widget.addEventListener('click', () => {
                if (!editor || isLocked()) return;
                const target = nativeWidget && widgetSelection();
                const openSource = () => {
                    setSourceMode();
                    source.focus();
                };
                const opened = nativeWidget && !nativeWidget.dispatchEvent(new CustomEvent('hyva:admin-rich-text:open-widget', {
                    cancelable: true,
                    detail: {
                        formKey: source.form.elements.namedItem('form_key').value,
                        directive: target?.raw ?? '',
                        insert: value => !!editor && !isLocked() && insertDirective(value, undefined, target),
                        focus: () => editor?.commands.focus(),
                        trigger: widget,
                        openLegacy,
                        openSource,
                    },
                }));
                if (!opened) (target ? openSource : openLegacy)();
            });
            widgetDialog.querySelector('[data-rich-widget-close]').addEventListener('click', () => widgetDialog.close());
            widgetDialog.addEventListener('close', () => {
                window.removeEventListener('message', onWidgetMessage);
                widgetFrame.removeAttribute('src');
            });
        }

        insert.addEventListener('input', () => insert.setCustomValidity(''));
        insert.addEventListener('keydown', event => {
            if (event.key !== 'Enter' || event.isComposing) return;
            event.preventDefault();
            applyInsert();
        });
        root.querySelector('[data-rich-apply]').addEventListener('click', applyInsert);
        root.querySelector('[data-rich-cancel]').addEventListener('click', () => dialog.close());

        mode.addEventListener('click', () => {
            if (editor) {
                setSourceMode();
                source.focus();
            } else {
                void openEditor(true);
            }
        });
        source.addEventListener('hyva:admin-editor:recover-value', setSourceMode);
        source.addEventListener('invalid', setSourceMode);
        mode.hidden = false;
        if (root.dataset.visualMode === 'default') openWhenNear();

        function openWhenNear() {
            if (!('IntersectionObserver' in window)) {
                void openEditor(false);
                return;
            }
            const observer = new IntersectionObserver(entries => {
                if (entries.some(entry => entry.isIntersecting)) void openEditor(false);
            }, { rootMargin: '200px 0px' });
            const onInteract = event => {
                if (event.target !== mode && !mode.contains(event.target)) void openEditor(false);
            };
            cancelDeferredOpen = () => {
                observer.disconnect();
                root.removeEventListener('focusin', onInteract);
                root.removeEventListener('pointerdown', onInteract);
                cancelDeferredOpen = () => {};
            };
            observer.observe(root);
            root.addEventListener('focusin', onInteract);
            root.addEventListener('pointerdown', onInteract);
        }
    }

    const initialize = container => container.querySelectorAll('[data-admin-rich-text]').forEach(root => void mount(root));
    initialize(document);
    document.addEventListener('hyva:admin-product:fields-inserted', ({ detail: { fields } }) => fields.forEach(initialize));
})();
