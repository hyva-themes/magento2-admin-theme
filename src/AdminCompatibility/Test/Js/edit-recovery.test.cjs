const assert = require('node:assert/strict');
const { webcrypto } = require('node:crypto');
const { readFileSync } = require('node:fs');
const test = require('node:test');
const { runInNewContext } = require('node:vm');

const script = readFileSync(require.resolve('../../view/adminhtml/web/js/edit-recovery.js'), 'utf8');

test('recovery encrypts only editable text and drops a reverted pre-save draft', async () => {
    class Input {
        constructor(type, value, disabled = false) {
            Object.assign(this, {type, value, disabled, defaultValue: ''});
        }
        matches() { return this.disabled; }
    }
    const inputs = {
        title: new Input('text', 'Changed title'),
        disabled: new Input('text', 'Inherited', true),
        password: new Input('password', 'Untouched credential'),
        form_key: new Input('hidden', 'Form token'),
        other: new Input('text', 'Outside field list'),
    };
    const handlers = new Map();
    const register = (name, fn) => handlers.set(name, fn);
    const form = {elements: {namedItem: name => inputs[name]}, addEventListener: register};
    const panel = {
        dataset: {key: '01'.repeat(32), record: 'record', session: 'before-expiry',
            fields: JSON.stringify({title: 'Title', disabled: 'Inherited', password: 'Password', form_key: 'Token'})},
        closest: () => form, querySelector: () => ({addEventListener: register}),
    };
    const storage = new Map();
    runInNewContext(script, {
        document: {querySelector: () => panel, addEventListener: register}, window: {crypto: webcrypto}, crypto: webcrypto,
        HTMLInputElement: Input, HTMLTextAreaElement: class {}, TextEncoder, TextDecoder, btoa, atob,
        sessionStorage: {
            getItem: key => storage.get(key) ?? null,
            setItem: (key, value) => storage.set(key, value),
            removeItem: key => storage.delete(key),
        },
    });
    const dispatch = async name => {
        const jobs = [];
        handlers.get(name)({detail: {waitUntil: job => jobs.push(job)}});
        await Promise.all(jobs);
    };
    await dispatch('hyva:admin-product:prepare-save');
    assert.equal(storage.size, 1);
    const raw = storage.get('hyva-admin:pending-edit:record');
    for (const input of Object.values(inputs)) assert.equal(raw.includes(input.value), false);
    const {ciphertext, iv, afterSave} = JSON.parse(raw);
    assert.equal(afterSave, true);
    const key = await webcrypto.subtle.importKey('raw', Buffer.from(panel.dataset.key, 'hex'), 'AES-GCM', false, ['decrypt']);
    const plain = await webcrypto.subtle.decrypt({name: 'AES-GCM', iv: Buffer.from(iv, 'base64')}, key, Buffer.from(ciphertext, 'base64'));
    assert.deepEqual(JSON.parse(new TextDecoder().decode(plain)), [{name: 'title', original: '', value: 'Changed title'}]);

    inputs.title.value = inputs.title.defaultValue;
    await dispatch('hyva:admin-session:before-login');
    assert.equal(storage.size, 0);
});
