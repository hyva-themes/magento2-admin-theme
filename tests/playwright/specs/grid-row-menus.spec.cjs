const { test, expect, openFromMenu, expectNative, blockRequests } = require('../fixtures.cjs');

// Read-only: menus are opened and closed, nothing is chosen from them except where a confirmation is cancelled.

function firstRow(page, table) {
    return page.getByRole('table', { name: table, exact: true }).getByRole('row').nth(1);
}

/** The row's "⋯" trigger is invisible at rest and shows while the row is hovered or has focus. */
async function expectTriggerShowsOnHoverAndFocus(page, row, trigger) {
    await page.mouse.move(0, 0);
    await expect(trigger).toHaveCSS('opacity', '0');
    await row.hover();
    await expect(trigger).toHaveCSS('opacity', '1');
    await page.mouse.move(0, 0);
    await expect(trigger).toHaveCSS('opacity', '0');
    // Keyboard: the row's name link takes focus first; the trigger shows with it, and is next in the tab order.
    await row.getByRole('rowheader').getByRole('link').last().focus();
    await expect(trigger).toHaveCSS('opacity', '1');
}

async function openRowMenu(page, table) {
    const row = firstRow(page, table);
    const name = (await row.getByRole('rowheader').getByRole('link').last().innerText()).trim();
    const trigger = row.getByRole('button', { name: `Actions for ${name}` });
    await expect(trigger).toHaveAttribute('aria-haspopup', 'menu');
    return { row, name, trigger, menu: page.getByRole('menu', { name: `Actions for ${name}` }) };
}

test('Customers: the row "⋯" shows on hover and focus, opens from the keyboard and closes with Escape', async ({ adminPage: page }) => {
    await openFromMenu(page, 'customer/index/');
    await expectNative(page);
    const { row, trigger, menu } = await openRowMenu(page, 'Customers');
    await expectTriggerShowsOnHoverAndFocus(page, row, trigger);

    // Tab reaches the trigger after the row's other controls.
    for (let i = 0; i < 15 && !(await trigger.evaluate(button => button === document.activeElement)); i++) {
        await page.keyboard.press('Tab');
    }
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveCSS('opacity', '1');
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    await page.keyboard.press('Enter');
    await expect(menu).toBeVisible();
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    const items = menu.getByRole('menuitem');
    // Edit first, Magento's inline Quick edit after it, Delete (red, after a rule) last.
    await expect(items.first()).toHaveText('Edit');
    await expect(items.first()).toBeFocused();
    await expect(menu.getByRole('menuitem', { name: 'Quick edit' })).toBeVisible();
    await expect(items.last()).toHaveText('Delete');
    await expect(menu.locator('hr')).toHaveCount(1);
    await page.keyboard.press('ArrowDown');
    await expect(items.nth(1)).toBeFocused();
    await page.keyboard.press('End');
    await expect(items.last()).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await expect(items.first()).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');

    // Tab also closes it and returns focus to the trigger.
    await page.keyboard.press('Enter');
    await expect(menu).toBeVisible();
    await page.keyboard.press('Tab');
    await expect(menu).toBeHidden();
});

test('CMS pages and blocks keep every row action inside the "⋯" menu, Delete last', async ({ adminPage: page }) => {
    for (const [path, table, extra] of [['cms/page/', 'Pages', 'View'], ['cms/block/', 'Blocks', null]]) {
        await openFromMenu(page, path);
        await expectNative(page);
        const { row, trigger, menu } = await openRowMenu(page, table);
        // No row action is left outside the menu: the actions cell holds the trigger alone.
        expect(await row.evaluate(element => [...element.querySelectorAll('td:last-child a, td:last-child button')]
            .filter(control => !control.closest('[role="menu"]')).length)).toBe(1);
        await row.hover();
        await trigger.click();
        const items = menu.getByRole('menuitem');
        await expect(items.first()).toHaveText('Edit');
        if (extra) await expect(menu.getByRole('menuitem', { name: extra, exact: true })).toBeVisible();
        // Every other action Magento or a module declares (Quick edit, Hyvä CMS's editor…) sits between them.
        expect(await items.count()).toBeGreaterThanOrEqual(extra ? 3 : 2);
        await expect(items.last()).toHaveText('Delete');
        await page.keyboard.press('Escape');
        await expect(menu).toBeHidden();
        await expect(trigger).toBeFocused();
    }
});

test('Customers: Delete in the row menu asks first; cancelling sends nothing and returns focus', async ({ adminPage: page }) => {
    const sent = await blockRequests(page, /\/customer\/index\/massDelete\//);
    await openFromMenu(page, 'customer/index/');
    const { row, name, trigger, menu } = await openRowMenu(page, 'Customers');
    const dialog = page.getByRole('alertdialog');
    // Cancelled once with the dialog's Cancel button and once with Escape.
    for (const dismiss of [() => dialog.locator('[data-grid-confirm-dismiss]').click(), () => page.keyboard.press('Escape')]) {
        await row.hover();
        await trigger.click();
        await menu.getByRole('menuitem', { name: 'Delete' }).click();
        await expect(dialog).toBeVisible();
        await expect(dialog).toContainText(name);
        await dismiss();
        await expect(dialog).toBeHidden();
        await expect(trigger).toBeFocused();
    }
    expect(sent).toEqual([]);
});

test('Catalog > Products shows Type and Visibility as icons named by their label, with a tooltip', async ({ adminPage: page }) => {
    await openFromMenu(page, 'catalog/product/');
    await expectNative(page);
    const table = page.getByRole('table', { name: 'Products', exact: true });
    const row = firstRow(page, 'Products');
    const typeCell = row.locator('[data-grid-cell="type_id"]');
    await expect(typeCell, 'The products grid shows the Type column').toBeVisible();

    const type = typeCell.getByRole('img');
    await expect(type).toHaveAccessibleName(/ Product$/);
    const label = await type.getAttribute('aria-label');
    // On a wide screen the label is not printed next to the icon; it is the icon's name and its tooltip.
    expect(await typeCell.innerText()).not.toContain(label);
    await type.hover();
    const tooltip = page.getByRole('tooltip');
    await expect(tooltip).toBeVisible();
    await expect(tooltip).toHaveText(label);
    await page.mouse.move(0, 0);
    await expect(tooltip).toBeHidden();

    const visibility = row.locator('[data-grid-cell="visibility"]').getByRole('img');
    if (await visibility.count()) {
        await expect(visibility).toHaveAccessibleName(/^(Not Visible Individually|Catalog|Search|Catalog, Search)$/);
        await visibility.hover();
        await expect(tooltip).toHaveText(await visibility.getAttribute('aria-label'));
    }

    // Every type on the page reads as an icon.
    const names = await table.locator('[data-grid-cell="type_id"]').evaluateAll(list => list.map(cell => cell.querySelector('[role="img"]')?.getAttribute('aria-label') ?? ''));
    expect(names.length).toBeGreaterThan(1);
    for (const name of names) expect(name).toMatch(/ Product$|^Gift Card$/);
});
