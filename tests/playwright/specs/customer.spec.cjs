const { test, expect, openFromMenu, expectNative, expectMessage, uniqueValue } = require('../fixtures.cjs');

async function save(page) {
    await page.getByRole('region', { name: 'Customer editor controls' }).getByRole('button', { name: 'Save', exact: true }).click();
    await expectMessage(page, 'You saved the customer.');
    await expectNative(page);
}

test('a customer opened from the grid saves a changed field natively', async ({ adminPage: page }) => {
    await openFromMenu(page, 'customer/index/');
    await expectNative(page);
    const customer = page.getByRole('table', { name: 'Customers' }).getByRole('rowheader').getByRole('link').first();
    await expect(customer, 'Seed at least one customer').toBeVisible();
    const name = (await customer.innerText()).trim();
    await customer.click();
    await expect(page).toHaveURL(/\/customer\/index\/edit\/id\/\d+\//);
    await expectNative(page);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(name);

    await page.getByRole('tab', { name: 'Account', exact: true }).click();
    const account = page.getByRole('region', { name: 'Account Information' });
    const email = account.getByRole('textbox', { name: 'Email', exact: true });
    await expect(email).toHaveValue(/@/);
    const emailBefore = await email.inputValue();

    // Tax/VAT Number on the account (not an address) is a plain text attribute with no side effects.
    // It is optional, so "(optional)" after its label is part of its accessible name.
    const field = account.getByRole('textbox', { name: 'Tax/VAT Number (optional)', exact: true });
    const original = await field.inputValue();
    const changed = uniqueValue('VAT');
    try {
        await field.fill(changed);
        await save(page);
        await page.reload({ waitUntil: 'domcontentloaded' });
        await page.getByRole('tab', { name: 'Account', exact: true }).click();
        await expect(field).toHaveValue(changed);
        await expect(email).toHaveValue(emailBefore);
    } finally {
        await page.getByRole('tab', { name: 'Account', exact: true }).click();
        await field.fill(original);
        await save(page);
    }
    await page.reload({ waitUntil: 'domcontentloaded' });
    await page.getByRole('tab', { name: 'Account', exact: true }).click();
    await expect(field).toHaveValue(original);
});
