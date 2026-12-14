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
    // A setting kept at the default is shown read-only, never as a control, and leads to where it can be changed.
    const locked = page.locator('[data-config-locked-row]');
    await expect(locked.filter({ hasText: 'European Union Countries' })).toHaveCount(1);
    await expect(locked.locator('input, select, textarea, button')).toHaveCount(0);
    await expect(locked.getByRole('link', { name: /^European Union Countries: set in Default configuration/ }))
        .toHaveAttribute('href', /\/section\/general\/(?!.*\/(website|store)\/).*#general_country_eu_countries$/);

    await scopeButton(page).click();
    await scopes.getByRole('option', { name: /^Default configuration/ }).click();
    await expect(page).toHaveURL((url) => !/\/(website|store)\/\d+\//.test(url.pathname));
    await expect(scopeButton(page)).toHaveAccessibleName('Scope: Default configuration');
    await expect(field).toBeEditable();
});

test('"On this page" beside a wide section opens a closed group from its link', async ({ adminPage: page }) => {
    await page.setViewportSize({ width: 1920, height: 1100 });
    await openFromMenu(page, 'admin/system_config/');
    const catalog = page.getByRole('navigation', { name: 'Configuration sections' }).locator('a[href*="/section/catalog/"]').first();
    await gotoLink(page, await catalog.getAttribute('href'));
    await expectNative(page);

    const index = page.getByRole('navigation', { name: 'On this page' });
    await expect(index).toBeVisible();
    const link = index.getByRole('link', { name: 'Price', exact: true });
    const group = page.locator('details#catalog_price');
    // Closed in this page only; the group's remembered state is not changed.
    await group.evaluate((details) => { details.open = false; });
    await link.click();
    await expect(group).toHaveJSProperty('open', true);
    await expect(group).toBeInViewport();
    await expect(link).toHaveAttribute('aria-current', 'location');
});
