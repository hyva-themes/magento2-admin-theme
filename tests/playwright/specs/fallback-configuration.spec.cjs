const { test, expect, openFromMenu, gotoLink, fallbackReport } = require('../fixtures.cjs');

// Stores > Configuration > Mage-OS > AI Configuration (Mage-OS AI Base) lists its configured AI services
// through a custom field renderer with its own markup and posted rows. The translation layer only renders
// standard fields and declared renderers, so this section is embedded as Magento's original form inside the
// Hyvä configuration page, and Magento's own save handles it.
const SECTION = 'mageos_ai';
const FIELD = 'groups[usage][fields][retention_days][value]';

test('AI Configuration shows Magento\'s original section and saves through it', async ({ adminPage: page }) => {
    await openFromMenu(page, 'admin/system_config/');
    const link = page.getByRole('navigation', { name: 'Configuration sections' }).locator(`a[href*="/section/${SECTION}/"]`);
    test.skip(!(await link.count()), 'Needs the Mage-OS AI Base module (Stores > Configuration > Mage-OS > AI Configuration).');
    await gotoLink(page, await link.getAttribute('href'));

    const report = await fallbackReport(page);
    expect(report, 'Run against a developer-mode installation so the fallback report is printed').not.toBeNull();
    expect(report.route).toBe('adminhtml_system_config_edit');
    expect(report.mode).toBe('embedded');
    expect(report.reasons.length).toBeGreaterThan(0);

    // The Hyvä page keeps its section list and title; the original form is in a frame titled after the section.
    await expect(page.getByRole('navigation', { name: 'Configuration sections' })).toBeVisible();
    await expect(page.getByRole('heading', { level: 2, name: 'AI Configuration' })).toBeVisible();
    const frame = page.frameLocator('iframe[title="Configuration: AI Configuration"]');
    const form = frame.locator('form#config-edit-form');
    await expect(form).toBeVisible();
    await expect(form.getByRole('group', { name: 'Services' })).toBeVisible();
    const field = form.locator(`[name="${FIELD}"]`);
    await expect(field).toBeEditable();

    const original = await field.inputValue();
    const changed = String((Number(original) || 30) + 1);
    const saveAndReload = async (value) => {
        await field.fill(value);
        await page.getByRole('button', { name: 'Save Config', exact: true }).click();
        // Magento's message appears in the embedded form today; the shell's toast would do as well.
        const saved = 'You saved the configuration.';
        await expect.poll(async () => await frame.getByText(saved).count()
            + await page.getByRole('region', { name: 'Notifications' }).getByText(saved).count()).toBeGreaterThan(0);
        await expect(field).toHaveValue(value);
        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect(field).toHaveValue(value);
    };
    try {
        await saveAndReload(changed);
    } finally {
        await saveAndReload(original);
    }
});
