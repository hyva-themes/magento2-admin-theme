const { test, expect, openFromMenu, gotoLink, expectNative, uniqueValue, capturePost } = require('../fixtures.cjs');

const scopeButton = (page) => page.getByRole('button', { name: /^Scope:/ });

async function openGeneral(page) {
    await openFromMenu(page, 'admin/system_config/');
    // The sections list folds its groups; the General section link is there either way.
    const general = page.getByRole('navigation', { name: 'Configuration sections' }).locator('a[href*="/section/general/"]');
    await gotoLink(page, await general.getAttribute('href'));
    await expect(page).toHaveURL(/\/system_config\/edit\/section\/general\//);
    await expect(page.getByRole('heading', { level: 1, name: 'General', exact: true })).toBeVisible();
    await expectNative(page);
}

/** Submits the section and returns what it posted, without letting the save reach Magento (configuration is shared). */
const postedSection = page => capturePost(page, /\/system_config\/save\//,
    () => page.getByRole('button', { name: 'Save Config', exact: true }).click());

test.describe.configure({ mode: 'serial' });

test('Stores > Configuration posts a changed value natively', async ({ adminPage: page }) => {
    await openGeneral(page);
    await expect(scopeButton(page)).toHaveAccessibleName('Scope: Default configuration');

    // Store Hours of Operation is shown on the storefront contact details only; an empty value is the default.
    const field = page.getByRole('textbox', { name: 'Store Hours of Operation', exact: true });
    const changed = uniqueValue('Hours');
    const discard = page.getByRole('link', { name: 'Discard changes', exact: true });
    await expect(discard).toBeHidden();
    await field.fill(changed);
    // The header says so and offers Discard; Save is enabled either way.
    await expect(page.locator('[data-config-header]').getByText('Unsaved changes')).toBeVisible();
    await expect(discard).toBeVisible();
    const posted = await postedSection(page);
    expect(posted.get('groups[store_information][fields][hours][value]')).toBe(changed);
    expect(posted.repeated()).toEqual([]);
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
