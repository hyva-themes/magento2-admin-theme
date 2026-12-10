const { test, expect, openFromMenu, expectNative, expectMessage, uniqueValue } = require('../fixtures.cjs');

async function save(page) {
    await page.getByRole('region', { name: 'Product editor controls' }).getByRole('button', { name: 'Save Product' }).click();
    await expectMessage(page, 'You saved the product.');
    await expectNative(page);
}

test('a product saves a changed field natively and keeps it after a reload', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/product/');
    const product = page.getByRole('table', { name: 'Products' }).getByRole('rowheader').getByRole('link').first();
    const name = (await product.innerText()).trim();
    await product.click();
    await expect(page).toHaveURL(/\/catalog\/product\/edit\/id\/\d+\//);
    await expectNative(page);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(name);

    // Meta Keywords is a plain store-view text field that nothing else in the admin depends on.
    const field = page.getByRole('region', { name: 'Search Engine Optimization' }).getByRole('textbox', { name: 'Meta Keywords', exact: true });
    const original = await field.inputValue();
    // Saving one field must not change the others the form posts with it.
    const details = page.getByRole('region', { name: 'Product Details' });
    const untouched = ['Product Name', 'SKU'].map((label) => details.getByRole('textbox', { name: label, exact: true }))
        .concat(details.getByRole('spinbutton', { name: 'Price', exact: true }));
    const before = await Promise.all(untouched.map((control) => control.inputValue()));
    const changed = uniqueValue('playwright-keywords');
    try {
        await field.fill(changed);
        await save(page);
        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect(field).toHaveValue(changed);
        for (const [index, control] of untouched.entries()) {
            await expect(control).toHaveValue(before[index]);
        }
    } finally {
        await field.fill(original);
        await save(page);
    }
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(field).toHaveValue(original);
});
