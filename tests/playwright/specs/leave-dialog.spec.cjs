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

/** Magento's session messages as the shell prints them under the page title. */
const pageMessages = messages => '<div class="ha-notices ha-page-messages"><div id="messages"><div class="messages">'
    + messages.map(([type, text]) => `<div class="message message-${type} ${type}"><div data-ui-id="messages-message-${type}">${text}</div></div>`).join('')
    + '</div></div></div>';

/**
 * Answers the next save posted to `pattern` as Magento would, without sending it: `accept` redirects to `landing`
 * (the save held), otherwise `landing` comes back with Magento's error message (the save was refused). With
 * `messages`, `landing` comes back with those messages instead (a save that held with a warning).
 */
async function answerSave(page, pattern, accept, landing, messages = null) {
    let posted = null;
    await page.route(pattern, async route => {
        posted = route.request();
        if (accept && !messages) {
            await route.fulfill({ status: 302, headers: { location: landing } });
            return;
        }
        const html = (await (await page.request.get(landing)).text()).replace(/<body[^>]*>/, body => body
            + pageMessages(messages ?? [['error', 'Something went wrong while saving.']]));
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

test('a save that held with a warning stays to show it; standing notices do not keep it', async ({ adminPage: page }) => {
    const productUrl = await openFirstProduct(page);
    const save = /\/catalog\/product\/save\//;

    // Held, with a success message only: the page goes on, with that message as its toast. The attention panel's
    // standing warnings (the demo store notice on this site) are on that page too and do not keep it.
    await editProduct(page);
    await answerSave(page, save, true, productUrl, [['success', 'You saved the product.']]);
    await dashboardLink(page).click();
    await choice(page, 'Save').click();
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
    await expect(page.getByRole('region', { name: 'Notifications' }).getByText('You saved the product.', { exact: true })).toBeVisible();
    await page.unrouteAll({ behavior: 'wait' });

    // Held, with a warning beside it: the page stays where the save landed, showing both.
    await gotoLink(page, productUrl);
    await editProduct(page);
    await answerSave(page, save, true, productUrl, [['success', 'You saved the product.'], ['warning', 'Leave test warning.']]);
    await dashboardLink(page).click();
    await choice(page, 'Save').click();
    await expect(page.locator('.ha-page-messages .message-warning')).toContainText('Leave test warning.');
    await page.waitForTimeout(1_000);
    await expect(page).toHaveURL(save);
    await page.unrouteAll({ behavior: 'wait' });
});

test('the attribute set switch of a new product offers no Save', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/product/');
    await gotoLink(page, await page.locator('a[href*="/catalog/product/new/"]').first().getAttribute('href'));
    await expectNative(page);
    const set = page.locator('select[data-product-context]').filter({ has: page.locator('option[value*="/set/"]') }).first();
    test.skip(!(await set.count()), 'No attribute set switch on a new product');
    const other = await set.evaluate(select => [...select.options].find(option => !option.selected && option.value)?.value ?? '');
    test.skip(!other, 'Only one attribute set');
    const initial = await set.inputValue();
    await productName(page).fill('claude-tmp-leave');
    await expect(page.locator('[data-product-editor][data-dirty]')).toBeAttached();

    await set.evaluate((select, value) => {
        select.value = value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }, other);
    await expect(leaveDialog(page)).toBeVisible();
    // Saving would create the product in the old set and then open a blank form: only Discard and Stay.
    await expect(choice(page, 'Save')).toBeHidden();
    await expect(leaveDialog(page)).toContainText('Your changes have not been saved.');
    await expect(leaveDialog(page)).not.toContainText('Save them on the page first');
    await choice(page, 'Stay').click();
    await expect(set).toHaveValue(initial);
    await expect(page).toHaveURL(/\/catalog\/product\/new\//);
});

test('Discard on a page showing the draft of a refused save drops the draft', async ({ adminPage: page }) => {
    // A new search term with the query of an existing one: Magento refuses it ("identical search term query"), and
    // the form comes back with the refused values as a draft. Nothing is stored.
    await openFromMenu(page, 'search/term/');
    const existing = page.locator('a[href*="/search/term/edit/id/"]').first();
    test.skip(!(await existing.count()), 'No search term to copy');
    await gotoLink(page, await existing.getAttribute('href'));
    await expectNative(page);
    const query = page.locator('form[data-legacy-form] [name="query_text"]');
    const store = page.locator('form[data-legacy-form] [name="store_id"]');
    const queryText = await query.inputValue();
    const storeId = await store.count() ? await store.inputValue() : null;
    const newUrl = await page.locator('a[href*="/search/term/new/"], a[href*="/search/term/index/"]').evaluateAll(links => links
        .map(link => link.href).find(href => href.includes('/search/term/new/')) ?? null);
    await openFromMenu(page, 'search/term/');
    await gotoLink(page, newUrl ?? await page.getByRole('link', { name: /Add New Search Term/ }).first().getAttribute('href'));
    await expectNative(page);
    await query.fill(queryText);
    if (storeId !== null && await store.isEditable()) await store.selectOption(storeId);

    allowWrites(page, request => /\/search\/term\/save\//.test(request.url())
        && parseFormBody(request).find(([name]) => name === 'query_text')?.[1] === queryText);
    await page.locator('[data-legacy-save]').first().click();
    await expect(page.locator('.ha-page-messages .message-error')).toBeVisible();
    const toolbar = page.locator('[data-editor-toolbar][data-dirty][data-leave-discard]');
    await expect(toolbar).toBeAttached();
    const draftUrl = page.url();
    const discardUrl = new URL(await toolbar.getAttribute('data-leave-discard'), draftUrl).href;
    await expect(query).toHaveValue(queryText);

    const dropped = page.waitForRequest(request => request.method() === 'GET' && request.url() === discardUrl);
    await dashboardLink(page).click();
    await expect(leaveDialog(page)).toBeVisible();
    await choice(page, 'Discard').click();
    await dropped;
    await expect(page).toHaveURL(/\/admin\/dashboard\//);
    await expect(page.getByText('Changes discarded', { exact: true })).toBeVisible();

    // The form's own address shows no draft any more.
    await gotoLink(page, draftUrl);
    await expectNative(page);
    await expect(page.locator('[data-editor-toolbar][data-dirty]')).toHaveCount(0);
    await expect(page.locator('[data-leave-discard]')).toHaveCount(0);
    await expect(query).not.toHaveValue(queryText);
});

test('the Configuration scope switch asks in the shared dialog: Stay keeps the scope, Discard goes and names it', async ({ adminPage: page }) => {
    await openFromMenu(page, 'admin/system_config/');
    const general = page.getByRole('complementary', { name: 'Configuration', exact: true }).locator('a[href*="/section/general/"]');
    await gotoLink(page, await general.getAttribute('href'));
    await expectNative(page);
    const url = page.url();
    const field = page.getByRole('textbox', { name: 'Store Hours of Operation', exact: true });
    await field.fill('claude-tmp-leave');
    const scope = page.getByRole('button', { name: /^Scope:/ });
    await expect(scope).toHaveAccessibleName('Scope: Default configuration');
    const scopes = page.getByRole('dialog', { name: 'Scope' }).getByRole('listbox', { name: 'Scope' });

    await scope.click();
    await scopes.getByRole('option', { name: / Website · / }).first().click();
    await expect(leaveDialog(page)).toBeVisible();
    await expect(leaveDialog(page)).toContainText('Your changes to General have not been saved.');
    await choice(page, 'Stay').click();
    await expect(leaveDialog(page)).toBeHidden();
    await expect(page).toHaveURL(url);
    await expect(scope).toHaveAccessibleName('Scope: Default configuration');
    await expect(page.locator('[data-config-scope-select]')).toHaveValue(
        await page.locator('[data-config-scope-select]').evaluate(select => [...select.options].find(option => option.defaultSelected)?.value ?? ''));
    await expect(field).toHaveValue('claude-tmp-leave');

    await scope.click();
    const website = scopes.getByRole('option', { name: / Website · / }).first();
    const websiteName = (await website.innerText()).split('\n')[0].replace(/ Website · .*$/, '').trim();
    await website.click();
    await choice(page, 'Discard').click();
    await expect(page).toHaveURL(/\/section\/general\/website\/\d+\//);
    await expect(page.getByText(`${websiteName} · Settings set higher up are locked here.`, { exact: true })).toBeVisible();
});

test('a link with its own question asks to leave once that is accepted', async ({ adminPage: page }) => {
    // No editor on this site has a confirmSetLocation() button ("Run Now"), so the toolbar's link is added here the
    // way form/toolbar/actions.phtml prints it, with confirm-link.js, which discovered forms load for it.
    await openFromMenu(page, 'customer/group/');
    await gotoLink(page, await page.locator('a[href*="/customer/group/edit/"]:not([href*="/id/0/"])').first().getAttribute('href'));
    await expectNative(page);
    const editUrl = page.url();
    const code = page.getByRole('textbox', { name: /^Group Name/ });
    await code.fill((await code.inputValue()) + ' x');
    if (!(await page.locator('script[src*="/confirm-link.js"]').count())) {
        const guard = await page.locator('script[src*="/leave-guard.js"]').getAttribute('src');
        await page.addScriptTag({ url: new URL(guard.replace('/leave-guard.js', '/confirm-link.js'), editUrl).href });
    }
    const dashboard = await dashboardLink(page).getAttribute('href');
    await page.locator('[data-editor-toolbar]').first().evaluate((toolbar, href) => {
        const link = document.createElement('a');
        link.href = href;
        link.textContent = 'Run Now';
        link.dataset.adminConfirm = 'Run it now?';
        link.dataset.testConfirm = '';
        toolbar.append(link);
    }, dashboard);
    const run = page.locator('[data-test-confirm]');

    page.once('dialog', dialog => dialog.dismiss());
    await run.click();
    await expect(leaveDialog(page)).toBeHidden();
    await expect(page).toHaveURL(editUrl);

    page.once('dialog', dialog => dialog.accept());
    await run.click();
    await expect(leaveDialog(page)).toBeVisible();
    await choice(page, 'Stay').click();
    await expect(page).toHaveURL(editUrl);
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
