const { test, expect, openFromMenu, gotoLink, expectNative } = require('../fixtures.cjs');

// Read-only. The section index ("On this page") of the product, category and CMS page editors: a link scrolls its
// section under the header and becomes current, scrolling moves the current entry, the search narrows the sections
// and Enter jumps to the first matching field, the links work from the keyboard, and on a narrow page the index folds
// into a picker named after the section in view.

const editors = {
    product: {
        open: async page => {
            await openFromMenu(page, 'catalog/product/');
            await gotoLink(page, await page.locator('[data-admin-grid] [data-grid-row] a[href*="/catalog/product/edit/"]').first().getAttribute('href'));
        },
        link: '[data-product-section-nav] [data-product-section-link]',
        title: '[data-product-section-title]',
        section: '[data-product-section]',
        toggle: '[data-product-search-toggle]',
        search: '[data-product-search]',
    },
    category: {
        open: async page => {
            await openFromMenu(page, 'catalog/category/');
            await expect(page).toHaveURL(/\/catalog\/category\/(edit|index)/);
        },
        link: '[data-category-section-link]',
        title: '[data-category-section-title]',
        section: '[data-category-section]',
        toggle: '[data-category-find-toggle]',
        search: '[data-category-find] input',
        // The category page's field find (editor-find.js) narrows the sections but does not jump on Enter.
        enterJumps: false,
    },
    'CMS page': {
        open: async page => {
            await openFromMenu(page, 'cms/page/');
            await gotoLink(page, await page.locator('[data-admin-grid] [data-grid-row] a[href*="/cms/page/edit/"]').first().getAttribute('href'));
        },
        link: '[data-cms-section-link]',
        title: '[data-cms-section-title]',
        section: '[data-cms-section]',
        toggle: null,
        search: '[data-cms-search]',
    },
};

const pane = page => page.locator('.ha-main');
const visibleLinks = (page, editor) => page.locator(editor.link).filter({ visible: true });
const visibleSections = (page, editor) => page.locator(editor.section).filter({ visible: true });
const sectionOf = (page, link) => link.getAttribute('href').then(href => page.locator(decodeURIComponent(href)));

/** The distance from the top of the page pane to the top of the element (the header and slim bar sit above it). */
const offset = (page, locator) => locator.evaluate(element => element.getBoundingClientRect().top
    - document.querySelector('.ha-main').getBoundingClientRect().top);

async function openSearch(page, editor) {
    const search = page.locator(editor.search).first();
    if (!await search.isVisible() && editor.toggle) await page.locator(editor.toggle).filter({ visible: true }).first().click();
    await expect(search).toBeVisible();
    return search;
}

for (const [name, editor] of Object.entries(editors)) {
    test.describe(`${name} section index`, () => {
        // The index is a side column from 64rem of page width, next to the admin menu.
        test.use({ viewport: { width: 1800, height: 1000 } });

        test('a link scrolls its section under the header and becomes current; scrolling moves the current entry', async ({ adminPage: page }) => {
            await editor.open(page);
            await expectNative(page);
            const links = visibleLinks(page, editor);
            await expect(links.first()).toHaveAttribute('aria-current', 'location');
            expect(await links.count(), 'The index lists several sections').toBeGreaterThan(3);

            const third = links.nth(2);
            const section = await sectionOf(page, third);
            await third.click();
            await expect(third).toHaveAttribute('aria-current', 'location');
            await expect(links.first()).not.toHaveAttribute('aria-current', 'location');
            await expect.poll(() => offset(page, section)).toBeLessThan(260);
            await expect.poll(() => offset(page, section)).toBeGreaterThan(-2);

            // Scrolling back to the top makes the first section current again, and scrolling another section to the
            // top makes it current.
            await pane(page).evaluate(element => element.scrollTo({ top: 0, behavior: 'instant' }));
            await page.mouse.wheel(0, -10);
            await expect(links.first()).toHaveAttribute('aria-current', 'location');
            const second = links.nth(1);
            const secondSection = await sectionOf(page, second);
            await page.mouse.move(700, 500);
            await secondSection.evaluate(element => {
                const scroller = document.querySelector('.ha-main');
                scroller.scrollTo({ top: scroller.scrollTop + element.getBoundingClientRect().top - scroller.getBoundingClientRect().top - 20, behavior: 'instant' });
            });
            await page.mouse.wheel(0, 1);
            await expect(second).toHaveAttribute('aria-current', 'location');
        });

        test('the links work from the keyboard and focus their section', async ({ adminPage: page }) => {
            await editor.open(page);
            const link = visibleLinks(page, editor).nth(3);
            const section = await sectionOf(page, link);
            await link.focus();
            await page.keyboard.press('Enter');
            await expect(link).toHaveAttribute('aria-current', 'location');
            await expect(section.locator(editor.title).first()).toBeFocused();
        });

        test('the search narrows the sections and Enter jumps to the first matching field', async ({ adminPage: page }) => {
            await editor.open(page);
            const before = await visibleSections(page, editor).count();
            const search = await openSearch(page, editor);
            await search.fill('url key');
            await expect.poll(() => visibleSections(page, editor).count()).toBeLessThan(before);
            await expect.poll(() => visibleSections(page, editor).count()).toBeGreaterThan(0);
            if (editor.enterJumps !== false) {
                // Enter leaves the search for a control in a section that matched.
                await search.press('Enter');
                const focused = page.locator(':focus');
                await expect(focused).not.toHaveAttribute('type', 'search');
                expect(await focused.evaluate((element, section) => (element.closest(section)?.textContent ?? '').toLowerCase(),
                    editor.section)).toContain('url key');
            }
            // Clearing the search brings every section back.
            await search.fill('');
            await expect.poll(() => visibleSections(page, editor).count()).toBe(before);
        });

        test.describe('on a narrow page', () => {
            test.use({ viewport: { width: 1000, height: 900 } });

            // The product page has no index there: its header's More menu goes to a section instead.
            test('the index folds into a picker named after the section in view', async ({ adminPage: page }) => {
                test.skip(name === 'product', 'The product page leaves the index out on a narrow page.');
                await editor.open(page);
                const picker = page.locator('details:has(' + editor.link + ')').filter({ visible: true }).first();
                const summary = picker.locator('summary').first();
                await expect(summary).toBeVisible();
                await expect(summary).toContainText((await page.locator(editor.link).first().innerText()).split('\n')[0].trim());
                await summary.click();
                const href = await picker.locator(editor.link).filter({ visible: true }).nth(2).getAttribute('href');
                const link = picker.locator(`${editor.link}[href="${href}"]`);
                const label = (await link.innerText()).split('\n')[0].trim();
                await link.click();
                await expect(link).toHaveAttribute('aria-current', 'location');
                await expect(picker).not.toHaveAttribute('open', '');
                await expect(summary).toContainText(label);
            });
        });
    });
}
