/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 *
 * Fixture-driven tests for hyva-form-serialiser.js. Loads the same
 * `*.config.json` / `*.state.json` / `*.expected.json` fixtures the PHP
 * `FormSerialiserTest` consumes and asserts the JS counterpart produces a
 * `FormData` whose `[name, value]` pairs match.
 *
 * Run via Node's built-in test runner:
 *     node --test src/theme-admin-next/web/js/__tests__/hyva-form-serialiser.test.js
 *
 * Node ships `FormData` as a global since 18; we still polyfill if needed
 * to keep this runnable on older runtimes used by some CI pipelines.
 */
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const assert = require('node:assert');

const FormDataCtor = typeof FormData !== 'undefined' ? FormData : require('undici').FormData;
const FileCtor = typeof File !== 'undefined' ? File : null;

const win = { FormData: FormDataCtor, File: FileCtor };
const code = fs.readFileSync(path.join(__dirname, '..', 'hyva-form-serialiser.js'), 'utf8');
// eslint-disable-next-line no-new-func
(new Function('window', 'globalThis', code))(win, win);

const serialiser = win.hyvaFormSerialiser;

const fixturesDir = path.join(
    __dirname,
    '..',
    '..',
    '..',
    '..',
    'admin-theme-next-module',
    'Test',
    'Fixtures'
);

function loadJson(name) {
    return JSON.parse(fs.readFileSync(path.join(fixturesDir, name), 'utf8'));
}

/**
 * Pull FormData entries into a plain `[name, value]` list. Files contribute
 * a sentinel marker so we can assert file_marker entries from the PHP
 * fixture lined up with multipart file parts on the JS side.
 */
function dumpFormData(fd) {
    const out = [];
    for (const [k, v] of fd.entries()) {
        if (v && typeof v === 'object' && 'name' in v && 'size' in v) {
            out.push({ type: 'file', name: k, filename: v.name });
        } else {
            out.push({ type: 'value', name: k, value: String(v) });
        }
    }
    return out;
}

function indexByName(entries) {
    const by = {};
    for (const entry of entries) {
        const list = by[entry.name] || (by[entry.name] = []);
        list.push(entry);
    }
    return by;
}

function assertEntriesMatch(expected, actual, fixtureName) {
    const expectedByName = indexByName(expected);
    const actualByName = indexByName(actual);

    for (const name of Object.keys(expectedByName)) {
        const expectedList = expectedByName[name];
        const actualList = actualByName[name];
        assert.ok(actualList, `[${fixtureName}] missing entry: ${name}`);
        assert.strictEqual(actualList.length, expectedList.length, `[${fixtureName}] occurrence count mismatch for ${name}`);
        if (name.endsWith('[]')) {
            for (let i = 0; i < expectedList.length; i++) {
                const exp = expectedList[i];
                const act = actualList[i];
                if (exp.type === 'value') {
                    assert.strictEqual(act.type, 'value', `[${fixtureName}] type mismatch ${name}[${i}]`);
                    assert.strictEqual(act.value, exp.value, `[${fixtureName}] value mismatch ${name}[${i}]`);
                }
            }
        } else {
            const exp = expectedList[0];
            const act = actualList[0];
            if (exp.type === 'value') {
                assert.strictEqual(act.type, 'value', `[${fixtureName}] type for ${name}`);
                assert.strictEqual(act.value, exp.value, `[${fixtureName}] value for ${name}`);
            } else if (exp.type === 'file_marker') {
                // The JS-side serialiser only emits a multipart file entry
                // when a File is supplied via the `files` map. For the
                // fixture round-trip we assert that *without* supplying a
                // file the name is absent (since the PHP side emits a
                // marker only for the test consumer's awareness, not for
                // POST). A dedicated test below covers the file-present
                // path.
                assert.fail(`[${fixtureName}] PHP fixture has file_marker for ${name} but JS serialiser produced an entry without a file; provide a File in the test or skip.`);
            }
        }
    }
}

test('product save fixture round-trip', () => {
    const config = loadJson('product_save_tier_price_and_file.config.json');
    const state = loadJson('product_save_tier_price_and_file.state.json');
    const expected = loadJson('product_save_tier_price_and_file.expected.json');
    const meta = { ...(expected.meta || {}) };
    meta.scope = meta.scope || config.scope || '';

    const fd = serialiser.serialise({
        fieldsets: config.fieldsets || [],
        state,
        meta
    });
    const dumped = dumpFormData(fd);

    // Filter out the PHP-only file_marker entries: JS won't emit a multipart
    // file part without a real File. Verified in a dedicated test below.
    const expectedValueEntries = (expected.entries || []).filter((e) => e.type !== 'file_marker');
    const dumpedValueEntries = dumped.filter((e) => e.type === 'value');
    assertEntriesMatch(expectedValueEntries, dumpedValueEntries, 'product_save_tier_price_and_file');
});

test('customer save fixture round-trip', () => {
    const config = loadJson('customer_save.config.json');
    const state = loadJson('customer_save.state.json');
    const expected = loadJson('customer_save.expected.json');
    const meta = { ...(expected.meta || {}) };
    meta.scope = meta.scope || config.scope || '';

    const fd = serialiser.serialise({
        fieldsets: config.fieldsets || [],
        state,
        meta
    });
    assertEntriesMatch(expected.entries, dumpFormData(fd), 'customer_save');
});

test('catalog rule save fixture round-trip', () => {
    const config = loadJson('catalog_rule_save.config.json');
    const state = loadJson('catalog_rule_save.state.json');
    const expected = loadJson('catalog_rule_save.expected.json');
    const meta = { ...(expected.meta || {}) };
    meta.scope = meta.scope || config.scope || '';

    const fd = serialiser.serialise({
        fieldsets: config.fieldsets || [],
        state,
        meta
    });
    assertEntriesMatch(expected.entries, dumpFormData(fd), 'catalog_rule_save');
});

test('file primitive emits multipart file part when File supplied', { skip: !FileCtor }, () => {
    const fieldsets = [
        {
            name: 'media',
            children: [
                {
                    type: 'image_uploader',
                    config: { code: 'image', formElement: 'imageUploader' }
                }
            ]
        }
    ];
    const file = new FileCtor(['fake png bytes'], 'product.png', { type: 'image/png' });
    const fd = serialiser.serialise({
        fieldsets,
        state: {},
        files: { image: file },
        meta: { scope: 'product' }
    });
    const dumped = dumpFormData(fd);
    const match = dumped.find((e) => e.name === 'product[image]');
    assert.ok(match, 'product[image] entry missing');
    assert.strictEqual(match.type, 'file');
    assert.strictEqual(match.filename, 'product.png');
});

test('dataScope with dots expands to bracket-nested name', () => {
    assert.strictEqual(
        serialiser.getFieldInputName('product', {
            code: 'qty',
            dataScope: 'quantity_and_stock_status.qty'
        }),
        'product[quantity_and_stock_status][qty]'
    );
});

test('getNestedRowInputName composes collection/index/column', () => {
    assert.strictEqual(
        serialiser.getNestedRowInputName('product', 'tier_price', 3, 'value'),
        'product[tier_price][3][value]'
    );
    assert.strictEqual(
        serialiser.getNestedRowInputName('', 'tier_price', 0, 'value'),
        'tier_price[0][value]'
    );
});
