import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { readFile, writeFile } from 'node:fs/promises';
import { parseArgs } from 'node:util';
import { launchChrome, waitFor } from './chrome.mjs';

const { values } = parseArgs({
    options: {
        mode: { type: 'string' },
        credentials: { type: 'string' },
        state: { type: 'string' },
        account: { type: 'string' },
    },
});
const { mode, credentials, state } = values;
assert.ok(['stock', 'native', 'fallback', 'optional-failure', 'denied'].includes(mode) && credentials && state,
    'Use --mode stock|native|fallback|optional-failure|denied --credentials <json> --state <json>.');
const config = JSON.parse(await readFile(credentials, 'utf8'));
const { baseUrl, adminPath, chromePath } = config;
const account = config.accounts ? config.accounts[Number(values.account ?? 1)] : config;
assert.ok(account?.username && account.password, 'The credentials file has no matching account.');
const { username, password } = account;
const base = new URL(baseUrl);
assert.ok(['http:', 'https:'].includes(base.protocol)
    && ['app.admin-benchmark.test', 'admin-benchmark.test', '127.0.0.1', 'localhost'].includes(base.hostname),
    'This smoke test only runs against the isolated benchmark site.');
const loginUrl = new URL(adminPath, base);
assert.equal(loginUrl.origin, base.origin, 'The login route is outside the benchmark site.');
const route = '/hyva_demo_vendor/item/';
const editSelector = 'input[name="supplier_reference"]';
const fixture = await readFile(state, 'utf8').then(JSON.parse).catch(error => {
    if (mode === 'stock' && error.code === 'ENOENT') return null;
    throw error;
});
const origin = base.origin;
function checkedUrl(href, action) {
    const target = new URL(href, base);
    assert.ok(target.origin === origin && target.pathname.includes(route + action + '/'),
        'The requested route is outside Vendor Items.');
    return target.href;
}

function deniedRouteKeys(formKey) {
    const container = config.dockerContainer || 'admin-benchmark-php-fpm-1';
    assert.match(container, /^admin-benchmark-[\w-]+$/, 'The URL signer only runs in the benchmark project.');
    const source = String.raw`
        require 'app/bootstrap.php';
        $om = Magento\Framework\App\Bootstrap::create(BP, $_SERVER)->getObjectManager();
        $om->get(Magento\Framework\App\State::class)->setAreaCode('adminhtml');
        $om->configure($om->get(Magento\Framework\ObjectManager\ConfigLoaderInterface::class)->load('adminhtml'));
        $formKey = trim(stream_get_contents(STDIN));
        if (!ctype_alnum($formKey)) exit(1);
        $om->get(Magento\Framework\Data\Form\FormKey::class)->set($formKey);
        $url = $om->get(Magento\Backend\Model\UrlInterface::class);
        echo json_encode([
            'index' => $url->getSecretKey('hyva_demo_vendor', 'item', 'index'),
            'edit' => $url->getSecretKey('hyva_demo_vendor', 'item', 'edit'),
            'save' => $url->getSecretKey('hyva_demo_vendor', 'item', 'save'),
        ], JSON_THROW_ON_ERROR);
    `;
    return JSON.parse(execFileSync('docker', ['exec', '-i', container, 'php', '-r', source], {
        input: formKey, encoding: 'utf8', timeout: 15000, stdio: ['pipe', 'pipe', 'ignore'],
    }));
}

const chromeBinary = chromePath || process.env.CHROME_BIN || (process.platform === 'darwin'
    ? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' : 'chromium');
const browser = await launchChrome(chromeBinary, true);
let page;
const posts = [];
const documents = new Map();
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
const wait = (description, probe) => waitFor('Timed out waiting for ' + description, async () => probe(), 45000);
const send = (method, params) => page.call(method, params);
async function evaluate(expression) {
    const result = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (result.exceptionDetails) throw new Error('Browser assertion code failed.');
    return result.result.value;
}
const js = JSON.stringify;
const query = selector => 'document.querySelector(' + js(selector) + ')';
const ready = selector => wait(selector, () => evaluate('Boolean(' + query(selector) + ') && document.readyState === "complete"'));
const go = href => page.goto(href);
const pathname = () => evaluate('location.pathname');
const isAt = action => wait('item ' + action, async () => (await pathname()).includes(route + action + '/'));
const value = selector => evaluate(query(selector) + '?.value');
const documentStart = () => evaluate('performance.timeOrigin');
const reloaded = start => wait('a new page document', async () => (await documentStart()) !== start);
async function type(selector, next) {
    const input = query(selector);
    await evaluate(`(() => {
        const element = ${input};
        if (!element) throw new Error('Input is missing');
        element.focus();
        element.value = ${js(next)};
        for (const event of ['input', 'change']) element.dispatchEvent(new Event(event, { bubbles: true }));
        element.blur();
    })()`);
}
async function saveClick(stay = false) {
    const primary = stay ? ['[data-legacy-save-continue]', '#save_and_continue'] : ['[data-legacy-save]', '#save', '[data-form-role="save"]'];
    const title = stay ? '^save and continue(?: edit)?$' : '^save$';
    const clicked = await evaluate(`(() => {
        const candidates = document.querySelectorAll('button, input[type=submit]');
        const matches = [...candidates].find(button => button.getClientRects().length && !button.disabled
            && (${js(primary)}.some(selector => button.matches(selector))
                || new RegExp(${js(title)}, 'i').test((button.innerText || button.value).trim())));
        if (!matches) return false;
        matches.click();
        return true;
    })()`);
    assert.ok(clicked, 'The expected Magento Save action is missing.');
}
async function outgoing(start, after) {
    const request = await wait('sample save request', () => posts[start]);
    await after();
    assert.equal(posts.length, start + 1, 'Save issued more than one request.');
    assert.ok(request.keys.includes('form_key'), 'The original Save request omitted the Magento form key.');
    return request;
}
async function openNew(index) {
    await go(index);
    await isAt('index');
    const add = '[data-admin-grid] a[href*="/hyva_demo_vendor/item/edit/"]:not([href*="/item_id/"]), button#add';
    await ready(add);
    await evaluate(query(add).concat('.click()'));
    await isAt('edit');
}
async function openFixture(index, name, id = '') {
    if (id) {
        await openNew(index);
        const url = new URL(checkedUrl(await evaluate('location.href'), 'edit'));
        url.pathname = url.pathname.replace('/edit/', '/edit/item_id/' + parseInt(id, 10) + '/');
        await go(url.href);
        await wait('existing Vendor Item edit', async () => (await pathname()).includes('/item_id/' + id + '/'));
        await ready(editSelector);
        return;
    }
    await go(index);
    await isAt('index');
    const href = await wait('sample row edit link', () => evaluate(`(() => {
        const rows = document.querySelectorAll('[data-grid-row], tbody tr');
        return [...rows].find(row => row.textContent.includes(${js(name)}))
            ?.querySelector('a[href*="/hyva_demo_vendor/item/edit/"]')?.href;
    })()`));
    await go(checkedUrl(href, 'edit'));
    await isAt('edit');
    await ready(editSelector);
}
async function verifyEditor(isNative, panel) {
    await ready(editSelector);
    assert.equal(await evaluate('Boolean(' + query('form[data-legacy-form]') + ')'), isNative,
        'Unexpected Vendor Item form renderer.');
    assert.equal(await evaluate('Boolean(' + query('[data-demo-supplier-reference]') + ')'), isNative,
        'The sample did not use its registered native renderer.');
    assert.equal(await evaluate('Boolean(' + query('[data-demo-reference-help]') + ')'), panel,
        'Unexpected optional reference panel state.');
}
async function draftAndDeniedChecks(itemId, name, persisted, saveUrl) {
    const formKey = await evaluate(`document.querySelector('input[name=form_key]')?.value || window.FORM_KEY`);
    assert.ok(formKey, 'The edit page did not provide a form key.');
    const values = { item_id: itemId, name };
    const invalid = 'invalid-format';
    const direct = (reference, key) => evaluate(`(async () => {
        const data = new URLSearchParams(${js({ ...values, supplier_reference: reference, form_key: key })});
        const response = await fetch(${js(saveUrl)}, { method: 'POST', body: data, credentials: 'same-origin', redirect: 'manual' });
        return response.type;
    })()`);
    await direct(invalid, formKey);
    const beforeDraft = await documentStart();
    await send('Page.reload');
    await reloaded(beforeDraft);
    await wait('rejected draft', async () => (await value(editSelector)) === invalid);
    const beforeSaved = await documentStart();
    await send('Page.reload');
    await reloaded(beforeSaved);
    await wait('unchanged persisted value', async () => (await value(editSelector)) === persisted);
    await direct('ZX-0531', 'invalid-fixture-key');
    const beforeFormKey = await documentStart();
    await send('Page.reload');
    await reloaded(beforeFormKey);
    await wait('persisted value after invalid form key', async () => (await value(editSelector)) === persisted);
    console.log('Direct invalid Save retained the draft. An invalid form key left the saved value unchanged.');
}
async function assertInvalidBlocked() {
    const start = posts.length;
    await type(editSelector, 'invalid-format');
    await saveClick();
    await pause(700);
    assert.equal(posts.length, start, 'The browser sent the invalid field to Save.');
    assert.ok((await pathname()).includes(route + 'edit/'), 'Invalid browser validation left the editor.');
    const hasFeedback = await evaluate(`(() => {
        const input = ${query(editSelector)};
        return !input.validity.valid || input.getAttribute('aria-invalid') === 'true'
            || [...document.querySelectorAll('.admin__field-error,.mage-error')].some(node => node.getClientRects().length);
    })()`);
    assert.ok(hasFeedback, 'The editor did not show a validation error.');
}
async function filterGrid(index, reference, isNative, name) {
    await go(index);
    await isAt('index');
    const input = isNative ? 'input[name="filters[supplier_reference]"]' : 'input[name="supplier_reference"]';
    if (isNative) {
        await ready('[data-grid-filter-panel] summary');
        await evaluate(query('[data-grid-filter-panel]').concat('.open = true'));
    } else {
        await ready('[data-action="grid-filter-expand"]');
        await evaluate(query('[data-action="grid-filter-expand"]').concat('.click()'));
    }
    await ready(input);
    const apply = isNative ? '[data-grid-apply]' : '[data-action="grid-filter-apply"]';
    const rows = isNative ? '[data-grid-row]' : 'tbody tr[data-repeat-index], .data-grid tbody tr';
    await type(input, 'XX-0000');
    await evaluate(query(apply).concat('.click()'));
    await wait('nonmatching supplier reference filter', () => evaluate(
        `/no records|no results|find any records/i.test(document.querySelector('main')?.textContent || document.body.textContent)`));
    if (isNative) await evaluate(query('[data-grid-filter-panel]').concat('.open = true'));
    else await evaluate(`if (!${query(input)}?.getClientRects().length) ${query('[data-action="grid-filter-expand"]')}.click()`);
    await type(input, reference);
    await evaluate(query(apply).concat('.click()'));
    await wait('matching supplier reference row', () => evaluate(
        `[...document.querySelectorAll(${js(rows)})].some(row =>
            row.textContent.includes(${js(reference)}) && row.textContent.includes(${js(name)}))`));
    console.log('Grid filters excluded a nonmatch and included the saved supplier reference.');
}

try {
    page = await browser.newPage(1440, 900);
    page.events((method, params) => {
        if (method === 'Network.responseReceived' && params.type === 'Document') {
            const url = new URL(params.response.url);
            if (url.origin === origin && url.pathname.includes(route)) documents.set(url.pathname, params.response.status);
        }
        const request = params?.request;
        if (method !== 'Network.requestWillBeSent' || request?.method !== 'POST') return;
        const url = new URL(request.url);
        if (url.origin !== origin || !url.pathname.includes(route + 'save/')) return;
        const body = request.postData || '';
        let pairs = new URLSearchParams(body);
        if (!pairs.has('form_key')) {
            pairs = new Map([...body.matchAll(/name="([^"]+)"\r?\n\r?\n([^\r\n]*)/g)].map(match => match.slice(1)));
        }
        posts.push({
            href: url.href,
            keys: [...pairs.keys()],
            values: Object.fromEntries(['item_id', 'name', 'supplier_reference'].map(key => [key, pairs.get(key)])),
        });
    });
    await send('Network.enable', { maxPostDataSize: 100000 });
    await go(loginUrl.href);
    await ready('#login-form');
    assert.equal(await evaluate('new URL(document.querySelector("#login-form").action, location.href).origin'), origin,
        'The login form targets another origin.');
    await evaluate(`(() => {
        const form = document.querySelector('#login-form');
        form.querySelector('input[type=text]').value = ${js(username)};
        form.querySelector('input[type=password]').value = ${js(password)};
        form.querySelector('button[type=submit], .action-login').click();
    })()`);
    await wait('admin dashboard', () => evaluate(`document.readyState === 'complete'
        && !document.querySelector('#login-form') && document.body.classList.contains('adminhtml-dashboard-index')`));
    console.log('Signed benchmark admin session ready.');
    const indexSelector = 'a[href*="/hyva_demo_vendor/item/index/"]';
    if (mode === 'denied') {
        assert.equal(await evaluate('Boolean(' + query(indexSelector) + ')'), false, 'A denied role has this menu item.');
        const formKey = await evaluate('window.FORM_KEY || document.querySelector("input[name=form_key]")?.value');
        assert.ok(formKey, 'The restricted session did not provide a form key.');
        const admin = loginUrl.pathname.replace(/\/$/, '');
        const keys = deniedRouteKeys(formKey);
        for (const action of ['index', 'edit']) {
            const key = keys[action];
            const item = action === 'edit' ? 'item_id/' + parseInt(fixture.id, 10) + '/' : '';
            const start = await documentStart();
            const url = checkedUrl(admin + route + action + '/' + item + 'key/' + key + '/', action);
            await go(url);
            await reloaded(start);
            await wait('the access decision', () => evaluate('document.readyState === "complete"'));
            assert.equal(documents.get(new URL(url).pathname), 403, 'Magento did not deny the signed ' + action + ' route.');
            assert.equal(await evaluate('Boolean(document.querySelector("input[name=supplier_reference], [data-demo-reference-help]"))'),
                false, 'The denied response rendered protected sample fields.');
        }
        const save = checkedUrl(admin + route + 'save/key/' + keys.save + '/', 'save');
        const payload = { item_id: fixture.id, name: fixture.name, supplier_reference: 'RX-0023', form_key: formKey };
        const deniedStatus = await evaluate(`(async () => {
            const response = await fetch(${js(save)}, {
                method: 'POST', credentials: 'same-origin', body: new URLSearchParams(${js(payload)}),
            });
            return response.status;
        })()`);
        assert.equal(deniedStatus, 403, 'Magento did not deny a validly signed Save from the restricted role.');
        console.log('Vendor Item menu and signed read and write routes denied.');
    } else {
        const index = checkedUrl(await wait('Vendor Items menu link', () => evaluate(query(indexSelector) + '?.href')), 'index');
        if (mode === 'stock') {
            const name = fixture?.name || 'Vendor Item smoke ' + randomBytes(5).toString('hex');
            if (!fixture) {
                await openNew(index);
                await verifyEditor(false, false);
                await type('input[name=name]', name);
                await type(editSelector, 'AB-1234');
                const count = posts.length;
                await saveClick();
                await outgoing(count, () => isAt('index'));
            }
            await openFixture(index, name, fixture?.id);
            await verifyEditor(false, false);
            const id = /\/item_id\/(\d+)\//.exec(await pathname())?.[1];
            assert.ok(id, 'The Stock Save did not create an item.');
            await assertInvalidBlocked();
            await type(editSelector, 'CD-5678');
            const updated = posts.length;
            const beforeStockSave = await documentStart();
            await saveClick(true);
            const stockSave = await outgoing(updated, async () => {
                await reloaded(beforeStockSave);
                await wait('stock Save and Continue reload', async () =>
                    (await pathname()).includes(route + 'edit/') && (await value(editSelector)) === 'CD-5678');
            });
            assert.deepEqual(stockSave.values, { item_id: id, name, supplier_reference: 'CD-5678' });
            await draftAndDeniedChecks(id, name, 'CD-5678', checkedUrl(stockSave.href, 'save'));
            await writeFile(state, JSON.stringify({ id, name, keys: stockSave.keys.filter(key => !['back', 'form_key'].includes(key)).sort() }) + '\n', { mode: 0o600 });
            console.log('Stock Save and Continue persisted the fixture through the original controller.');
            await filterGrid(index, 'CD-5678', false, name);
        } else {
            await openFixture(index, fixture.name, fixture.id);
            const isNative = mode !== 'fallback';
            await verifyEditor(isNative, mode === 'native');
            assert.ok((await pathname()).includes('/item_id/' + fixture.id + '/'), 'The fixture ID changed.');
            if (mode === 'fallback') {
                const report = await evaluate(query('script[data-hyva-admin-fallback]') + '?.dataset.hyvaAdminFallback');
                if (report) assert.ok(JSON.parse(report).reasons?.some(reason => JSON.stringify(reason).includes('supplier_reference')),
                    'The fallback diagnostic did not identify the unsupported field.');
                console.log('Missing required renderer opened the complete original editor.');
            } else {
                const before = await value(editSelector);
                await assertInvalidBlocked();
                const preference = mode === 'optional-failure' ? 'GH-2468' : 'EF-9012';
                const reference = before === preference ? 'UV-3141' : preference;
                await type(editSelector, reference);
                const native = posts.length;
                const beforeNativeSave = await documentStart();
                await saveClick(true);
                const nativeSave = await outgoing(native, async () => {
                    await reloaded(beforeNativeSave);
                    await wait('native Save and Continue reload', async () =>
                        (await pathname()).includes(route + 'edit/') && (await value(editSelector)) === reference);
                });
                assert.deepEqual(nativeSave.keys.filter(key => !['back', 'form_key'].includes(key)).sort(), fixture.keys,
                    'The native Save shape differs from Stock Save.');
                assert.deepEqual(nativeSave.values, { item_id: fixture.id, name: fixture.name, supplier_reference: reference });
                await draftAndDeniedChecks(fixture.id, fixture.name, reference, checkedUrl(nativeSave.href, 'save'));
                await filterGrid(index, reference, true, fixture.name);
                console.log('Native Save and Continue used the Stock payload and left the saved item usable.');
            }
        }
    }
} finally {
    await page?.close().catch(() => {});
    await browser.close();
}
