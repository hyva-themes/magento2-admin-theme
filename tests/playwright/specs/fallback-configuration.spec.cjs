const { test, expect, openFromMenu, gotoLink, fallbackReport, capturePost } = require('../fixtures.cjs');

// One Stores > Configuration section that the translation layer cannot render (for example one with a custom
// field renderer that has its own markup and no declared adapter) is embedded as Magento's original form inside
// the Hyvä configuration page, and Magento's own save handles it. Magento's own sections render natively, so
// the section comes from another module on the installation: HYVA_FALLBACK_CONFIG_SECTION is its
// id and HYVA_FALLBACK_CONFIG_FIELD the posted name of a text field in it, such as
// `groups[general][fields][label][value]`.
const SECTION = process.env.HYVA_FALLBACK_CONFIG_SECTION;
const FIELD = process.env.HYVA_FALLBACK_CONFIG_FIELD;

test('A section the layer cannot render shows Magento\'s original section and posts through it', async ({ adminPage: page }) => {
    test.skip(!SECTION || !FIELD,
        'Set HYVA_FALLBACK_CONFIG_SECTION and HYVA_FALLBACK_CONFIG_FIELD to a section that is embedded (see tests/playwright/README.md).');
    await openFromMenu(page, 'admin/system_config/');
    const sections = page.getByRole('navigation', { name: 'Configuration sections' });
    const link = sections.locator(`a[href*="/section/${SECTION}/"]`).first();
    test.skip(!(await link.count()), `Configuration section ${SECTION} is not in this admin.`);
    // The link can sit in a collapsed group, so read its text rather than what is rendered.
    const label = (await link.textContent()).replace(/\s+/g, ' ').trim();
    await gotoLink(page, await link.getAttribute('href'));

    const report = await fallbackReport(page);
    expect(report, 'Run against a developer-mode installation, and pick a section that is embedded').not.toBeNull();
    expect(report.route).toBe('adminhtml_system_config_edit');
    expect(report.mode).toBe('embedded');
    expect(report.reasons.length).toBeGreaterThan(0);

    // The Hyvä page keeps its section list and title; the original form is in a frame titled after the section.
    await expect(sections).toBeVisible();
    await expect(page.getByRole('heading', { level: 2, name: label })).toBeVisible();
    const frame = page.frameLocator(`iframe[title="Configuration: ${label}"]`);
    const form = frame.locator('form#config-edit-form');
    await expect(form).toBeVisible();
    const field = form.locator(`[name="${FIELD}"]`);
    await expect(field).toBeEditable();

    // The save is intercepted: configuration is shared, so the suite never stores a value.
    const current = await field.inputValue();
    const changed = /^\d+$/.test(current) ? String(Number(current) + 1) : `${current}-playwright`;
    await field.fill(changed);
    const posted = await capturePost(page, /\/system_config\/save\//,
        () => page.getByRole('button', { name: 'Save Config', exact: true }).click());
    expect(posted.url).toContain(`/section/${SECTION}/`);
    expect(posted.get(FIELD)).toBe(changed);
});
