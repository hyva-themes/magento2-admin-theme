/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 *
 * Table-driven rule × input tests for the Hyvä admin form validator. Each
 * rule is exercised with representative pass / fail inputs that mirror what
 * Magento UI components emit in their `<validation>` config.
 *
 * Run via the Node built-in test runner:
 *     node --test src/theme-admin-next/web/js/__tests__/hyva-validation.test.js
 *
 * The test file shims a `window` object, loads `hyva-validation.js`, and
 * asserts pass/fail per rule. The validator is pure (no jQuery, no DOM
 * other than the `equal-to` / `validate-date-range` cross-field selectors,
 * which we cover separately).
 */
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const assert = require('node:assert');

// Stub a window for the validator's IIFE.
const win = { console: { debug: () => {}, warn: () => {} } };
const code = fs.readFileSync(path.join(__dirname, '..', 'hyva-validation.js'), 'utf8');
// eslint-disable-next-line no-new-func
(new Function('window', 'globalThis', code))(win, win);

const V = win.HyvaValidation;

/**
 * Each row: [rule, params, value, expectedValid]
 *
 * Where `params` is the rule-specific param (undefined when the rule takes
 * none, e.g. required-entry / validate-email).
 */
const cases = [
    // required-entry
    ['required-entry', undefined, '',       false],
    ['required-entry', undefined, '   ',    false],
    ['required-entry', undefined, 'x',      true],
    ['required-entry', undefined, null,     false],
    ['required-entry', undefined, undefined, false],
    ['required-entry', undefined, [],       false],
    ['required-entry', undefined, ['a'],    true],

    // validate-no-empty
    ['validate-no-empty', undefined, '',     false],
    ['validate-no-empty', undefined, 'x',    true],

    // validate-select
    ['validate-select', undefined, 'none', false],
    ['validate-select', undefined, '',     false],
    ['validate-select', undefined, '1',    true],

    // validate-email
    ['validate-email', undefined, '',                 true],
    ['validate-email', undefined, 'bad',              false],
    ['validate-email', undefined, 'user@example.com', true],
    ['validate-email', undefined, 'user@example',     false],
    ['validate-email', undefined, 'a.b+c@d.example.org', true],

    // validate-url
    ['validate-url', undefined, '',                       true],
    ['validate-url', undefined, 'example.com',            false],
    ['validate-url', undefined, 'http://example.com',     true],
    ['validate-url', undefined, 'https://example.com/x',  true],
    ['validate-url', undefined, 'ftp://example.com',      true],
    ['validate-url', undefined, 'gopher://example.com',   false],

    // validate-number
    ['validate-number', undefined, '',     true],
    ['validate-number', undefined, '42',   true],
    ['validate-number', undefined, '-1.5', true],
    ['validate-number', undefined, 'abc',  false],

    // validate-integer
    ['validate-integer', undefined, '',   true],
    ['validate-integer', undefined, '0',  true],
    ['validate-integer', undefined, '-7', true],
    ['validate-integer', undefined, '1.5', false],
    ['validate-integer', undefined, 'a', false],

    // validate-digits
    ['validate-digits', undefined, '',    true],
    ['validate-digits', undefined, '123', true],
    ['validate-digits', undefined, '12a', false],
    ['validate-digits', undefined, '-3',  false],

    // validate-zero-or-greater
    ['validate-zero-or-greater', undefined, '',   true],
    ['validate-zero-or-greater', undefined, '0',  true],
    ['validate-zero-or-greater', undefined, '5',  true],
    ['validate-zero-or-greater', undefined, '-1', false],

    // validate-greater-than-zero
    ['validate-greater-than-zero', undefined, '',  true],
    ['validate-greater-than-zero', undefined, '0', false],
    ['validate-greater-than-zero', undefined, '1', true],

    // validate-number-range
    ['validate-number-range', '1-10', '',   true],
    ['validate-number-range', '1-10', '5',  true],
    ['validate-number-range', '1-10', '0',  false],
    ['validate-number-range', '1-10', '11', false],

    // validate-digits-range
    ['validate-digits-range', '1-10', '5', true],
    ['validate-digits-range', '1-10', '11', false],

    // validate-alphanum
    ['validate-alphanum', undefined, '',    true],
    ['validate-alphanum', undefined, 'Ab1', true],
    ['validate-alphanum', undefined, 'a-1', false],
    ['validate-alphanum', undefined, 'a 1', false],

    // validate-alpha
    ['validate-alpha', undefined, '',    true],
    ['validate-alpha', undefined, 'abc', true],
    ['validate-alpha', undefined, 'a1',  false],

    // validate-alphanum-with-spaces
    ['validate-alphanum-with-spaces', undefined, '', true],
    ['validate-alphanum-with-spaces', undefined, 'a b 1', true],
    ['validate-alphanum-with-spaces', undefined, 'a-b', false],

    // validate-code
    ['validate-code', undefined, '',       true],
    ['validate-code', undefined, 'abc1',   true],
    ['validate-code', undefined, '1abc',   false],
    ['validate-code', undefined, 'Abc1',   false],

    // validate-identifier (URL key)
    ['validate-identifier', undefined, '',                   true],
    ['validate-identifier', undefined, 'example-page',       true],
    ['validate-identifier', undefined, 'example-page.html',  true],
    ['validate-identifier', undefined, 'Example',            false],

    // validate-xml-identifier
    ['validate-xml-identifier', undefined, '',           true],
    ['validate-xml-identifier', undefined, 'block5',     true],
    ['validate-xml-identifier', undefined, '5block',     false],

    // validate-no-html-tags
    ['validate-no-html-tags', undefined, '',          true],
    ['validate-no-html-tags', undefined, 'plain',     true],
    ['validate-no-html-tags', undefined, '<b>x</b>',  false],
    ['validate-no-html-tags', undefined, '< not a tag', true],

    // validate-trailing-hyphen
    ['validate-trailing-hyphen', undefined, '',        true],
    ['validate-trailing-hyphen', undefined, 'ok',      true],
    ['validate-trailing-hyphen', undefined, '-bad',    false],
    ['validate-trailing-hyphen', undefined, 'bad-',    false],

    // length / words
    ['min_text_length', 3,  '',     true],
    ['min_text_length', 3,  'ab',   false],
    ['min_text_length', 3,  'abc',  true],
    ['max_text_length', 5,  'short', true],
    ['max_text_length', 5,  '123456', false],
    ['length-min',      3,  'ab',   false],
    ['length-max',      5,  '123456', false],

    // pattern / regex
    ['pattern', '^[a-z]+$', 'abc', true],
    ['pattern', '^[a-z]+$', 'ABC', false],
    ['regex',   '^\\d+$',   '123', true],
    ['regex',   '^\\d+$',   '12a', false],

    // validate-date
    ['validate-date', undefined, '',           true],
    ['validate-date', undefined, '2025-01-01', true],
    ['validate-date', undefined, 'not a date', false],

    // less / greater than equals
    ['less-than-equals-to',    '10', '5',  true],
    ['less-than-equals-to',    '10', '11', false],
    ['greater-than-equals-to', '10', '11', true],
    ['greater-than-equals-to', '10', '5',  false],

    // validate-emails (comma list)
    ['validate-emails', undefined, '',                                          true],
    ['validate-emails', undefined, 'a@b.com',                                   true],
    ['validate-emails', undefined, 'a@b.com, c@d.com',                          true],
    ['validate-emails', undefined, 'a@b.com, bad',                              false],

    // integer
    ['integer', undefined, '',   true],
    ['integer', undefined, '5',  true],
    ['integer', undefined, '5.5', false],

    // alphanumeric
    ['alphanumeric', undefined, 'a_b1', true],
    ['alphanumeric', undefined, 'a-b',  false],

    // letters-only
    ['letters-only', undefined, 'abc', true],
    ['letters-only', undefined, 'ab1', false],

    // validate-css-length
    ['validate-css-length', undefined, '',      true],
    ['validate-css-length', undefined, '100px', true],
    ['validate-css-length', undefined, '50%',   true],
    ['validate-css-length', undefined, 'abc',   false],

    // no-whitespace / no-marginal-whitespace
    ['no-whitespace',          undefined, 'abc',    true],
    ['no-whitespace',          undefined, 'a b',    false],
    ['no-marginal-whitespace', undefined, 'abc',    true],
    ['no-marginal-whitespace', undefined, ' abc',   false],
    ['no-marginal-whitespace', undefined, 'abc ',   false],
];

for (const [rule, params, value, expectedValid] of cases) {
    test(`${rule} | ${JSON.stringify(value)} (${params === undefined ? '-' : JSON.stringify(params)}) -> ${expectedValid ? 'valid' : 'invalid'}`, () => {
        const result = V.validate(value, rule, params);
        assert.strictEqual(result.valid, expectedValid,
            `expected ${expectedValid} for ${rule} on ${JSON.stringify(value)} (params=${JSON.stringify(params)}), got ${JSON.stringify(result)}`);
        if (!expectedValid) {
            assert.ok(typeof result.message === 'string' && result.message.length > 0,
                `expected non-empty message on failure for ${rule}`);
        }
    });
}

test('unknown rule degrades gracefully (silent skip)', () => {
    const result = V.validate('whatever', 'this-rule-does-not-exist');
    assert.deepStrictEqual(result, { valid: true });
});

test('validateField walks rule map and returns first failure', () => {
    const rules = { 'required-entry': true, 'validate-email': true };
    const ok = V.validateField('user@example.com', rules);
    assert.strictEqual(ok.valid, true);

    const empty = V.validateField('', rules);
    assert.strictEqual(empty.valid, false);
    assert.strictEqual(empty.ruleName, 'required-entry');

    const badEmail = V.validateField('not an email', rules);
    assert.strictEqual(badEmail.valid, false);
    assert.strictEqual(badEmail.ruleName, 'validate-email');
});

test('validateField skips rules with boolean-false params', () => {
    const rules = { 'required-entry': true, 'validate-email': false };
    const result = V.validateField('not an email', rules);
    // required-entry passes ('not an email' is non-empty), validate-email is
    // disabled, so the overall result must be valid.
    assert.strictEqual(result.valid, true);
});

test('addRule / hasRule extend the rule set at runtime', () => {
    assert.strictEqual(V.hasRule('my-custom-rule'), false);
    V.addRule('my-custom-rule', (value) => value === 'expected', 'must be "expected"');
    assert.strictEqual(V.hasRule('my-custom-rule'), true);
    assert.strictEqual(V.validate('expected', 'my-custom-rule').valid, true);
    assert.strictEqual(V.validate('not it', 'my-custom-rule').valid, false);
});
