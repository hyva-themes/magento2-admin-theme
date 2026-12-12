const {
    test, expect, openFromMenu, openFromMenuIfPresent, expectNative, capturePost, captureProductSave, openNewProduct,
    throwawayName, parseFormBody,
} = require('../fixtures.cjs');

// The shared fields and lists of docs/ui-components.md, each on a page that hosts it. Nothing is saved: the pages are
// new records or settings whose save is intercepted.

test('colour field: a typed hex code is written out, the picker opens and closes from the keyboard, the value posts', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/product_attribute/');
    await page.getByRole('link', { name: 'Add New Attribute' }).click();
    await expectNative(page);
    await page.getByRole('button', { name: /^Catalog Input Type for Store Owner/ }).click();
    await page.getByRole('option', { name: 'Visual Swatch', exact: true }).click();
    await page.getByRole('button', { name: 'Add swatch' }).click();
    const option = page.getByRole('group', { name: 'Option 1' });
    const hex = option.getByRole('textbox', { name: 'Swatch appearance' });
    const native = option.locator('[data-colour-field][data-swatch-value]');

    // Short codes are expanded when the field is left or on Enter.
    await hex.fill('abc');
    await hex.press('Enter');
    await expect(hex).toHaveValue(/^#aabbcc$/i);
    await expect(native).toHaveValue(/^#aabbcc$/i);

    // The picker: opened by its button, moved with the arrow keys, closed with Escape back on the button.
    const open = option.getByRole('button', { name: 'Open the colour picker' }).first();
    await open.click();
    const picker = page.getByRole('dialog', { name: 'Choose a colour: Swatch appearance' });
    await expect(picker).toBeVisible();
    await expect(picker.getByRole('slider', { name: 'Saturation and brightness' })).toBeFocused();
    await expect(picker.getByRole('textbox', { name: 'Hex code' })).toHaveValue(/^#?aabbcc$/i);
    const before = await native.inputValue();
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('Shift+ArrowUp');
    await expect.poll(() => native.inputValue(), 'the arrow keys change the colour').not.toBe(before);
    await page.keyboard.press('Escape');
    await expect(picker).toBeHidden();
    await expect(open).toBeFocused();

    // The value posts with the swatch option inside serialized_options, as Magento's swatch form posts it.
    await hex.fill('#123456');
    await hex.press('Enter');
    await option.getByRole('textbox', { name: 'Admin label' }).fill(throwawayName('swatch'));
    await page.getByRole('textbox', { name: /^Default Label/ }).first().fill(throwawayName('attribute'));
    // Magento checks the form with validate before it saves: answer that with an error so nothing is saved.
    const requests = [];
    await page.route(/\/catalog\/product_attribute\/(validate|save)\//, route => {
        requests.push(route.request());
        return /\/validate\//.test(route.request().url())
            ? route.fulfill({ json: { error: true, message: 'Not saved by the test.' } })
            : route.abort();
    });
    await page.getByRole('button', { name: 'Save Attribute' }).click();
    await expect.poll(() => requests.length).toBeGreaterThan(0);
    // The refused validation must not be followed by a save.
    await page.waitForLoadState('networkidle');
    expect(requests.map(request => request.url()).filter(url => /\/save\//.test(url))).toEqual([]);
    const fields = parseFormBody(requests[0]);
    const options = new URLSearchParams(JSON.parse(fields.find(([name]) => name === 'serialized_options')[1]).join('&'));
    const swatch = [...options].filter(([name]) => /^swatchvisual\[value\]\[option_\d+\]$/.test(name));
    expect(swatch.map(([, value]) => value.toLowerCase())).toEqual(['#123456']);
});

test('date picker: a range is chosen from the calendar by keyboard and posts both dates', async ({ adminPage: page }) => {
    expect(await openNewProduct(page, 'Simple Product')).toBe(true);
    const field = page.getByRole('textbox', { name: 'Show as new (optional)' });
    await expect(page.getByRole('region', { name: 'General', exact: true })).toBeVisible();
    // Adobe Commerce's content staging moves the product's date pairs into scheduled updates.
    test.skip(!(await field.count()), 'No Show as new dates on the product page (content staging schedules them)');
    const choose = field.locator('xpath=ancestor::*[.//button][1]').getByRole('button', { name: 'Choose dates' });
    await choose.click();
    const dialog = page.getByRole('dialog', { name: 'Choose dates' });
    await expect(dialog).toBeVisible();
    // Escape closes it and returns focus.
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(choose).toBeFocused();

    await choose.click();
    // Focus starts on a day of the calendar.
    await expect(dialog.getByRole('grid').first().locator(':focus')).toHaveCount(1);
    await page.keyboard.press('Enter');
    for (let i = 0; i < 3; i++) await page.keyboard.press('ArrowRight');
    await page.keyboard.press('Enter');
    await dialog.getByRole('button', { name: 'Apply' }).click();
    await expect(dialog).toBeHidden();
    await expect(field).not.toHaveValue('');

    const general = page.getByRole('region', { name: 'General', exact: true });
    await general.getByRole('textbox', { name: 'Product name', exact: true }).fill(throwawayName('dates'));
    await general.getByRole('textbox', { name: 'SKU', exact: true }).fill(throwawayName('dates'));
    await page.getByRole('region', { name: 'Price', exact: true }).getByRole('spinbutton', { name: 'Price', exact: true }).fill('10');
    const posted = await captureProductSave(page);
    const from = posted.get('product[news_from_date]');
    const to = posted.get('product[news_to_date]');
    expect(from, 'news_from_date').toBeTruthy();
    expect(to, 'news_to_date').toBeTruthy();
    expect((new Date(to) - new Date(from)) / 86_400_000).toBe(3);
});

test('date picker: a typed date is read in words and an impossible one is explained', async ({ adminPage: page }) => {
    expect(await openNewProduct(page, 'Simple Product')).toBe(true);
    let field = page.getByRole('textbox', { name: 'Special price, from and to (optional)' });
    await expect(page.getByRole('region', { name: 'General', exact: true })).toBeVisible();
    if (!(await field.count())) {
        // Adobe Commerce's content staging schedules the special price dates: take a new customer's date of birth.
        await openFromMenu(page, 'customer/index/');
        await page.getByRole('link', { name: 'Add New Customer' }).click();
        await expectNative(page);
        field = page.getByRole('textbox', { name: /^Date of Birth/ });
    }
    await field.fill('2031-11-31');
    await field.press('Tab');
    await expect(page.getByText('There’s no November 31.')).toBeVisible();
    await field.fill('2031-11-30');
    await field.press('Tab');
    await expect(page.getByText('There’s no November 31.')).toBeHidden();
    await expect(field).toHaveValue(/30/);
});

test('file field: a chosen file becomes a row with its name, type and size, and Remove clears it', async ({ adminPage: page }) => {
    const sent = [];
    await page.route(/\/import\/(validate|start)\//, route => { sent.push(route.request().url()); return route.abort(); });
    test.skip(!(await openFromMenuIfPresent(page, 'admin/import/')), 'System > Data Transfer > Import is not in the menu');
    await expectNative(page);
    await page.getByRole('button', { name: /^Entity Type/ }).click();
    await page.getByRole('option', { name: 'Products', exact: true }).click();
    const group = page.getByRole('group', { name: 'File to Import' });
    const select = group.getByRole('button', { name: 'Select File to Import' });
    // The file input itself is the button (visually a row the browser's picker opens from).
    await select.setInputFiles({ name: 'claude-tmp.csv', mimeType: 'text/csv', buffer: Buffer.from('sku,name\nclaude-tmp-x,X\n') });
    const row = group.getByRole('listitem');
    await expect(row).toContainText('claude-tmp.csv');
    await expect(row).toContainText('CSV · 24 bytes');
    await expect(group.getByRole('status')).toHaveText('claude-tmp.csv chosen');
    await expect(row.getByRole('button', { name: 'Replace' })).toBeVisible();

    await row.getByRole('button', { name: 'Remove claude-tmp.csv' }).click();
    await expect(row).toHaveCount(0);
    await expect(select).toBeFocused();
    expect(await page.locator('#ha-import-import_file').evaluate(input => input.files.length)).toBe(0);
    expect(sent).toEqual([]);
});

test('dialog: focus starts inside, stays inside on Tab and Shift+Tab, and Escape returns it to the opener', async ({ adminPage: page }) => {
    expect(await openNewProduct(page, 'Downloadable Product')).toBe(true);
    const opener = page.locator('#product-section-downloads').getByRole('button', { name: 'Add file' });
    await opener.click();
    const dialog = page.getByRole('dialog', { name: 'Add a file' });
    await expect(dialog.getByRole('textbox', { name: 'Title' })).toBeFocused();
    // Inside the dialog, or past its ends on the browser itself (a modal dialog lets Tab reach the browser's own
    // controls, where the page sees the body focused), but never on the page behind.
    const inside = () => page.evaluate(() => document.activeElement === document.body
        || !!document.activeElement?.closest('dialog[open], [role="dialog"]'));
    for (let i = 0; i < 25; i++) {
        await page.keyboard.press('Tab');
        expect(await inside(), `Tab ${i + 1} stays in the dialog`).toBe(true);
    }
    for (let i = 0; i < 25; i++) {
        await page.keyboard.press('Shift+Tab');
        expect(await inside(), `Shift+Tab ${i + 1} stays in the dialog`).toBe(true);
    }
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(opener).toBeFocused();
});

test('sortable list: Space lifts a row, arrows move it, Space drops it, Escape puts it back, and the order posts', async ({ adminPage: page }) => {
    expect(await openNewProduct(page, 'Downloadable Product')).toBe(true);
    const files = page.locator('#product-section-downloads');
    for (const title of ['First', 'Second', 'Third']) {
        await files.getByRole('button', { name: 'Add file' }).first().click();
        const dialog = page.getByRole('dialog', { name: 'Add a file' });
        await dialog.getByRole('textbox', { name: 'Title' }).fill(title);
        await dialog.getByRole('radiogroup', { name: 'Upload or link', exact: true }).getByText('Link', { exact: true }).click();
        await dialog.getByRole('textbox', { name: 'Link to the file' }).fill(`https://example.com/${title}.pdf`);
        await dialog.getByRole('button', { name: 'Add file' }).click();
        await expect(dialog).toBeHidden();
    }
    const list = files.getByRole('list', { name: '3 files' });
    const order = () => list.getByRole('button', { name: /^Reorder / }).evaluateAll(grips => grips.map(grip => grip.getAttribute('aria-label').replace(/^Reorder /, '')));
    await expect.poll(order).toEqual(['First', 'Second', 'Third']);

    // Escape cancels a move in progress.
    await list.getByRole('button', { name: 'Reorder First' }).focus();
    await page.keyboard.press('Space');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Escape');
    await expect.poll(order).toEqual(['First', 'Second', 'Third']);
    await expect(list.getByRole('button', { name: 'Reorder First' })).toBeFocused();

    // A completed move is announced and keeps focus on the moved row's grip.
    await page.keyboard.press('Space');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Space');
    await expect.poll(order).toEqual(['Second', 'Third', 'First']);
    await expect(list.getByRole('button', { name: 'Reorder First' })).toBeFocused();
    await expect(files.getByRole('status').filter({ hasText: /First/ }).first()).not.toBeEmpty();

    const general = page.getByRole('region', { name: 'General', exact: true });
    await general.getByRole('textbox', { name: 'Product name', exact: true }).fill(throwawayName('sortable'));
    await general.getByRole('textbox', { name: 'SKU', exact: true }).fill(throwawayName('sortable'));
    await page.getByRole('region', { name: 'Price', exact: true }).getByRole('spinbutton', { name: 'Price', exact: true }).fill('10');
    const posted = await captureProductSave(page);
    const positions = Object.fromEntries([0, 1, 2].map(index => [posted.get(`downloadable[link][${index}][title]`), Number(posted.get(`downloadable[link][${index}][sort_order]`))]));
    expect(positions.Second).toBeLessThan(positions.Third);
    expect(positions.Third).toBeLessThan(positions.First);
});

test('checkout address fields: the width of a field is chosen from a list box and posts', async ({ adminPage: page }) => {
    test.skip(!(await openFromMenuIfPresent(page, 'admin/system_config/')), 'Stores > Configuration is not in the menu');
    const section = page.locator('a[href*="/section/hyva_themes_checkout/"]').first();
    test.skip(!(await section.count()), 'Hyvä Checkout is not installed');
    await page.goto(await section.getAttribute('href'));
    await expectNative(page);
    const width = page.getByRole('button', { name: /^Width of / }).first();
    test.skip(!(await width.count()), 'The address form fields are not on this page');
    const label = (await width.getAttribute('aria-label') ?? await width.evaluate(button => button.textContent)).trim();
    const field = await width.evaluate(button => button.closest('[data-sortable-item]').getAttribute('data-sortable-item'));
    const select = page.locator('[data-sortable-item]').filter({ has: width }).locator('select[data-config-picker]').first();
    const before = await select.inputValue();

    await width.click();
    const listbox = page.getByRole('listbox', { name: `Width of ${field}` });
    await expect(listbox).toBeVisible();
    await expect(listbox.getByRole('option', { selected: true })).toHaveCount(1);
    await page.keyboard.press(before === (await select.locator('option').last().getAttribute('value')) ? 'ArrowUp' : 'ArrowDown');
    await page.keyboard.press('Enter');
    await expect(listbox).toBeHidden();
    await expect(width).toBeFocused();
    const after = await select.inputValue();
    expect(after, `${label} changed`).not.toBe(before);

    const name = await select.getAttribute('name');
    const posted = await capturePost(page, /\/system_config\/save\//, () => page.getByRole('button', { name: 'Save Config' }).click());
    expect(posted.get(name)).toBe(after);
});
