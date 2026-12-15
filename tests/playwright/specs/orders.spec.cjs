const { test, expect, openFromMenu, gotoLink, expectNative, fallbackReport } = require('../fixtures.cjs');

// Read-only: no order is created, invoiced, shipped, cancelled or commented on. Each test finds the records it
// needs in the store's own grids and skips when the store has none.

function orderTabs(page) {
    return page.locator('nav[data-order-tab-row]');
}

/** Opens the first document of a Sales grid (Invoices, Shipments, Credit Memos); false when there is none. */
async function openFirstDocument(page, path, table) {
    await openFromMenu(page, path);
    await expectNative(page);
    const link = page.getByRole('table', { name: table }).getByRole('rowheader').getByRole('link').first();
    if (!(await link.count())) return false;
    await link.click();
    await expectNative(page);
    return true;
}

for (const [path, table, tab, url] of [
    ['sales/shipment/', 'Shipments', 'Shipments', /\/order_shipment\/view\/shipment_id\/\d+\//],
    ['sales/creditmemo/', 'Credit Memos', 'Credit memos', /\/order_creditmemo\/view\/creditmemo_id\/\d+\//],
]) {
    test(`a ${tab.toLowerCase().replace(/s$/, '')} page shows its order's tab row with ${tab} current`, async ({ adminPage: page }) => {
        test.skip(!(await openFirstDocument(page, path, table)), `The store has no ${tab.toLowerCase()}`);
        const tabs = orderTabs(page);
        await expect(tabs).toBeVisible();
        const own = tabs.getByRole('link', { name: new RegExp(`^${tab}\\b`) });
        await expect(own).toHaveAttribute('aria-current', 'page');
        await expect(tabs.locator('[aria-current]')).toHaveCount(1);
        // Every tab of the row leaves the document: each is a link to a page, not a tab of this one.
        await expect(tabs.getByRole('tab')).toHaveCount(0);
        for (const link of await tabs.getByRole('link').all()) {
            expect(await link.getAttribute('href'), await link.innerText()).toMatch(/^https?:\/\//);
        }
        // A document is listed under the order's tab only once it exists: its own tab counts at least one.
        await expect(own).toHaveAccessibleName(new RegExp(`^${tab}\\s*[1-9]\\d*$`));
        const order = (await tabs.getAttribute('aria-label')).replace(/^Order /, '');
        await tabs.getByRole('link', { name: 'Information', exact: true }).click();
        await expect(page).toHaveURL(/\/sales\/order\/view\/order_id\/\d+\//);
        await expectNative(page);
        await expect(orderTabs(page)).toHaveAccessibleName(`Order ${order}`);
        // Back on the order the same tab opens the order's own list of them.
        await expect(orderTabs(page).getByRole('tab', { name: new RegExp(`^${tab}\\b`) })).toHaveAttribute('href', /^#/);
        expect(page.url()).not.toMatch(url);
    });
}

test('an order\'s Comments history tab is a panel of the same page, and Information returns to the order', async ({ adminPage: page }) => {
    // An order with a credit memo has at least its history; start from there, else from the first order.
    if (!(await openFirstDocument(page, 'sales/creditmemo/', 'Credit Memos'))) {
        await openFromMenu(page, 'sales/order/');
        const order = page.getByRole('table', { name: 'Orders' }).getByRole('rowheader').getByRole('link').first();
        test.skip(!(await order.count()), 'The store has no orders');
        await order.click();
    } else {
        await orderTabs(page).getByRole('link', { name: 'Information', exact: true }).click();
    }
    await expect(page).toHaveURL(/\/sales\/order\/view\/order_id\/\d+\//);
    await expectNative(page);
    const tabs = orderTabs(page);
    const comments = tabs.getByRole('tab', { name: /^Comments\b/ });
    test.skip(!(await comments.count()), 'This order has no comments tab');
    await expect(comments).toHaveAttribute('href', '#comments');
    const items = page.getByRole('region', { name: 'Items', exact: true });
    await expect(items).toBeVisible();
    const before = page.url();

    await comments.click();
    await expect(page).toHaveURL(/#comments$/);
    const panel = page.locator('#comments[data-order-panel]');
    await expect(panel.getByRole('heading', { name: 'Comments history', level: 2 })).toBeVisible();
    await expect(items).toBeHidden();
    await expect(comments).toHaveAttribute('aria-selected', 'true');
    await expect(tabs.getByRole('tab', { name: 'Information', exact: true })).toHaveAttribute('aria-selected', 'false');
    await expect(panel).toHaveRole('tabpanel');
    // The number on the tab counts the written notes; the history lists at least that many entries.
    const count = Number((await comments.innerText()).replace(/\D+/g, '') || 0);
    if (count) await expect(panel.getByRole('listitem').nth(count - 1)).toBeVisible();

    // Information is a panel of the same document too: nothing is reloaded.
    await page.evaluate(() => { window.hyvaAdminTestMarker = true; });
    await tabs.getByRole('tab', { name: 'Information', exact: true }).click();
    await expect(items).toBeVisible();
    await expect(panel).toBeHidden();
    expect(await page.evaluate(() => window.hyvaAdminTestMarker)).toBe(true);

    // The arrow keys move along the tabs and open each panel; End reaches the last tab, Home the first.
    await tabs.getByRole('tab', { selected: true }).focus();
    await page.keyboard.press('ArrowRight');
    await expect(tabs.getByRole('tab', { selected: true })).toBeFocused();
    await expect(items).toBeHidden();
    await page.keyboard.press('Home');
    await expect(tabs.getByRole('tab', { name: 'Information', exact: true })).toBeFocused();
    await expect(items).toBeVisible();
    expect(page.url().replace(/#.*$/, '')).toBe(before.replace(/#.*$/, ''));

    // A link to the panel opens on it (from another page, so the document loads again).
    await page.goto('about:blank');
    await gotoLink(page, before.replace(/#.*$/, '') + '#comments');
    await expect(panel.getByRole('heading', { name: 'Comments history', level: 2 })).toBeVisible();
    await expect(items).toBeHidden();
});

test('Sales > Orders row menus offer what each order\'s state allows', async ({ adminPage: page }) => {
    const sent = [];
    await page.route(/\/sales\/order\/(massCancel|email|pdfshipments|hold|unhold)\//, route => {
        sent.push(route.request().url());
        return route.abort();
    });
    await openFromMenu(page, 'sales/order/');
    await expectNative(page);
    const region = page.getByRole('region', { name: 'Orders', exact: true });
    const rows = await region.locator('tbody tr').evaluateAll(list => list.map(row => ({
        order: row.querySelector('th')?.innerText.trim(),
        status: row.querySelector('[data-grid-cell="status"]')?.innerText.trim(),
        items: [...row.querySelectorAll('[role="menu"] [role="menuitem"]')].map(item => item.textContent.trim()),
    })));
    test.skip(!rows.length, 'The store has no orders');
    for (const { order, status, items } of rows) {
        expect(items[0], `${order}: the order's own page first`).toBe('View order');
        if (/^(Complete|Closed|Canceled)$/.test(status)) {
            expect(items, `${order} (${status}) cannot be cancelled`).not.toContain('Cancel order…');
        }
        if (status === 'Canceled') {
            expect(items, `${order} is cancelled: no confirmation to resend`).not.toContain('Resend confirmation');
        }
        if (items.includes('Cancel order…')) {
            expect(items.at(-1), `${order}: Cancel order… last`).toBe('Cancel order…');
        }
    }

    // The packing slip is offered exactly when the order has a shipment: compare one row of each with its page.
    for (const shipped of [true, false]) {
        const row = rows.find(({ items, status }) => items.includes('Print packing slip') === shipped && status !== 'Canceled');
        if (!row) continue;
        const link = region.getByRole('rowheader').getByRole('link', { name: row.order, exact: true });
        await gotoLink(page, await link.getAttribute('href'));
        await expectNative(page);
        const shipments = orderTabs(page).getByRole('tab', { name: /^Shipments\b/ });
        // An order with nothing to ship (only virtual items) has no Shipments tab.
        if (shipped || await shipments.count()) {
            await expect(shipments, `${row.order}: shipments`).toHaveAccessibleName(shipped ? /^Shipments\s*[1-9]\d*$/ : 'Shipments');
        }
        await page.goBack();
        await expectNative(page);
    }
    expect(sent).toEqual([]);
});

// Read-only: opens New Shipment and submits nothing. Other modules' blocks beside the submit button render in place
// when they are plain markup, also with self-contained inline scripts (Mollie's partial shipment warning, whose
// script hides it until a quantity changes), which the native policy allows by hash; one that needs Magento's script
// runtime keeps Magento's original page, and the report names it and what it needs.
test('New Shipment prints other modules\' plain blocks in place and names a block that needs scripts', async ({ adminPage: page }) => {
    const violations = [];
    page.on('console', message => {
        if (/Content Security Policy/i.test(message.text())) violations.push(message.text());
    });
    await openFromMenu(page, 'sales/order/');
    await expectNative(page);
    const region = page.getByRole('region', { name: 'Orders', exact: true });
    const hrefs = await region.locator('tbody tr').filter({ hasText: 'Processing' }).getByRole('rowheader')
        .getByRole('link').evaluateAll(links => links.slice(0, 8).map(link => link.href));
    let opened = false;
    for (const href of hrefs) {
        await gotoLink(page, href);
        const fulfil = page.getByRole('main').getByRole('link', { name: /^(Fulfil|Ship)\b/ });
        if (!(await fulfil.count())) continue;
        await fulfil.first().click();
        await page.waitForLoadState('load');
        opened = /\/order_shipment\/new\//.test(page.url());
        if (opened) break;
    }
    test.skip(!opened, 'No processing order among the first rows opens New Shipment directly (one source)');

    const report = await fallbackReport(page);
    if (report) {
        const blocks = report.reasons.filter(reason => reason.code === 'document-submit-block-unsupported');
        expect(blocks, 'The page fell back for another reason than a block beside the submit button').not.toEqual([]);
        for (const block of blocks) {
            expect(block.needs, `${block.block} says what it needs`).toMatch(/^[a-z-]+$/);
        }
        return;
    }
    await expect(page.getByRole('button', { name: 'Submit shipment' })).toBeVisible();
    for (const block of await page.locator('[data-draft-submit-block]').all()) {
        await expect(block.locator('script[src], style, input, select, textarea, button, iframe')).toHaveCount(0);
        await expect(block).toHaveText(/\S/);
    }
    // Mollie's warning (when installed) behaves as on Magento's page: hidden, shown once a quantity changes.
    const warning = page.locator('[data-draft-submit-block] .mollie-manual-capture-warning');
    const quantity = page.locator('input.qty-item').first();
    if (await warning.count() && await quantity.count()) {
        await expect(warning).toBeHidden();
        const original = await quantity.inputValue();
        await quantity.fill(original === '0' ? '1' : '0');
        await quantity.dispatchEvent('change');
        await expect(warning).toBeVisible();
        await quantity.fill(original);
        await quantity.dispatchEvent('change');
        await expect(warning).toBeHidden();
    }
    expect(violations).toEqual([]);
});

// Changes only the admin's own order draft (like customer-order.spec.cjs) and places no order: the submit is
// intercepted and aborted. A payment method whose form is Magento's empty stock form (Hyvä POS's methods, for one)
// is offered natively, and the draft reaches Review with it.
test('Create Order offers payment methods without a form of their own natively', async ({ adminPage: page }) => {
    const saves = [];
    await page.route(/\/sales\/order_create\/save\//, route => { saves.push(route.request().postData()); return route.abort(); });
    await openFromMenu(page, 'customer/index/');
    await page.getByRole('table', { name: 'Customers' }).getByRole('rowheader').getByRole('link').first().click();
    await page.getByRole('tab', { name: 'Orders', exact: true }).click();
    await page.getByRole('link', { name: 'Create Order', exact: true }).click();
    await expectNative(page);
    const createOrder = page.getByRole('region', { name: 'Create New Order' });
    const storeView = createOrder.getByRole('button', { name: /^Store View/ });
    if (await storeView.isVisible()) {
        await storeView.click();
        await page.getByRole('dialog', { name: 'Store View' }).getByRole('option').filter({ hasNotText: /^Choose/ }).last().click();
        await createOrder.getByRole('button', { name: 'Continue to Order' }).click();
        await expectNative(page);
    }

    const selected = page.getByRole('region', { name: 'Items Ordered', exact: true });
    const rows = page.getByRole('table', { name: 'Products' }).getByRole('row')
        .filter({ has: page.getByRole('button', { name: /^Add .+ to the order$/ }) });
    // A priced physical product, so the draft has shipping and paid methods.
    let remove = null;
    for (let i = 0; i < Math.min(10, await rows.count()) && !remove; i++) {
        const row = rows.nth(i);
        if (/\$0\.00/.test(await row.innerText())) continue;
        const add = row.getByRole('button', { name: /^Add .+ to the order$/ });
        const product = (await add.getAttribute('aria-label')).replace(/^Add | to the order$/g, '');
        await add.click();
        const added = selected.getByRole('button', { name: `Remove ${product}`, exact: true });
        if (await added.waitFor({ timeout: 10_000 }).then(() => true, () => false)) remove = added;
    }
    expect(remove, 'One of the first priced products can be added to an order').not.toBeNull();

    try {
        await page.getByRole('link', { name: 'Continue to Addresses' }).click();
        await expectNative(page);
        await page.getByRole('button', { name: 'Save and Continue' }).first().click();
        await expect(page).toHaveURL(/hyva_order_step\/(shipping|payment)/);
        if (/hyva_order_step\/shipping/.test(page.url())) {
            const rates = page.getByRole('button', { name: /^(Get Shipping|Refresh) Rates$/ });
            await rates.click();
            const rate = page.locator('input[type=radio][name="shipping_method"]').first();
            test.skip(!(await rate.waitFor({ timeout: 30_000 }).then(() => true, () => false)), 'No shipping method for the customer');
            await rate.check();
            const saved = page.waitForResponse(response => /operation=select_shipping/.test(response.request().postData() || ''));
            await page.getByRole('button', { name: 'Save Shipping Method' }).click();
            await saved;
            await page.getByRole('link', { name: /Continue to Payment/ }).click();
        }
        await expect(page).toHaveURL(/hyva_order_step\/payment/);
        await expectNative(page);

        const methods = page.getByRole('region', { name: 'Payment Methods' });
        const plain = await methods.locator('input[name="payment[method]"]').evaluateAll(inputs => inputs
            .filter(input => !document.querySelector(`[data-payment-details="${input.value}"]`))
            .map(input => input.value)
            .filter(code => !['checkmo', 'free'].includes(code)));
        test.skip(!plain.length, 'No payment method without a form of its own (Hyvä POS adds some)');
        const method = methods.locator(`input[name="payment[method]"][value="${plain[0]}"]`);
        const label = (await method.locator('xpath=..').innerText()).trim();
        await method.check();
        const choice = page.waitForRequest(request => request.method() === 'POST' && /operation=select_payment/.test(request.postData() || ''));
        const chosen = page.waitForResponse(response => response.request() === choice || /operation=select_payment/.test(response.request().postData() || ''));
        await methods.getByRole('button', { name: 'Save Payment Method' }).click();
        const posted = new URLSearchParams((await choice).postData());
        await chosen;
        expect([...posted.keys()].filter(key => key.startsWith('payment['))).toEqual(['payment[method]']);
        expect(posted.get('payment[method]')).toBe(plain[0]);

        await page.getByRole('link', { name: 'Continue to Order Review' }).click();
        await expect(page).toHaveURL(/hyva_order_step\/review/);
        await expectNative(page);
        await expect(page.getByRole('main')).toContainText(label);
        await page.getByRole('button', { name: 'Submit Order' }).click();
        await expect.poll(() => saves.length).toBe(1);
    } finally {
        // The aborted submit leaves the browser on its error page: go back to the draft to empty it again.
        const products = page.getByRole('link', { name: 'Products', exact: true });
        await page.waitForLoadState('load').catch(() => {});
        for (let i = 0; i < 6 && !(await products.isVisible().catch(() => false)); i++) {
            await page.goBack({ waitUntil: 'load' }).catch(() => page.waitForTimeout(1_000));
        }
        await products.click();
        await remove.click();
        await expect(remove).toHaveCount(0);
    }
});
