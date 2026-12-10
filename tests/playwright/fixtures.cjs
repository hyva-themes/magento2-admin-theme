const { randomUUID } = require('node:crypto');
const { test: base, expect } = require('@playwright/test');

const test = base.extend({
    // A page signed in to the admin with a fresh session.
    adminPage: async ({ page }, use) => {
        const { HYVA_ADMIN_URL: url, HYVA_ADMIN_USER: user, HYVA_ADMIN_PASSWORD: password } = process.env;
        if (!url || !user || !password) {
            throw new Error('Set HYVA_ADMIN_URL, HYVA_ADMIN_USER and HYVA_ADMIN_PASSWORD for the test installation.');
        }
        await page.goto(url, { waitUntil: 'domcontentloaded' });
        await page.locator('input[name="login[username]"]').fill(user);
        await page.locator('input[name="login[password]"]').fill(password);
        await page.getByRole('button', { name: /sign in/i }).click();
        await expect(navigation(page)).toBeAttached({ timeout: 60_000 });
        await use(page);
    },
});

function navigation(page) {
    return page.getByRole('navigation', { name: 'Admin navigation' });
}

/**
 * Opens an admin page through its menu link, so the backend prefix and the session's secret key stay valid.
 * `path` is the start of the URL path after the admin prefix, for example 'catalog/product/'.
 */
async function openFromMenu(page, path) {
    const link = navigation(page).locator(`a[href*="/${path.replace(/^\/+/, '')}"]`).first();
    await expect(link, `The admin menu has no link to ${path}`).toBeAttached();
    return gotoLink(page, await link.getAttribute('href'));
}

/** Like openFromMenu(), but returns false when the menu has no such link (an optional module is missing). */
async function openFromMenuIfPresent(page, path) {
    const link = navigation(page).locator(`a[href*="/${path.replace(/^\/+/, '')}"]`).first();
    // Give a menu that is still being built a moment before deciding the module is missing.
    if (!(await link.waitFor({ state: 'attached', timeout: 10_000 }).then(() => true, () => false))) {
        return false;
    }
    await gotoLink(page, await link.getAttribute('href'));
    return true;
}

async function gotoLink(page, href) {
    const response = await page.goto(href, { waitUntil: 'domcontentloaded' });
    expect(response.ok(), `GET ${href} answered ${response.status()}`).toBeTruthy();
    return response;
}

/**
 * The fallback report the theme prints in developer mode on a page it did not render natively:
 * `{ route, mode, reasons: [{ code, ... }] }`, or null for a native page.
 */
async function fallbackReport(page) {
    const value = await page.locator('script[data-hyva-admin-fallback]').first()
        .getAttribute('data-hyva-admin-fallback', { timeout: 1_000 })
        .catch(() => null);
    return value ? JSON.parse(value) : null;
}

async function expectNative(page) {
    expect(await fallbackReport(page), 'The page fell back to the original Magento page').toBeNull();
}

/** Magento's session message after an action, as the shell's notification toast shows it. */
async function expectMessage(page, text) {
    await expect(page.getByRole('region', { name: 'Notifications' }).getByText(text).first()).toBeVisible();
}

/** A value that is unique to this run, so a check never passes on a leftover from an earlier run. */
function uniqueValue(prefix = 'playwright') {
    return `${prefix}-${randomUUID().slice(0, 8)}`;
}

module.exports = { test, expect, navigation, openFromMenu, openFromMenuIfPresent, gotoLink, fallbackReport, expectNative, expectMessage, uniqueValue };
