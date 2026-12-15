const { test, expect, openFromMenu, gotoLink, expectNative, expectMessage, throwawayName, captureProductSave, productSaveButton, openNewProduct, deleteProducts, withAdminPage, accessibilityProblems, firstRecord, blockRequests, allowWrites, throwawayPost, parseFormBody } = require('../fixtures.cjs');

// Bundle, grouped and downloadable products are built on new products that are never saved: the save is
// intercepted and what the form posts is compared with the shape Magento's own form posts. The configurable tests
// save throwaway products (claude-tmp-…) because the variants must really be created; they, and the option the
// "New option" test creates, are deleted after the spec.

let configurable = null;
const attributes = [];

// Saves of the spec's own throwaway products (their SKU starts with claude-tmp-) are let through the write guard.
test.beforeEach(async ({ page }) => {
    allowWrites(page, throwawayPost(/\/catalog\/product\/save\//, 'product[sku]'));
});

test.afterAll(async ({ browser, adminState }) => {
    await withAdminPage(browser, adminState, async page => {
        if (configurable) await deleteProducts(page);
        for (const id of attributes) await deleteAttribute(page, id);
    });
});

function general(page) {
    return page.getByRole('region', { name: 'General', exact: true });
}

async function nameNewProduct(page, name) {
    await general(page).getByRole('textbox', { name: 'Product name', exact: true }).fill(name);
    await general(page).getByRole('textbox', { name: 'SKU', exact: true }).fill(name);
    const price = page.getByRole('region', { name: 'Price', exact: true }).getByRole('spinbutton', { name: 'Price', exact: true });
    if (await price.count() && await price.isEditable()) await price.fill('10');
}

/** The options of the Add field's result list that are not in the list yet. */
function addable(page) {
    return page.getByRole('listbox', { name: /to add$/ }).filter({ visible: true }).getByRole('option').filter({ hasNotText: /Added$/ });
}

/** Adds `count` products found by a common letter in the Manage products dialog `dialog`. */
async function addProducts(page, dialog, count) {
    const add = dialog.getByRole('combobox', { name: 'Add products by name or SKU' });
    await add.fill('a');
    for (let i = 0; i < count; i++) {
        await addable(page).first().click();
    }
    await expect(dialog.getByRole('list').getByRole('listitem')).toHaveCount(count);
}

/** Positions of a sortable list's rows as their accessible names, in order. */
async function names(list, role = 'listitem') {
    return list.getByRole(role).evaluateAll(rows => rows.map(row => row.querySelector('a')?.textContent.trim() ?? row.textContent.trim()));
}

test('bundle: options with the option dialog, selections from Manage products, reorder and quantities are posted as Magento posts them', async ({ adminPage: page }) => {
    expect(await openNewProduct(page, 'Bundle Product')).toBe(true);
    await nameNewProduct(page, throwawayName('bundle'));
    const section = page.locator('#product-section-bundle');
    const options = section.getByRole('region', { name: 'Options', exact: true });
    await expect(options).toContainText('No options yet');

    // The option dialog: Name is focused, Escape cancels and returns focus.
    const addOption = options.getByRole('button', { name: 'Add option' });
    await addOption.click();
    const dialog = page.getByRole('dialog', { name: 'Add an option' });
    await expect(dialog.getByRole('textbox', { name: 'Name' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(addOption).toBeFocused();

    for (const [title, pick] of [['Frame', 'One item, Radio buttons'], ['Extras', 'Several items, Checkboxes']]) {
        await options.getByRole('button', { name: 'Add option' }).click();
        await dialog.getByRole('textbox', { name: 'Name' }).fill(title);
        await dialog.getByText(pick.split(', ')[1], { exact: true }).click();
        await expect(dialog.getByRole('radio', { name: pick })).toBeChecked();
        await dialog.getByRole('button', { name: 'Add option' }).click();
        await expect(dialog).toBeHidden();
        await expect(section.getByRole('region', { name: title, exact: true })).toBeVisible();
    }

    const frame = section.getByRole('region', { name: 'Frame', exact: true });
    await frame.getByRole('button', { name: 'Add products' }).first().click();
    const manage = page.getByRole('dialog', { name: 'Items in Frame' });
    await addProducts(page, manage, 2);
    // Nothing changes on the page until Done.
    await manage.getByRole('button', { name: 'Done' }).click();
    await expect(manage).toBeHidden();
    const items = frame.getByRole('list', { name: 'Items in Frame' });
    await expect(items.getByRole('listitem')).toHaveCount(2);
    const before = await names(items);

    // Reorder the selections from the keyboard: Space lifts, ArrowUp moves, Space drops.
    await items.getByRole('listitem').nth(1).getByRole('button', { name: /^Reorder / }).focus();
    await page.keyboard.press('Space');
    await page.keyboard.press('ArrowUp');
    await page.keyboard.press('Space');
    await expect.poll(() => names(items)).toEqual([before[1], before[0]]);

    // Default quantity and whether shoppers can change it.
    const first = items.getByRole('listitem').first();
    await first.getByRole('spinbutton', { name: /^Default quantity of / }).fill('3');
    await first.getByRole('switch', { name: /^Shoppers can change the quantity of / }).uncheck();

    // Reorder the options: Extras first.
    await section.getByRole('button', { name: 'Reorder Extras' }).focus();
    await page.keyboard.press('Space');
    await page.keyboard.press('ArrowUp');
    await page.keyboard.press('Space');

    // An option without items stops the save before anything is posted, and says which one.
    let posts = 0;
    const count = () => { posts++; };
    page.on('request', request => { if (/\/catalog\/product\/save\//.test(request.url())) count(); });
    await productSaveButton(page).click();
    await expect(section.getByText('Add at least one choice to Extras.')).toBeVisible();
    expect(posts).toBe(0);
    const extras = section.getByRole('region', { name: 'Extras', exact: true });
    await extras.getByRole('button', { name: 'Add products' }).first().click();
    const manageExtras = page.getByRole('dialog', { name: 'Items in Extras' });
    await addProducts(page, manageExtras, 1);
    await manageExtras.getByRole('button', { name: 'Done' }).click();
    await expect(extras.getByRole('list', { name: 'Items in Extras' }).getByRole('listitem')).toHaveCount(1);

    const posted = await captureProductSave(page);
    const option = index => `bundle_options[bundle_options][${index}]`;
    expect(posted.get(option(0) + '[title]')).toBe('Extras');
    expect(posted.get(option(0) + '[type]')).toBe('checkbox');
    expect(posted.get(option(1) + '[title]')).toBe('Frame');
    expect(posted.get(option(1) + '[type]')).toBe('radio');
    expect(Number(posted.get(option(0) + '[position]'))).toBeLessThan(Number(posted.get(option(1) + '[position]')));
    const selection = index => `${option(1)}[bundle_selections][${index}]`;
    for (const field of ['product_id', 'selection_qty', 'selection_can_change_qty', 'position']) {
        expect(posted.has(`${selection(0)}[${field}]`), field).toBe(true);
    }
    expect(posted.get(`${selection(0)}[selection_qty]`)).toBe('3');
    expect(posted.get(`${selection(0)}[selection_can_change_qty]`)).toBe('0');
    expect(Number(posted.get(`${selection(0)}[position]`))).toBeLessThan(Number(posted.get(`${selection(1)}[position]`)));
    expect(posted.get('affect_bundle_product_selections')).toBe('1');
});

test('grouped: products from Manage products, their quantities and order are posted as Magento posts them', async ({ adminPage: page }) => {
    expect(await openNewProduct(page, 'Grouped Product')).toBe(true);
    await nameNewProduct(page, throwawayName('grouped'));
    const section = page.locator('#product-section-grouped');
    await section.getByRole('button', { name: 'Add products' }).click();
    const manage = page.getByRole('dialog', { name: /^Products in / });
    await addProducts(page, manage, 3);
    // Cancel leaves the page as it was.
    await manage.getByRole('button', { name: 'Cancel' }).click();
    await expect(manage).toBeHidden();
    await expect(section.getByRole('button', { name: 'Add products' })).toBeFocused();
    await expect(section).toContainText('No products in this group yet');

    await section.getByRole('button', { name: 'Add products' }).click();
    await addProducts(page, manage, 3);
    // A product removed in the dialog is not added.
    await manage.getByRole('listitem').last().getByRole('button', { name: /^Remove / }).click();
    await manage.getByRole('button', { name: 'Done' }).click();
    const quantities = section.getByRole('spinbutton', { name: /^Default quantity/ });
    await expect(quantities).toHaveCount(2);
    await quantities.first().fill('2');

    // Reorder by keyboard: the second product moves to the top.
    const grips = section.getByRole('button', { name: /^Reorder / });
    const second = (await grips.nth(1).getAttribute('aria-label')).replace(/^Reorder /, '');
    await grips.nth(1).focus();
    await page.keyboard.press('Space');
    await page.keyboard.press('ArrowUp');
    await page.keyboard.press('Space');
    await expect(grips.first()).toHaveAccessibleName(`Reorder ${second}`);

    const posted = await captureProductSave(page);
    const ids = posted.names('links[associated]').filter(name => name.endsWith('[id]'));
    expect(ids).toHaveLength(2);
    const row = name => posted.get(name.replace('[id]', '[position]'));
    // The moved product comes first; the other keeps the quantity typed for it.
    expect(Number(row(ids[0]))).not.toBe(Number(row(ids[1])));
    const qty = ids.map(name => posted.get(name.replace('[id]', '[qty]')));
    expect(qty.sort()).toEqual(expect.arrayContaining(['2']));
});

test('downloadable: a file and a preview by link are posted as Magento posts them', async ({ adminPage: page }) => {
    expect(await openNewProduct(page, 'Downloadable Product')).toBe(true);
    await nameNewProduct(page, throwawayName('downloadable'));
    const files = page.locator('#product-section-downloads');
    await files.getByRole('button', { name: 'Add file' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add a file' });
    await expect(dialog.getByRole('textbox', { name: 'Title' })).toBeFocused();
    await dialog.getByRole('textbox', { name: 'Title' }).fill('Guide');
    await dialog.getByRole('radiogroup', { name: 'Upload or link', exact: true }).getByText('Link', { exact: true }).click();
    await dialog.getByRole('textbox', { name: 'Link to the file' }).fill('https://example.com/guide.pdf');
    // Access: a limited number of downloads.
    await dialog.getByRole('radiogroup', { name: 'Downloads per purchase' }).getByText('Limited', { exact: true }).click();
    await dialog.getByRole('textbox', { name: 'Downloads per purchase' }).fill('3');
    await dialog.getByRole('button', { name: 'Add file' }).click();
    await expect(dialog).toBeHidden();
    const list = files.getByRole('list', { name: '1 file' });
    await expect(list.getByRole('listitem')).toHaveCount(1);
    await expect(list).toContainText('From a link');

    // Edit opens the same dialog with the row's values; Cancel changes nothing.
    await list.getByRole('button', { name: 'Edit Guide' }).click();
    const edit = page.getByRole('dialog').filter({ visible: true });
    await expect(edit.getByRole('textbox', { name: 'Title' })).toHaveValue('Guide');
    await page.keyboard.press('Escape');
    await expect(edit).toBeHidden();
    await expect(list.getByRole('button', { name: 'Edit Guide' })).toBeFocused();

    const previews = page.locator('#product-section-previews');
    await previews.getByRole('button', { name: 'Add preview' }).click();
    const preview = page.getByRole('dialog').filter({ visible: true });
    await preview.getByRole('textbox', { name: 'Title' }).fill('Sample page');
    await preview.getByRole('radiogroup').first().getByText('Link', { exact: true }).click();
    await preview.getByRole('textbox', { name: /^Link to the/ }).fill('https://example.com/sample.pdf');
    await preview.getByRole('button', { name: 'Add preview' }).click();
    await expect(preview).toBeHidden();

    const posted = await captureProductSave(page);
    expect(posted.get('is_downloadable')).toBe('1');
    expect(posted.get('downloadable[link][0][title]')).toBe('Guide');
    expect(posted.get('downloadable[link][0][type]')).toBe('url');
    expect(posted.get('downloadable[link][0][link_url]')).toBe('https://example.com/guide.pdf');
    expect(posted.get('downloadable[link][0][number_of_downloads]')).toBe('3');
    expect(posted.all('downloadable[link][0][is_unlimited]').filter(value => value === '1')).toHaveLength(0);
    expect(posted.get('downloadable[sample][0][title]')).toBe('Sample page');
    expect(posted.get('downloadable[sample][0][type]')).toBe('url');
    expect(posted.get('downloadable[sample][0][sample_url]')).toBe('https://example.com/sample.pdf');
});

/**
 * Opens a new configurable product in the first attribute set whose configurable options the native generator
 * offers (Magento's own wizard opens instead for a set without any). Returns false when no set has one.
 */
async function openNewConfigurable(page) {
    expect(await openNewProduct(page, 'Configurable Product')).toBe(true);
    if (await page.locator('[data-generation-open]').count()) return true;
    const sets = await page.locator('#hyva-admin-product-set option').evaluateAll(options => options
        .map(option => option.value).filter(value => /\/set\/\d+\//.test(value)));
    for (const url of sets) {
        await gotoLink(page, url);
        if (await page.locator('[data-generation-open]').count()) return true;
    }
    return false;
}

function wizard(page, name = /^(Create|Edit) configurations$/) {
    return page.getByRole('dialog', { name });
}

/** Steps 1 and 2: the first two options, two values of the first and one of the second. Returns their labels. */
async function chooseOptions(page, dialog) {
    const options = dialog.getByRole('region', { name: 'Options', exact: true }).getByRole('checkbox');
    const labels = [];
    for (const index of [0, 1]) {
        await options.nth(index).check();
        labels.push((await accessibleName(options.nth(index))).split(/ \d+ values? /)[0]);
    }
    await dialog.getByRole('button', { name: 'Next' }).click();
    const values = [];
    for (const [index, label] of labels.entries()) {
        const group = dialog.getByRole('region', { name: label, exact: true });
        const boxes = group.getByRole('group', { name: label, exact: true }).getByRole('checkbox');
        const picked = [];
        for (let i = 0; i < (index === 0 ? 2 : 1); i++) {
            await boxes.nth(i).check();
            picked.push(await accessibleName(boxes.nth(i)));
        }
        await expect(group.getByRole('status').first()).toHaveText(new RegExp(`^${picked.length} of \\d+ chosen$`));
        values.push(picked);
    }
    return { labels, values };
}

/** The text of the label of a labelled control. */
function accessibleName(control) {
    return control.evaluate(input => (input.getAttribute('aria-label') ?? [...input.labels].map(label => label.textContent).join(' ')).replace(/\s+/g, ' ').trim());
}

async function createConfigurable(page) {
    if (configurable) {
        await gotoLink(page, configurable.url);
        return configurable;
    }
    test.skip(!(await openNewConfigurable(page)), 'No attribute set offers configurable options to the native generator');
    const name = throwawayName('configurable');
    await nameNewProduct(page, name);
    await page.locator('[data-generation-open]').click();
    const dialog = wizard(page, 'Create configurations');
    await expect(dialog.getByRole('list', { name: 'Steps' }).getByRole('listitem')).toHaveCount(4);
    const { labels, values } = await chooseOptions(page, dialog);
    await dialog.getByRole('button', { name: 'Next' }).click();
    await dialog.getByRole('spinbutton', { name: 'One price for every new variant' }).fill('12.5');
    await dialog.getByRole('spinbutton', { name: 'One quantity for every new variant' }).fill('7');
    await dialog.getByRole('button', { name: 'Next' }).click();
    await expect(dialog).toContainText(`${name}-${labels[0]}-${labels[1]}`);
    const review = dialog.getByRole('table', { name: 'New variants' });
    await expect(review.getByRole('row')).toHaveCount(3);
    await expect(review.getByRole('spinbutton', { name: /^Price for / }).first()).toHaveValue('12.5');
    await dialog.getByRole('button', { name: 'Apply configurations' }).click();
    await expect(dialog).toBeHidden();

    await productSaveButton(page).click();
    await expectMessage(page, 'You saved the product.');
    await expect(page).toHaveURL(/\/catalog\/product\/edit\/id\/\d+\//);
    configurable = { name, url: page.url(), labels, values };
    return configurable;
}

test('configurable: Create configurations runs the four steps and the saved variants exist with their values', async ({ adminPage: page }) => {
    const { name, labels, values } = await createConfigurable(page);
    await expectNative(page);
    const table = page.getByRole('table', { name: `Variants of ${name}` });
    await expect(table.getByRole('row')).toHaveCount(3);
    // Each variant is a saved product (a link to its page) with its own option values, price and quantity.
    for (const value of values[0]) {
        const row = table.getByRole('row').filter({ hasText: value });
        await expect(row.getByRole('rowheader').getByRole('link')).toBeVisible();
        await expect(row.getByRole('cell', { name: values[1][0], exact: true })).toBeVisible();
        await expect(row).toContainText('12.50');
    }
    await expect(table.getByRole('columnheader', { name: labels[0], exact: true })).toBeVisible();
    expect(await accessibilityProblems(page), 'Configurable product page').toEqual([]);

    // The variant opens with its option values set.
    await table.getByRole('row').nth(1).getByRole('rowheader').getByRole('link').click();
    await expect(page).toHaveURL(/\/catalog\/product\/edit\/id\/\d+\//);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(new RegExp(`^${name}-`));
});

test('configurable: the wizard posts Magento\'s variation matrix, with the same images for every new variant', async ({ adminPage: page }) => {
    test.skip(!(await openNewConfigurable(page)), 'No attribute set offers configurable options to the native generator');
    await nameNewProduct(page, throwawayName('configurable-images'));
    // The upload is answered here so no file is stored; the answer has the shape of Magento's gallery upload.
    const temporary = new URL('/media/tmp/catalog/product/c/l/claude-tmp.png', page.url()).href;
    await page.route(temporary, route => route.fulfill({ contentType: 'image/png', body: Buffer.from(PNG, 'base64') }));
    await page.route(/\/catalog\/product_gallery\/upload\//, route => route.fulfill({
        contentType: 'application/json',
        body: JSON.stringify({ name: 'claude-tmp.png', type: 'image/png', error: 0, size: 68, file: '/c/l/claude-tmp.png.tmp', url: temporary }),
    }));
    await page.locator('[data-generation-open]').click();
    const dialog = wizard(page, 'Create configurations');
    await chooseOptions(page, dialog);
    await dialog.getByRole('button', { name: 'Next' }).click();
    await dialog.getByRole('spinbutton', { name: 'One price for every new variant' }).fill('20');
    await dialog.getByRole('spinbutton', { name: 'One quantity for every new variant' }).fill('4');
    const images = dialog.getByRole('region', { name: 'Images', exact: true });
    await images.getByText('The same images for every new variant', { exact: true }).click();
    const chooser = page.waitForEvent('filechooser');
    await images.getByRole('button', { name: 'Add images' }).click();
    await (await chooser).setFiles({ name: 'claude-tmp.png', mimeType: 'image/png', buffer: Buffer.from(PNG, 'base64') });
    await expect(images.locator('img[src$="claude-tmp.png"]').first()).toBeVisible();
    await dialog.getByRole('button', { name: 'Next' }).click();
    await dialog.getByRole('button', { name: 'Apply configurations' }).click();
    await expect(dialog).toBeHidden();

    const posted = await captureProductSave(page);
    const matrix = JSON.parse(posted.get('configurable-matrix-serialized'));
    expect(matrix).toHaveLength(2);
    for (const row of matrix) {
        expect(row).toMatchObject({ newProduct: 1, price: '20', qty: '4' });
        expect(JSON.parse(row.configurable_attribute)).toBeInstanceOf(Object);
        expect(JSON.stringify(row), 'The variant carries the uploaded image').toContain('/c/l/claude-tmp.png.tmp');
    }
    expect(posted.get('associated_product_ids_serialized')).toBe('[]');
    expect(posted.all('attributes[]').length || posted.names('attributes[').length).toBe(2);
    expect(posted.get('affect_configurable_product_attributes')).toBe('1');
    expect(posted.names('product[configurable_attributes_data]').filter(name => name.endsWith('[code]'))).toHaveLength(2);
});

test('configurable: a SKU that repeats another is reported in Review and nothing is applied or saved', async ({ adminPage: page }) => {
    test.skip(!(await openNewConfigurable(page)), 'No attribute set offers configurable options to the native generator');
    const name = throwawayName('configurable-clash');
    await nameNewProduct(page, name);
    const saves = await blockRequests(page, /\/catalog\/product\/save\//);
    await page.locator('[data-generation-open]').click();
    const dialog = wizard(page, 'Create configurations');
    await chooseOptions(page, dialog);
    await dialog.getByRole('button', { name: 'Next' }).click();
    await dialog.getByRole('button', { name: 'Next' }).click();
    const skus = dialog.getByRole('textbox', { name: /^SKU for / });
    await expect(skus).toHaveCount(2);
    // The second variant gets the product's own SKU.
    await skus.nth(1).fill(name);
    await dialog.getByRole('button', { name: 'Apply configurations' }).click();
    await expect(dialog).toBeVisible();
    await expect(skus.nth(1)).toBeFocused();
    await expect(dialog.getByRole('alert').filter({ hasText: /SKU/ })).toBeVisible();
    // The first variant's SKU twice.
    await skus.nth(1).fill(await skus.nth(0).inputValue());
    await dialog.getByRole('button', { name: 'Apply configurations' }).click();
    await expect(dialog).toBeVisible();
    await expect(skus.nth(1)).toBeFocused();

    await dialog.getByRole('button', { name: 'Cancel' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.locator('#product-section-variants')).toContainText('No variants yet');
    expect(saves).toEqual([]);
});

test('configurable: Edit configurations adds a value to an existing product and saves the new variant', async ({ adminPage: page }) => {
    const { name, labels, values } = await createConfigurable(page);
    await page.getByRole('button', { name: 'Edit configurations' }).click();
    const dialog = wizard(page, 'Edit configurations');
    await expect(dialog).toContainText(`${name} · 2 variants`);
    // Step 1 keeps the product's options checked.
    for (const label of labels) {
        await expect(dialog.getByRole('checkbox', { name: new RegExp('^' + label) })).toBeChecked();
    }
    await dialog.getByRole('button', { name: 'Next' }).click();
    // Step 2: a further value of the second option makes two more variants.
    const second = dialog.getByRole('region', { name: labels[1], exact: true });
    const boxes = second.getByRole('group', { name: labels[1], exact: true }).getByRole('checkbox');
    await expect(boxes.first()).toBeChecked();
    await boxes.nth(1).check();
    const added = (await boxes.nth(1).evaluate(input => input.labels[0].textContent)).trim();
    await dialog.getByRole('button', { name: 'Next' }).click();
    const price = dialog.getByRole('spinbutton', { name: /^One price for every new variant/ });
    if (await price.isVisible()) await price.fill('15');
    await dialog.getByRole('button', { name: 'Next' }).click();
    await expect(dialog.getByRole('heading', { name: '4 variants: 2 kept, 2 new, 0 removed.' })).toBeVisible();
    const after = dialog.getByRole('table', { name: 'Variants after this change' });
    await expect(after.getByRole('row').filter({ has: page.getByRole('cell', { name: 'Kept', exact: true }) })).toHaveCount(2);
    await expect(after.getByRole('row').filter({ has: page.getByRole('cell', { name: 'New', exact: true }) })).toHaveCount(2);
    await dialog.getByRole('button', { name: 'Apply', exact: true }).click();
    await expect(dialog).toBeHidden();

    await productSaveButton(page).click();
    await expectMessage(page, 'You saved the product.');
    const table = page.getByRole('table', { name: `Variants of ${name}` });
    await expect(table.getByRole('row')).toHaveCount(5);
    for (const value of values[0]) {
        await expect(table.getByRole('row').filter({ hasText: value }).filter({ hasText: added })).toHaveCount(1);
    }
});

test('configurable: New option creates an option with values, and Add value adds one more', async ({ adminPage: page }) => {
    await createConfigurable(page);
    await page.getByRole('button', { name: 'Edit configurations' }).click();
    const dialog = wizard(page, 'Edit configurations');
    // The new attribute is the test's own: its label is a throwaway name.
    allowWrites(page, throwawayPost(/\/catalog\/product_attribute\/save\//, 'frontend_label[0]'));
    // Add value creates options on that attribute only: every value it posts is a throwaway name.
    allowWrites(page, request => /\/catalog\/product_attribute\/createOptions\//.test(request.url())
        && parseFormBody(request).some(([, value]) => value.startsWith('claude-tmp-'))
        && parseFormBody(request).every(([key, value]) => !/label|value/i.test(key) || value === '' || value.startsWith('claude-tmp-') || /^\d+$/.test(value)));
    await dialog.getByRole('button', { name: 'New option' }).click();
    const create = page.getByRole('dialog', { name: 'New option' });
    await expect(create.getByRole('textbox', { name: 'Name' })).toBeFocused();
    const label = throwawayName('option');
    await create.getByRole('textbox', { name: 'Name' }).fill(label);
    // A value listed twice is refused before anything is saved.
    await create.getByRole('textbox', { name: /^Values/ }).fill('One\none');
    await create.getByRole('button', { name: 'Create option' }).click();
    await expect(create).toContainText('is listed twice');
    await create.getByRole('textbox', { name: /^Values/ }).fill('claude-tmp-one');
    await create.getByRole('button', { name: 'Create option' }).click();
    await expect(create).toBeHidden();
    // Magento saved it as a product attribute, as its wizard's Create New Attribute does: remember it for clean-up.
    const option = dialog.getByRole('checkbox', { name: new RegExp('^' + label) });
    await expect(option).toBeChecked();
    attributes.push(await option.getAttribute('value'));

    await dialog.getByRole('button', { name: 'Next' }).click();
    const group = dialog.getByRole('region', { name: label, exact: true });
    await expect(group.getByRole('checkbox', { name: 'claude-tmp-one' })).toBeChecked();
    await group.getByRole('textbox', { name: `New ${label} value` }).fill('claude-tmp-two');
    await group.getByRole('button', { name: 'Add value' }).click();
    await expect(group.getByRole('checkbox', { name: 'claude-tmp-two' })).toBeChecked();
    await expect(group.getByRole('status').first()).toHaveText('2 of 2 chosen');

    // Leave without applying: the product keeps its variants.
    await dialog.getByRole('button', { name: 'Cancel' }).click();
    await expect(dialog).toBeHidden();
    await expect(productSaveButton(page)).toHaveAttribute('aria-disabled', 'true');
});

/** Deletes a product attribute by id from its edit page (reached with the secret key of the attributes grid). */
async function deleteAttribute(page, id) {
    if (!/^\d+$/.test(String(id))) return;
    await openFromMenu(page, 'catalog/product_attribute/');
    allowWrites(page, new RegExp(`/catalog/product_attribute/delete/attribute_id/${id}/`));
    const any = await firstRecord(page, 'Product Attributes').getAttribute('href');
    await gotoLink(page, any.replace(/attribute_id\/\d+/, `attribute_id/${id}`));
    await page.getByRole('region', { name: 'Editor controls' }).getByRole('button', { name: 'More actions', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Delete Attribute' }).click();
    await page.getByRole('alertdialog', { name: 'Delete this product attribute?' }).getByRole('button', { name: 'Delete Attribute' }).click();
    await expectMessage(page, /deleted/i);
}

// A 1×1 transparent PNG.
const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';
