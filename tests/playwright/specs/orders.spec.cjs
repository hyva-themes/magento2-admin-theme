const { test, expect, openFromMenu, gotoLink, expectNative } = require('../fixtures.cjs');

// Read-only: no order is created, invoiced, shipped, cancelled or commented on. Each test finds the records it
// needs in the store's own grids and skips when the store has none.

function orderTabs(page) {
    return page.getByRole('navigation', { name: /^Order #/ });
}

/** Opens the first document of a Sales grid (Invoices, Shipments, Credit Memos); false when there is none. */
async function openFirstDocument(page, path, table) {
    await openFromMenu(page, path);
    await expectNative(page);
    const link = page.getByRole('table', { name: table }).getByRole('rowheader').getByRole('link').first();
    if (!(await link.count())) return false;
    await link.click();
    await expectNative(page);
    return true;
}

for (const [path, table, tab, url] of [
    ['sales/shipment/', 'Shipments', 'Shipments', /\/order_shipment\/view\/shipment_id\/\d+\//],
    ['sales/creditmemo/', 'Credit Memos', 'Credit memos', /\/order_creditmemo\/view\/creditmemo_id\/\d+\//],
]) {
    test(`a ${tab.toLowerCase().replace(/s$/, '')} page shows its order's tab row with ${tab} current`, async ({ adminPage: page }) => {
        test.skip(!(await openFirstDocument(page, path, table)), `The store has no ${tab.toLowerCase()}`);
        const tabs = orderTabs(page);
        await expect(tabs).toBeVisible();
        const own = tabs.getByRole('link', { name: new RegExp(`^${tab}\\b`) });
        await expect(own).toHaveAttribute('aria-current', 'page');
        await expect(tabs.locator('[aria-current]')).toHaveCount(1);
        // Every tab of the row leaves the document: each is a link to a page, not a tab of this one.
        await expect(tabs.getByRole('tab')).toHaveCount(0);
        for (const link of await tabs.getByRole('link').all()) {
            expect(await link.getAttribute('href'), await link.innerText()).toMatch(/^https?:\/\//);
        }
        // A document is listed under the order's tab only once it exists: its own tab counts at least one.
        await expect(own).toHaveAccessibleName(new RegExp(`^${tab}\\s*[1-9]\\d*$`));
        const order = (await tabs.getAttribute('aria-label')).replace(/^Order #/, '');
        await tabs.getByRole('link', { name: 'Information', exact: true }).click();
        await expect(page).toHaveURL(/\/sales\/order\/view\/order_id\/\d+\//);
        await expectNative(page);
        await expect(orderTabs(page)).toHaveAccessibleName(`Order #${order}`);
        // Back on the order the same tab goes to the document's page (one) or the order's own list (several).
        await expect(orderTabs(page).getByRole('link', { name: new RegExp(`^${tab}\\b`) })).toHaveAttribute('href', /(#|\/view\/)/);
        expect(page.url()).not.toMatch(url);
    });
}

test('an order\'s Comments tab is a panel of the same page, and Information returns to the order', async ({ adminPage: page }) => {
    // An order with a credit memo has at least its history; start from there, else from the first order.
    if (!(await openFirstDocument(page, 'sales/creditmemo/', 'Credit Memos'))) {
        await openFromMenu(page, 'sales/order/');
        const order = page.getByRole('table', { name: 'Orders' }).getByRole('rowheader').getByRole('link').first();
        test.skip(!(await order.count()), 'The store has no orders');
        await order.click();
    } else {
        await orderTabs(page).getByRole('link', { name: 'Information', exact: true }).click();
    }
    await expect(page).toHaveURL(/\/sales\/order\/view\/order_id\/\d+\//);
    await expectNative(page);
    const tabs = orderTabs(page);
    const comments = tabs.getByRole('link', { name: /^Comments\b/ });
    test.skip(!(await comments.count()), 'This order has no comments tab');
    await expect(comments).toHaveAttribute('href', '#comments');
    const items = page.getByRole('region', { name: 'Items' });
    await expect(items).toBeVisible();
    const before = page.url();

    await comments.click();
    await expect(page).toHaveURL(/#comments$/);
    const panel = page.locator('#comments[data-order-panel]');
    await expect(panel.getByRole('heading', { name: 'Comments', level: 2 })).toBeVisible();
    await expect(items).toBeHidden();
    await expect(comments).toHaveAttribute('aria-current', 'true');
    await expect(tabs.getByRole('link', { name: 'Information', exact: true })).not.toHaveAttribute('aria-current', 'true');
    // The number on the tab is the number of entries in the history.
    const count = Number((await comments.innerText()).replace(/\D+/g, '') || 0);
    if (count) await expect(panel.getByRole('listitem').filter({ visible: true }).first()).toBeVisible();

    // Information is a panel of the same document too: nothing is reloaded.
    await page.evaluate(() => { window.hyvaAdminTestMarker = true; });
    await tabs.getByRole('link', { name: 'Information', exact: true }).click();
    await expect(items).toBeVisible();
    await expect(panel).toBeHidden();
    expect(await page.evaluate(() => window.hyvaAdminTestMarker)).toBe(true);
    expect(page.url().replace(/#.*$/, '')).toBe(before.replace(/#.*$/, ''));

    // A link to the panel opens on it (from another page, so the document loads again).
    await page.goto('about:blank');
    await gotoLink(page, before.replace(/#.*$/, '') + '#comments');
    await expect(panel.getByRole('heading', { name: 'Comments', level: 2 })).toBeVisible();
    await expect(items).toBeHidden();
});

test('Sales > Orders row menus offer what each order\'s state allows', async ({ adminPage: page }) => {
    const sent = [];
    await page.route(/\/sales\/order\/(massCancel|email|pdfshipments|hold|unhold)\//, route => {
        sent.push(route.request().url());
        return route.abort();
    });
    await openFromMenu(page, 'sales/order/');
    await expectNative(page);
    const region = page.getByRole('region', { name: 'Orders', exact: true });
    const rows = await region.locator('tbody tr').evaluateAll(list => list.map(row => ({
        order: row.querySelector('th')?.innerText.trim(),
        status: row.querySelector('[data-grid-cell="status"]')?.innerText.trim(),
        items: [...row.querySelectorAll('[role="menu"] [role="menuitem"]')].map(item => item.textContent.trim()),
    })));
    test.skip(!rows.length, 'The store has no orders');
    for (const { order, status, items } of rows) {
        expect(items[0], `${order}: the order's own page first`).toBe('View order');
        if (/^(Complete|Closed|Canceled)$/.test(status)) {
            expect(items, `${order} (${status}) cannot be cancelled`).not.toContain('Cancel order…');
        }
        if (status === 'Canceled') {
            expect(items, `${order} is cancelled: no confirmation to resend`).not.toContain('Resend confirmation');
        }
        if (items.includes('Cancel order…')) {
            expect(items.at(-1), `${order}: Cancel order… last`).toBe('Cancel order…');
        }
    }

    // The packing slip is offered exactly when the order has a shipment: compare one row of each with its page.
    for (const shipped of [true, false]) {
        const row = rows.find(({ items, status }) => items.includes('Print packing slip') === shipped && status !== 'Canceled');
        if (!row) continue;
        const link = region.getByRole('rowheader').getByRole('link', { name: row.order, exact: true });
        await gotoLink(page, await link.getAttribute('href'));
        await expectNative(page);
        await expect(orderTabs(page).getByRole('link', { name: /^Shipments\b/ }), `${row.order}: shipments`)
            .toHaveCount(shipped ? 1 : 0);
        await page.goBack();
        await expectNative(page);
    }
    expect(sent).toEqual([]);
});
