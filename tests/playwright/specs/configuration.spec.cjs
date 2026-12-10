const { test, expect, openFromMenu, gotoLink, expectNative, expectMessage, uniqueValue } = require('../fixtures.cjs');

const scopeButton = (page) => page.getByRole('button', { name: /^Scope:/ });

async function openGeneral(page) {
    await openFromMenu(page, 'admin/system_config/');
    // The sections list folds its groups; the General section link is there either way.
    const general = page.getByRole('navigation', { name: 'Configuration sections' }).locator('a[href*="/section/general/"]');
    await gotoLink(page, await general.getAttribute('href'));
    await expect(page).toHaveURL(/\/system_config\/edit\/section\/general\//);
    await expect(page.getByRole('heading', { level: 2, name: 'General', exact: true })).toBeVisible();
    await expectNative(page);
}

async function save(page) {
    await page.getByRole('button', { name: 'Save Config', exact: true }).click();
    await expectMessage(page, 'You saved the configuration.');
    await expectNative(page);
}

test.describe.configure({ mode: 'serial' });

test('Stores > Configuration saves a changed value natively and keeps it after a reload', async ({ adminPage: page }) => {
    await openGeneral(page);
    await expect(scopeButton(page)).toHaveAccessibleName('Scope: Default configuration');

    // Store Hours of Operation is shown on the storefront contact details only; an empty value is the default.
    const field = page.getByRole('textbox', { name: 'Store Hours of Operation', exact: true });
    const original = await field.inputValue();
    const changed = uniqueValue('Hours');
    try {
        await field.fill(changed);
        await save(page);
        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect(field).toHaveValue(changed);
    } finally {
        await field.fill(original);
        await save(page);
    }
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(field).toHaveValue(original);
});

test('the scope switcher opens the section for a website, where values are inherited', async ({ adminPage: page }) => {
    await openGeneral(page);
    const field = page.getByRole('textbox', { name: 'Store Hours of Operation', exact: true });
    await expect(field).toBeEditable();

    await scopeButton(page).click();
    const scopes = page.getByRole('dialog', { name: 'Scope' }).getByRole('listbox', { name: 'Scope' });
    const website = scopes.getByRole('option', { name: / Website · / }).first();
    const websiteName = (await website.innerText()).split('\n')[0].replace(/ Website · .*$/, '').trim();
    await website.click();
    await expect(page).toHaveURL(/\/section\/general\/website\/\d+\//);
    await expectNative(page);
    await expect(scopeButton(page)).toHaveAccessibleName(new RegExp('^Scope: ' + websiteName));
    // Nothing is set at the website, so the field follows the default configuration until it is overridden.
    await expect(field).toBeDisabled();
    await expect(page.getByRole('button', { name: /^Store Hours of Operation: Inherited from/ })).toBeVisible();

    await scopeButton(page).click();
    await scopes.getByRole('option', { name: /^Default configuration/ }).click();
    await expect(page).toHaveURL((url) => !/\/(website|store)\/\d+\//.test(url.pathname));
    await expect(scopeButton(page)).toHaveAccessibleName('Scope: Default configuration');
    await expect(field).toBeEditable();
});
