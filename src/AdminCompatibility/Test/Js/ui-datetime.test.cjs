const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

const script = readFileSync(join(__dirname, '../../view/adminhtml/web/js/legacy-form.js'), 'utf8');

function bind(zone, local, stored) {
    const events = {};
    const storage = {name: 'date', value: stored, disabled: false, nextElementSibling: {textContent: zone}};
    const input = {
        value: local, disabled: true, dataset: {uiDatetime: zone}, nextElementSibling: storage,
        addEventListener: (name, fn) => { events[name] = fn; }
    };
    const form = {
        querySelectorAll: selector => selector.includes('data-ui-datetime') ? [input] : [],
        querySelector: () => null,
        addEventListener: (name, fn) => { events[name] = fn; }
    };
    const document = {querySelectorAll: () => [form], addEventListener() {}};
    runInNewContext(script, {document, queueMicrotask});
    return {input, storage, events, submit(value) {
        input.value = value;
        const values = new Map();
        events.formdata({formData: values});
        return values.get('date');
    }};
}

test('store date conversion preserves seconds and follows Magento across daylight-saving changes', () => {
    const date = bind('Europe/London', '2026-07-10T10:35:18', '2026-07-10T09:35:18.000Z');
    assert.equal(date.input.disabled, false);
    assert.equal(date.submit('2026-07-10T10:35:18'), '2026-07-10T09:35:18.000Z');
    assert.equal(date.submit('2026-07-10T10:36:19'), '2026-07-10T09:36:19.000Z');
    assert.equal(date.submit('2026-01-10T10:35:18'), '2026-01-10T10:35:18.000Z');
    assert.equal(date.submit('2026-10-25T01:30:05'), '2026-10-25T00:30:05.000Z');
    assert.equal(date.submit('2026-03-29T01:30:05'), '2026-03-29T01:30:05.000Z');
    assert.equal(date.submit(''), '');
});

test('an unchanged repeated hour retains its original offset and an unfamiliar browser timezone displays UTC', () => {
    const repeated = bind('Europe/London', '2026-10-25T01:30:21', '2026-10-25T01:30:21.000Z');
    assert.equal(repeated.submit('2026-10-25T01:30:21'), '2026-10-25T01:30:21.000Z');
    const unknown = bind('Unavailable/Zone', '2026-07-10T10:35:18', '2026-07-10T09:35:18.000Z');
    assert.equal(unknown.input.value, '2026-07-10T09:35:18');
    assert.equal(unknown.storage.nextElementSibling.textContent, 'UTC');
    assert.equal(unknown.submit('2026-07-10T11:32:04'), '2026-07-10T11:32:04.000Z');
});
