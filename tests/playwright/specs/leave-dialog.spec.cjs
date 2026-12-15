const { test, expect, openFromMenu, gotoLink, navigation, expectNative, allowWrites, parseFormBody } = require('../fixtures.cjs');

// Read-only: every save is answered by the test (answerSave()), nothing is stored. The dialog is the shared one
// (ui/leave-dialog.phtml, leave-guard.js); Configuration's own cases are in configuration.spec.cjs.

const leaveDialog = page => page.getByRole('alertdialog', { name: 'Leave with unsaved changes?' });
const choice = (page, name) => leaveDialog(page).getByRole('button', { name, exact: true });
const menuLink = (page, path) => navigation(page).locator(`a[href*="${path}"]`).filter({ visible: true }).first();
const dashboardLink = page => menuLink(page, '/admin/dashboard/');

async function openFirstProduct(page) {
    await openFromMenu(page, 'catalog/product/');
    const href = await page.getByRole('table', { name: 'Products' }).locator('a[href*="/catalog/product/edit/"]').first().getAttribute('href');
    await gotoLink(page, href);
    await expectNative(page);
    return page.url();
}

const productName = page => page.getByRole('region', { name: 'General', exact: true }).getByRole('textbox', { name: 'Product name', exact: true });

async function editProduct(page) {
    const name = productName(page);
    const value = (await name.inputValue()) + ' (leave test)';
    await name.fill(value);
    await expect(page.locator('[data-product-editor][data-dirty]')).toBeAttached();
    return value;
}

/**
 * Answers the next save posted to `pattern` as Magento would, without sending it: `accept` redirects to `landing`
 * (the save held), otherwise `landing` comes back with Magento's error message (the save was refused).
 */
async function answerSave(page, pattern, accept, landing) {
    let posted = null;
    await page.route(pattern, async route => {
        posted = route.request();
        if (accept) {
            await route.fulfill({ status: 302, headers: { location: landing } });
            return;
        }
        const html = (await (await page.request.get(landing)).text()).replace(/<body[^>]*>/, body => body
            + '<div class="messages"><div class="message message-error error"><div data-ui-id="messages-message-error">'
            + 'Something went wrong while saving.</div></div></div>');
        await route.fulfill({ status: 200, contentType: 'text/html; charset=UTF-8', body: html });
    });
    return () => posted;
}

test('a clean page leaves by a link without asking', async ({ adminPage: page }) => {
    await openFirstProduct(page);
    await dashboardLink(page).click();
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
    await expect(leaveDialog(page)).toBeHidden();
});

test('the product page asks: Stay keeps the edit, Discard goes and says so', async ({ adminPage: page }) => {
    const productUrl = await openFirstProduct(page);
    const value = await editProduct(page);

    // A sidebar menu link.
    const link = dashboardLink(page);
    await link.click();
    await expect(leaveDialog(page)).toBeVisible();
    await expect(leaveDialog(page)).toContainText(/Your changes to .+ have not been saved\./);
    await expect(choice(page, 'Save')).toBeVisible();
    await expect(choice(page, 'Stay')).toBeFocused();
    await choice(page, 'Stay').click();
    await expect(leaveDialog(page)).toBeHidden();
    await expect(page).toHaveURL(productUrl);
    await expect(productName(page)).toHaveValue(value);
    await expect(link).toBeFocused();

    // Escape is Stay too.
    await link.click();
    await expect(leaveDialog(page)).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(leaveDialog(page)).toBeHidden();
    await expect(page).toHaveURL(productUrl);

    // A link opened in a new tab never asks.
    const opened = page.context().waitForEvent('page');
    await link.click({ modifiers: [process.platform === 'darwin' ? 'Meta' : 'Control'] });
    (await opened).close();
    await expect(leaveDialog(page)).toBeHidden();
    await expect(page).toHaveURL(productUrl);

    await link.click();
    await choice(page, 'Discard').click();
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
    await expect(page.getByText('Changes discarded', { exact: true })).toBeVisible();
});

test('the product page saves first and goes on only once the save held', async ({ adminPage: page }) => {
    const productUrl = await openFirstProduct(page);
    const save = /\/catalog\/product\/save\//;

    // Refused: the product comes back with Magento's error; the page stays there.
    await editProduct(page);
    let posted = await answerSave(page, save, false, productUrl);
    await dashboardLink(page).click();
    await choice(page, 'Save').click();
    await expect(page.locator('.message-error')).toContainText('Something went wrong while saving.');
    await page.waitForTimeout(1_000);
    await expect(page).toHaveURL(save);
    expect(posted()?.method()).toBe('POST');
    await page.unrouteAll({ behavior: 'wait' });

    // Taken: the product comes back clean, and the page goes on to the link.
    await gotoLink(page, productUrl);
    await editProduct(page);
    posted = await answerSave(page, save, true, productUrl);
    await dashboardLink(page).click();
    await choice(page, 'Save').click();
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
    await expect(page.getByText('Changes saved', { exact: true })).toBeVisible();
    expect(posted()?.method()).toBe('POST');
    await page.unrouteAll({ behavior: 'wait' });
});

test('the product store view switch and Quick Search ask in the dialog', async ({ adminPage: page }) => {
    const productUrl = await openFirstProduct(page);
    await editProduct(page);

    const trigger = page.locator('[data-scope-select="hyva-admin-product-store"] [data-sv-trigger]');
    test.skip(!(await trigger.count()), 'Single store mode: no store view switch');
    await trigger.click();
    const option = page.locator('[data-scope-select="hyva-admin-product-store"] [data-sv-item]:not([aria-selected="true"])').first();
    await option.click();
    await expect(leaveDialog(page)).toBeVisible();
    await choice(page, 'Stay').click();
    await expect(page).toHaveURL(productUrl);
    await expect(page.locator('#hyva-admin-product-store')).toHaveValue(/./);
    expect(await page.locator('#hyva-admin-product-store').evaluate(select => select.selectedOptions[0].defaultSelected)).toBe(true);

    // A Quick Search result is a link, activated with Enter. Quick Search asks with a POST that only reads.
    allowWrites(page, request => /\/hyva_admin_config\/quicksearch\/index\//.test(request.url()));
    await page.getByRole('button', { name: 'Search or jump to' }).first().click();
    const search = page.getByRole('dialog', { name: 'Search or jump to' });
    const input = search.getByRole('combobox', { name: 'Search admin' });
    await input.fill('Dashboard');
    const result = search.locator('a[role="option"]:not([target])').filter({ hasText: /Dashboard/ }).first();
    await expect(result).toBeVisible();
    await result.hover();
    await expect(result).toHaveAttribute('aria-selected', 'true');
    await input.press('Enter');
    await expect(leaveDialog(page)).toBeVisible();
    await choice(page, 'Discard').click();
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
});

test('a new CMS page with a typed title asks, and Discard goes', async ({ adminPage: page }) => {
    await openFromMenu(page, 'cms/page/');
    await gotoLink(page, await page.getByRole('link', { name: 'Add New Page', exact: true }).getAttribute('href'));
    await expectNative(page);
    await page.getByRole('textbox', { name: 'Page Title', exact: true }).first().fill('claude-tmp-leave');
    await expect(page.locator('[data-editor-toolbar][data-dirty]')).toBeAttached();
    await dashboardLink(page).click();
    await expect(leaveDialog(page)).toBeVisible();
    await expect(leaveDialog(page)).toContainText('Your changes have not been saved.');
    await choice(page, 'Discard').click();
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
});

test('a category asks: Stay keeps it, Discard goes', async ({ adminPage: page }) => {
    await page.setViewportSize({ width: 1800, height: 1000 });
    await openFromMenu(page, 'catalog/category/');
    await expectNative(page);
    const url = page.url();
    const name = page.locator('form[data-category-form] [data-product-field-code="name"] input');
    await name.fill((await name.inputValue()) + ' (leave test)');
    await expect(page.locator('[data-editor-toolbar][data-dirty]')).toBeAttached();
    await dashboardLink(page).click();
    await expect(leaveDialog(page)).toBeVisible();
    await expect(choice(page, 'Save')).toBeVisible();
    await choice(page, 'Stay').click();
    await expect(page).toHaveURL(url);
    await dashboardLink(page).click();
    await choice(page, 'Discard').click();
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
});

async function openFirstCustomer(page) {
    await openFromMenu(page, 'customer/index/');
    await gotoLink(page, await page.getByRole('table').first().locator('a[href*="/customer/index/edit/"]').first().getAttribute('href'));
    await expectNative(page);
    return page.url();
}

/** Opens a customer tab and waits for its panel (tabs other than the first load on demand). */
async function openCustomerTab(page, name) {
    const tab = page.getByRole('tab', { name, exact: true });
    await tab.click();
    await expect(tab).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator(`#${await tab.getAttribute('aria-controls')}`)).toBeVisible();
}

const taxVat = page => page.getByRole('region', { name: 'Account Information' })
    .getByRole('textbox', { name: 'Tax/VAT Number (optional)', exact: true });

// Each customer tab is its own form with its own Save, and a form with changes stays on the page in a hidden tab.
test('a customer with unsaved Account changes offers Save only for the Account form, from its own tab', async ({ adminPage: page }) => {
    const customerUrl = await openFirstCustomer(page);
    await openCustomerTab(page, 'Account');
    const value = (await taxVat(page).inputValue()) + '1';
    await taxVat(page).fill(value);
    await expect(page.locator('#hyva-admin-customer-form[data-customer-dirty]')).toBeAttached();

    // Another tab open: its Save would post that tab's form, and the Account form's Save is hidden with its tab.
    await openCustomerTab(page, 'Newsletter');
    await dashboardLink(page).click();
    await expect(leaveDialog(page)).toBeVisible();
    await expect(choice(page, 'Save')).toBeHidden();
    await expect(leaveDialog(page)).toContainText('Save them on the page first, or discard them.');
    await choice(page, 'Stay').click();
    await expect(page).toHaveURL(/\/customer\/index\/edit\//);

    // On the Account tab, Save posts the Account form with the change, and the page goes on once it held.
    await openCustomerTab(page, 'Account');
    const posted = await answerSave(page, /\/customer\/index\/save\//, true, customerUrl);
    await dashboardLink(page).click();
    await expect(choice(page, 'Save')).toBeVisible();
    await choice(page, 'Save').click();
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
    expect(parseFormBody(posted()).find(([name]) => name === 'customer[taxvat]')?.[1]).toBe(value);
    await page.unrouteAll({ behavior: 'wait' });
});

test('a customer with unsaved changes in two tabs offers no Save', async ({ adminPage: page }) => {
    await openFirstCustomer(page);
    await openCustomerTab(page, 'Account');
    await taxVat(page).fill((await taxVat(page).inputValue()) + '1');
    await openCustomerTab(page, 'Newsletter');
    const newsletter = page.locator('#hyva-admin-customer-newsletter-form');
    await newsletter.locator('input[type="checkbox"]:not(:disabled)').first().click();
    await expect(newsletter).toHaveAttribute('data-customer-dirty', '');
    for (const tab of ['Newsletter', 'Account']) {
        await openCustomerTab(page, tab);
        await dashboardLink(page).click();
        await expect(leaveDialog(page)).toBeVisible();
        await expect(choice(page, 'Save')).toBeHidden();
        await expect(leaveDialog(page)).toContainText('Save them on the page first, or discard them.');
        await choice(page, 'Stay').click();
    }
    await dashboardLink(page).click();
    await choice(page, 'Discard').click();
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
});

test('a customer address form offers its own Save, and none once a tab form has changes too', async ({ adminPage: page }) => {
    await openFirstCustomer(page);
    await openCustomerTab(page, 'Addresses');
    await gotoLink(page, await page.getByRole('link', { name: 'Add Address', exact: true }).getAttribute('href'));
    const address = page.locator('form[data-customer-address-form]');
    await expect(address).toBeVisible();
    await address.locator('input[type="text"]:not(:disabled)').first().fill('claude-tmp-leave');
    await expect(address).toHaveAttribute('data-dirty', '');
    await dashboardLink(page).click();
    await expect(choice(page, 'Save')).toBeVisible();
    await choice(page, 'Stay').click();

    await openCustomerTab(page, 'Account');
    await taxVat(page).fill((await taxVat(page).inputValue()) + '1');
    await dashboardLink(page).click();
    await expect(leaveDialog(page)).toBeVisible();
    await expect(choice(page, 'Save')).toBeHidden();
    await choice(page, 'Discard').click();
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
});

test('a customer asks, and Save goes on once the save held', async ({ adminPage: page }) => {
    await openFromMenu(page, 'customer/index/');
    await gotoLink(page, await page.getByRole('table').first().locator('a[href*="/customer/index/edit/"]').first().getAttribute('href'));
    await expectNative(page);
    const customerUrl = page.url();
    await page.getByRole('tab', { name: 'Account', exact: true }).click();
    const field = page.getByRole('region', { name: 'Account Information' }).getByRole('textbox', { name: 'Tax/VAT Number (optional)', exact: true });
    await field.fill((await field.inputValue()) + '1');
    await expect(page.locator('[data-editor-toolbar][data-dirty]')).toBeAttached();
    const posted = await answerSave(page, /\/customer\/index\/save\//, true, customerUrl);
    await dashboardLink(page).click();
    await expect(leaveDialog(page)).toBeVisible();
    await choice(page, 'Save').click();
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
    expect(posted()?.method()).toBe('POST');
    await page.unrouteAll({ behavior: 'wait' });
});

test('a legacy form (a customer group) asks, and Discard goes', async ({ adminPage: page }) => {
    await openFromMenu(page, 'customer/group/');
    // Not NOT LOGGED IN (id 0), whose name is locked.
    await gotoLink(page, await page.locator('a[href*="/customer/group/edit/"]:not([href*="/id/0/"])').first().getAttribute('href'));
    await expectNative(page);
    const code = page.getByRole('textbox', { name: /^Group Name/ });
    await code.fill((await code.inputValue()) + ' x');
    await expect(page.locator('[data-editor-toolbar][data-dirty], [data-leave-guard][data-dirty]').first()).toBeAttached();
    await dashboardLink(page).click();
    await expect(leaveDialog(page)).toBeVisible();
    await choice(page, 'Discard').click();
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
});
