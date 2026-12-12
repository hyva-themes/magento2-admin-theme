const { test, expect, openFromMenu, gotoLink, expectNative, capturePost } = require('../fixtures.cjs');

// Read-only: saves and moves are intercepted, nothing is stored. The tests open Catalog > Categories, which shows
// the store's first category, and a subcategory from its tree.

// The tree is a side panel from 64rem of page width (a drawer below), even with the admin menu pinned open.
test.use({ viewport: { width: 1800, height: 1000 } });

const tree = page => page.locator('ul[role="tree"][data-ui-tree]:not([id^="hyva-category-move"])').first();
const form = page => page.locator('form[data-category-form]');

async function openCategories(page) {
    await openFromMenu(page, 'catalog/category/');
    await expect(page).toHaveURL(/\/catalog\/category\/(edit|index)/);
    await expectNative(page);
    await expect(form(page)).toBeAttached();
    await expect(tree(page).getByRole('treeitem').first()).toBeVisible();
}

/** Opens the first category below the top level of the tree (a subcategory has every section). */
async function openSubcategory(page) {
    await openCategories(page);
    const item = tree(page).locator('[role="group"] a[role="treeitem"]').first();
    await expect(item, 'The tree shows at least one subcategory').toBeAttached();
    const name = (await item.innerText()).split('\n')[0].trim();
    await gotoLink(page, await item.getAttribute('href'));
    await expectNative(page);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(name);
    return name;
}

test('the tree selects a category by keyboard and marks the open one current', async ({ adminPage: page }) => {
    await openCategories(page);
    const items = tree(page).getByRole('treeitem');
    const current = tree(page).locator('[role="treeitem"][aria-current="page"]');
    await expect(current).toHaveCount(1);
    await expect(current).toBeAttached();
    await current.focus();
    // Roving focus: one row in the tab order, arrows move between rows.
    expect(await items.evaluateAll(rows => rows.filter(row => row.tabIndex === 0).length)).toBe(1);
    await page.keyboard.press('Home');
    await expect(items.first()).toBeFocused();
    await page.keyboard.press('ArrowDown');
    const next = tree(page).locator('[role="treeitem"]:focus');
    await expect(next).toHaveCount(1);
    const id = /\/id\/(\d+)\//.exec(await next.getAttribute('href'))[1];
    const name = (await next.innerText()).split('\n')[0].trim();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(new RegExp(`/catalog/category/edit/id/${id}/`));
    await expectNative(page);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(name);
});

test('the Add menu offers a subcategory and a new catalogue, each opening a new category', async ({ adminPage: page }) => {
    await openSubcategory(page);
    const trigger = page.getByRole('button', { name: 'Add category', exact: true });
    const single = page.getByRole('link', { name: /^Add (root category|subcategory)$/ });
    if (!(await trigger.count())) {
        await expect(single, 'The tree has an Add control').toBeVisible();
        return;
    }
    await trigger.click();
    const menu = page.getByRole('menu', { name: 'Add a category' });
    await expect(menu).toBeVisible();
    const items = menu.getByRole('menuitem');
    await expect(items.first()).toBeFocused();
    await expect(items.first()).toContainText('Inside');
    await expect(items.last()).toContainText('A new catalogue');
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
    await expect(trigger).toBeFocused();

    // Inside: a new subcategory of this one, not created until it is saved.
    await trigger.click();
    await items.first().click();
    await expect(page).toHaveURL(/\/catalog\/category\/add\//);
    await expectNative(page);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Untitled category');
    await expect(page.getByText('Not created yet').first()).toBeVisible();

    await openSubcategory(page);
    await trigger.click();
    await items.last().click();
    await expect(page).toHaveURL(/\/catalog\/category\/add\//);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Untitled catalogue');
});

test('Move to… opens a keyboard-operable dialog that posts Magento\'s move request', async ({ adminPage: page }) => {
    const name = await openSubcategory(page);
    const more = page.getByRole('region', { name: 'Category editor controls' }).getByRole('button', { name: 'More actions' });
    const dialog = page.getByRole('dialog', { name: `Move ${name}` });

    // From the header's "⋯" menu.
    await more.click();
    await page.getByRole('menuitem', { name: 'Move to…' }).click();
    await expect(dialog).toBeVisible();
    await expect(dialog).toContainText(/Now in /);
    const moveButton = dialog.getByRole('button', { name: 'Move', exact: true });
    await expect(moveButton).toBeDisabled();
    // Escape closes it and returns focus to where it was opened from.
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(more).toBeFocused();

    await more.click();
    await page.getByRole('menuitem', { name: 'Move to…' }).click();
    await expect(dialog).toBeVisible();
    const picker = dialog.getByRole('tree');
    await expect(picker.getByRole('treeitem').first()).toBeVisible();
    // Pick another parent with the keyboard: into the tree, Down to an enabled row, Space picks it.
    await expect(picker.locator('[role="treeitem"]:focus')).toHaveCount(1);
    for (let i = 0; i < 12 && await moveButton.isDisabled(); i++) {
        await page.keyboard.press('ArrowDown');
        await page.keyboard.press('Space');
    }
    await expect(moveButton).toBeEnabled();
    await expect(dialog).toContainText(/Into /);

    const posted = await capturePost(page, /\/catalog\/category\/move\//, () => moveButton.click());
    for (const field of ['id', 'pid', 'paid', 'aid', 'form_key']) expect(posted.has(field), field).toBe(true);
    expect(posted.get('pid')).not.toBe(posted.get('paid'));
    await expect(dialog).toBeHidden();
});

test('a category saved without changes posts the same fields as loaded', async ({ adminPage: page }) => {
    await openSubcategory(page);
    // The sections are frames whose cards are named regions.
    for (const section of ['General', 'Products', 'SEO']) {
        await expect(page.getByRole('region', { name: section, exact: true }).first()).toBeAttached();
    }
    const name = await page.getByRole('heading', { level: 1 }).innerText();
    const id = /\/id\/(\d+)\//.exec(page.url())[1];
    const values = await form(page).evaluate(element => Object.fromEntries([...new FormData(element)]
        .filter(([, value]) => typeof value === 'string')));
    const posted = await capturePost(page, /\/catalog\/category\/save\//, () => form(page).evaluate(element => element.requestSubmit()));
    // The named fields are posted as loaded (other bookkeeping fields may be added by the save).
    expect(posted.get('name')).toBe(name);
    for (const field of ['name', 'url_key', 'is_active', 'include_in_menu', 'is_anchor', 'display_mode', 'meta_title', 'description']) {
        // A switch's hidden 0 and its checkbox share a name; the last one counts, as in PHP.
        if (field in values) expect(posted.all(field).at(-1), field).toBe(values[field]);
    }
    // Each name is posted once, as Magento's form posts it.
    expect(posted.repeated(), 'names posted more than once').toEqual([]);
    expect(posted.get('entity_id') ?? posted.get('id')).toBe(id);
});

test('the products summary opens the products in category dialog', async ({ adminPage: page }) => {
    await openSubcategory(page);
    const open = page.locator('[data-category-products-open]').first();
    // Adobe Commerce's Visual Merchandiser replaces the products summary with the merchandiser.
    test.skip(!(await open.count()), 'The Products section is not the products summary here (Visual Merchandiser)');
    await open.scrollIntoViewIfNeeded();
    await open.click();
    const dialog = page.getByRole('dialog').filter({ has: page.locator('[data-category-products-close]') });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('heading').first()).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(open).toBeFocused();
});
