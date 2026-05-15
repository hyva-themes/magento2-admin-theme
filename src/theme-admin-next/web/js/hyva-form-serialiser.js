/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 *
 * Client-side mirror of `Hyva\AdminThemeNext\Form\FormSerialiser` (PHP).
 * Walks the same resolved field-config + state shape and produces a
 * `FormData` object ready to fetch() to the legacy save controller.
 *
 * The shape contract is defined in PHP (and PHPUnit-tested against legacy
 * reference fixtures). This file is the runtime counterpart so the
 * Hyvä-rendered form POSTs the same shape as the legacy form.
 *
 * Why ship both: the PHP serialiser is the unit-testable source of truth
 * for the shape and the input-name helper the .phtml templates already use.
 * The JS serialiser is the runtime that the browser actually executes at
 * submit time — it needs access to live `<input type="file">` File objects
 * which the PHP serialiser can only mark as placeholders.
 *
 * Intended usage from the form template (Magento_Ui::form/edit.phtml):
 *
 *   <form id="hyva-form-edit" @submit.prevent="submitForm">
 *     ... fields ...
 *   </form>
 *
 *   submitForm() {
 *     const fd = window.hyvaFormSerialiser.serialise({
 *       fieldsets: this.fieldConfig,
 *       state: this.formState,
 *       files: this.fileInputs,    // map of code -> File or File[]
 *       meta: { scope: this.scope, form_key, back, auto_apply }
 *     });
 *     return fetch(this.actionUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
 *   }
 */
(function (global) {
    'use strict';

    var FILE_FORM_ELEMENTS = ['file', 'fileUploader', 'imageUploader'];
    var FILE_PRIMITIVE_TYPES = ['file', 'file_uploader', 'image_uploader'];
    var MULTISELECT_FORM_ELEMENTS = ['multiselect'];

    function isFileFormElement(formElement) {
        return FILE_FORM_ELEMENTS.indexOf(String(formElement || '')) !== -1;
    }
    function isFilePrimitiveType(type) {
        return FILE_PRIMITIVE_TYPES.indexOf(String(type || '')) !== -1;
    }
    function isMultiselect(formElement) {
        return MULTISELECT_FORM_ELEMENTS.indexOf(String(formElement || '')) !== -1;
    }

    function normaliseScalar(v) {
        if (v === null || v === undefined || v === false) { return ''; }
        if (v === true) { return '1'; }
        if (typeof v === 'string' || typeof v === 'number') { return String(v); }
        if (Array.isArray(v) || typeof v === 'object') {
            try { return JSON.stringify(v); } catch (e) { return ''; }
        }
        return '';
    }

    function getFieldInputName(scope, field) {
        var code = String(field.code || '');
        var dataScope = String(field.dataScope || code);
        var localKey = dataScope !== '' ? dataScope : code;
        if (localKey === '') { return ''; }
        return buildBracketName(scope, localKey);
    }

    function buildBracketName(scope, localKey) {
        var segments = localKey.indexOf('.') !== -1 ? localKey.split('.') : [localKey];
        var name;
        if (scope === '') {
            name = String(segments.shift() || '');
        } else {
            name = scope;
        }
        for (var i = 0; i < segments.length; i++) {
            name += '[' + segments[i] + ']';
        }
        return name;
    }

    function getCollectionName(scope, collectionCode) {
        return scope !== ''
            ? scope + '[' + collectionCode + ']'
            : collectionCode;
    }

    function getNestedRowInputName(scope, collectionCode, rowIndex, columnCode) {
        return getCollectionName(scope, collectionCode)
            + '[' + rowIndex + ']'
            + '[' + columnCode + ']';
    }

    /**
     * Collect entries from a `children` list (mirror of
     * FormSerialiser::collectFromChildren in PHP).
     */
    function collectFromChildren(formData, scope, children, state, files) {
        if (!Array.isArray(children)) { return; }
        for (var i = 0; i < children.length; i++) {
            var entry = children[i] || {};
            var type = String(entry.type || '');
            switch (type) {
                case 'field':
                    appendFieldEntry(formData, scope, entry.config || {}, state, files);
                    break;
                case 'dynamic_rows':
                    appendDynamicRowsEntries(formData, scope, entry.config || entry, state, files);
                    break;
                case 'file':
                case 'file_uploader':
                case 'image_uploader':
                    appendFilePrimitiveEntry(formData, scope, entry.config || entry, state, files);
                    break;
                case 'container':
                    collectFromChildren(formData, scope, entry.children || [], state, files);
                    break;
                default:
                    if (entry.code) {
                        appendFieldEntry(formData, scope, entry, state, files);
                    }
                    break;
            }
        }
    }

    function collectFromFlatFields(formData, scope, fields, state, files) {
        if (!Array.isArray(fields)) { return; }
        for (var i = 0; i < fields.length; i++) {
            if (fields[i] && typeof fields[i] === 'object') {
                appendFieldEntry(formData, scope, fields[i], state, files);
            }
        }
    }

    function appendFieldEntry(formData, scope, field, state, files) {
        var code = String(field.code || '');
        if (code === '') { return; }
        var formElement = String(field.formElement || '');
        var name = getFieldInputName(scope, field);

        if (isFileFormElement(formElement)) {
            appendFileForName(formData, name, code, files);
            return;
        }
        if (isMultiselect(formElement)) {
            var values = state[code];
            if (!Array.isArray(values)) {
                values = (values === '' || values === null || values === undefined) ? [] : [values];
            }
            if (values.length === 0) {
                formData.append(name + '[]', '');
                return;
            }
            for (var i = 0; i < values.length; i++) {
                formData.append(name + '[]', normaliseScalar(values[i]));
            }
            return;
        }
        formData.append(name, normaliseScalar(state[code]));
    }

    function appendDynamicRowsEntries(formData, scope, config, state, files) {
        var collection = String(config.code || '');
        if (collection === '') { return; }
        var columns = Array.isArray(config.columns) ? config.columns : [];
        var rows = state[collection];
        if (!Array.isArray(rows)) {
            return;
        }
        if (rows.length === 0) {
            formData.append(getCollectionName(scope, collection), '');
            return;
        }
        for (var r = 0; r < rows.length; r++) {
            var row = rows[r];
            if (!row || typeof row !== 'object') { continue; }
            for (var c = 0; c < columns.length; c++) {
                var column = columns[c] || {};
                var columnCode = String(column.code || '');
                if (columnCode === '') { continue; }
                var columnFormElement = String(column.formElement || '');
                var name = getNestedRowInputName(scope, collection, r, columnCode);

                if (isFileFormElement(columnFormElement)) {
                    appendFileForName(formData, name, columnCode, files);
                    continue;
                }
                if (isMultiselect(columnFormElement)) {
                    var rowValues = row[columnCode];
                    if (!Array.isArray(rowValues)) {
                        rowValues = (rowValues === '' || rowValues === null || rowValues === undefined)
                            ? []
                            : [rowValues];
                    }
                    if (rowValues.length === 0) {
                        formData.append(name + '[]', '');
                        continue;
                    }
                    for (var rv = 0; rv < rowValues.length; rv++) {
                        formData.append(name + '[]', normaliseScalar(rowValues[rv]));
                    }
                    continue;
                }
                formData.append(name, normaliseScalar(row[columnCode]));
            }
        }
    }

    function appendFilePrimitiveEntry(formData, scope, config, state, files) {
        var code = String(config.code || '');
        if (code === '') { return; }
        var name = getFieldInputName(scope, config);
        appendFileForName(formData, name, code, files);
    }

    /**
     * Append the right File object(s) (or empty string fallback) under the
     * given multipart name. Files map is keyed by field code; the value can
     * be a File, an array of Files (multi-upload), or absent (no upload).
     */
    function appendFileForName(formData, name, code, files) {
        if (!files || typeof files !== 'object') { return; }
        var f = files[code];
        if (!f) { return; }
        if (Array.isArray(f)) {
            for (var i = 0; i < f.length; i++) {
                if (f[i] && global.File && f[i] instanceof global.File) {
                    formData.append(name, f[i], f[i].name);
                }
            }
            return;
        }
        if (global.File && f instanceof global.File) {
            formData.append(name, f, f.name);
        }
    }

    /**
     * Serialise a resolved form config + state snapshot into a FormData.
     *
     * Inputs:
     *   - fieldsets: list of fieldsets, each carrying a `children` array
     *     (and/or a legacy `fields` array).
     *   - state: flat code -> scalar (or array, for multiselect / row
     *     collections) snapshot of Alpine form state.
     *   - files: optional map of field-code -> File (or File[]) — supplies
     *     the multipart streams the PHP `file_marker` entries reserve.
     *   - meta: optional control bag carrying `scope`, `form_key`, `back`,
     *     `auto_apply`.
     */
    function serialise(input) {
        input = input || {};
        var fieldsets = Array.isArray(input.fieldsets) ? input.fieldsets : [];
        var state = (input.state && typeof input.state === 'object') ? input.state : {};
        var files = (input.files && typeof input.files === 'object') ? input.files : {};
        var meta = (input.meta && typeof input.meta === 'object') ? input.meta : {};
        var scope = String(meta.scope || '');

        var formData = new global.FormData();
        if (meta.form_key) { formData.append('form_key', String(meta.form_key)); }
        if (meta.back !== undefined && meta.back !== null) {
            formData.append('back', String(meta.back));
        }
        if (meta.auto_apply !== undefined && meta.auto_apply !== null) {
            formData.append('auto_apply', String(meta.auto_apply));
        }

        for (var i = 0; i < fieldsets.length; i++) {
            var fs = fieldsets[i] || {};
            collectFromChildren(formData, scope, fs.children || [], state, files);
            collectFromFlatFields(formData, scope, fs.fields || [], state, files);
        }
        return formData;
    }

    /**
     * Collect the current draft value from each same-origin iframed widget
     * inside a parent form. Called immediately before submit so any edit the
     * user made inside an iframe (without clicking the iframe's Save button)
     * still reaches the legacy controller.
     *
     * Contract — the iframe-side controller exposes a synchronous reader on
     * its `contentWindow`:
     *
     *   window.hyvaGetEditorContent() -> string
     *
     * (defined in `view/adminhtml/templates/editor/index.phtml`). When that
     * function exists we call it; if it doesn't (because the iframe is not
     * yet ready, never opened, or replaced by a downstream widget that hasn't
     * exposed the contract) we fall back to a DOM scrape on the iframe's
     * `contentDocument` for an element matching the documented draft
     * selector `[data-hyva-editor-draft]` (or `#editor_content` for the
     * canonical wysiwyg editor).
     *
     * The collector respects the widget's authoritative source: if the
     * widget's last `hyva-editor-save` is more recent than the last open,
     * the saved value already lives in `formState[code]` and we skip the
     * scrape entirely.
     *
     * Inputs:
     *   - formElement: the parent `<form>` to scan.
     *   - formState:   the Alpine `formState` snapshot to update in place.
     *
     * Returns: list of `{ fieldName, value, source }` records describing
     * the collection. `source` is one of `function`, `dom`, `skip-save-wins`,
     * `skip-iframe-not-ready`. Useful for tests + observability.
     */
    function collectIframedWidgetDrafts(formElement, formState) {
        var results = [];
        if (!formElement || typeof formElement.querySelectorAll !== 'function') {
            return results;
        }
        formState = (formState && typeof formState === 'object') ? formState : {};

        var shells = formElement.querySelectorAll('[data-hyva-iframed-widget]');
        for (var i = 0; i < shells.length; i++) {
            var shell = shells[i];
            var fieldName = shell.getAttribute('data-hyva-iframed-widget-field-name')
                || shell.getAttribute('data-hyva-iframed-widget');
            if (!fieldName) { continue; }

            var alpineState = readAlpineState(shell);
            var lastSaveAt = (alpineState && typeof alpineState.lastSaveAt === 'number') ? alpineState.lastSaveAt : 0;
            var lastOpenedAt = (alpineState && typeof alpineState.lastOpenedAt === 'number') ? alpineState.lastOpenedAt : 0;

            // Save wins when the user clicked Apply inside the iframe more
            // recently than they reopened it. `formState[fieldName]` already
            // carries that value via the postMessage handler; nothing to do.
            if (lastSaveAt > 0 && lastSaveAt >= lastOpenedAt) {
                results.push({ fieldName: fieldName, value: null, source: 'skip-save-wins' });
                continue;
            }

            // Iframe never opened: no draft to collect.
            if (lastOpenedAt === 0) {
                results.push({ fieldName: fieldName, value: null, source: 'skip-iframe-never-opened' });
                continue;
            }

            var iframe = shell.querySelector('[data-hyva-iframed-widget-frame]')
                || shell.querySelector('iframe');
            if (!iframe) {
                results.push({ fieldName: fieldName, value: null, source: 'skip-iframe-not-found' });
                continue;
            }

            var draft = readIframeDraft(iframe);
            if (draft === null) {
                results.push({ fieldName: fieldName, value: null, source: 'skip-iframe-not-ready' });
                continue;
            }

            // Update formState so any Alpine binding (`x-model` on the
            // hidden textarea) repaints. Also push the value directly into
            // the matching hidden input so the form's native POST carries
            // the new value even before Alpine's reactive cycle settles.
            formState[fieldName] = draft;
            var input = shell.querySelector('[data-hyva-iframed-widget-input]');
            if (input && 'value' in input) {
                input.value = draft;
            }
            results.push({ fieldName: fieldName, value: draft, source: input ? 'dom' : 'dom-no-input' });
        }
        return results;
    }

    /**
     * Read the Alpine x-data state attached to a node, if Alpine is loaded.
     * Returns `null` when Alpine is unavailable (e.g. the function is being
     * exercised under Node `--test` with no DOM/Alpine) — callers must
     * tolerate that.
     */
    function readAlpineState(node) {
        if (typeof global.Alpine !== 'undefined'
            && global.Alpine
            && typeof global.Alpine.$data === 'function') {
            try {
                return global.Alpine.$data(node);
            } catch (e) {
                return null;
            }
        }
        // Fallback path for tests that stub the state directly on the node.
        if (node && node.__hyvaIframedWidgetState) {
            return node.__hyvaIframedWidgetState;
        }
        return null;
    }

    /**
     * Read a draft value out of an iframe via the documented same-origin
     * contract. Returns `null` when no value can be safely read — the
     * caller treats `null` as "don't overwrite the parent's existing value".
     *
     * Layered fallbacks:
     *   1. Cross-origin iframes: bail (we can never read these).
     *   2. `contentWindow.hyvaGetEditorContent()` — the canonical contract,
     *      defined by `editor/index.phtml`. Any new iframed-widget controller
     *      MUST expose this function (or `[data-hyva-editor-draft]` for the
     *      DOM-scrape fallback) — see `docs/iframed-widgets.md`.
     *   3. DOM scrape of `[data-hyva-editor-draft]` or `#editor_content`
     *      (the canonical wysiwyg textarea) on the iframe's contentDocument.
     */
    function readIframeDraft(iframe) {
        var win;
        var doc;
        try {
            win = iframe.contentWindow;
            doc = iframe.contentDocument || (win ? win.document : null);
        } catch (e) {
            // Cross-origin access throws — by protocol we never collect
            // from those.
            return null;
        }
        if (!win || !doc) {
            return null;
        }
        if (typeof win.hyvaGetEditorContent === 'function') {
            try {
                var v = win.hyvaGetEditorContent();
                return (v === null || v === undefined) ? '' : String(v);
            } catch (e) {
                // Fall through to DOM scrape.
            }
        }
        var draftNode = doc.querySelector('[data-hyva-editor-draft]')
            || doc.getElementById('editor_content');
        if (draftNode) {
            if ('value' in draftNode && typeof draftNode.value === 'string') {
                return draftNode.value;
            }
            return draftNode.textContent || '';
        }
        return null;
    }

    global.hyvaFormSerialiser = {
        serialise: serialise,
        getFieldInputName: getFieldInputName,
        getNestedRowInputName: getNestedRowInputName,
        collectIframedWidgetDrafts: collectIframedWidgetDrafts
    };
})(typeof window !== 'undefined' ? window : globalThis);
