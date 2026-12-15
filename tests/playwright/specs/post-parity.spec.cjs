const { test, expect, openFromMenu, expectNative, capturePost } = require('../fixtures.cjs');

// Plugins and observers may read the request, so a native editor posts what Magento's own form posts.
test('a store-view product posts a field on "Use Default Value" with its value and its flag', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/product/');
    await expectNative(page);
    const href = await page.locator('a[href*="/catalog/product/edit/"]').first().getAttribute('href');
    expect(href, 'a product in the grid').toBeTruthy();
    // The admin's secret key covers the route, not its parameters: the same link opens the first store view.
    const storeView = href.replace(/\/key\//, '/store/1/key/');
    await page.goto(storeView, { waitUntil: 'load' });
    await expectNative(page);
    const form = page.locator('form[data-product-form]');

    // A field that inherits shows its default value, disabled, with "Use Default Value" checked.
    const inherit = form.locator('input[type="checkbox"][name^="use_default["]:checked').first();
    await expect(inherit).toBeAttached();
    const code = /^use_default\[([a-z0-9_]+)\]$/.exec(await inherit.getAttribute('name'))[1];
    const control = form.locator(`[name="product[${code}]"], [name="product[${code}][]"]`).first();
    await expect(control).toBeDisabled();
    // Read before the save: the page may move on once the intercepted save ends.
    const flags = await form.locator('input[type="checkbox"][name^="use_default["]').evaluateAll(boxes =>
        boxes.map(box => [box.name, box.checked ? '1' : '0']));

    // The save is intercepted, so nothing is stored.
    const posted = await capturePost(page, /\/catalog\/product\/save\//,
        () => form.evaluate(element => element.requestSubmit()));
    expect(posted.all(`use_default[${code}]`), `use_default[${code}] is posted once`).toEqual(['1']);
    expect(posted.has(`product[${code}]`) || posted.has(`product[${code}][]`)
        || posted.names(`product[${code}][`).length > 0, `product[${code}] is posted`).toBe(true);
    // Each name once, as Magento's form posts it (lists ending in [] may repeat).
    expect(posted.repeated()).toEqual([]);
    // Every other field on "Use Default Value" posts its flag too.
    for (const [name, value] of flags) {
        expect(posted.all(name), name).toEqual([value]);
    }
    await page.goto(storeView, { waitUntil: 'load' });
});
