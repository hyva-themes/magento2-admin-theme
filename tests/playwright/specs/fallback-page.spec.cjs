const { test, expect, navigation, openFromMenuIfPresent, fallbackReport } = require('../fixtures.cjs');

// One admin page that the translation layer cannot render keeps Magento's original page inside the Hyvä shell.
// Magento's own menu pages render natively, so the page comes from another module on the
// installation: HYVA_FALLBACK_PAGE is the admin path of a Magento UI listing that falls back on its own (for
// example one with a toolbar button configuration no adapter declares), as `openFromMenu()` takes it. Set
// HYVA_FALLBACK_PAGE_SEARCH_COLUMN to the header of a column the listing's keyword search matches to check the search.
const PAGE = process.env.HYVA_FALLBACK_PAGE;
const SEARCH_COLUMN = process.env.HYVA_FALLBACK_PAGE_SEARCH_COLUMN;

test('A page the layer cannot render keeps the original Magento listing, and it works inside the Hyvä shell', async ({ adminPage: page }) => {
    test.skip(!PAGE, 'Set HYVA_FALLBACK_PAGE to the admin path of a listing that falls back (see tests/playwright/README.md).');
    test.skip(!(await openFromMenuIfPresent(page, PAGE)), `HYVA_FALLBACK_PAGE ${PAGE} is not in this admin.`);

    const report = await fallbackReport(page);
    expect(report, 'Run against a developer-mode installation, and pick a page that falls back').not.toBeNull();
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
