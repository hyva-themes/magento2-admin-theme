/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 *
 * Tests for `window.hyvaFormSerialiser.collectIframedWidgetDrafts` — the
 * on-submit pass that walks every `[data-hyva-iframed-widget]` shell inside a
 * form and copies each iframe's current draft into the parent's hidden input.
 *
 * The tests use a minimal hand-rolled DOM stub (we don't pull in jsdom to
 * keep `node --test` zero-deps) that models exactly the shape the collector
 * walks: a form element with `querySelectorAll`, shells with `getAttribute`
 * + `querySelector`, and iframes with a `contentWindow` exposing
 * `hyvaGetEditorContent`. Each test composes the DOM directly and asserts
 * the collector's side-effects on `formState` and the hidden input value.
 *
 * Run with:
 *     node --test src/theme-admin-next/web/js/__tests__/hyva-iframe-collect.test.js
 */
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const assert = require('node:assert');

// Load the serialiser module. The module attaches `hyvaFormSerialiser` to its
// `global` argument so we hand it a fresh container.
const win = { FormData: typeof FormData !== 'undefined' ? FormData : require('undici').FormData };
const code = fs.readFileSync(path.join(__dirname, '..', 'hyva-form-serialiser.js'), 'utf8');
// eslint-disable-next-line no-new-func
(new Function('window', 'globalThis', code))(win, win);
const collect = win.hyvaFormSerialiser.collectIframedWidgetDrafts;

/**
 * Build a fake form DOM with `n` iframed-widget shells. Each shell carries
 * its Alpine state under `__hyvaIframedWidgetState` (the collector falls
 * back to that when Alpine itself isn't loaded — handy under Node test
 * isolation) and an iframe whose `contentWindow.hyvaGetEditorContent`
 * returns a configurable draft string.
 */
function buildForm(shells) {
    const form = {
        _shells: shells.map(buildShell),
        querySelectorAll: function (sel) {
            if (sel === '[data-hyva-iframed-widget]') {
                return this._shells;
            }
            return [];
        }
    };
    return form;
}

function buildShell(spec) {
    const input = spec.inputName
        ? { value: spec.initialInputValue || '', hasAttribute: () => true }
        : null;

    const iframeDoc = {
        querySelector: () => null,
        getElementById: () => null
    };
    // If the spec provides a DOM-scrape fallback element, attach it.
    if (spec.draftNode) {
        iframeDoc.querySelector = (sel) => sel === '[data-hyva-editor-draft]' ? spec.draftNode : null;
        iframeDoc.getElementById = (id) => id === 'editor_content' ? spec.draftNode : null;
    }

    const iframe = spec.iframeMissing
        ? null
        : {
            contentDocument: iframeDoc,
            contentWindow: spec.contentWindow,
            __isIframe: true
        };

    const shell = {
        _attrs: {
            'data-hyva-iframed-widget': spec.fieldName,
            'data-hyva-iframed-widget-field-name': spec.fieldName
        },
        __hyvaIframedWidgetState: {
            lastSaveAt: spec.lastSaveAt || 0,
            lastOpenedAt: spec.lastOpenedAt || 0
        },
        _input: input,
        _iframe: iframe,
        getAttribute: function (k) { return this._attrs[k] || null; },
        querySelector: function (sel) {
            if (sel === '[data-hyva-iframed-widget-frame]' || sel === 'iframe') {
                return this._iframe;
            }
            if (sel === '[data-hyva-iframed-widget-input]') {
                return this._input;
            }
            return null;
        }
    };
    return shell;
}

/** A contentWindow that exposes `hyvaGetEditorContent` returning a fixed value. */
function fnContentWindow(value) {
    return {
        hyvaGetEditorContent: () => value
    };
}

test('iframe never opened: collector skips and leaves formState alone', () => {
    const form = buildForm([
        { fieldName: 'content', inputName: 'content', lastSaveAt: 0, lastOpenedAt: 0,
          contentWindow: fnContentWindow('ignored-because-not-opened') }
    ]);
    const formState = { content: 'initial value' };

    const results = collect(form, formState);

    assert.strictEqual(formState.content, 'initial value');
    assert.strictEqual(results.length, 1);
    assert.strictEqual(results[0].source, 'skip-iframe-never-opened');
});

test('iframe opened, no save: collector scrapes the iframe and updates state + hidden input', () => {
    const form = buildForm([
        { fieldName: 'content', inputName: 'content', initialInputValue: 'stale',
          lastSaveAt: 0, lastOpenedAt: 100,
          contentWindow: fnContentWindow('fresh draft from iframe') }
    ]);
    const formState = { content: 'stale' };

    const results = collect(form, formState);

    assert.strictEqual(formState.content, 'fresh draft from iframe');
    assert.strictEqual(form._shells[0]._input.value, 'fresh draft from iframe');
    assert.strictEqual(results[0].source, 'dom');
    assert.strictEqual(results[0].value, 'fresh draft from iframe');
});

test('iframe opened then saved: collector defers to the saved value (skip-save-wins)', () => {
    const form = buildForm([
        { fieldName: 'content', inputName: 'content',
          // Save came AFTER open — the postMessage save handler has already
          // updated formState. The collector must NOT re-read the iframe.
          lastSaveAt: 200, lastOpenedAt: 100,
          contentWindow: fnContentWindow('STALE iframe value the user already overwrote') }
    ]);
    const formState = { content: 'authoritative saved value' };

    const results = collect(form, formState);

    assert.strictEqual(formState.content, 'authoritative saved value');
    assert.strictEqual(results[0].source, 'skip-save-wins');
});

test('reopened after save: collector trusts the fresh iframe draft over the older save', () => {
    const form = buildForm([
        { fieldName: 'content', inputName: 'content', initialInputValue: 'old save',
          // User saved at 100, then reopened at 200 — the iframe holds the
          // newer draft state the user is currently editing.
          lastSaveAt: 100, lastOpenedAt: 200,
          contentWindow: fnContentWindow('newer draft from reopened iframe') }
    ]);
    const formState = { content: 'old save' };

    const results = collect(form, formState);

    assert.strictEqual(formState.content, 'newer draft from reopened iframe');
    assert.strictEqual(form._shells[0]._input.value, 'newer draft from reopened iframe');
    assert.strictEqual(results[0].source, 'dom');
});

test('multiple iframed widgets in the same form are collected independently', () => {
    const form = buildForm([
        { fieldName: 'content', inputName: 'content',
          lastSaveAt: 0, lastOpenedAt: 100,
          contentWindow: fnContentWindow('content draft') },
        { fieldName: 'description', inputName: 'description',
          // description got a save then-reopen-then-edit cycle.
          lastSaveAt: 50, lastOpenedAt: 150,
          contentWindow: fnContentWindow('description draft') },
        { fieldName: 'short_description', inputName: 'short_description',
          // Saved, never reopened — keep saved value.
          lastSaveAt: 300, lastOpenedAt: 200,
          contentWindow: fnContentWindow('IGNORED — short_description was saved last') }
    ]);
    const formState = {
        content: '',
        description: 'authoritative-for-now',
        short_description: 'authoritative-saved'
    };

    const results = collect(form, formState);

    assert.strictEqual(formState.content, 'content draft');
    assert.strictEqual(formState.description, 'description draft');
    assert.strictEqual(formState.short_description, 'authoritative-saved');
    assert.strictEqual(results.length, 3);
    assert.strictEqual(results[0].source, 'dom');
    assert.strictEqual(results[1].source, 'dom');
    assert.strictEqual(results[2].source, 'skip-save-wins');
});

test('DOM-scrape fallback: when hyvaGetEditorContent is absent, the collector reads [data-hyva-editor-draft]', () => {
    const draftNode = { value: 'value-from-textarea-scrape' };
    const form = buildForm([
        { fieldName: 'content', inputName: 'content',
          lastSaveAt: 0, lastOpenedAt: 100,
          // No hyvaGetEditorContent on the contentWindow — collector must
          // fall back to the DOM scrape path on contentDocument.
          contentWindow: {},
          draftNode: draftNode }
    ]);
    const formState = { content: '' };

    const results = collect(form, formState);

    assert.strictEqual(formState.content, 'value-from-textarea-scrape');
    assert.strictEqual(results[0].source, 'dom');
});

test('cross-origin iframe: collector cannot read and bails (no overwrite)', () => {
    // Simulate cross-origin by making property access throw the way browsers
    // do on cross-origin contentWindow/contentDocument access.
    const iframe = {};
    Object.defineProperty(iframe, 'contentWindow', {
        get() { throw new DOMExceptionLike('SecurityError'); }
    });
    Object.defineProperty(iframe, 'contentDocument', {
        get() { throw new DOMExceptionLike('SecurityError'); }
    });
    function DOMExceptionLike(name) { this.name = name; }

    const shell = {
        _attrs: {
            'data-hyva-iframed-widget': 'content',
            'data-hyva-iframed-widget-field-name': 'content'
        },
        __hyvaIframedWidgetState: { lastSaveAt: 0, lastOpenedAt: 100 },
        _input: { value: 'untouched' },
        _iframe: iframe,
        getAttribute: function (k) { return this._attrs[k] || null; },
        querySelector: function (sel) {
            if (sel === '[data-hyva-iframed-widget-frame]' || sel === 'iframe') { return this._iframe; }
            if (sel === '[data-hyva-iframed-widget-input]') { return this._input; }
            return null;
        }
    };
    const form = {
        _shells: [shell],
        querySelectorAll: (sel) => sel === '[data-hyva-iframed-widget]' ? [shell] : []
    };
    const formState = { content: 'do-not-overwrite' };

    const results = collect(form, formState);

    assert.strictEqual(formState.content, 'do-not-overwrite');
    assert.strictEqual(shell._input.value, 'untouched');
    assert.strictEqual(results[0].source, 'skip-iframe-not-ready');
});

test('null formElement: collector returns an empty list and does not throw', () => {
    const results = collect(null, {});
    assert.deepStrictEqual(results, []);
});

test('no iframed-widget shells in the form: collector returns empty list', () => {
    const form = {
        querySelectorAll: () => []
    };
    const results = collect(form, { content: '' });
    assert.deepStrictEqual(results, []);
});
