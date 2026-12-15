const { test, expect, openFromMenu, expectNative, capturePost } = require('../fixtures.cjs');

// The fields Adobe Commerce Visual Merchandiser adds to the category form.
const MERCHANDISER_FIELDS = ['automatic_sorting', 'sort_order', 'is_smart_category', 'smart_category_rules', 'vm_category_products', 'position_cache_key'];

/** Submits the category form and returns what it posted, without letting the save reach Magento. */
function postedFields(page) {
    return capturePost(page, /\/catalog\/category\/save\//,
        () => page.locator('form#hyva-admin-category-edit').evaluate(form => form.requestSubmit()));
}

test('a category save posts the Visual Merchandiser fields only once the merchandiser was worked in', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/category/');
    await expect(page).toHaveURL(/\/catalog\/category\/(edit|index)/);
    const categoryUrl = page.url();
    await expectNative(page);
    const merchandiser = page.locator('[data-category-merchandiser]');
    test.skip(await merchandiser.count() === 0, 'Visual Merchandiser (Adobe Commerce) is not on this category page');
    await expect(merchandiser.locator('[data-merchandiser-status]')).not.toHaveText('', { timeout: 15_000 });

    // Magento's page posts them only when Products in Category was opened, so an untouched save keeps
    // automatic sorting and the rest as stored.
    const untouched = await postedFields(page);
    expect(untouched.has('name'), 'The category form did not post').toBe(true);
    for (const field of MERCHANDISER_FIELDS) expect(untouched.has(field), `${field} was posted`).toBe(false);

    // The aborted save left the browser on the request: open the page again with a new GET, never a reload, which
    // would send the save again.
    await page.goto(categoryUrl, { waitUntil: 'domcontentloaded' });
    await expect(merchandiser.locator('[data-merchandiser-status]')).not.toHaveText('', { timeout: 15_000 });
    const sortOrder = merchandiser.locator('[data-merchandiser-sort-order]');
    const options = await sortOrder.locator('option').evaluateAll(list => list.map(option => option.value));
    await sortOrder.selectOption(options.find(value => value !== '0') ?? options[0]);
    const touched = await postedFields(page);
    for (const field of ['sort_order', 'position_cache_key', 'automatic_sorting']) {
        expect(touched.has(field), `${field} was not posted after a merchandiser change`).toBe(true);
    }
});
