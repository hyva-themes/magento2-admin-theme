const { test, expect, openFromMenu, expectNative, expectMessage, uniqueValue, throwawayName, allowWrites, throwawayPost } = require('../fixtures.cjs');

// The save is a form submission that returns to the same edit URL, where the previous save's message may still
// show: wait for the new page's load before reading the message, so a reload never cuts the save's redirect short.
async function save(page) {
    const button = page.getByRole('region', { name: 'Customer editor controls' }).getByRole('button', { name: 'Save', exact: true });
    const reloaded = page.waitForEvent('load');
    await button.click();
    await reloaded;
    await expectMessage(page, 'You saved the customer.');
    await expectNative(page);
}

test('a customer saves a changed field natively', async ({ adminPage: page }) => {
    // A throwaway customer, created through Add New Customer and deleted at the end: the suite never saves sample
    // customers.
    allowWrites(page, throwawayPost(/\/customer\/index\/save\//, 'customer[email]'));
    await openFromMenu(page, 'customer/index/');
    await expectNative(page);
    await page.getByRole('link', { name: 'Add New Customer', exact: true }).click();
    await expect(page).toHaveURL(/\/customer\/index\/new\//);
    const address = `${throwawayName('customer')}@example.test`;
    await page.getByRole('textbox', { name: 'First Name', exact: true }).fill('Claude');
    await page.getByRole('textbox', { name: 'Last Name', exact: true }).fill('Throwaway');
    await page.getByRole('textbox', { name: 'Email', exact: true }).fill(address);
    await page.getByRole('button', { name: 'Save and Continue Edit', exact: true }).click();
    await expectMessage(page, 'You saved the customer.');
    await expect(page).toHaveURL(/\/customer\/index\/edit\/id\/\d+\//);
    allowWrites(page, new RegExp(`/customer/index/delete/id/${/\/id\/(\d+)\//.exec(page.url())[1]}/`));
    await expectNative(page);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Claude Throwaway');

    await page.getByRole('tab', { name: 'Account', exact: true }).click();
    const account = page.getByRole('region', { name: 'Account Information' });
    const email = account.getByRole('textbox', { name: 'Email', exact: true });
    await expect(email).toHaveValue(/@/);
    const emailBefore = await email.inputValue();

    // Tax/VAT Number on the account (not an address) is a plain text attribute with no side effects.
    // It is optional, so "(optional)" after its label is part of its accessible name.
    const field = account.getByRole('textbox', { name: 'Tax/VAT Number (optional)', exact: true });
    const changed = uniqueValue('VAT');
    try {
        await field.fill(changed);
        await save(page);
        await page.waitForLoadState('load');
        await page.reload({ waitUntil: 'domcontentloaded' });
        await page.getByRole('tab', { name: 'Account', exact: true }).click();
        await expect(field).toHaveValue(changed);
        await expect(email).toHaveValue(emailBefore);
    } finally {
        const controls = page.getByRole('region', { name: 'Customer editor controls' });
        await controls.getByRole('button', { name: 'Actions' }).click();
        await controls.getByRole('button', { name: 'Delete Customer' }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: /^(Delete|OK)/ }).click();
        await expectMessage(page, 'You deleted the customer.');
    }
});

const EMAIL_TAKEN = 'A customer with the same email address already exists in an associated website.';

async function createThrowawayCustomer(page, firstName) {
    await openFromMenu(page, 'customer/index/');
    await page.getByRole('link', { name: 'Add New Customer', exact: true }).click();
    const email = `${throwawayName('customer')}@example.test`;
    await page.getByRole('textbox', { name: 'First Name', exact: true }).fill(firstName);
    await page.getByRole('textbox', { name: 'Last Name', exact: true }).fill('Throwaway');
    await page.getByRole('textbox', { name: 'Email', exact: true }).fill(email);
    await page.getByRole('button', { name: 'Save and Continue Edit', exact: true }).click();
    await expectMessage(page, 'You saved the customer.');
    await expect(page).toHaveURL(/\/customer\/index\/edit\/id\/\d+\//);
    allowWrites(page, new RegExp(`/customer/index/delete/id/${/\/id\/(\d+)\//.exec(page.url())[1]}/`));
    return { email, url: page.url() };
}

async function deleteOpenCustomer(page) {
    const controls = page.getByRole('region', { name: 'Customer editor controls' });
    await controls.getByRole('button', { name: 'Actions' }).click();
    await controls.getByRole('button', { name: 'Delete Customer' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: /^(Delete|OK)/ }).click();
    await expectMessage(page, 'You deleted the customer.');
}

test('a customer save Magento rejects comes back natively with the entered values, saved or created', async ({ adminPage: page }) => {
    // Two throwaway customers: saving the second with the first one's email makes Magento reject the save.
    allowWrites(page, throwawayPost(/\/customer\/index\/save\//, 'customer[email]'));
    const first = await createThrowawayCustomer(page, 'Alpha');
    const second = await createThrowawayCustomer(page, 'Beta');
    const account = page.getByRole('region', { name: 'Account Information' });
    const firstName = account.getByRole('textbox', { name: 'First Name', exact: true });
    const email = account.getByRole('textbox', { name: 'Email', exact: true });
    const taxvat = account.getByRole('textbox', { name: 'Tax/VAT Number (optional)', exact: true });
    const controls = page.getByRole('region', { name: 'Customer editor controls' });
    const unsaved = page.getByRole('status').filter({ hasText: 'Unsaved changes' });
    const vat = uniqueValue('VAT');

    try {
        await page.getByRole('tab', { name: 'Account', exact: true }).click();
        await firstName.fill('Beta edited');
        await taxvat.fill(vat);
        await email.fill(first.email);
        let reloaded = page.waitForEvent('load');
        await controls.getByRole('button', { name: 'Save', exact: true }).click();
        await reloaded;

        // Magento's error on the Hyvä editor, every entered value still there, nothing saved (the heading shows
        // the stored name) and the page marked as changed.
        await expect(page.getByRole('main').getByText(EMAIL_TAKEN).first()).toBeVisible();
        await expectNative(page);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Beta Throwaway');
        await expect(firstName).toHaveValue('Beta edited');
        await expect(taxvat).toHaveValue(vat);
        await expect(email).toHaveValue(first.email);
        await expect(unsaved).toBeAttached();

        // With its own email back, the same edits save.
        await email.fill(second.email);
        await save(page);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Beta edited Throwaway');
        await page.getByRole('tab', { name: 'Account', exact: true }).click();
        await expect(taxvat).toHaveValue(vat);
        await expect(email).toHaveValue(second.email);

        // A new customer with a taken email comes back as the native new-customer form with its values.
        await openFromMenu(page, 'customer/index/');
        await page.getByRole('link', { name: 'Add New Customer', exact: true }).click();
        await page.getByRole('textbox', { name: 'First Name', exact: true }).fill('Gamma');
        await page.getByRole('textbox', { name: 'Last Name', exact: true }).fill('Throwaway');
        await page.getByRole('textbox', { name: 'Tax/VAT Number (optional)', exact: true }).fill(vat);
        await page.getByRole('textbox', { name: 'Email', exact: true }).fill(first.email);
        reloaded = page.waitForEvent('load');
        await page.getByRole('button', { name: 'Save and Continue Edit', exact: true }).click();
        await reloaded;
        await expect(page.getByRole('main').getByText(EMAIL_TAKEN).first()).toBeVisible();
        await expectNative(page);
        await expect(page).toHaveURL(/\/customer\/index\/new\//);
        await expect(page.getByRole('textbox', { name: 'First Name', exact: true })).toHaveValue('Gamma');
        await expect(page.getByRole('textbox', { name: 'Last Name', exact: true })).toHaveValue('Throwaway');
        await expect(page.getByRole('textbox', { name: 'Tax/VAT Number (optional)', exact: true })).toHaveValue(vat);
        await expect(page.getByRole('textbox', { name: 'Email', exact: true })).toHaveValue(first.email);
        await expect(unsaved).toBeAttached();
    } finally {
        // The leave guard may ask about the unsaved new customer: leaving discards it.
        page.on('dialog', dialog => dialog.accept());
        await page.goto(second.url, { waitUntil: 'domcontentloaded' });
        await deleteOpenCustomer(page);
        await page.goto(first.url, { waitUntil: 'domcontentloaded' });
        await deleteOpenCustomer(page);
    }
});
