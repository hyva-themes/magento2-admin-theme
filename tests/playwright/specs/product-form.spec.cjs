const { test, expect, openFromMenu, expectNative, expectMessage, uniqueValue, capturePost } = require('../fixtures.cjs');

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
        const href = await page.locator(link).first().getAttribute('href');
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
