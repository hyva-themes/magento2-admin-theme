const {
    test, expect, gotoLink, expectNative, expectMessage, throwawayName, captureProductSave, productSaveButton,
    openNewProduct, deleteProducts, withAdminPage,
} = require('../fixtures.cjs');

// Every test works on one throwaway simple product, created on first use (price 200, special price 150) and deleted
// after the spec. Saves are intercepted: what the form posts is checked, nothing is stored.

let product = null;

async function openProduct(page) {
    if (!product) {
        expect(await openNewProduct(page, 'Simple Product')).toBe(true);
        const name = throwawayName('product');
        const general = page.getByRole('region', { name: 'General', exact: true });
        await general.getByRole('textbox', { name: 'Product name', exact: true }).fill(name);
        await general.getByRole('textbox', { name: 'SKU', exact: true }).fill(name);
        const price = page.getByRole('region', { name: 'Price', exact: true });
        await price.getByRole('spinbutton', { name: 'Price', exact: true }).fill('200');
        await price.getByRole('spinbutton', { name: 'Special price (optional)' }).fill('150');
        await productSaveButton(page).click();
        await expectMessage(page, 'You saved the product.');
        await expect(page).toHaveURL(/\/catalog\/product\/edit\/id\/\d+\//);
        product = { name, url: page.url() };
    } else {
        await gotoLink(page, product.url);
    }
    await expectNative(page);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(product.name);
    return product;
}

test.afterAll(async ({ browser, adminState }) => {
    if (product) await withAdminPage(browser, adminState, page => deleteProducts(page));
});

test('the product header shows its facts and status line, and marks unsaved changes', async ({ adminPage: page }) => {
    const { name } = await openProduct(page);
    const meta = page.locator('[data-product-meta]');
    await expect(page.locator('[data-product-type]')).toHaveText('Simple');
    await expect(meta.locator('[data-product-sku]')).toHaveText(name);
    await expect(meta).toContainText('$200');
    await expect(meta.getByRole('button', { name: 'Copy SKU' })).toBeVisible();

    // A special price is a dated state: one line under the facts, whose View link goes to the field.
    const status = page.locator('[data-product-status-line]');
    await expect(status).toContainText('Special price');
    await status.getByRole('link', { name: 'View' }).click();
    await expect(page.getByRole('spinbutton', { name: 'Special price (optional)' })).toBeInViewport();

    // Clean: Save is unavailable; an edit marks the page as changed and makes Save available.
    await expect(productSaveButton(page)).toHaveAttribute('aria-disabled', 'true');
    await expect(meta.getByText('Unsaved changes')).toBeHidden();
    await page.getByRole('region', { name: 'General', exact: true }).getByRole('textbox', { name: 'Product name', exact: true }).fill(name + ' edited');
    await expect(meta.getByText('Unsaved changes')).toBeVisible();
    await expect(productSaveButton(page)).not.toHaveAttribute('aria-disabled', 'true');
});

test('Visibility is a dropdown of toggles that posts Magento\'s visibility value', async ({ adminPage: page }) => {
    await openProduct(page);
    const card = page.getByRole('region', { name: 'Visibility', exact: true });
    const button = card.getByRole('button', { name: /^Visibility / });
    await expect(button).toHaveText('Catalog, Search');
    await button.click();
    const panel = page.getByRole('dialog', { name: 'Shoppers find it in' });
    await expect(panel).toBeVisible();
    await expect(panel).toContainText('2 of 2');
    const catalog = panel.getByRole('switch', { name: /^Catalog/ });
    const search = panel.getByRole('switch', { name: /^Search/ });
    await expect(catalog).toBeChecked();
    await expect(search).toBeChecked();

    // Switches work from the keyboard; Escape closes the panel and returns to the button.
    await search.focus();
    await page.keyboard.press('Space');
    await expect(search).not.toBeChecked();
    await expect(panel).toContainText('1 of 2');
    await page.keyboard.press('Escape');
    await expect(panel).toBeHidden();
    await expect(button).toBeFocused();
    await expect(button).toHaveText('Catalog');
    let posted = await captureProductSave(page);
    expect(posted.get('product[visibility]')).toBe('2');

    await openProduct(page);
    await button.click();
    await catalog.click();
    await expect(panel).toContainText('1 of 2');
    await page.keyboard.press('Escape');
    await expect(button).toHaveText('Search');
    posted = await captureProductSave(page);
    expect(posted.get('product[visibility]')).toBe('3');

    // Both off: not visible individually.
    await openProduct(page);
    await button.click();
    await catalog.click();
    await search.click();
    await expect(panel).toContainText('0 of 2');
    await page.keyboard.press('Escape');
    await expect(button).toHaveText('Not visible individually');
    posted = await captureProductSave(page);
    expect(posted.get('product[visibility]')).toBe('1');
});

test('Categories: the inline tree searches, filters chosen ones, works from the keyboard and posts the ids', async ({ adminPage: page }) => {
    await openProduct(page);
    const field = page.getByRole('group', { name: 'Categories', exact: true });
    const chips = field.getByRole('list').getByRole('listitem');
    const before = await chips.count();
    await field.getByRole('button', { name: 'Choose categories' }).click();
    const chooser = page.getByRole('dialog', { name: 'Choose categories' });
    await expect(chooser).toBeVisible();
    const tree = chooser.getByRole('tree', { name: 'Choose categories' });
    const searchbox = chooser.getByRole('searchbox', { name: 'Search categories by name or ID' });
    await expect(searchbox).toBeFocused();

    // Search narrows the tree to a top-level category's name.
    const first = tree.getByRole('treeitem').first();
    const name = (await first.getAttribute('aria-label') ?? await first.innerText()).split(/\s+\d+ selected/)[0].trim();
    await searchbox.fill(name);
    await expect(tree.getByRole('treeitem', { name: new RegExp('^' + name) }).first()).toBeVisible();
    await searchbox.fill('');

    // Keyboard: into the tree, Space chooses the category under focus.
    await page.keyboard.press('ArrowDown');
    const focused = tree.locator('[role="treeitem"]:focus');
    await expect(focused).toHaveCount(1);
    const chosenName = (await focused.innerText()).split('\n')[0].trim();
    await page.keyboard.press('Space');
    await expect(focused).toHaveAttribute('aria-selected', 'true');
    await expect(chooser.getByRole('status')).toHaveText(`${before + 1} selected`);

    // Chosen shows only the chosen categories.
    await chooser.getByRole('button', { name: /^Chosen/ }).click();
    await expect(chooser.getByRole('button', { name: /^Chosen/ })).toHaveAttribute('aria-pressed', 'true');
    await expect(tree.getByRole('treeitem', { name: new RegExp('^' + chosenName) }).first()).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(chooser).toBeHidden();
    await expect(field.getByRole('button', { name: 'Choose categories' })).toBeFocused();
    await expect(chips).toHaveCount(before + 1);

    let posted = await captureProductSave(page);
    const ids = posted.all('product[category_ids][]');
    expect(ids.filter(Boolean)).toHaveLength(before + 1);

    // A chip's remove button takes the category off again.
    await openProduct(page);
    await field.getByRole('button', { name: 'Choose categories' }).click();
    await chooser.getByRole('button', { name: 'All', exact: true }).click();
    await tree.getByRole('treeitem').first().click();
    await expect(chooser.getByRole('status')).toHaveText(`${before + 1} selected`);
    await page.keyboard.press('Escape');
    await expect(chips).toHaveCount(before + 1);
    await chips.last().getByRole('button', { name: /^Remove / }).click();
    await expect(chips).toHaveCount(before);
    posted = await captureProductSave(page);
    expect(posted.all('product[category_ids][]').filter(Boolean)).toHaveLength(before);
});

test('Special price and Cost explain themselves as they are typed', async ({ adminPage: page }) => {
    await openProduct(page);
    const price = page.getByRole('region', { name: 'Selling price', exact: true });
    const special = price.getByRole('spinbutton', { name: 'Special price (optional)' });
    const cost = price.getByRole('spinbutton', { name: 'Cost (optional)' });
    const hint = (input) => input.evaluate(element => (element.getAttribute('aria-describedby') || '').split(/\s+/)
        .map(id => document.getElementById(id)?.innerText.trim() ?? '').filter(text => text && text !== '$').join(' '));

    await expect.poll(() => hint(special)).toBe('25% off');
    await special.fill('100');
    await expect.poll(() => hint(special)).toBe('50% off');
    await special.fill('');
    await expect.poll(() => hint(special)).not.toContain('off');

    await expect.poll(() => hint(cost)).toBe('Only your team sees it');
    await cost.fill('50');
    await expect.poll(() => hint(cost)).toBe('Only your team sees it · margin 75%');
    await cost.fill('');
    await expect.poll(() => hint(cost)).toBe('Only your team sees it');
});

test('a folded card summary unfolds its fields and focuses the first', async ({ adminPage: page }) => {
    await openProduct(page);
    const card = page.getByRole('region', { name: 'Scheduled design update', exact: true });
    // Adobe Commerce's content staging replaces this card.
    await expect(page.getByRole('region', { name: 'General', exact: true })).toBeVisible();
    test.skip(!(await card.count()), 'No Scheduled design update card (content staging replaces it)');
    await expect(card).toContainText('None planned.');
    const action = card.getByRole('button', { name: 'Plan a design update' });
    await expect(action).toHaveAttribute('aria-expanded', 'false');
    const controls = await action.getAttribute('aria-controls');
    const fields = page.locator('#' + controls);
    await expect(fields).toBeHidden();
    await action.click();
    // The action may change its words once open; it is the same button.
    await expect(card.locator(`[aria-controls="${controls}"]`)).toHaveAttribute('aria-expanded', 'true');
    await expect(fields).toBeVisible();
    await expect(fields.locator('input, select, textarea').filter({ visible: true }).first()).toBeFocused();
    // The fields were in the form all along, so what is posted does not change.
    await expect(fields.locator('[name="product[custom_design_from]"]')).toHaveCount(1);
});

test('Related products: add one with the Add field, remove one, and the links are posted', async ({ adminPage: page }) => {
    await openProduct(page);
    const section = page.locator('#product-section-related');
    for (const [kind, label] of [['related', 'Add a related product by name or SKU'], ['upsell', 'Add an up-sell by name or SKU']]) {
        const card = section.getByRole('region').filter({ has: page.getByRole('combobox', { name: label }) });
        const list = card.getByRole('listitem');
        await expect(list).toHaveCount(0);
        const add = card.getByRole('combobox', { name: label });
        await add.fill('a');
        const results = page.getByRole('listbox', { name: /to add$/ }).filter({ visible: true });
        await expect(results.getByRole('option').first()).toBeVisible();
        // Keyboard: Down moves through the results, Enter adds without submitting the form.
        await add.press('ArrowDown');
        await add.press('Enter');
        await expect(list).toHaveCount(1);
        await results.getByRole('option').filter({ hasNotText: /Added$/ }).first().click();
        await expect(list).toHaveCount(2);
        await expect(card.getByRole('heading', { level: 3 })).toContainText('2');
        await add.press('Escape');
    }
    const related = section.getByRole('region').filter({ has: page.getByRole('combobox', { name: 'Add a related product by name or SKU' }) });
    await related.getByRole('listitem').first().getByRole('button', { name: /^Remove / }).click();
    await expect(related.getByRole('listitem')).toHaveCount(1);
    await expect(related.getByRole('heading', { level: 3 })).toContainText('1');

    const posted = await captureProductSave(page);
    expect(posted.names('links[related]').filter(name => name.endsWith('[id]'))).toHaveLength(1);
    expect(posted.names('links[upsell]').filter(name => name.endsWith('[id]'))).toHaveLength(2);
    expect(posted.get('links[upsell][0][position]')).toBe('1');
    expect(posted.get('links[upsell][1][position]')).toBe('2');
});

test('Tier prices: rows are added with labelled inputs, removed again, and posted as Magento posts them', async ({ adminPage: page }) => {
    await openProduct(page);
    const card = page.getByRole('region', { name: /^Tier prices/ });
    await expect(card).toContainText('No tier prices');
    await card.getByRole('button', { name: 'Add a tier price' }).click();
    await card.getByRole('button', { name: 'Add a tier price' }).click();
    await expect(card.getByRole('heading', { level: 3 })).toHaveText(/Tier prices\s*2/);
    await card.getByRole('spinbutton', { name: 'From quantity, row 1' }).fill('5');
    await card.getByRole('spinbutton', { name: 'Price, row 1' }).fill('180');
    await card.getByRole('spinbutton', { name: 'From quantity, row 2' }).fill('10');
    await card.getByRole('spinbutton', { name: 'Price, row 2' }).fill('160');
    // Removing row 1 renumbers the other.
    await card.getByRole('button', { name: 'Remove row 1' }).click();
    await expect(card.getByRole('spinbutton', { name: 'From quantity, row 1' })).toHaveValue('10');
    await expect(card.getByRole('spinbutton', { name: 'From quantity, row 2' })).toHaveCount(0);

    const posted = await captureProductSave(page);
    const rows = posted.names('product[tier_price]').filter(name => name.endsWith('[price_qty]'));
    expect(rows).toHaveLength(1);
    const row = rows[0].replace('[price_qty]', '');
    expect(posted.get(rows[0])).toBe('10');
    expect(posted.get(row + '[price]')).toBe('160');
    expect(posted.get(row + '[value_type]')).toBe('fixed');
    for (const field of ['website_id', 'cust_group']) expect(posted.has(`${row}[${field}]`)).toBe(true);
});

test('the description\'s editor row offers Hyvä CMS and becomes a Hyvä CMS row (when Hyvä CMS is installed)', async ({ adminPage: page }) => {
    await openProduct(page);
    const content = page.getByRole('region', { name: 'Descriptions', exact: true });
    const use = content.getByRole('button', { name: 'Use Hyvä CMS for the description' });
    const back = content.getByRole('button', { name: 'Show Magento’s description' });
    test.skip(!(await use.count()) && !(await back.count()), 'Hyvä CMS is not installed');
    // Hyvä CMS stores this choice at once (on this throwaway product, deleted after the spec).
    if (await use.isVisible()) {
        await expect(content.getByRole('button', { name: /^(Edit|Add) Description( content)? with Page Builder$/ })).toBeVisible();
        await use.click();
    }

    // The row now names Hyvä CMS, links its editor in a new tab and keeps the rest in its "⋯" menu.
    const editor = content.getByRole('link', { name: /in Hyvä CMS, opens a new tab$/ });
    await expect(editor).toBeVisible();
    await expect(editor).toHaveAttribute('target', '_blank');
    await expect(content).toContainText('Hyvä CMS');
    const more = content.getByRole('button', { name: 'More for the description' });
    await more.click();
    const menu = page.getByRole('menu').filter({ visible: true });
    await expect(menu.getByRole('menuitem').first()).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
    await expect(more).toBeFocused();

    // Page Builder's row is folded under it; the strip's link unfolds and folds it again.
    const pageBuilder = content.getByRole('button', { name: /^(Edit|Add) Description( content)? with Page Builder$/ });
    await expect(pageBuilder).toBeHidden();
    await back.click();
    await expect(pageBuilder).toBeVisible();
    await content.getByRole('button', { name: 'Hide Magento’s description' }).click();
    await expect(pageBuilder).toBeHidden();
});
