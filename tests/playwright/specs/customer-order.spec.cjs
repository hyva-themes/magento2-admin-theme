const { test, expect, openFromMenu, expectNative, firstRecord } = require('../fixtures.cjs');

test('an order opened from Sales > Orders shows its customer, items and totals natively', async ({ adminPage: page }) => {
    await openFromMenu(page, 'sales/order/');
    await expectNative(page);
    const order = firstRecord(page, 'Orders');
    await expect(order, 'Place at least one order').toBeVisible();
    const number = (await order.innerText()).trim();
    await order.click();
    await expect(page).toHaveURL(/\/sales\/order\/view\/order_id\/\d+\//);
    await expectNative(page);

    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Order ' + number);
    const items = page.getByRole('region', { name: 'Items', exact: true });
    await expect(items.getByRole('table', { name: `Items in order ${number}` }).getByRole('rowheader').first()).toBeVisible();
    const totals = page.getByRole('region', { name: 'Order totals' });
    await expect(totals.getByRole('term').filter({ hasText: /^Grand total$/ })).toBeVisible();
    await expect(totals.getByRole('definition').last()).toHaveText(/\d/);
    const customer = page.getByRole('region', { name: 'Details', exact: true }).getByRole('region', { name: 'Customer' });
    await expect(customer.getByRole('heading', { name: 'Customer' })).toBeVisible();
    await expect(customer).toContainText(/\S+@\S+/);
});

// Placing an order is not repeatable on shared sample data (it creates documents, reservations and stock
// changes that cannot be removed), so this stops at the address step, which proves the customer was taken
// over, and then empties the admin quote again.
test('Create Order for an existing customer reaches the native order screen with that customer', async ({ adminPage: page }) => {
    await openFromMenu(page, 'customer/index/');
    await firstRecord(page, 'Customers').click();
    await expect(page).toHaveURL(/\/customer\/index\/edit\/id\/\d+\//);
    await page.getByRole('tab', { name: 'Account', exact: true }).click();
    const account = page.getByRole('region', { name: 'Account Information' });
    const firstName = await account.getByRole('textbox', { name: 'First Name', exact: true }).inputValue();
    const lastName = await account.getByRole('textbox', { name: 'Last Name', exact: true }).inputValue();

    await page.getByRole('tab', { name: 'Orders', exact: true }).click();
    await page.getByRole('link', { name: 'Create Order', exact: true }).click();
    await expect(page).toHaveURL(/\/sales\/order_create\//);
    await expectNative(page);
    const createOrder = page.getByRole('region', { name: 'Create New Order' });
    await expect(createOrder.getByRole('heading', { level: 1, name: 'Create New Order' })).toBeVisible();

    // With more than one store view Magento asks for one first.
    const storeView = createOrder.getByRole('button', { name: /^Store View/ });
    if (await storeView.isVisible()) {
        await storeView.click();
        await page.getByRole('dialog', { name: 'Store View' }).getByRole('option').filter({ hasNotText: /^Choose/ }).last().click();
        await createOrder.getByRole('button', { name: 'Continue to Order' }).click();
        await expectNative(page);
    }

    const products = page.getByRole('table', { name: 'Products' });
    const adds = products.getByRole('button', { name: /^Add .+ to the order$/ });
    await expect(adds.first(), 'The catalog needs a simple product').toBeVisible();
    const selected = page.getByRole('region', { name: 'Items Ordered', exact: true });
    // Magento lists products it then refuses to add (a disabled one, such as Hyvä POS's Custom sale): try the next.
    let remove = null;
    for (let i = 0; i < Math.min(5, await adds.count()) && !remove; i++) {
        const add = adds.nth(i);
        const product = (await add.getAttribute('aria-label') || await add.innerText()).replace(/^Add | to the order$/g, '');
        await add.click();
        const added = selected.getByRole('button', { name: `Remove ${product}`, exact: true });
        if (await added.waitFor({ timeout: 10_000 }).then(() => true, () => false)) {
            remove = added;
        }
    }
    expect(remove, 'One of the first products can be added to an order').not.toBeNull();

    try {
        await page.getByRole('link', { name: 'Continue to Addresses' }).click();
        await expect(page).toHaveURL(/hyva_order_step\/addresses/);
        await expectNative(page);
        const billing = page.getByRole('group', { name: 'Billing Address' });
        await expect(billing.getByRole('textbox', { name: 'First Name', exact: true })).toHaveValue(firstName);
        await expect(billing.getByRole('textbox', { name: 'Last Name', exact: true })).toHaveValue(lastName);
    } finally {
        await page.getByRole('link', { name: 'Products', exact: true }).click();
        await remove.click();
        await expect(remove).toHaveCount(0);
    }
});

// Read-only: the order is reached from its first invoice, so it has at least one document.
test('an order has a tab for each kind of document, each opening its list on the order', async ({ adminPage: page }) => {
    await openFromMenu(page, 'sales/invoice/');
    await expectNative(page);
    const invoice = firstRecord(page, 'Invoices');
    await expect(invoice, 'Invoice at least one order').toBeVisible();
    await invoice.click();
    await expectNative(page);
    await page.getByRole('link', { name: /^Order \S/ }).first().click();
    await expect(page).toHaveURL(/\/sales\/order\/view\/order_id\/\d+\//);
    await expectNative(page);
    const orderUrl = page.url();

    const tabs = page.locator('nav[data-order-tab-row]');
    // On the order the row is a tab list: its panels open in place.
    await expect(tabs).toHaveRole('tablist');
    await expect(tabs.getByRole('tab', { name: 'Information', exact: true })).toHaveAttribute('aria-selected', 'true');
    for (const [tab, kind, hash] of [['Invoices', 'Invoice', 'invoices'], ['Credit memos', 'Credit memo', 'credit-memos'], ['Shipments', 'Shipment', 'shipments']]) {
        const documentTab = tabs.getByRole('tab', { name: new RegExp(`^${tab}\\b`) });
        await expect(documentTab, `${tab}: a panel of the order, also with none`).toHaveAttribute('href', `#${hash}`);
        // The tab counts what its panel lists, and shows no number for none.
        const count = Number((await documentTab.innerText()).replace(/\D+/g, '') || 0);
        await documentTab.click();
        const panel = page.locator(`#${hash}[data-order-panel]`);
        await expect(panel.getByRole('heading', { name: tab, level: 2 })).toBeVisible();
        await expect(panel.getByRole('listitem')).toHaveCount(count);
        await expect(panel.getByRole('link', { name: new RegExp(`^${kind} `) })).toHaveCount(count);
    }

    // An invoice's page shows the same row with Invoices current; Information returns to the order.
    await tabs.getByRole('tab', { name: /^Invoices\b/ }).click();
    await page.locator('#invoices[data-order-panel]').getByRole('link', { name: /^Invoice / }).first().click();
    await expect(page).toHaveURL(/\/order_invoice\/view\/invoice_id\/\d+\//);
    await expectNative(page);
    const row = page.locator('nav[data-order-tab-row]');
    await expect(row.getByRole('link', { name: /^Invoices\b/ })).toHaveAttribute('aria-current', 'page');
    await row.getByRole('link', { name: 'Information', exact: true }).click();
    await expect(page).toHaveURL(orderUrl.replace(/#.*$/, ''));
});
