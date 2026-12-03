const assert = require('node:assert/strict');
const test = require('node:test');

function swatchOptions(html) {
    const scripts = html.matchAll(/<script\b[^>]*type="text\/x-magento-init"[^>]*>([\s\S]*?)<\/script>/gi);
    for (const [, json] of scripts) {
        const options = JSON.parse(json)['*']?.swatchesProductAttributes;
        if (options) return options.hiddenFields;
    }
    assert.fail('Magento did not render the swatch initializer');
}

// Supply an authenticated browser state and a link to the Country of Manufacture attribute.
test('the compatibility shell initializes swatches with the rules rendered by the original Properties tab', {
    skip: !process.env.HYVA_ATTRIBUTE_EDIT_URL && 'Set HYVA_ATTRIBUTE_EDIT_URL for the live admin check',
}, async () => {
    const { chromium } = require('playwright');
    const browser = await chromium.launch({ channel: process.env.PLAYWRIGHT_CHANNEL });
    try {
        const context = await browser.newContext({
            storageState: process.env.PLAYWRIGHT_STORAGE_STATE,
            ignoreHTTPSErrors: process.env.PLAYWRIGHT_IGNORE_HTTPS_ERRORS === '1',
        });
        const page = await context.newPage();
        page.setDefaultNavigationTimeout(60000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const response = await page.goto(process.env.HYVA_ATTRIBUTE_EDIT_URL, { waitUntil: 'domcontentloaded' });
        assert.equal(response.status(), 200);
        await page.locator('#product_attribute_tabs_main.ui-tabs-anchor').waitFor();
        assert.equal(await page.locator('#frontend_input').inputValue(), 'select');
        const rules = swatchOptions(await response.text());
        assert.ok(Array.isArray(rules.swatch_visual));
        const original = await page.getByRole('link', { name: /original Magento page/i }).first().getAttribute('href');
        for (const id of ['labels', 'front', 'main']) {
            const tab = page.locator('a#product_attribute_tabs_' + id);
            await tab.focus();
            await tab.press('Enter');
            await page.locator('li.ui-tabs-active #product_attribute_tabs_' + id).waitFor();
        }
        const originalResponse = await page.goto(original, { waitUntil: 'domcontentloaded' });
        assert.equal(originalResponse.status(), 200);
        assert.deepEqual(rules, swatchOptions(await originalResponse.text()));
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});
