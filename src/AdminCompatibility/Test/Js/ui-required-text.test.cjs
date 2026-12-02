const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

const bundle = readFileSync(join(__dirname, '../../view/adminhtml/web/js/legacy-form.js'), 'utf8');

test('required UI text rejects whitespace and clears stale validity after reset', async () => {
    const listeners = new Map();
    const resets = [];
    const control = {
        value: 'original', dataset: {uiRequiredText: 'Required'},
        setCustomValidity(value) { this.error = value; },
        addEventListener(name, handler) { listeners.set(name, handler); }
    };
    const form = {
        dataset: {},
        querySelectorAll: selector => selector === '[data-ui-required-text]' ? [control] : [],
        querySelector: selector => selector === '[data-legacy-save]' ? {} : null,
        addEventListener(name, handler) { if (name === 'reset') resets.push(handler); }
    };
    const document = {querySelectorAll: () => [form], addEventListener() {}};
    runInNewContext(bundle, {document, window: {addEventListener() {}}, queueMicrotask});
    for (const [value, valid] of [['', false], [' \t\n', false], ['\u00a0', false], [' body ', true]]) {
        control.value = value;
        listeners.get('input')();
        assert.equal(control.value !== '' && !control.error, valid);
        assert.equal(control.value, value);
    }
    control.value = ' ';
    listeners.get('change')();
    assert.equal(control.error, 'Required');
    for (const reset of resets) reset({defaultPrevented: false});
    control.value = 'original';
    await Promise.resolve();
    assert.equal(control.error, '');
});
