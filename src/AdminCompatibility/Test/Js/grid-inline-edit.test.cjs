const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

const script = readFileSync(join(__dirname, '../../view/adminhtml/web/js/grid-inline-edit.js'), 'utf8');

// Stands in for every element the editor only writes to; reads return further stand-ins, lists are empty.
function loose() {
    const values = {};
    return new Proxy(function () {}, {
        get: (target, name) => name === Symbol.iterator ? function* () {} : name === 'then' ? undefined
            : (name in values ? values[name] : (values[name] = loose())),
        set: (target, name, value) => { values[name] = value; return true; },
        apply: () => loose(),
    });
}

function grid(rowValues) {
    const record = {textContent: ''};
    const title = {textContent: ''};
    const dialog = {
        open: false, id: 'dialog',
        dataset: {batchTitle: 'Edit selected', quickTitle: 'Quick edit', batchRecords: '%1 selected', sharedBlank: ''},
        querySelector: selector => ({
            '[data-grid-inline-record]': record, '[data-grid-inline-title]': title,
        })[selector] ?? loose(),
        showModal() { this.open = true; },
        addEventListener() {},
    };
    const buttons = rowValues.map(([id, label, values]) => ({
        dataset: {gridInlineId: id, gridInlineLabel: label, gridInlineValues: JSON.stringify(values)},
        hasAttribute: () => false,
    }));
    const element = {
        querySelector: selector => selector === '[data-grid-inline-dialog]' ? dialog : null,
        querySelectorAll: selector => selector === '[data-grid-select-row]:checked'
            ? buttons.map(button => ({closest: () => ({querySelector: () => button})})) : [],
        getAttribute: () => null,
        dispatchEvent() {},
    };
    for (const button of buttons) {
        button.closest = selector => selector.includes('[data-grid-inline-open]') ? button
            : selector === '[data-admin-grid]' ? element : null;
    }

    return {element, dialog, record, title, buttons};
}

function load() {
    const listeners = {};
    const document = {
        addEventListener: (name, fn) => { listeners[name] = fn; },
        querySelectorAll: () => [],
    };
    const window = {matchMedia: () => ({matches: false}), addEventListener() {}, removeEventListener() {}};
    runInNewContext(script, {
        document, window, CustomEvent: class {}, Option: class {}, Map, WeakMap, JSON,
        HTMLDialogElement: class { showModal() {} },
    });

    return target => listeners.click({target: {closest: () => target}});
}

test('the Edit button of the mass action bar opens one editor for every selected row', () => {
    const click = load();
    const page = grid([['17', 'Main', {title: 'Main'}], ['18', 'Footer', {title: 'Footer'}]]);
    const edit = {
        hasAttribute: name => name === 'data-grid-inline-batch',
        closest: selector => selector === '[data-admin-grid]' ? page.element : null,
        dataset: {},
    };

    click(edit);

    assert.equal(page.dialog.open, true);
    assert.equal(page.title.textContent, 'Edit selected');
    assert.equal(page.record.textContent, '2 selected');
});

test('a row quick edit button opens the editor for that row only', () => {
    const click = load();
    const page = grid([['17', 'Main', {title: 'Main'}]]);

    click(page.buttons[0]);

    assert.equal(page.dialog.open, true);
    assert.equal(page.title.textContent, 'Quick edit');
    assert.equal(page.record.textContent, 'Main');
});
