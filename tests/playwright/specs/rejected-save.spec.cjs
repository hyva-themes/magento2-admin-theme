const { test, expect, openFromMenu, expectNative, expectMessage, productSaveButton, firstRecord, createThrowawayProduct, deleteOpenProduct } = require('../fixtures.cjs');

const URL_KEY_TAKEN = 'The value specified in the URL Key field would generate a URL that already exists.';

function urlKeyField(page) {
    return page.getByRole('region', { name: 'SEO', exact: true }).getByRole('textbox', { name: 'URL key', exact: true });
}

test('a product save Magento rejects comes back with the unsaved edits, and saves them once fixed', async ({ adminPage: page }) => {
    // Another product's URL key makes Magento reject the save after the POST, without changing anything.
    await openFromMenu(page, 'catalog/product/');
    await firstRecord(page, 'Products').click();
    await expect(page).toHaveURL(/\/catalog\/product\/edit\/id\/\d+\//);
    const takenUrlKey = await urlKeyField(page).inputValue();
    expect(takenUrlKey, 'The first product has no URL key to collide with').not.toBe('');

    // A throwaway simple product, removed again at the end.
    const { id, sku } = await createThrowawayProduct(page, 'rejected');
    const general = page.getByRole('region', { name: 'General', exact: true });
    const name = general.getByRole('textbox', { name: 'Product name', exact: true });
    const price = page.getByRole('region', { name: 'Price', exact: true }).getByRole('spinbutton', { name: 'Price', exact: true });

    try {
        await expectNative(page);
        const ownUrlKey = await urlKeyField(page).inputValue();
        await name.fill(`${sku} edited`);
        await price.fill('12.34');
        await urlKeyField(page).fill(takenUrlKey);
        await productSaveButton(page).click();

        // Magento's error (a toast, or a banner when it lists the clashing URLs), on the Hyvä page, with every edit
        // still in the form and the page marked as changed.
        await expect(page.getByRole('main').getByText(URL_KEY_TAKEN).first()).toBeVisible();
        await expectNative(page);
        await expect(name).toHaveValue(`${sku} edited`);
        await expect(price).toHaveValue('12.34');
        await expect(urlKeyField(page)).toHaveValue(takenUrlKey);
        await expect(page.getByRole('status').filter({ hasText: 'Unsaved changes' })).toBeAttached();

        await urlKeyField(page).fill(ownUrlKey);
        await productSaveButton(page).click();
        await expectMessage(page, 'You saved the product.');
        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect(name).toHaveValue(`${sku} edited`);
        await expect(price).toHaveValue('12.34');
        await expect(urlKeyField(page)).toHaveValue(ownUrlKey);
    } finally {
        await deleteOpenProduct(page, id);
    }
});
