const { test, expect, openFromMenu, gotoLink, expectNative, uniqueValue, capturePost } = require('../fixtures.cjs');

const scopeButton = (page) => page.getByRole('button', { name: /^Scope:/ });
const configurationTree = (page) => page.getByRole('complementary', { name: 'Configuration', exact: true });
const saveButton = (page) => page.getByRole('button', { name: 'Save', exact: true });

async function openGeneral(page) {
    await openFromMenu(page, 'admin/system_config/');
    // The Tree panel lists every section, in an open tab or not; the General section link is there either way.
    const general = configurationTree(page).locator('a[href*="/section/general/"]');
    await gotoLink(page, await general.getAttribute('href'));
    await expect(page).toHaveURL(/\/system_config\/edit\/section\/general\//);
    await expect(page.getByRole('heading', { level: 1, name: 'General', exact: true })).toBeVisible();
    await expectNative(page);
}

/** Submits the section and returns what it posted, without letting the save reach Magento (configuration is shared). */
const postedSection = page => capturePost(page, /\/system_config\/save\//,
    () => saveButton(page).click());

test.describe.configure({ mode: 'serial' });

test('Stores > Configuration posts a changed value natively', async ({ adminPage: page }) => {
    await openGeneral(page);
    await expect(scopeButton(page)).toHaveAccessibleName('Scope: Default configuration');

    // Store Hours of Operation is shown on the storefront contact details only; an empty value is the default.
    const field = page.getByRole('textbox', { name: 'Store Hours of Operation', exact: true });
    const changed = uniqueValue('Hours');
    // In the header's actions, or in the slim bar once the header has scrolled away.
    const discard = page.getByRole('link', { name: 'Discard', exact: true });
    await expect(discard).toBeHidden();
    // Nothing to save yet: Save says so (aria-disabled), and stays focusable.
    await expect(saveButton(page)).toHaveAttribute('aria-disabled', 'true');
    await field.fill(changed);
    // The header says so and offers Discard; Save is enabled.
    await expect(page.locator('[data-config-header]').getByText('Unsaved changes')).toBeVisible();
    await expect(discard).toBeVisible();
    await expect(saveButton(page)).not.toHaveAttribute('aria-disabled');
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
    const websiteUrl = page.url();
    await expect(scopeButton(page)).toHaveAccessibleName(new RegExp('^Scope: ' + websiteName));
    // Nothing is set at the website, so the field follows the default configuration; it stays open for editing.
    await expect(field).toBeEditable();
    const aside = page.getByRole('button', { name: /^Store Hours of Operation: Inherited from/ });
    await expect(aside).toBeVisible();
    // A setting kept at the default stays in place, disabled and never posted, with a lock Aside that goes there.
    const locked = page.locator('[data-config-locked-row]').filter({ hasText: 'European Union Countries' });
    await expect(locked).toHaveCount(1);
    await expect(locked.locator('input, select, textarea')).toBeDisabled();
    await expect(locked.locator('[name]')).toHaveCount(0);
    await expect(locked.getByRole('link', { name: /^European Union Countries is set at Global level/ }))
        .toHaveAttribute('href', /\/section\/general\/(?!.*\/(website|store)\/).*#general_country_eu_countries$/);

    // Changing the inherited value makes it the website's own: the value is posted, the inherit flag is not.
    const changed = uniqueValue('Hours');
    await field.fill(changed);
    await expect(page.getByRole('button', { name: /^Store Hours of Operation: Overridden/ })).toBeVisible();
    const posted = await postedSection(page);
    expect(posted.get('groups[store_information][fields][hours][value]')).toBe(changed);
    expect(posted.get('groups[store_information][fields][hours][inherit]')).toBeUndefined();
    // The intercepted save leaves the tab on an error page: open the section again (a GET, nothing re-sent).
    await page.goto(websiteUrl);

    await scopeButton(page).click();
    await scopes.getByRole('option', { name: /^Default configuration/ }).click();
    await expect(page).toHaveURL((url) => !/\/(website|store)\/\d+\//.test(url.pathname));
    await expect(scopeButton(page)).toHaveAccessibleName('Scope: Default configuration');
    await expect(field).toBeEditable();
});

test('"On this page" beside a wide section goes to an open group', async ({ adminPage: page }) => {
    await page.setViewportSize({ width: 1920, height: 1100 });
    await openFromMenu(page, 'admin/system_config/');
    const catalog = configurationTree(page).locator('a[href*="/section/catalog/"]').first();
    await gotoLink(page, await catalog.getAttribute('href'));
    await expectNative(page);

    const index = page.getByRole('navigation', { name: 'On this page' });
    await expect(index).toBeVisible();
    const link = index.getByRole('link', { name: 'Price', exact: true });
    // A section's groups are open Section frames (titled, never folded) in a section of ten or fewer.
    const group = page.locator('section#catalog_price[data-config-group][data-config-level="0"]');
    await expect(group).toHaveAttribute('data-config-label', 'Price');
    await link.click();
    await expect(group).toBeInViewport();
    await expect(link).toHaveAttribute('aria-current', 'location');
});

test('leaving with unsaved changes asks: Stay keeps the page, Discard goes', async ({ adminPage: page }) => {
    await openGeneral(page);
    const field = page.getByRole('textbox', { name: 'Store Hours of Operation', exact: true });
    await field.fill(uniqueValue('Hours'));
    const web = configurationTree(page).getByRole('treeitem', { name: 'Web', exact: true });
    const dialog = page.getByRole('alertdialog', { name: 'Leave with unsaved changes?' });
    await web.click();
    await expect(dialog).toBeVisible();
    await dialog.getByRole('button', { name: 'Stay', exact: true }).click();
    await expect(dialog).toBeHidden();
    await expect(page).toHaveURL(/\/section\/general\//);
    await expect(field).not.toHaveValue('');

    await web.click();
    await dialog.getByRole('button', { name: 'Discard', exact: true }).click();
    await expect(page).toHaveURL(/\/section\/web\//);
    await expect(page.getByRole('heading', { level: 1, name: 'Web', exact: true })).toBeVisible();
});

/**
 * Answers the section's save as Magento would, without sending it: `accept` redirects back to the section (the save
 * held), otherwise the section comes back with Magento's error message (the save was refused).
 */
async function answerSave(page, accept) {
    const sectionUrl = page.url();
    let posted = null;
    await page.route(/\/system_config\/save\//, async route => {
        posted = route.request();
        if (accept) {
            await route.fulfill({ status: 302, headers: { location: sectionUrl } });
            return;
        }
        const html = (await (await page.request.get(sectionUrl)).text()).replace('<div id="anchor-content">',
            '<div class="ha-notices ha-page-messages"><div id="messages"><div class="messages"><div class="message message-error error">'
            + '<div data-ui-id="messages-message-error">Something went wrong while saving this configuration.</div>'
            + '</div></div></div></div><div id="anchor-content">');
        await route.fulfill({ status: 200, contentType: 'text/html; charset=UTF-8', body: html });
    });
    return () => posted;
}

test('leaving with unsaved changes and Save goes on only once Magento took the save', async ({ adminPage: page }) => {
    const leaveBySaving = async () => {
        const field = page.getByRole('textbox', { name: 'Store Hours of Operation', exact: true });
        await field.fill(uniqueValue('Hours'));
        await configurationTree(page).getByRole('treeitem', { name: 'Web', exact: true }).click();
        const dialog = page.getByRole('alertdialog', { name: 'Leave with unsaved changes?' });
        await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    };

    // Refused: the section stays, with Magento's error; nothing goes on to Web.
    await openGeneral(page);
    let posted = await answerSave(page, false);
    await leaveBySaving();
    await expect(page.locator('.message-error')).toContainText('Something went wrong while saving this configuration.');
    await expect(page.getByRole('heading', { level: 1, name: 'General', exact: true })).toBeVisible();
    await page.waitForTimeout(1_000);
    await expect(page.getByRole('heading', { level: 1, name: 'General', exact: true })).toBeVisible();
    expect(posted()?.method()).toBe('POST');
    await page.unrouteAll({ behavior: 'wait' });

    // Taken: the section comes back without errors, and the page goes on to where the admin was going.
    await openGeneral(page);
    posted = await answerSave(page, true);
    await leaveBySaving();
    await expect(page).toHaveURL(/\/section\/web\//);
    await expect(page.getByRole('heading', { level: 1, name: 'Web', exact: true })).toBeVisible();
    expect(posted()?.method()).toBe('POST');
    await page.unrouteAll({ behavior: 'wait' });
});

test('the Tree panel and its search work from the keyboard', async ({ adminPage: page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await openGeneral(page);
    const tree = configurationTree(page);
    const current = tree.getByRole('treeitem', { name: 'General', exact: true }).and(page.locator('[aria-current="page"]'));
    await current.focus();
    await page.keyboard.press('Home');
    await expect(tree.getByRole('treeitem', { name: 'General', exact: true }).first()).toBeFocused();

    const search = tree.getByRole('searchbox', { name: 'Find a setting' });
    await search.fill('timezone');
    const result = tree.getByRole('tree', { name: 'Settings found' }).getByRole('treeitem').first();
    await expect(result).toContainText('Timezone');
    await expect(result.locator('b')).toHaveText(/timezone/i);
    await search.press('Escape');
    await expect(search).toHaveValue('');
});

// A field array with <attribute type="hyva_admin_sortable">1</attribute>. No stock Magento field declares it, so this
// runs only with HYVA_SORTABLE_ROWS_SECTION, the id of a section that has one with at least two saved rows (at the
// default scope, so the field is not locked).
const SORTABLE_SECTION = process.env.HYVA_SORTABLE_ROWS_SECTION;

test('reorderable field array rows: a row moved from the keyboard posts first, and an added row gets a grip', async ({ adminPage: page }) => {
    test.skip(!SORTABLE_SECTION, 'Set HYVA_SORTABLE_ROWS_SECTION to a section with a hyva_admin_sortable field array');
    await openFromMenu(page, 'admin/system_config/');
    const link = configurationTree(page).locator(`a[href*="/section/${SORTABLE_SECTION}/"]`).first();
    await gotoLink(page, new URL(await link.getAttribute('href'), page.url()).href);
    await expectNative(page);

    const widget = page.locator('[data-config-rows]').filter({ has: page.locator('[data-sortable-list]') }).first();
    const list = widget.locator(':scope > [data-config-row-list]');
    // Each row's Magento row id, read from its first posted name, in page order.
    const rowIds = () => list.locator(':scope > [data-config-row]').evaluateAll(rows => rows.map(row =>
        /\[([^\][]+)\]\[[^\][]+\]$/.exec(row.querySelector('[name]').name)[1]));
    const before = await rowIds();
    expect(before.length, 'The field needs at least two saved rows').toBeGreaterThan(1);
    const names = await widget.locator('[name]').evaluateAll(controls => controls.map(control => control.name).sort());

    const grip = list.locator(':scope > [data-config-row]').first().locator('[data-sortable-handle]');
    await expect(grip).toBeEnabled();
    await expect(grip).toHaveAccessibleName(/position 1$/);
    await grip.focus();
    await page.keyboard.press('Space');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Space');
    await expect.poll(rowIds).toEqual([before[1], before[0], ...before.slice(2)]);
    await expect(grip).toBeFocused();
    await expect(grip).toHaveAccessibleName(/position 2$/);
    // A move is an edit: the header offers to save it.
    await expect(page.locator('[data-config-header]').getByText('Unsaved changes')).toBeVisible();

    await widget.locator('[data-config-row-action="add"]').click();
    const added = list.locator(':scope > [data-config-row]').last().locator('[data-sortable-handle]');
    await expect(added).toBeEnabled();
    await expect(added).toHaveAccessibleName(new RegExp(`position ${before.length + 1}$`));
    await list.locator(':scope > [data-config-row]').last().getByRole('button', { name: 'Remove', exact: true }).click();

    const field = (await widget.locator('input[name$="[__empty]"]').getAttribute('name')).slice(0, -'[__empty]'.length);
    const posted = await postedSection(page);
    const postedIds = [...new Set(posted.names(field + '[').map(name => name.slice(field.length + 1).split(']')[0]))]
        .filter(id => id !== '__empty');
    expect(postedIds).toEqual([before[1], before[0], ...before.slice(2)]);
    expect(posted.names(field).sort(), 'Reordering posts no new names').toEqual(names);
    expect(posted.repeated()).toEqual([]);
});
