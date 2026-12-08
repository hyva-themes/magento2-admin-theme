const { test, expect, openFromMenu, expectNative } = require('../fixtures.cjs');

test('an order opened from Sales > Orders shows its customer, items and totals natively', async ({ adminPage: page }) => {
    await openFromMenu(page, 'sales/order/');
    await expectNative(page);
    const order = page.getByRole('table', { name: 'Orders' }).getByRole('rowheader').getByRole('link').first();
    await expect(order, 'Place at least one order').toBeVisible();
    const number = (await order.innerText()).trim();
    await order.click();
    await expect(page).toHaveURL(/\/sales\/order\/view\/order_id\/\d+\//);
    await expectNative(page);

    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Order #' + number);
    const items = page.getByRole('region', { name: 'Items' });
    await expect(items.getByRole('listitem').first()).toBeVisible();
    const totals = page.getByRole('region', { name: 'Order totals' });
    await expect(totals.getByRole('term').filter({ hasText: /^Total$/ })).toBeVisible();
    await expect(totals.getByRole('definition').last()).toHaveText(/\d/);
    const customer = page.getByRole('complementary', { name: 'Order information' }).getByRole('region', { name: 'Customer' });
    await expect(customer.getByRole('heading', { name: 'Customer' })).toBeVisible();
    await expect(customer).toContainText(/\S+@\S+/);
});

// Placing an order is not repeatable on shared sample data (it creates documents, reservations and stock
// changes that cannot be removed), so this stops at the address step, which proves the customer was taken
// over, and then empties the admin quote again.
test('Create Order for an existing customer reaches the native order screen with that customer', async ({ adminPage: page }) => {
    await openFromMenu(page, 'customer/index/');
    await page.getByRole('table', { name: 'Customers' }).getByRole('rowheader').getByRole('link').first().click();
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
    const add = products.getByRole('button', { name: /^Add .+ to the order$/ }).first();
    await expect(add, 'The catalog needs a simple product').toBeVisible();
    const product = (await add.getAttribute('aria-label') || await add.innerText()).replace(/^Add | to the order$/g, '');
    await add.click();
    const selected = page.getByRole('region', { name: 'Selected Products', exact: true });
    const remove = selected.getByRole('button', { name: `Remove ${product}`, exact: true });
    await expect(remove).toBeVisible();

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
