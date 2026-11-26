import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { launchChrome, waitFor } from './chrome.mjs';

const [, , stack, credentials, chrome, confirm] = process.argv;
assert.ok(['stock', 'native'].includes(stack) && credentials && chrome && confirm === '--write',
    'Use product-scope-smoke.mjs stock|native <credentials.json> <chrome executable> --write.');
const config = JSON.parse(await readFile(credentials, 'utf8'));
const origin = new URL(config.baseUrl).origin;
assert.equal(new URL(origin).hostname, 'app.admin-benchmark.test');
const account = config.accounts?.[2];
assert.ok(account?.username && account.password, 'Provide the reserved third benchmark account.');
const login = new URL(config.adminPath, origin);
assert.equal(login.origin, origin);

const readOrSign = String.raw`
    $environment = require 'app/etc/env.php';
    if (($environment['db']['connection']['default']['dbname'] ?? null) !== 'hyvabench_full') exit(2);
    require 'app/bootstrap.php';
    $om = Magento\Framework\App\Bootstrap::create(BP, $_SERVER)->getObjectManager();
    $om->get(Magento\Framework\App\State::class)->setAreaCode('adminhtml');
    $om->configure($om->get(Magento\Framework\ObjectManager\ConfigLoaderInterface::class)->load('adminhtml'));
    $key = trim(stream_get_contents(STDIN));
    if ($key !== '') {
        if (!ctype_alnum($key)) exit(2);
        $om->get(Magento\Framework\Data\Form\FormKey::class)->set($key);
        $url = $om->get(Magento\Backend\Model\UrlInterface::class);
        echo json_encode($url->getSecretKey('catalog', 'product', 'edit'), JSON_THROW_ON_ERROR);
        exit;
    }
    $resource = $om->get(Magento\Framework\App\ResourceConnection::class);
    $db = $resource->getConnection();
    if ($db->fetchOne('SELECT DATABASE()') !== 'hyvabench_full') exit(2);
    $table = fn ($name) => $db->quoteIdentifier($resource->getTableName($name));
    $entity = $table('catalog_product_entity');
    $website = $table('catalog_product_website');
    $stores = $table('store');
    $attributes = $table('eav_attribute');
    $attributeTypes = $table('eav_entity_type');
    $attributeDetails = $table('catalog_eav_attribute');
    $values = $table('catalog_product_entity_varchar');
    $target = $db->fetchOne("SELECT p.entity_id FROM $entity p INNER JOIN $website w ON w.product_id=p.entity_id
        INNER JOIN $stores s ON s.website_id=w.website_id WHERE p.entity_id=1 AND p.sku='product_dynamic_1'
        AND p.type_id='simple' AND s.store_id=1 AND s.website_id=1 AND s.is_active=1");
    $attribute = $db->fetchOne("SELECT a.attribute_id FROM $attributes a
        INNER JOIN $attributeTypes t ON t.entity_type_id=a.entity_type_id
        INNER JOIN $attributeDetails d ON d.attribute_id=a.attribute_id WHERE t.entity_type_code='catalog_product'
        AND a.attribute_code='meta_title' AND a.backend_type='varchar' AND d.is_global=0");
    if ((int) $target !== 1 || !$attribute) exit(2);
    echo json_encode($db->fetchAll("SELECT store_id,value FROM $values WHERE entity_id=1 AND attribute_id=?
        AND store_id IN (0,1) ORDER BY store_id", [$attribute]), JSON_THROW_ON_ERROR);
`;
const cli = (key = '') => JSON.parse(execFileSync('docker', [
    'exec', '-i', 'admin-benchmark-php-fpm-1', 'php', '-r', readOrSign,
], { input: key, encoding: 'utf8', timeout: 10000, stdio: ['pipe', 'pipe', 'inherit'] }));
const global = rows => rows.filter(row => Number(row.store_id) === 0);
const scoped = rows => rows.find(row => Number(row.store_id) === 1);
const baseline = cli();
assert.equal(scoped(baseline), undefined, 'Store 1 already overrides the Product meta title.');

const fieldName = 'product[meta_title]';
const inheritName = 'use_default[meta_title]';
const field = `[name="${fieldName}"]`;
const inherit = `[name="${inheritName}"]`;
const fixtureValue = 'Hyva Admin scope test ' + randomBytes(5).toString('hex');
const wait = (description, probe) => waitFor(description, probe, 45000);
const browser = await launchChrome(chrome, true);

try {
    const page = await browser.newPage(1440, 930);
    await page.goto(login.href);
    await wait('Magento login form', () => page.evaluate(() => document.readyState !== 'loading'
        && !!document.querySelector('#login-form [name="login[password]"]')));
    await page.evaluate(({ username, password }) => {
        const form = document.querySelector('#login-form');
        if (new URL(form.action).origin !== location.origin) throw new Error('Unexpected login form origin.');
        form.querySelector('[name="login[username]"]').value = username;
        form.querySelector('[name="login[password]"]').value = password;
        form.requestSubmit();
    }, account);
    const products = await wait('Authenticated Products menu', () => page.evaluate(() =>
        document.querySelector('a[href*="/catalog/product/index/"]')?.href));
    assert.equal(new URL(products).origin, origin);
    await page.goto(products);
    const formKey = await wait('Products session form key', () => page.evaluate(() =>
        location.pathname.includes('/catalog/product/')
            && (window.FORM_KEY || document.querySelector('[name="form_key"]')?.value)));
    const key = cli(formKey);
    assert.match(key, /^[a-zA-Z0-9]+$/);
    const editorUrl = new URL(`${login.pathname.replace(/\/$/, '')}/catalog/product/edit/id/1/store/1/set/10/type/simple/key/${key}/`, origin);
    if (stack === 'stock') editorUrl.searchParams.set('hyva_admin_legacy', '1');

    const posts = [];
    page.events((method, params) => {
        const request = params?.request;
        if (method !== 'Network.requestWillBeSent' || request?.method !== 'POST') return;
        const url = new URL(request.url);
        if (url.origin !== origin || !url.pathname.includes('/catalog/product/save/')) return;
        const body = request.postData || '';
        const encoded = new URLSearchParams(body);
        const pairs = encoded.has('form_key') ? encoded : new Map(
            [...body.matchAll(/name="([^"]+)"\r?\n\r?\n([^\r\n]*)/g)].map(match => match.slice(1)));
        posts.push({ url, value: pairs.get(fieldName), inherit: pairs.get(inheritName), formKey: !!pairs.get('form_key') });
    });
    await page.call('Network.enable', { maxPostDataSize: 500000 });
    const ready = () => page.evaluate(() => performance.timeOrigin);
    const input = () => page.evaluate((fieldSelector, inheritSelector) => {
        const element = document.querySelector(fieldSelector);
        const checkbox = document.querySelector(inheritSelector);
        return element && checkbox ? { value: element.value, disabled: element.matches(':disabled'), inherited: checkbox.checked } : null;
    }, field, inherit);
    const click = selector => page.evaluate(control => document.querySelector(control).click(), selector);

    async function openEditor() {
        const start = await ready();
        await page.goto(editorUrl.href);
        if (stack === 'stock') {
            const seo = '.fieldset-wrapper[data-index="search-engine-optimization"] .fieldset-wrapper-title';
            await wait('Stock Product name, toolbar, and SEO section', () => page.evaluate((before, section) =>
                performance.timeOrigin !== before && document.readyState === 'complete'
                && !!document.querySelector('[name="product[name]"]') && !!document.querySelector('#save-button, #save')
                && !!document.querySelector(section)?.getClientRects().length, start, seo));
            await page.evaluate(section => {
                const heading = document.querySelector(section);
                if (heading.dataset.stateCollapsible === 'closed') heading.click();
            }, seo);
        }
        await wait('Scoped Product editor', () => page.evaluate((before, control) => performance.timeOrigin !== before
            && document.readyState === 'complete' && !!document.querySelector(control), start, field));
        assert.equal(await page.evaluate(() => !!document.querySelector('form[data-product-form]')), stack === 'native');
        return wait('Product scope control', input);
    }

    async function save(value, inherited) {
        const n = posts.length;
        const start = await ready();
        await click(stack === 'native' ? '[data-product-save]' : '#save-button, #save');
        const sent = await wait('Original Product Save', () => posts[n]);
        await wait('Product Save succeeded', () => page.evaluate(before => performance.timeOrigin !== before
            && document.body.textContent.includes('You saved the product.'), start));
        assert.equal(posts.length, n + 1);
        assert.ok(sent.url.pathname.includes('/id/1/') && sent.url.pathname.includes('/store/1/') && sent.formKey);
        assert.equal(typeof sent.value, 'string');
        if (value !== undefined) assert.equal(sent.value, value);
        assert.equal(sent.inherit, inherited ? '1' : '0');
        console.log(`${stack} Product Save store 1: ${fieldName} present,`
            + ` ${inheritName}=${sent.inherit ?? 'omitted'}, form key present, one POST.`);
    }

    async function restore() {
        const rows = cli();
        if (!scoped(rows)) return;
        assert.equal(scoped(rows).value, fixtureValue, 'The scoped title was changed by another session.');
        const state = await openEditor();
        assert.equal(state.inherited, false);
        await click(inherit);
        await save(undefined, true);
    }

    const initial = await openEditor();
    assert.ok(initial.inherited && initial.disabled);
    try {
        await click(inherit);
        await wait('Editable scoped Product title', async () => (await input())?.disabled === false);
        await page.evaluate((control, value) => {
            const element = document.querySelector(control);
            element.value = value;
            element.dispatchEvent(new Event('input', { bubbles: true }));
            element.dispatchEvent(new Event('change', { bubbles: true }));
        }, field, fixtureValue);
        await save(fixtureValue, false);
        const saved = cli();
        assert.equal(scoped(saved)?.value, fixtureValue);
        assert.deepEqual(global(saved), global(baseline));
        const reopened = await openEditor();
        assert.deepEqual(reopened, { value: fixtureValue, disabled: false, inherited: false });
    } finally {
        await restore();
        assert.deepEqual(cli(), baseline);
    }
    assert.deepEqual(await openEditor(), initial);
    console.log(`${stack} Product meta title override and inheritance restored through the original scoped Save.`);
} finally {
    await browser.close();
}
