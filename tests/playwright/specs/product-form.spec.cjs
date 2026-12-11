const { test, expect, openFromMenu, expectNative, expectMessage, uniqueValue } = require('../fixtures.cjs');

async function save(page) {
    await page.getByRole('group', { name: 'Product editor controls' }).getByRole('button', { name: 'Save Product' }).click();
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

    // Every section is a frame on the page; its cards are named regions inside it.
    for (const section of ['General', 'Price', 'Stock and shipping', 'SEO', 'Design']) {
        await expect(page.getByRole('region', { name: section, exact: true }).first()).toBeVisible();
    }
    // Clean, Save says there is nothing to save yet.
    const saveButton = page.getByRole('group', { name: 'Product editor controls' }).getByRole('button', { name: 'Save Product' });
    await expect(saveButton).toHaveAttribute('aria-disabled', 'true');

    // Meta keywords is a plain store-view text field that nothing else in the admin depends on. It sits under SEO's
    // Advanced disclosure, which opens by itself once the field holds a value.
    const seo = page.getByRole('region', { name: 'SEO', exact: true });
    const field = seo.getByRole('textbox', { name: /^Meta keywords\b/ });
    const showField = async () => {
        if (!(await field.isVisible())) await seo.locator('summary', { hasText: 'Advanced' }).click();
        await expect(field).toBeVisible();
    };
    await showField();
    const original = await field.inputValue();
    // Saving one field must not change the others the form posts with it.
    const general = page.getByRole('region', { name: 'General', exact: true });
    const untouched = ['Product name', 'SKU'].map((label) => general.getByRole('textbox', { name: label, exact: true }))
        .concat(page.getByRole('region', { name: 'Price', exact: true }).getByRole('spinbutton', { name: 'Price', exact: true }));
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
        await showField();
        await field.fill(original);
        await save(page);
    }
    await page.reload({ waitUntil: 'domcontentloaded' });
    await showField();
    await expect(field).toHaveValue(original);
});
