const { test, expect, openFromMenu, expectNative, openProductOfType, accessibilityProblems } = require('../fixtures.cjs');

// A smoke test of the pages this branch rebuilt: plain DOM checks (no duplicate ids, every form control and button
// has an accessible name, every dialog a label), not a full audit. The configurable product page is checked in
// product-types.spec.cjs, on the product that spec creates.

test('Catalog > Products has unique ids and names every control', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/product/');
    await expectNative(page);
    await expect(page.getByRole('table', { name: 'Products' }).getByRole('row').nth(1)).toBeVisible();
    expect(await accessibilityProblems(page)).toEqual([]);
});

test('a simple product\'s page has unique ids and names every control', async ({ adminPage: page }) => {
    expect(await openProductOfType(page, 'Simple Product'), 'The first page of products has a simple product').not.toBeNull();
    await expect(page.getByRole('region', { name: 'General', exact: true })).toBeVisible();
    expect(await accessibilityProblems(page)).toEqual([]);
});

test('the category page has unique ids and names every control', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/category/');
    await expectNative(page);
    await expect(page.locator('form[data-category-form]')).toBeAttached();
    expect(await accessibilityProblems(page)).toEqual([]);
});

test('Sales > Orders and an order page have unique ids and name every control', async ({ adminPage: page }) => {
    await openFromMenu(page, 'sales/order/');
    await expectNative(page);
    const order = page.getByRole('table', { name: 'Orders' }).getByRole('rowheader').getByRole('link').first();
    await expect(order, 'Place at least one order').toBeVisible();
    expect(await accessibilityProblems(page), 'Orders grid').toEqual([]);

    await order.click();
    await expect(page).toHaveURL(/\/sales\/order\/view\/order_id\/\d+\//);
    await expectNative(page);
    expect(await accessibilityProblems(page), 'Order page').toEqual([]);
});
