const { test, expect, openFromMenu, expectNative } = require('../fixtures.cjs');

const param = (name) => (url) => url.searchParams.get(name);

async function recordCount(region) {
    const text = await region.getByText(/^[\d,]+ records?$/).first().innerText();
    return Number(text.replace(/\D/g, ''));
}

// The grid remembers search, sorting and paging per administrator, so the test puts them back afterwards.
test('Catalog > Products is native and searches, sorts, pages and opens a product', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/product/');
    await expectNative(page);
    const gridUrl = page.url().split('?')[0];
    const restore = {
        field: await page.locator('input[type="hidden"][name="sorting[field]"]').first().inputValue(),
        direction: await page.locator('input[type="hidden"][name="sorting[direction]"]').first().inputValue(),
    };

    const region = page.getByRole('region', { name: 'Products', exact: true });
    // Each row's header cell links the product by name.
    const names = region.getByRole('table', { name: 'Products' }).getByRole('rowheader').getByRole('link');
    const pager = region.getByRole('navigation', { name: /Grid pagination, bottom/ });
    const total = await recordCount(region);
    expect(total, 'The catalog needs more than one page of products').toBeGreaterThan(await names.count());

    try {
        // Search narrows the rows to the products that match.
        const target = (await names.nth(1).innerText()).trim();
        const term = target.split(/\s+/).sort((a, b) => b.length - a.length)[0];
        const search = region.getByRole('searchbox', { name: 'Search Products' });
        await search.fill(term);
        await search.press('Enter');
        await expect(page).toHaveURL((url) => param('search')(url) === term);
        await expect(names.filter({ hasText: target }).first()).toBeVisible();
        await expect.poll(() => recordCount(region)).toBeLessThan(total);
        await search.fill('');
        await search.press('Enter');
        await expect(page).toHaveURL((url) => !param('search')(url));
        await expect.poll(() => recordCount(region)).toBe(total);

        // Sorting by ID twice reverses the order.
        const idHeader = region.getByRole('columnheader', { name: /^ID\b/ }).getByRole('link', { name: 'ID', exact: true });
        await idHeader.click();
        await expect(page).toHaveURL((url) => param('sorting[field]')(url) === 'entity_id');
        const direction = param('sorting[direction]')(new URL(page.url()));
        const firstSorted = (await names.first().innerText()).trim();
        await idHeader.click();
        await expect(page).toHaveURL((url) => param('sorting[direction]')(url) !== direction);
        await expect(names.first()).not.toHaveText(firstSorted);

        // Paging forward shows other rows, paging back shows the same first row again.
        const firstOnPageOne = (await names.first().innerText()).trim();
        await pager.getByRole('link', { name: 'Next page' }).click();
        await expect(page).toHaveURL((url) => param('paging[current]')(url) === '2');
        await expect(pager.getByRole('spinbutton', { name: /^Page of/ })).toHaveValue('2');
        await expect(names.first()).not.toHaveText(firstOnPageOne);
        await pager.getByRole('link', { name: 'Previous page' }).click();
        await expect(page).toHaveURL((url) => param('paging[current]')(url) === '1');
        await expect(names.first()).toHaveText(firstOnPageOne);

        // A row opens its product.
        await names.first().click();
        await expect(page).toHaveURL(/\/catalog\/product\/edit\/id\/\d+\//);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(firstOnPageOne);
    } finally {
        const query = new URLSearchParams({
            search: '', 'paging[current]': '1', 'sorting[field]': restore.field, 'sorting[direction]': restore.direction,
        });
        await page.goto(gridUrl + '?' + query, { waitUntil: 'domcontentloaded' });
    }
});

test('Catalog > Products shows each row\'s actions in one menu and the type as an icon', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/product/');
    await expectNative(page);
    const table = page.getByRole('region', { name: 'Products', exact: true }).getByRole('table', { name: 'Products' });
    const row = table.getByRole('row').nth(1);
    const name = (await row.getByRole('rowheader').getByRole('link').innerText()).trim();

    // The type reads as an icon whose name is the type's label.
    await expect(row.getByRole('img', { name: /Product$/ }).first()).toBeVisible();

    // One "⋯" per row opens a menu: the record's own page first, Delete (the bulk delete for this row) last.
    await row.hover();
    const trigger = row.getByRole('button', { name: `Actions for ${name}` });
    await expect(trigger).toHaveAttribute('aria-haspopup', 'menu');
    await trigger.click();
    const menu = page.getByRole('menu', { name: `Actions for ${name}` });
    const items = menu.getByRole('menuitem');
    await expect(items.first()).toHaveText('Edit');
    await expect(items.last()).toHaveText('Delete');
    await expect(items.first()).toBeFocused();
    await page.keyboard.press('End');
    await expect(items.last()).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await expect(items.first()).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');

    // Delete asks first, with the bulk action's own confirmation; cancelling returns to the trigger.
    await trigger.click();
    await items.last().click();
    const dialog = page.getByRole('alertdialog');
    await expect(dialog).toContainText(`Delete ${name}`);
    await dialog.locator('[data-grid-confirm-dismiss]').click();
    await expect(dialog).toBeHidden();
    await expect(trigger).toBeFocused();
});

// Nothing is sent: the test cancels each confirmation, and any request to an order action fails the test.
test('Sales > Orders rows offer the order actions in their menu, Cancel order last and asking first', async ({ adminPage: page }) => {
    const sent = [];
    await page.route(/\/sales\/order\/(massCancel|email|pdfshipments)\//, (route) => {
        sent.push(route.request().url());
        return route.abort();
    });
    await openFromMenu(page, 'sales/order/');
    await expectNative(page);
    const region = page.getByRole('region', { name: 'Orders', exact: true });
    await expect(region.getByText(/^1–\d+ of [\d,]+ orders$/)).toBeVisible();

    // The first order that can still be cancelled.
    const row = region.locator('tbody tr').filter({ has: page.locator('[role="menuitem"]', { hasText: 'Cancel order…' }) }).first();
    test.skip(!(await row.count()), 'No order on the first page can still be cancelled');
    const order = (await row.getByRole('rowheader').innerText()).trim();
    await row.hover();
    const trigger = row.getByRole('button', { name: `Actions for ${order}` });
    await trigger.click();
    const menu = page.getByRole('menu', { name: `Actions for ${order}` });
    await expect(menu).toContainText(`Order #${order}`);
    const items = menu.getByRole('menuitem');
    await expect(items.first()).toHaveText('View order');
    await expect(menu.getByRole('menuitem', { name: 'Resend confirmation' })).toBeVisible();
    await expect(items.last()).toHaveText('Cancel order…');

    // Resend confirmation asks first, then goes to Magento's own order email action.
    await menu.getByRole('menuitem', { name: 'Resend confirmation' }).click();
    const dialog = page.getByRole('alertdialog');
    await expect(dialog).toContainText(`Resend the confirmation of order #${order}?`);
    await dialog.locator('[data-grid-confirm-dismiss]').click(); // "Cancel" or "Go back"
    await expect(dialog).toBeHidden();
    await expect(trigger).toBeFocused();

    // Cancel order… asks with the order's number; cancelling the dialog leaves the order alone.
    await trigger.click();
    await items.last().click();
    await expect(dialog).toContainText(`Cancel order #${order}?`);
    await expect(dialog.locator('[data-grid-confirm-submit]')).toHaveText(/Cancel order/);
    await dialog.locator('[data-grid-confirm-dismiss]').click(); // "Cancel" or "Go back"
    await expect(dialog).toBeHidden();
    await expect(trigger).toBeFocused();
    expect(sent).toEqual([]);
});
