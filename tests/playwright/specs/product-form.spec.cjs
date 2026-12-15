const { test, expect, openFromMenu, expectNative, uniqueValue, capturePost, productSaveButton, firstRecord, saveAndExpect, createThrowawayProduct, deleteOpenProduct } = require('../fixtures.cjs');

const save = page => saveAndExpect(page, productSaveButton(page), 'You saved the product.');

test('a product saves a changed field natively and keeps it after a reload', async ({ adminPage: page }) => {
    // A throwaway product: the suite never saves sample records.
    const { id, sku } = await createThrowawayProduct(page, 'form');
    await expectNative(page);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(sku);

    // Every section is a frame on the page; its cards are named regions inside it.
    for (const section of ['General', 'Price', 'Stock and shipping', 'SEO', 'Design']) {
        await expect(page.getByRole('region', { name: section, exact: true }).first()).toBeVisible();
    }
    // Clean, Save says there is nothing to save yet.
    const saveButton = productSaveButton(page);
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
        // An edit marks the page as changed and makes Save available.
        await expect(page.locator('[data-product-meta]').getByText('Unsaved changes')).toBeVisible();
        await expect(saveButton).not.toHaveAttribute('aria-disabled', 'true');
        await save(page);
        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect(field).toHaveValue(changed);
        for (const [index, control] of untouched.entries()) {
            await expect(control).toHaveValue(before[index]);
        }
        // Back to the first value, which is saved as well.
        await showField();
        await field.fill(original);
        await save(page);
        await page.reload({ waitUntil: 'domcontentloaded' });
        await showField();
        await expect(field).toHaveValue(original);
    } finally {
        await deleteOpenProduct(page, id);
    }
});

test('the product, customer and CMS page forms post each name once, as Magento’s forms do', async ({ adminPage: page }) => {
    // The category form is checked by category-page.spec.cjs. Lists (names ending in []) may repeat.
    for (const [grid, link, form, save] of [
        ['catalog/product/', 'a[href*="/catalog/product/edit/"]', 'form[data-product-form]', /\/catalog\/product\/save\//],
        ['customer/index/', 'a[href*="/customer/index/edit/"]', 'form[data-customer-form]', /\/customer\/index\/save\//],
        // Adobe Commerce addresses CMS pages through Magento's admin route (admin/cms_page/).
        ['cms/page/', 'a[href*="/cms/page/edit/"], a[href*="/cms_page/edit/"]', 'form[data-cms-form]', /\/(cms\/page|cms_page)\/save\//],
    ]) {
        await openFromMenu(page, grid);
        await expectNative(page);
        // A record of the grid itself: a link elsewhere (recent records) may be to one a test has deleted.
        const href = await page.getByRole('table').first().locator(link).first().getAttribute('href');
        expect(href, `a record in ${grid}`).toBeTruthy();
        await page.goto(href, { waitUntil: 'load' });
        await expectNative(page);
        const editor = page.locator(form).filter({ visible: true }).first();
        if (grid === 'cms/page/') {
            // The page editor sends nothing without a change; the save is intercepted, so nothing is stored.
            const title = editor.getByRole('textbox', { name: 'Page Title', exact: true });
            await title.fill((await title.inputValue()) + ' (test)');
        }
        const posted = await capturePost(page, save, () => (grid === 'cms/page/'
            ? page.getByRole('button', { name: 'Save', exact: true }).first().click()
            : editor.evaluate(element => element.requestSubmit())));
        expect(posted.fields.length, `${grid} posts its fields`).toBeGreaterThan(3);
        expect(posted.repeated(), `${grid}: names posted more than once`).toEqual([]);
        // The aborted save leaves an error page behind: back to the record, whose menu leads on.
        await page.goto(href, { waitUntil: 'load' });
    }
});
