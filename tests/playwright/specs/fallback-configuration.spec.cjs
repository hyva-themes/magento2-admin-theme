const { test, expect, navigation, openFromMenu, gotoLink, fallbackReport, capturePost } = require('../fixtures.cjs');

// One Stores > Configuration section shown as Magento's original form, whose own save handles it.
//
// By default the spec opens General with `hyva_admin_compatibility=1`, the address a native page uses to hand a
// workflow over to Magento's own page: the whole original Configuration page in the compatibility shell, so it runs
// on every Magento Open Source and Adobe Commerce installation. The theme has no switch that embeds a section it can
// render, so the `embedded` fallback (Magento's original section form in a frame inside the Hyvä configuration page)
// is checked only with HYVA_FALLBACK_CONFIG_SECTION, the id of a section the layer cannot render (for example one
// with a custom field renderer that has its own markup and no declared adapter), and HYVA_FALLBACK_CONFIG_FIELD, the
// posted name of a text field in it, such as `groups[general][fields][label][value]`.
const EMBEDDED = !!process.env.HYVA_FALLBACK_CONFIG_SECTION;
const SECTION = process.env.HYVA_FALLBACK_CONFIG_SECTION || 'general';
const FIELD = process.env.HYVA_FALLBACK_CONFIG_FIELD || (EMBEDDED ? '' : 'groups[store_information][fields][name][value]');
const COMPATIBILITY_PARAM = 'hyva_admin_compatibility';

test('A section shown as Magento\'s original form posts through Magento\'s save', async ({ adminPage: page }) => {
    expect(FIELD, 'Set HYVA_FALLBACK_CONFIG_FIELD with HYVA_FALLBACK_CONFIG_SECTION').not.toBe('');
    await openFromMenu(page, 'admin/system_config/');
    // The Hyvä page's Tree panel (an aside titled Configuration), whether shown beside the page or folded away.
    const sections = page.getByRole('complementary', { name: 'Configuration', exact: true });
    const link = sections.locator(`a[href*="/section/${SECTION}/"]`).first();
    test.skip(!(await link.count()), `Configuration section ${SECTION} is not in this admin.`);
    // The link can sit in a collapsed group, so read its text rather than what is rendered.
    const label = (await link.textContent()).replace(/\s+/g, ' ').trim();
    const href = new URL(await link.getAttribute('href'), page.url());
    if (!EMBEDDED) {
        href.searchParams.set(COMPATIBILITY_PARAM, '1');
    }
    await gotoLink(page, href.href);

    const report = await fallbackReport(page);
    expect(report, EMBEDDED ? 'Run against a developer-mode installation, and pick a section that is embedded'
        : 'Run against a developer-mode installation so the fallback report is printed').not.toBeNull();
    expect(report.route).toBe('adminhtml_system_config_edit');
    expect(report.mode).toBe(EMBEDDED ? 'embedded' : 'compatibility-shell');
    expect(report.reasons.length).toBeGreaterThan(0);

    let form;
    if (EMBEDDED) {
        // The Hyvä page keeps its section list and title; the original form is in a frame titled after the section.
        await expect(sections).toBeAttached();
        await expect(page.getByRole('heading', { level: 1, name: label })).toBeVisible();
        form = page.frameLocator(`iframe[title="Configuration: ${label}"]`).locator('form#config-edit-form');
    } else {
        // Magento's whole Configuration page inside the Hyvä shell.
        await expect(navigation(page)).toBeVisible();
        form = page.locator('form#config-edit-form');
    }
    await expect(form).toBeVisible();
    const field = form.locator(`[name="${FIELD}"]`);
    // Magento remembers which groups the administrator opened; open the field's group when it is closed.
    const group = FIELD.match(/^groups\[([^\]]+)\]/)?.[1];
    if (group && !(await field.isVisible())) {
        await form.locator(`#${SECTION}_${group}-head`).click();
    }
    await expect(field).toBeEditable();

    // The save is intercepted: configuration is shared, so the suite never stores a value.
    const current = await field.inputValue();
    const changed = /^\d+$/.test(current) ? String(Number(current) + 1) : `${current}-playwright`;
    await field.fill(changed);
    const posted = await capturePost(page, /\/system_config\/save\//,
        // The Hyvä page's Save hands over to the frame's own; Magento's whole page keeps its Save Config.
        () => page.getByRole('button', { name: EMBEDDED ? 'Save' : 'Save Config', exact: true }).click());
    expect(posted.url).toContain(`/section/${SECTION}/`);
    expect(posted.get(FIELD)).toBe(changed);
});
