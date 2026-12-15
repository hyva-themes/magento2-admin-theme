const { test, expect, openFromMenu, expectNative, blockRequests } = require('../fixtures.cjs');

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

        // Clear all empties the box and reloads once, unfiltered, also with more text typed but not sent yet.
        const gridRequests = [];
        const countRequest = (request) => request.headers()['x-hyva-admin-grid'] && gridRequests.push(request.url());
        page.on('request', countRequest);
        await search.press('End');
        await search.pressSequentially('x');
        await region.getByRole('link', { name: 'Clear all', exact: true }).click();
        await expect(page).toHaveURL((url) => !param('search')(url));
        await expect.poll(() => recordCount(region)).toBe(total);
        // Past the search box's 500 ms debounce, so a typed search that was still pending would have been sent.
        await page.waitForTimeout(1000);
        page.off('request', countRequest);
        await expect(region.getByRole('searchbox', { name: 'Search Products' })).toHaveValue('');
        expect(gridRequests, 'Clear all sends one unfiltered request').toHaveLength(1);
        expect(new URL(gridRequests[0]).searchParams.get('search') ?? '').toBe('');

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

// Nothing is sent: the test cancels each confirmation, and any request to an order action fails the test.
test('Sales > Orders rows offer the order actions in their menu, Cancel order last and asking first', async ({ adminPage: page }) => {
    const sent = await blockRequests(page, /\/sales\/order\/(massCancel|email|pdfshipments)\//);
    await openFromMenu(page, 'sales/order/');
    await expectNative(page);
    const region = page.getByRole('region', { name: 'Orders', exact: true });
    // The footer's summary: with HTML minification on, the range text matches a second element as well.
    await expect(region.locator('[data-grid-footer-summary]').getByText(/^1–\d+ of [\d,]+ orders$/)).toBeVisible();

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
