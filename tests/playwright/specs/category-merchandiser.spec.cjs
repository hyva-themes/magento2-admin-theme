const { test, expect, openFromMenu, expectNative } = require('../fixtures.cjs');

// The fields Adobe Commerce Visual Merchandiser adds to the category form.
const MERCHANDISER_FIELDS = ['automatic_sorting', 'sort_order', 'is_smart_category', 'smart_category_rules', 'vm_category_products', 'position_cache_key'];

/** Submits the category form and returns the posted field names, without letting the save reach Magento. */
async function postedFields(page) {
    const posted = new Promise(resolve => {
        page.route(/\/catalog\/category\/save\//, async route => {
            const body = route.request().postData() || '';
            const type = route.request().headers()['content-type'] || '';
            const names = type.includes('multipart')
                ? [...body.matchAll(/name="([^"]+)"/g)].map(match => match[1])
                : [...new URLSearchParams(body).keys()];
            resolve(new Set(names));
            await route.abort();
        });
    });
    await page.locator('form#hyva-admin-category-edit').evaluate(form => form.requestSubmit());
    const names = await posted;
    await page.unroute(/\/catalog\/category\/save\//);
    return names;
}

test('a category save posts the Visual Merchandiser fields only once the merchandiser was worked in', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/category/');
    await expect(page).toHaveURL(/\/catalog\/category\/(edit|index)/);
    await expectNative(page);
    const merchandiser = page.locator('[data-category-merchandiser]');
    test.skip(await merchandiser.count() === 0, 'Visual Merchandiser (Adobe Commerce) is not on this category page');
    await expect(merchandiser.locator('[data-merchandiser-status]')).not.toHaveText('', { timeout: 15_000 });

    // Magento's page posts them only when Products in Category was opened, so an untouched save keeps
    // automatic sorting and the rest as stored.
    const untouched = await postedFields(page);
    expect(untouched.has('name'), 'The category form did not post').toBe(true);
    for (const field of MERCHANDISER_FIELDS) expect(untouched.has(field), `${field} was posted`).toBe(false);

    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(merchandiser.locator('[data-merchandiser-status]')).not.toHaveText('', { timeout: 15_000 });
    const sortOrder = merchandiser.locator('[data-merchandiser-sort-order]');
    const options = await sortOrder.locator('option').evaluateAll(list => list.map(option => option.value));
    await sortOrder.selectOption(options.find(value => value !== '0') ?? options[0]);
    const touched = await postedFields(page);
    for (const field of ['sort_order', 'position_cache_key', 'automatic_sorting']) {
        expect(touched.has(field), `${field} was not posted after a merchandiser change`).toBe(true);
    }
});
