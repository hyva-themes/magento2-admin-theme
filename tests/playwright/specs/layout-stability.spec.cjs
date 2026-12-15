const { test, expect, openFromMenu, gotoLink, expectNative } = require('../fixtures.cjs');

// Read-only. The server prints every field in its final shape and size and scripts only attach behaviour, so a
// page does not move while it loads (no layout shift without input), and a popover is placed before its first
// paint: no frame shows the scope switcher's menu anywhere but under its trigger.

const SHIFTS = () => {
    window.__hyvaShift = 0;
    new PerformanceObserver(list => {
        for (const entry of list.getEntries()) {
            if (!entry.hadRecentInput) window.__hyvaShift += entry.value;
        }
    }).observe({ type: 'layout-shift', buffered: true });
};

async function shiftAfterLoad(page) {
    await page.waitForLoadState('load');
    await page.waitForTimeout(1500);
    return page.evaluate(() => window.__hyvaShift);
}

async function openProduct(page) {
    await openFromMenu(page, 'catalog/product/');
    const href = await page.locator('[data-admin-grid] [data-grid-row] a[href*="/catalog/product/edit/"]').first().getAttribute('href');
    await gotoLink(page, href);
    await expectNative(page);
}

test.describe('Layout stability', () => {
    test('the product, category and configuration pages do not move while they load', async ({ adminPage: page }) => {
        await page.addInitScript(SHIFTS);
        await openProduct(page);
        expect(await shiftAfterLoad(page), 'product page layout shift').toBeLessThan(0.01);

        await openFromMenu(page, 'catalog/category/');
        expect(await shiftAfterLoad(page), 'category page layout shift').toBeLessThan(0.01);

        await openFromMenu(page, 'admin/system_config/');
        expect(await shiftAfterLoad(page), 'configuration page layout shift').toBeLessThan(0.01);
    });

    test('the scope switcher menu paints under its trigger from its first frame', async ({ adminPage: page }) => {
        await openProduct(page);
        const trigger = page.locator('[data-scope-switcher] [data-sv-trigger]').first();
        test.skip(!(await trigger.count()), 'No scope switcher on this installation');
        await page.waitForTimeout(500);
        await page.evaluate(() => {
            window.__hyvaFrames = [];
            const sample = () => {
                const menu = document.querySelector('[data-sv-menu]:popover-open');
                if (menu) {
                    const style = getComputedStyle(menu);
                    const rect = menu.getBoundingClientRect();
                    window.__hyvaFrames.push({ shown: style.visibility !== 'hidden' && Number(style.opacity) > 0, x: rect.x, y: rect.y });
                }
                if (window.__hyvaFrames.length < 20) requestAnimationFrame(sample);
            };
            requestAnimationFrame(sample);
        });
        await trigger.click();
        await expect(page.locator('[data-sv-menu]:popover-open')).toBeVisible();
        await page.waitForTimeout(400);
        const frames = await page.evaluate(() => window.__hyvaFrames);
        const last = frames.at(-1);
        for (const frame of frames.filter(item => item.shown)) {
            expect(Math.abs(frame.x - last.x), 'menu x in a painted frame').toBeLessThan(8);
            expect(Math.abs(frame.y - last.y), 'menu y in a painted frame').toBeLessThan(8);
        }
        await page.keyboard.press('Escape');
    });
});
