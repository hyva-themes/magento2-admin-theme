const fs = require('node:fs');
const path = require('node:path');
const { randomUUID } = require('node:crypto');
const { test: base, expect } = require('@playwright/test');

/** Names and SKUs of records a spec creates start with this, so they can be found and removed again. */
const THROWAWAY_PREFIX = 'claude-tmp-';

function credentials() {
    const { HYVA_ADMIN_URL: url, HYVA_ADMIN_USER: user, HYVA_ADMIN_PASSWORD: password } = process.env;
    if (!url || !user || !password) {
        throw new Error('Set HYVA_ADMIN_URL, HYVA_ADMIN_USER and HYVA_ADMIN_PASSWORD for the test installation.');
    }
    return { url, user, password };
}

async function signIn(page) {
    const { user, password } = credentials();
    await page.locator('input[name="login[username]"]').fill(user);
    await page.locator('input[name="login[password]"]').fill(password);
    await page.getByRole('button', { name: /sign in/i }).click();
    await expect(navigation(page)).toBeAttached({ timeout: 60_000 });
}

const test = base.extend({
    // One sign-in per worker: its cookies are kept in a file under test-artifacts (ignored by git) and every
    // test's browser context starts from them, so tests do not each sign in again.
    adminState: [async ({ browser }, use, workerInfo) => {
        const { url } = credentials();
        const file = path.join(__dirname, 'test-artifacts', `admin-state-${workerInfo.workerIndex}.json`);
        fs.mkdirSync(path.dirname(file), { recursive: true });
        const context = await browser.newContext({
            ignoreHTTPSErrors: process.env.PLAYWRIGHT_IGNORE_HTTPS_ERRORS === '1',
        });
        const page = await context.newPage();
        await page.goto(url, { waitUntil: 'domcontentloaded' });
        await signIn(page);
        await context.storageState({ path: file });
        await context.close();
        await use(file);
    }, { scope: 'worker' }],
    storageState: async ({ adminState }, use) => use(adminState),

    // A page signed in to the admin, on the dashboard. It signs in again when the shared session has ended. An
    // uncaught script error on any page the test visits fails the test: native pages have none.
    adminPage: async ({ page }, use) => {
        const errors = [];
        page.on('pageerror', error => errors.push(`${page.url()}: ${error.message}`));
        const { url } = credentials();
        await page.goto(url, { waitUntil: 'domcontentloaded' });
        if (await page.locator('input[name="login[username]"]').isVisible()) {
            await signIn(page);
        }
        await expect(navigation(page)).toBeAttached({ timeout: 60_000 });
        await use(page);
        expect(errors, 'Uncaught script errors').toEqual([]);
    },
});

/**
 * For afterAll clean-up, which has no `page`: runs `work(page)` in a new signed-in page and closes it again.
 * `adminState` is the worker's sign-in (the `adminState` fixture).
 */
async function withAdminPage(browser, adminState, work) {
    const context = await browser.newContext({
        storageState: adminState,
        ignoreHTTPSErrors: process.env.PLAYWRIGHT_IGNORE_HTTPS_ERRORS === '1',
    });
    try {
        const page = await context.newPage();
        await page.goto(credentials().url, { waitUntil: 'domcontentloaded' });
        if (await page.locator('input[name="login[username]"]').isVisible()) {
            await signIn(page);
        }
        await expect(navigation(page)).toBeAttached({ timeout: 60_000 });
        await work(page);
    } finally {
        await context.close();
    }
}

function navigation(page) {
    return page.getByRole('navigation', { name: 'Admin navigation' });
}

/**
 * Opens an admin page through its menu link, so the backend prefix and the session's secret key stay valid.
 * `path` is the start of the URL path after the admin prefix, for example 'catalog/product/'. The link may also
 * address the same controller through Magento's admin route (`admin/cms_page/` for `cms/page/`: Adobe Commerce's
 * Content > Pages link does). Where the menu files the page elsewhere, any link on the page to it is taken, and
 * failing that its URL is opened directly (which works only when the admin does not add secret keys to URLs).
 */
async function openFromMenu(page, path) {
    expect(await openAdminPath(page, path), `No link to ${path} in the admin, and its URL did not open`).toBe(true);
}

async function openAdminPath(page, path, timeout = 20_000) {
    const href = await menuHref(page, path, timeout) ?? await pageHref(page, path);
    if (href) {
        await gotoLink(page, href);
        return true;
    }
    const start = pathStarts(path)[0];
    const admin = new URL(process.env.HYVA_ADMIN_URL);
    const response = await page.goto(new URL(admin.pathname.replace(/\/+$/, '') + start, admin).href, { waitUntil: 'domcontentloaded' });
    return !!response?.ok() && new URL(page.url()).pathname.includes(start);
}

/**
 * The URL path starts that reach `path`: '/cms/page/' and, for a module route, the same controller under Magento's
 * admin route ('/admin/cms_page/'), which is how a module that takes over another's page files its menu link.
 */
function pathStarts(path) {
    const segments = path.replace(/^\/+|\/+$/g, '').split('/');
    const starts = ['/' + segments.join('/') + '/'];
    if (segments.length === 2 && segments[0] !== 'admin') starts.push(`/admin/${segments[0]}_${segments[1]}/`);
    return starts;
}

/**
 * The menu link to the page at `path` itself: its URL path ends there (or at its index action) before the secret
 * key, so a recent or pinned record under the same path (an order's "Order #…" link) is never taken instead.
 */
async function menuHref(page, path, timeout = 20_000) {
    const until = Date.now() + timeout;
    let href = await findHref(navigation(page), path);
    while (!href && Date.now() < until) {
        await page.waitForTimeout(250);
        href = await findHref(navigation(page), path);
    }
    return href;
}

/** A link to the page at `path` anywhere on the page, for a page the menu files under another group. */
function pageHref(page, path) {
    return findHref(page.locator('body'), path);
}

async function findHref(scope, path) {
    for (const start of pathStarts(path)) {
        const href = await scope.locator(`a[href*="${start}"]`).evaluateAll((list, prefix) => list.map(link => link.getAttribute('href')).find(href => {
            const rest = new URL(href, location.href).pathname.split(prefix)[1] ?? '';
            return /^(index\/(index\/)?)?(key\/[^/]+\/?)?$/.test(rest);
        }) ?? null, start);
        if (href) return href;
    }
    return null;
}

/** Like openFromMenu(), but returns false when the page cannot be reached (an optional module is missing). */
async function openFromMenuIfPresent(page, path) {
    // Give a menu that is still being built a moment before deciding the module is missing.
    return openAdminPath(page, path, 10_000);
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

/** A unique name for a record a spec creates and removes again: `claude-tmp-<kind>-<random>`. */
function throwawayName(kind) {
    return uniqueValue(THROWAWAY_PREFIX + kind);
}

/** The fields of a posted form body (multipart or URL-encoded), in order, as [name, value] pairs. */
function parseFormBody(request) {
    const type = request.headers()['content-type'] || '';
    const body = request.postDataBuffer()?.toString('utf8') ?? '';
    const boundary = /boundary=(?:"([^"]+)"|([^;]+))/.exec(type);
    if (!boundary) {
        return [...new URLSearchParams(body)];
    }
    const fields = [];
    for (const part of body.split('--' + (boundary[1] || boundary[2]))) {
        const head = part.indexOf('\r\n\r\n');
        const name = /name="([^"]*)"/.exec(part.slice(0, head));
        if (head < 0 || !name || /filename="/.test(part.slice(0, head))) continue;
        fields.push([name[1], part.slice(head + 4).replace(/\r\n$/, '')]);
    }
    return fields;
}

/**
 * Runs `action` and captures the first request whose URL matches `pattern`, without letting it reach Magento
 * (it is aborted). Returns the posted form: `{ url, fields, get(name), all(name), has(name), names(prefix) }`.
 */
async function capturePost(page, pattern, action) {
    let resolve;
    const captured = new Promise(done => { resolve = done; });
    const handler = async route => {
        resolve(route.request());
        await route.abort();
    };
    await page.route(pattern, handler);
    try {
        await action();
        const request = await Promise.race([
            captured,
            new Promise((_, reject) => setTimeout(() => reject(new Error(`Nothing was posted to ${pattern}`)), 20_000)),
        ]);
        const fields = parseFormBody(request);
        return {
            url: request.url(),
            fields,
            get: name => fields.find(([key]) => key === name)?.[1],
            all: name => fields.filter(([key]) => key === name).map(([, value]) => value),
            has: name => fields.some(([key]) => key === name),
            names: (prefix = '') => fields.map(([key]) => key).filter(key => key.startsWith(prefix)),
            // Names posted more than once that are not lists (`[]`): Magento's forms post each of those once.
            repeated: () => [...new Set(fields.map(([key]) => key).filter((key, index, keys) =>
                !key.endsWith('[]') && keys.indexOf(key) !== index))],
        };
    } finally {
        await page.unroute(pattern, handler);
    }
}

/** Aborts every request matching `pattern` from now on; returns the list their URLs are added to. */
async function blockRequests(page, pattern) {
    const sent = [];
    await page.route(pattern, route => {
        sent.push(route.request().url());
        return route.abort();
    });
    return sent;
}

/** The link of the first record in the grid table named `table`. */
function firstRecord(page, table) {
    return page.getByRole('table', { name: table }).getByRole('rowheader').getByRole('link').first();
}

/** Clicks a save button and expects Magento's success message on a native page. */
async function saveAndExpect(page, button, message) {
    await button.click();
    await expectMessage(page, message);
    await expectNative(page);
}

/** The product editor's Save button. */
function productSaveButton(page) {
    return page.getByRole('group', { name: 'Product editor controls' }).getByRole('button', { name: 'Save Product' });
}

/** Submits the product form and returns what it posted, without saving. */
async function captureProductSave(page) {
    return capturePost(page, /\/catalog\/product\/save\//, () => productSaveButton(page).click());
}

/**
 * Opens a new, unsaved product of a type through Catalog > Products' "Add product of type" list
 * (`label` as Magento lists it, for example 'Bundle Product'). Returns false when the type is not offered.
 */
async function openNewProduct(page, label) {
    await openFromMenu(page, 'catalog/product/');
    const link = page.getByRole('region', { name: 'Products', exact: true }).locator('details a').filter({ hasText: new RegExp(`^${label}$`) });
    if (!(await link.count())) return false;
    await gotoLink(page, await link.getAttribute('href'));
    await expect(page).toHaveURL(/\/catalog\/product\/new\//);
    await expectNative(page);
    return true;
}

/**
 * Opens a product from the first page of Catalog > Products whose type icon is named `typeLabel`
 * (for example 'Simple Product'). Returns its name, or null when the first page has none.
 */
async function openProductOfType(page, typeLabel) {
    await openFromMenu(page, 'catalog/product/');
    const rows = page.getByRole('region', { name: 'Products', exact: true }).getByRole('table', { name: 'Products' })
        .getByRole('row').filter({ has: page.getByRole('img', { name: typeLabel, exact: true }) });
    if (!(await rows.count())) return null;
    const link = rows.first().getByRole('rowheader').getByRole('link').last();
    const name = (await link.innerText()).trim();
    await link.click();
    await expect(page).toHaveURL(/\/catalog\/product\/edit\/id\/\d+\//);
    await expectNative(page);
    return name;
}

/**
 * Deletes every product whose name or SKU contains `term` (by default the throwaway prefix) with the products
 * grid's bulk Delete, then clears the grid's search again (the grid remembers it per administrator).
 */
async function deleteProducts(page, term = THROWAWAY_PREFIX) {
    await openFromMenu(page, 'catalog/product/');
    const region = page.getByRole('region', { name: 'Products', exact: true });
    const search = region.getByRole('searchbox', { name: 'Search Products' });
    try {
        for (let round = 0; round < 5; round++) {
            await search.fill(term);
            await search.press('Enter');
            await expect(page).toHaveURL(url => new URL(url).searchParams.get('search') === term);
            const rows = region.getByRole('table', { name: 'Products' }).getByRole('rowheader')
                .filter({ hasText: term });
            if (!(await rows.count())) return;
            await region.getByRole('checkbox', { name: 'Select all on this page' }).check();
            await region.getByRole('group', { name: 'Actions for the selected records' }).getByRole('button', { name: 'Delete' }).click();
            const dialog = page.getByRole('alertdialog');
            await dialog.getByRole('button', { name: /^(Delete|OK)/ }).click();
            await expectMessage(page, /have been deleted/);
        }
    } finally {
        await openFromMenu(page, 'catalog/product/');
        if (await search.inputValue()) {
            await search.fill('');
            await search.press('Enter');
            await expect(page).toHaveURL(url => !new URL(url).searchParams.get('search'));
        }
    }
}

/**
 * Plain DOM checks of a page's accessibility basics: no duplicate ids, a name for every form control and button,
 * a label for every dialog. Hidden elements and Magento's own legacy markup inside frames are not checked.
 * Returns the problems found, so a test can print them all at once.
 */
async function accessibilityProblems(page, root = 'body') {
    return page.locator(root).first().evaluate(scope => {
        const problems = [];
        const visible = element => !!(element.offsetWidth || element.offsetHeight || element.getClientRects().length)
            && getComputedStyle(element).visibility !== 'hidden';
        const describe = element => element.outerHTML.replace(/\s+/g, ' ').slice(0, 400);
        const textOf = id => document.getElementById(id)?.textContent.trim() ?? '';
        const name = element => {
            const labelledBy = (element.getAttribute('aria-labelledby') || '').split(/\s+/).filter(Boolean)
                .map(textOf).join(' ').trim();
            if (labelledBy) return labelledBy;
            const label = element.getAttribute('aria-label')?.trim();
            if (label) return label;
            if (element.labels?.length) {
                const text = [...element.labels].map(item => item.textContent.trim()).join(' ').trim();
                if (text) return text;
            }
            if (/^(BUTTON|A|SUMMARY)$/.test(element.tagName) || ['button', 'menuitem', 'tab', 'option'].includes(element.getAttribute('role'))) {
                const text = element.textContent.trim();
                if (text) return text;
                const image = element.querySelector('img[alt]:not([alt=""]), svg[aria-label], [role="img"][aria-label]');
                if (image) return image.getAttribute('alt') || image.getAttribute('aria-label');
            }
            if (element.tagName === 'INPUT' && ['submit', 'reset', 'button'].includes(element.type)) return element.value;
            return element.getAttribute('title')?.trim() || '';
        };

        const ids = new Map();
        for (const element of document.querySelectorAll('[id]')) {
            if (element.closest('template')) continue;
            ids.set(element.id, (ids.get(element.id) || 0) + 1);
        }
        for (const [id, count] of ids) {
            if (count > 1 && id) problems.push(`id "${id}" is used ${count} times`);
        }

        const controls = scope.querySelectorAll('input:not([type="hidden"]), select, textarea, button, [role="button"], [role="switch"], [role="checkbox"], [role="combobox"], [role="menuitem"], [role="tab"]');
        for (const control of controls) {
            if (!visible(control) || control.closest('[aria-hidden="true"], [inert]')) continue;
            if (!name(control)) problems.push(`no accessible name: ${describe(control)}`);
        }
        // A closed dialog may fill its title only when it opens: it needs a label, or a title element to point to.
        for (const dialog of scope.querySelectorAll('dialog, [role="dialog"], [role="alertdialog"]')) {
            const open = dialog.open || (dialog.matches('[popover]') && dialog.matches(':popover-open'));
            const labelled = open ? name(dialog)
                : dialog.getAttribute('aria-label')?.trim() || (dialog.getAttribute('aria-labelledby') || '').split(/\s+/)
                    .filter(Boolean).every(id => document.getElementById(id)) && dialog.getAttribute('aria-labelledby');
            if (!labelled) problems.push(`dialog without a label: ${describe(dialog)}`);
        }
        return problems;
    });
}

module.exports = {
    test, expect, navigation, withAdminPage, openFromMenu, openFromMenuIfPresent, gotoLink, fallbackReport, expectNative, expectMessage,
    uniqueValue, throwawayName, parseFormBody, capturePost, blockRequests, firstRecord, saveAndExpect, productSaveButton,
    captureProductSave,
    openNewProduct, openProductOfType, deleteProducts, accessibilityProblems,
};
