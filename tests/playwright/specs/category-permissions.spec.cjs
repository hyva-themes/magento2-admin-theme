const { test, expect, openFromMenu, expectNative, capturePost } = require('../fixtures.cjs');

/** Submits the category form and returns what it posted, without letting the save reach Magento. */
function postedFields(page) {
    return capturePost(page, /\/catalog\/category\/save\//,
        () => page.locator('form#hyva-admin-category-edit').evaluate(form => form.requestSubmit()));
}

/** Picks a value in a row's select through its picker: choice chips, or the list in a dialog. */
async function choose(page, row, field, value) {
    const select = row.locator(`[data-permission-field="${field}"]`);
    const options = await select.evaluate(element => [...element.options].map(option => [option.value, option.label]));
    const index = options.findIndex(([optionValue]) => optionValue === value);
    expect(index, `${field} has no option ${value}`).toBeGreaterThanOrEqual(0);
    const chips = row.locator(`[data-permission-field="${field}"] ~ [role=radiogroup] [role=radio]`);
    if (await chips.count()) {
        await chips.nth(index).click();
        return;
    }
    await row.locator(`[data-permission-field="${field}"] ~ button`).first().click();
    await page.locator('dialog[open] [role=option], dialog[open] button')
        .filter({ hasText: new RegExp(`^\\s*${options[index][1].replace(/[.*+?^${}()|[\]\\-]/g, '\\$&')}\\s*$`) })
        .first().click();
    await expect(page.locator('dialog[open]')).toHaveCount(0);
}

test('category permissions post their rows as Magento\'s grid does, and refuse a second rule for one scope', async ({ adminPage: page }) => {
    // No save may reach Magento, and the page is not opened again after one: an aborted save leaves the browser on
    // the request, and reloading it would post the form for real.
    await page.route(/\/catalog\/category\/save\//, route => route.abort());
    await openFromMenu(page, 'catalog/category/');
    await expect(page).toHaveURL(/\/catalog\/category\/(edit|index)/);
    await expectNative(page);
    const section = page.locator('[data-category-permissions]');
    test.skip(await section.count() === 0, 'Category Permissions (Adobe Commerce) is not enabled on this category page');
    test.skip(await page.locator('[data-permission-add]').isDisabled(), 'This administrator can only read the category permissions');
    const rows = section.locator('[data-permission-row]:not([hidden])');
    const before = await rows.count();
    for (const index of [0, 1]) {
        await page.locator('[data-permission-add]').click();
        const added = rows.nth(before + index);
        if (await added.locator('[data-permission-field="website_id"]').count()) await choose(page, added, 'website_id', '-1');
        await choose(page, added, 'customer_group_id', '0');
    }
    const row = rows.nth(before);
    await choose(page, row, 'grant_catalog_category_view', '-2');

    // Denying browsing denies prices and Add to Cart too, as Magento's page does.
    for (const grant of ['grant_catalog_product_price', 'grant_checkout_items']) {
        await expect(row.locator(`[data-permission-field="${grant}"]`)).toBeDisabled();
    }

    // A second rule for the same website and customer group is refused; removing it lets the form save.
    const second = rows.nth(before + 1);
    expect(await second.locator('[data-permission-field="customer_group_id"]')
        .evaluate(select => select.validity.customError), 'The duplicate rule was accepted').toBe(true);
    await second.locator('[data-permission-remove]').click();
    await expect(rows).toHaveCount(before + 1);

    // Magento's grid posts only new, changed and removed rows: here the new row, and the removed one with its
    // delete flag.
    const posted = await postedFields(page);
    const prefixes = [...new Set(posted.names('permissions[').map(name => name.match(/^permissions\[\d+\]/)[0]))];
    expect(prefixes, 'The permission rows were not posted').toHaveLength(2);
    const [kept, removed] = prefixes.sort((a, b) => Number(posted.has(`${a}[_deleted]`)) - Number(posted.has(`${b}[_deleted]`)));
    expect(posted.get(`${kept}[customer_group_id]`)).toBe('0');
    expect(posted.get(`${kept}[grant_catalog_category_view]`)).toBe('-2');
    expect(posted.get(`${kept}[id]`)).toBe('');
    expect(posted.get(`${kept}[_changed]`)).toBe('true');
    expect(posted.has(`${kept}[_deleted]`)).toBe(false);
    expect(posted.get(`${removed}[_deleted]`)).toBe('1');
    expect(posted.repeated()).toEqual([]);
});
