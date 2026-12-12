const { test, expect, openFromMenu, expectNative, capturePost, takeBlockedWrites } = require('../fixtures.cjs');

// The write guard in fixtures.cjs keeps the suite off sample data. An intercepted form save leaves the browser on the
// aborted post; reloading that page sends the post again, which reached Magento before the guard existed.
test('the write guard stops a reload from sending an intercepted save again', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/category/');
    await expectNative(page);
    const posted = await capturePost(page, /\/catalog\/category\/save\//,
        () => page.locator('form#hyva-admin-category-edit').evaluate(form => form.requestSubmit()));
    expect(posted.has('name')).toBe(true);
    expect(takeBlockedWrites(page)).toEqual([]);

    await page.reload().catch(() => {});
    const blocked = takeBlockedWrites(page);
    expect(blocked).toHaveLength(1);
    expect(blocked[0]).toMatch(/^POST .*\/catalog\/category\/save\//);
});
