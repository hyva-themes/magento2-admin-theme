const { test, expect, openFromMenu, expectNative, gotoLink, allowWrites } = require('../fixtures.cjs');

// The forms without the editors' save bar mark their unsaved changes themselves, as leave-guard.js reads them: the
// page asks before it is left while one of these is there. Nothing is saved: every check stops before Save.
const MARKER = '[data-editor-toolbar][data-dirty], [data-leave-guard][data-dirty]';

function marker(page) {
    return page.locator(MARKER);
}

/** Opens the first link on the page whose URL path matches `pattern`. */
async function openLink(page, pattern) {
    const href = await page.locator('a[href]').evaluateAll((links, source) => links.map(link => link.href)
        .find(href => new RegExp(source).test(new URL(href).pathname)) ?? null, pattern.source);
    expect(href, `No link matching ${pattern}`).not.toBeNull();
    await gotoLink(page, href);
}

test('Update attributes is marked once a setting is to change, and clean again when none is', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/product/');
    const rows = page.getByRole('table', { name: 'Products' }).getByRole('checkbox');
    await rows.nth(1).check();
    await rows.nth(2).check();
    // Opening the editor posts the grid's selection; it only reads (the selection is kept for the editor).
    allowWrites(page, /\/catalog\/product_action_attribute\/edit\//);
    await page.getByRole('button', { name: 'Update attributes', exact: true }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Update attributes', exact: true }).click();
    await expect(page).toHaveURL(/\/catalog\/product_action_attribute\/edit\//);
    await expectNative(page);

    await expect(marker(page)).toHaveCount(0);
    const change = page.locator('[data-bulk-change]').first();
    await change.check();
    await expect(marker(page)).toHaveCount(1);
    await change.uncheck();
    await expect(marker(page)).toHaveCount(0);
});

test('an attribute set is marked by a changed name or a moved group, not by looking for an attribute', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/product_set/');
    await openLink(page, /\/catalog\/product_set\/edit\/id\/\d+\//);
    await expectNative(page);

    await expect(marker(page)).toHaveCount(0);
    await page.locator('[data-set-filter]').fill('a');
    await page.locator('[data-set-command="toggle"]').first().click();
    await expect(marker(page)).toHaveCount(0);
    await page.locator('[data-set-command="group-down"]').first().click();
    await expect(marker(page)).toHaveCount(1);

    await openFromMenu(page, 'catalog/product_set/');
    await openLink(page, /\/catalog\/product_set\/edit\/id\/\d+\//);
    await expect(marker(page)).toHaveCount(0);
    await page.locator('input[name="attribute_set_name"]').fill('claude-tmp-set');
    await expect(marker(page)).toHaveCount(1);
});

test('a customer address form is marked once a field changes', async ({ adminPage: page }) => {
    await openFromMenu(page, 'customer/index/');
    await openLink(page, /\/customer\/index\/edit\/id\/\d+\//);
    await page.getByRole('tab', { name: 'Addresses', exact: true }).click();
    await page.getByRole('link', { name: 'Add Address', exact: true }).click();
    await expect(page.locator('[data-customer-address-form]')).toBeVisible();

    await expect(marker(page)).toHaveCount(0);
    await page.locator('[data-customer-address-form] input[name="city"]').fill('Claude City');
    await expect(marker(page)).toHaveCount(1);
});

test('My Account is marked once a field changes, and clean again after Reset', async ({ adminPage: page }) => {
    // Linked from the account menu, not the main navigation.
    await openLink(page, /\/admin\/system_account\/index\//);
    await expectNative(page);

    await expect(marker(page)).toHaveCount(0);
    await page.locator('input[name="firstname"]').fill('Claude');
    await expect(marker(page)).toHaveCount(1);
    await page.getByRole('button', { name: 'Reset', exact: true }).click();
    await expect(marker(page)).toHaveCount(0);
});

test('currency rates are marked once a rate changes', async ({ adminPage: page }) => {
    await openFromMenu(page, 'admin/system_currency/');
    const rate = page.locator('#hyva-admin-currency-rates input[name^="rate["]:not(:disabled)').first();
    test.skip(await rate.count() === 0, 'Only the base currency is allowed: there is no rate to change');

    await expect(marker(page)).toHaveCount(0);
    await rate.fill('1.2345');
    await expect(marker(page)).toHaveCount(1);
});

test('currency symbols are marked once a symbol changes', async ({ adminPage: page }) => {
    await openFromMenu(page, 'admin/system_currencysymbol/');

    await expect(marker(page)).toHaveCount(0);
    // "Use Standard" is checked by default; unchecking it lets the symbol be typed.
    const inherit = page.locator('[data-currency-symbol-inherit]').first();
    await inherit.click({ force: true });
    await expect(marker(page)).toHaveCount(1);
});

test('a discovered (legacy) form is marked once a field changes', async ({ adminPage: page }) => {
    await openFromMenu(page, 'search/term/');
    await openLink(page, /\/search\/term\/edit\/id\/\d+\//);
    await expectNative(page);

    await expect(marker(page)).toHaveCount(0);
    await page.locator('form[data-legacy-form] input[name="query_text"]').fill('claude-tmp term');
    await expect(marker(page)).toHaveCount(1);
});
