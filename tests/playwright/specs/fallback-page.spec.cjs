const { test, expect, navigation, openFromMenuIfPresent, fallbackReport } = require('../fixtures.cjs');

// Catalog > Inventory > Reservations (Mage-OS Inventory Reservations Grid) is a Magento UI listing whose
// "Clean Reservations" toolbar button posts through a button configuration the translation layer does not
// read. By design an unknown button behaviour keeps the original page, and no adapter declares this button,
// so the page stays in the compatibility shell: Hyvä navigation around Magento's own listing.
test('Reservations keeps the original Magento listing, and it works inside the Hyvä shell', async ({ adminPage: page }) => {
    test.skip(!(await openFromMenuIfPresent(page, 'catalog_inventory/reservation/')),
        'Needs Mage-OS Inventory Reservations Grid (Catalog > Inventory > Reservations).');

    const report = await fallbackReport(page);
    expect(report, 'Run against a developer-mode installation so the fallback report is printed').not.toBeNull();
    expect(report.route).toBe('catalog_inventory_reservation_index');
    expect(report.mode).toBe('compatibility-shell');
    expect(report.reasons).toContainEqual(expect.objectContaining({ component: 'catalog_inventory_reservation_listing' }));

    // The Hyvä shell stays around the page.
    await expect(navigation(page)).toBeVisible();
    await expect(page.getByRole('heading', { level: 1, name: 'Reservations' })).toBeVisible();

    // Magento's own listing loads its rows and answers a keyword search.
    const grid = page.getByRole('table').filter({ has: page.getByRole('columnheader', { name: 'Reservation ID' }) });
    const rows = grid.getByRole('row').filter({ has: page.getByRole('cell') });
    await expect(rows.first(), 'The installation needs at least one inventory reservation (place an order)').toBeVisible();
    const keyword = page.getByRole('textbox', { name: 'Search by keyword' });
    // Magento's listing draws placeholder rows first and fills their cells when its data arrives.
    const skuCell = rows.first().getByRole('cell').nth(3);
    await expect(skuCell).toHaveText(/\S/);
    const sku = (await skuCell.innerText()).trim();
    try {
        await keyword.fill(sku);
        await keyword.press('Enter');
        await expect(page.getByText(/active filters/i).or(page.getByRole('button', { name: 'Clear all' })).first()).toBeVisible();
        await expect.poll(async () => {
            const texts = await rows.evaluateAll((list) => list.map((row) => row.innerText));
            return texts.length > 0 && texts.every((text) => text.includes(sku));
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
