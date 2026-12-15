const { test, expect, navigation, openFromMenu, fallbackReport } = require('../fixtures.cjs');

// One admin page that keeps Magento's original listing inside the Hyvä shell, the compatibility shell every page
// falls back to when the translation layer cannot render it.
//
// By default the spec opens Content > Elements > Pages with `hyva_admin_compatibility=1`: the address a native page
// uses to hand a workflow over to Magento's own page (OriginalPage::getCompatibilityUrl()), so it runs on every
// Magento Open Source and Adobe Commerce installation. Set HYVA_FALLBACK_PAGE to the admin path of a listing that
// falls back on its own (for example one with a toolbar button configuration no adapter declares), as
// `openFromMenu()` takes it, to check an automatic fallback instead. HYVA_FALLBACK_PAGE_SEARCH_COLUMN names the
// column whose value the keyword search looks for (Title for the default page); without it an override page is
// checked without the search.
const OVERRIDE = process.env.HYVA_FALLBACK_PAGE;
const PAGE = OVERRIDE || 'cms/page/';
const SEARCH_COLUMN = process.env.HYVA_FALLBACK_PAGE_SEARCH_COLUMN || (OVERRIDE ? '' : 'Title');
const COMPATIBILITY_PARAM = 'hyva_admin_compatibility';

test('A page in the compatibility shell keeps the original Magento listing, and it works inside the Hyvä shell', async ({ adminPage: page }) => {
    await openFromMenu(page, PAGE);
    if (!OVERRIDE) {
        const url = new URL(page.url());
        url.searchParams.set(COMPATIBILITY_PARAM, '1');
        const response = await page.goto(url.href, { waitUntil: 'domcontentloaded' });
        expect(response.ok(), `GET ${url.pathname} answered ${response.status()}`).toBeTruthy();
    }

    const report = await fallbackReport(page);
    expect(report, OVERRIDE ? 'Run against a developer-mode installation, and pick a page that falls back'
        : 'Run against a developer-mode installation so the fallback report is printed').not.toBeNull();
    expect(report.mode).toBe('compatibility-shell');
    expect(report.reasons.length).toBeGreaterThan(0);

    // The Hyvä shell stays around the page.
    await expect(navigation(page)).toBeVisible();
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();

    // Magento's own listing loads its rows.
    const grid = page.getByRole('table').filter({ has: page.getByRole('columnheader') }).first();
    const rows = grid.getByRole('row').filter({ has: page.getByRole('cell') });
    await expect(rows.first(), 'The listing needs at least one record').toBeVisible();
    if (!SEARCH_COLUMN) {
        return;
    }

    // ... and answers a keyword search.
    const headers = await grid.getByRole('columnheader').allInnerTexts();
    const column = headers.findIndex((text) => text.trim() === SEARCH_COLUMN);
    expect(column, `No column ${SEARCH_COLUMN} in the listing`).toBeGreaterThanOrEqual(0);
    // Magento's listing draws placeholder rows first and fills their cells when its data arrives.
    const cell = rows.first().getByRole('cell').nth(column);
    await expect(cell).toHaveText(/\S/);
    const value = (await cell.innerText()).trim();
    const keyword = page.getByRole('textbox', { name: 'Search by keyword' });
    try {
        await keyword.fill(value);
        await keyword.press('Enter');
        await expect(page.getByText(/active filters/i).or(page.getByRole('button', { name: 'Clear all' })).first()).toBeVisible();
        await expect.poll(async () => {
            const texts = await rows.evaluateAll((list) => list.map((row) => row.innerText));
            return texts.length > 0 && texts.every((text) => text.includes(value));
        }).toBe(true);
    } finally {
        // Magento remembers the keyword in the listing's bookmark; clear it again.
        const clear = page.getByRole('button', { name: 'Clear all' });
        if (await clear.isVisible()) {
            await clear.click();
            await expect(clear).toBeHidden();
        }
    }
});
