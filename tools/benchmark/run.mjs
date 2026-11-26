import { createHash } from 'node:crypto';
import { readFile, writeFile } from 'node:fs/promises';
import { setTimeout as delay } from 'node:timers/promises';
import { parseArgs } from 'node:util';
import { launchChrome, waitFor } from './chrome.mjs';
import { quantiles } from './metrics.mjs';

const routes = {
    products: '/catalog/product/index/',
    orders: '/sales/order/index/',
    categories: '/catalog/category/index/',
    configuration: '/system_config/',
};
const detailRoutes = { products: '/catalog/product/edit/', orders: '/sales/order/view/' };

function positive(value, label, max = 50) {
    const result = Number(value);
    if (!Number.isInteger(result) || result < 1 || result > max) throw new Error(`Invalid ${label}`);
    return result;
}

function safeUrl(value, origin, route) {
    const url = new URL(value, origin);
    if (url.origin !== origin || url.username || url.password || (route && !url.pathname.includes(route))) {
        throw new Error('Magento returned an unexpected benchmark route');
    }
    return url.href;
}

function readFilters(value, kind) {
    const filters = JSON.parse(value);
    if (!filters || typeof filters !== 'object' || Array.isArray(filters)) throw new Error('Invalid grid filters');
    const allowed = kind === 'orders' ? ['status', 'store_id', 'created_at'] : ['store_id', 'sku', 'status'];
    const params = [];
    for (const [name, filter] of Object.entries(filters)) {
        if (!allowed.includes(name)) throw new Error('Unsupported benchmark filter');
        if (name === 'created_at') {
            if (!filter || typeof filter !== 'object' || Array.isArray(filter)) throw new Error('Invalid order date range');
            for (const [bound, date] of Object.entries(filter)) {
                if (!['from', 'to'].includes(bound) || typeof date !== 'string') throw new Error('Invalid order date range');
                params.push([`filters[${name}][${bound}]`, date]);
            }
        } else {
            if (!['string', 'number'].includes(typeof filter)) throw new Error('Invalid filter value');
            params.push([`filters[${name}]`, String(filter)]);
        }
    }
    if (!params.length) throw new Error('At least one benchmark filter is required');
    return params;
}

async function signIn(browser, fixture, account, width, height, timeout) {
    const page = await browser.newPage(width, height);
    try {
        await page.goto(new URL(fixture.adminPath, fixture.origin).href);
        await waitFor('Magento login form did not load', () => page.evaluate(() => {
            const form = document.querySelector('#login-form');
            return document.readyState !== 'loading' && !!form?.querySelector('[name="login[username]"]')
                && !!form.querySelector('[name="login[password]"]');
        }), timeout);
        await page.evaluate(({ username, password }) => {
            const form = document.querySelector('#login-form');
            form.querySelector('[name="login[username]"]').value = username;
            form.querySelector('[name="login[password]"]').value = password;
            form.requestSubmit();
        }, account);
        const links = await waitFor('Admin login did not reach the dashboard and role menu', () => page.evaluate(() => {
            if (document.readyState === 'loading' || !document.querySelector('#hyva-admin-main, #nav, .admin__menu')) return null;
            return [...document.querySelectorAll('a[href]')].map(link => link.href);
        }), timeout);
        const targets = {};
        for (const [name, route] of Object.entries(routes)) {
            const link = links.find(href => new URL(href).pathname.includes(route));
            if (link) targets[name] = safeUrl(link, fixture.origin, route);
        }
        return { page, targets };
    } catch (error) {
        await page.close();
        throw error;
    }
}

function probe(kind, route, oldTimeOrigin, previousRows, operation) {
    if (!location.pathname.includes(route) || performance.timeOrigin === oldTimeOrigin) return null;
    const paint = performance.getEntriesByName('first-contentful-paint')[0];
    if (!paint) return null;
    const visible = element => !!element && !element.disabled && element.getClientRects().length > 0
        && getComputedStyle(element).visibility !== 'hidden';
    const shell = !!document.querySelector('#hyva-admin-main');
    const frame = document.querySelector('iframe[data-config-frame], iframe[data-product-frame]');
    const doc = frame ? frame.contentDocument : document;
    if (!doc || (frame && !doc.location.pathname.includes(route))) return null;
    const select = selector => doc.querySelector(selector);
    const nav = performance.getEntriesByType('navigation')[0];

    function ready(native) {
        let report;
        try { report = JSON.parse(document.querySelector('[data-hyva-admin-fallback]')?.dataset.hyvaAdminFallback); } catch {}
        const stockAssets = !!document.querySelector('[href*="/adminhtml/Magento/backend/"], [src*="/adminhtml/Magento/backend/"]');
        return {
            renderer: frame ? 'embedded-fallback' : shell && native ? 'native'
                : shell ? 'shell-fallback' : report ? 'legacy-fallback' : stockAssets ? 'stock' : 'legacy-theme',
            fallback: report?.mode ?? null,
            fallbackReasons: report?.reasons?.map(reason => reason.code).filter(Boolean) ?? [],
            readyMs: performance.now(), timeOrigin: performance.timeOrigin,
            ttfbMs: nav?.responseStart ?? null,
            firstContentfulPaintMs: paint.startTime,
        };
    }

    if (kind === 'products' || kind === 'orders') {
        const grid = select('[data-admin-grid]');
        if (grid?.getAttribute('aria-busy') === 'true' || !grid && [...doc.querySelectorAll('.admin__data-grid-loading-mask')].some(visible)) return null;
        const control = select(grid ? '[data-grid-search]' : '.data-grid-search-control');
        const rows = [...doc.querySelectorAll(grid ? '[data-grid-row]' : 'table[data-role="grid"] tbody tr.data-row')].filter(visible);
        const empty = select(grid ? '[data-grid-table] tbody tr:not([data-grid-row])' : '.data-grid-tr-no-data');
        if (!visible(control) || (!rows.length && !visible(empty)) || (grid && !select('[data-grid-ready]'))) return null;
        const detailPath = kind === 'products' ? '/catalog/product/edit/' : '/sales/order/view/';
        const rowLinks = rows.map(row => [...row.querySelectorAll('a[href]')].find(link => link.pathname.includes(detailPath)));
        const rowIds = rowLinks.map(link => link?.pathname.match(/\/(?:id|order_id)\/(\d+)/)?.[1] ?? null);
        if (rowIds.some(id => id === null)) return null;
        const summary = grid?.dataset.gridSummary ?? [...doc.querySelectorAll('.admin__control-support-text')]
            .find(element => /records found/.test(element.textContent))?.textContent ?? '';
        const total = /([\d,]+)\s+(?:results|records found)/.exec(summary)?.[1]?.replaceAll(',', '');
        const pageNumber = Number(select('[data-grid-page-number], [data-ui-id="current-page-input"]')?.value ?? 1);
        const unsavedView = select('.admin__data-grid-action-bookmarks li.action-dropdown-menu-item-last');
        const stockViewDirty = !grid && (pageNumber !== 1 || !!control.value || !!select('[data-action="grid-filter-reset"]'));
        const stockBookmarkDirty = !grid && !!unsavedView && unsavedView.style.display !== 'none';
        const rowIdentity = rowIds.join(',');
        if (operation && (rowIdentity === previousRows || operation.page && pageNumber !== operation.page)) return null;
        return {
            ...ready(!!grid), rows: rows.length, total: total === undefined ? null : Number(total), pageNumber,
            rowIds, detail: rowLinks.find(Boolean)?.href ?? null, rowIdentity, stockViewDirty, stockBookmarkDirty,
        };
    }

    if (kind === 'configuration-search') {
        const results = [...doc.querySelectorAll('dialog[open] [data-admin-search-source="configuration"] [data-admin-search-results] a')];
        if (!results.some(visible)) return null;
        return { ...ready(true), controls: results.length };
    }

    const controls = {
        configuration: {
            marker: '.ha-config-editor', native: '[data-config-group] > summary, [data-config-input]',
            stock: '#config-edit-form .entry-edit-head a, #config-edit-form input:not([type="hidden"]), #config-edit-form select',
        },
        categories: { marker: '[data-category-editor]', native: '[name="name"], [data-field="name"] input', stock: '[data-index="name"] input, [name="name"]' },
        'product-detail': { marker: '[data-product-editor]', native: '[name="product[name]"]', stock: '[name="product[name]"]' },
        'order-detail': { marker: '[data-order-detail]', native: '[data-order-status]', stock: '#order_status, .order-information, .order-view-billing-shipping' },
    }[kind];
    const native = !!select(controls.marker);
    if (kind === 'configuration' && !native && select('#store-change-button') && typeof doc.defaultView.switchScope !== 'function') {
        return null;
    }
    const inputs = [...doc.querySelectorAll(native ? controls.native : controls.stock)];
    if (!inputs.some(visible)) return null;
    if (kind !== 'order-detail' && !visible(doc.querySelector('#save, #save-button, [data-category-save], [data-product-save], button[form="config-edit-form"]'))) return null;
    const names = inputs.map(input => input.name ?? input.id).filter(Boolean);
    const formAction = select('#config-edit-form')?.action ?? '';
    const section = kind === 'configuration' ? (doc.location.pathname + formAction).match(/\/section\/([^/]+)/)?.[1] : null;
    const id = doc.location.pathname.match(/\/(?:id|order_id)\/(\d+)/)?.[1];
    const store = doc.location.pathname.match(/\/store\/([^/]+)(?:\/|$)/)?.[1]
        ?? new URLSearchParams(doc.location.search).get('store');
    const scope = select('#hyva-admin-config-scope')?.selectedOptions?.[0]?.textContent.trim()
        ?? select('#store-change-button')?.textContent.trim();
    const scopedForm = kind === 'product-detail' || kind === 'categories';
    const fieldValue = scopedForm ? inputs.find(visible)?.value : undefined;
    return { ...ready(native), controls: names.length, section: section ?? null, entityId: id ?? null,
        scope: scope || null, scopeStore: kind === 'configuration' ? store : undefined,
        storeId: scopedForm ? Number(store ?? 0) : undefined, fieldValue };
}

function matchesGridOperation(request, kind, operation) {
    const url = new URL(request.url);
    const namespace = kind === 'orders' ? 'sales_order_grid' : 'product_listing';
    const fragment = url.pathname.includes(routes[kind]) && Object.entries(request.headers)
        .some(([name, value]) => name.toLowerCase() === 'x-hyva-admin-grid' && value === 'fragment');
    if (!fragment && !(url.pathname.includes('/mui/index/render/') && url.searchParams.get('namespace') === namespace)) return false;
    if (operation.page) return Number(url.searchParams.get('paging[current]')) === operation.page;
    if (operation.search) return url.searchParams.get('search') === operation.search;
    if (operation.filters) return operation.filters.every(([name, value]) => {
        const sent = url.searchParams.get(name);
        return name.startsWith('filters[created_at]') ? sent?.startsWith(value) : sent === value;
    });
    const sorting = url.searchParams.get('sorting[field]');
    return sorting && (operation.sort !== 'SKU' || sorting === 'sku')
        && (operation.sort !== 'ID' || sorting === (kind === 'orders' ? 'increment_id' : 'entity_id'));
}

function capture(page, origin, matchOperation) {
    const requests = new Map();
    const totals = {
        requests: 0, bytes: 0, htmlBytes: 0, jsBytes: 0, cssBytes: 0, cacheHits: 0,
        networkFailures: 0, httpErrors: 0, firstPartyFailures: 0,
    };
    let lastEvent = performance.now();
    let operationComplete = false;
    page.events((method, event) => {
        if (!method.startsWith('Network.')) return;
        const entry = requests.get(event.requestId);
        if (method === 'Network.requestWillBeSent') {
            if (!['https:', 'http:'].some(protocol => event.request.url.startsWith(protocol))) return;
            totals.requests++;
            if (event.redirectResponse?.encodedDataLength > 0) totals.bytes += event.redirectResponse.encodedDataLength;
            requests.set(event.requestId, {
                type: event.type, cached: false, firstParty: event.request.url.startsWith(`${origin}/`),
                operation: matchOperation?.(event.request),
            });
        } else if (entry && method === 'Network.responseReceived') {
            entry.type = event.type;
            entry.cached ||= event.response.fromDiskCache || event.response.fromPrefetchCache;
            entry.responseOk = event.response.status < 400;
            if (event.response.status >= 400) {
                totals.httpErrors++;
                if (entry.firstParty) totals.firstPartyFailures++;
            }
        } else if (entry && method === 'Network.loadingFinished') {
            operationComplete ||= entry.operation && entry.responseOk;
            totals.bytes += event.encodedDataLength;
            if (entry.cached) totals.cacheHits++;
            const category = { Document: 'htmlBytes', Script: 'jsBytes', Stylesheet: 'cssBytes' }[entry.type];
            if (category) totals[category] += event.encodedDataLength;
            requests.delete(event.requestId);
        } else if (entry && method === 'Network.loadingFailed') {
            if (!event.canceled) {
                totals.networkFailures++;
                if (entry.firstParty) totals.firstPartyFailures++;
            }
            requests.delete(event.requestId);
        } else if (entry && method === 'Network.requestServedFromCache') {
            entry.cached = true;
        } else {
            return;
        }
        lastEvent = performance.now();
    });
    return {
        isOperationComplete: () => operationComplete,
        async done() {
            const deadline = performance.now() + 1500;
            while (performance.now() < deadline && performance.now() - lastEvent < 200) await delay(40);
            page.events(() => {});
            return totals;
        },
    };
}

function updateGrid(operation) {
    const grid = document.querySelector('[data-admin-grid]');
    const choose = selector => document.querySelector(selector);
    const edit = (input, value) => {
        if (!input || input.disabled) return false;
        input.focus();
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        return true;
    };
    if (operation.page) return edit(choose('[data-grid-page-number], [data-ui-id="current-page-input"]'), operation.page);
    if (operation.search) {
        const input = choose('[data-grid-search], .data-grid-search-control');
        if (!edit(input, operation.search)) return false;
        if (grid) input.form.requestSubmit();
        else input.closest('.data-grid-search-control-wrap').querySelector('button.action-submit')?.click();
        return true;
    }
    if (operation.filters) {
        const panel = choose(grid ? '[data-grid-filter-panel]' : '[data-part="filter-form"]');
        const apply = choose(grid ? '[data-grid-apply]' : '[data-action="grid-filter-apply"]');
        if (!panel || !apply) return false;
        if (grid) panel.open = true;
        else choose('[data-action="grid-filter-expand"]')?.click();
        for (const [name, value] of operation.filters) {
            const field = grid ? name : name.replace(/^filters\[([^\]]+)\]/, '$1');
            const input = panel.querySelector(`[name="${CSS.escape(field)}"]`);
            const date = !grid && /^created_at\[/.test(field) && /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
            if (!edit(input, date ? `${date[2]}/${date[3]}/${date[1]}` : value)) return false;
        }
        apply.click();
        return true;
    }
    const headings = [...document.querySelectorAll(grid ? '[data-grid-sort-link]' : 'table[data-role="grid"] th._sortable')];
    const sort = headings.find(element => element.textContent.trim() === operation.sort);
    sort?.click();
    return !!sort;
}

function resetStockGrid() {
    const bookmarks = document.querySelector('.admin__data-grid-action-bookmarks');
    const defaults = [...(bookmarks?.querySelectorAll('.action-dropdown-menu-link') ?? [])]
        .find(link => link.textContent.trim() === 'Default View');
    const page = document.querySelector('[data-ui-id="current-page-input"]');
    if (!defaults || !page) return false;
    defaults.click();
    document.querySelector('[data-action="grid-filter-reset"]')?.click();
    if (page.value !== '1') {
        page.value = '1';
        page.dispatchEvent(new Event('change', { bubbles: true }));
    }
    return true;
}

function findConfiguration(query) {
    document.querySelector('[data-admin-menu-find]')?.click();
    const input = document.querySelector('dialog[open].ha-menu-dialog input[type="search"]');
    if (!input) return false;
    input.value = query;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    return true;
}

function failedPageState(route) {
    const frame = document.querySelector('iframe[data-config-frame], iframe[data-product-frame]');
    const doc = frame?.contentDocument ?? document;
    const visible = selector => [...doc.querySelectorAll(selector)].some(element => !element.disabled
        && element.getClientRects().length > 0 && getComputedStyle(element).visibility !== 'hidden');
    return {
        expectedRoute: location.pathname.includes(route), readyState: doc.readyState, hidden: document.hidden,
        painted: !!performance.getEntriesByName('first-contentful-paint').length,
        shell: !!document.querySelector('#hyva-admin-main'), login: !!doc.querySelector('#login-form'),
        embedded: !!frame, grid: visible('[data-admin-grid], table[data-role="grid"]'),
        name: visible('[data-index="name"] input, [name="name"], [name="product[name]"]'),
        save: visible('#save, #save-button, [data-category-save], [data-product-save], button[form="config-edit-form"]'),
    };
}

function switchConfigurationScope(value) {
    const select = document.querySelector('#hyva-admin-config-scope');
    if (select) {
        const option = [...select.options].find(item => {
            const scope = new URL(item.value, location.origin).pathname.match(/\/store\/([^/]+)\//)?.[1];
            return scope && (value === 'first' || scope === value || item.textContent.trim() === value);
        });
        if (!option) return null;
        select.value = option.value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        return new URL(option.value, location.origin).pathname.match(/\/store\/([^/]+)\//)[1];
    }

    const link = [...document.querySelectorAll('[data-role="stores-list"] a[data-role="store-view-id"][data-value]:not([data-value=""])')]
        .find(item => value === 'first' || value === item.dataset.value || value === item.textContent.trim());
    if (!link) return null;
    link.click();
    return link.dataset.value;
}

async function waitForScope(page, value, previous, route, timeout) {
    return waitFor('Configuration scope did not switch', async () => {
        await page.evaluate(() => {
            const modal = document.querySelector('.modal-popup._show');
            if (modal?.textContent.includes('Please confirm scope switching')) modal.querySelector('button.action-accept')?.click();
        });
        const sample = await page.evaluate(probe, 'configuration', route, previous);
        return sample?.scopeStore === value ? sample : null;
    }, timeout);
}

function digest(rows) {
    return createHash('sha256').update(JSON.stringify(rows)).digest('hex');
}

async function prepare(session, scenario, cache, timeout, origin, stack, totals) {
    const { page, targets } = session;
    const { kind, operation, from, store, configSearch } = scenario;
    const activeRoute = from ?? kind;
    const link = targets[activeRoute];
    if (!link) throw new Error(`Role menu does not contain ${activeRoute}`);
    await page.call('Network.setCacheDisabled', { cacheDisabled: cache === 'cold' });

    async function navigate(target, pageKind, route) {
        const before = await page.evaluate(() => performance.timeOrigin);
        await page.goto(target);
        return waitFor(`${pageKind} did not expose usable controls`, () => page.evaluate(probe, pageKind, route, before), timeout);
    }

    let initial;
    const grid = Object.hasOwn(detailRoutes, activeRoute);
    if (grid || from || operation || store || cache === 'warm') {
        initial = await navigate(link, activeRoute, routes[activeRoute]);
    }
    if (grid && stack === 'stock') {
        const isDefault = sample => sample && !sample.stockViewDirty && (!totals[activeRoute] || sample.total === totals[activeRoute]);
        if (!isDefault(initial) || initial.stockBookmarkDirty) {
            if (!await page.evaluate(resetStockGrid)) throw new Error('Stock grid default view could not be restored');
            await waitFor('Stock grid did not return to its unfiltered first page', async () => {
                const sample = await page.evaluate(probe, activeRoute, routes[activeRoute]);
                return isDefault(sample) ? sample : null;
            }, timeout);
            // Reopen after Magento saves the working bookmark so the old page data isn't in its in-page cache.
            await delay(2300);
            initial = await navigate(link, activeRoute, routes[activeRoute]);
            if (!isDefault(initial)) throw new Error('Stock grid default view did not persist across navigation');
        }
    }
    if (store && stack === 'stock') {
        await waitFor('Stock Configuration controls did not finish loading', () => page.evaluate(() => document.readyState === 'complete'), timeout);
    }
    let target = link;
    let route = routes[activeRoute];
    if (from && !configSearch) {
        target = safeUrl(initial.detail, origin, detailRoutes[from]);
        route = detailRoutes[from];
        if (cache === 'warm') await navigate(target, kind, route);
    } else if (store && cache === 'warm') {
        const value = await page.evaluate(switchConfigurationScope, store);
        if (!value) throw new Error('Configuration scope control is unavailable');
        await waitForScope(page, value, initial.timeOrigin, route, timeout);
        initial = await navigate(link, activeRoute, route);
    }

    return { page, navigate, target, route, initial, origin };
}

async function measure(prepared, scenario, timeout) {
    const { page, initial, navigate, target, route, origin } = prepared;
    const { name, kind, operation, configSearch, store } = scenario;
    const network = capture(page, origin, operation ? request => matchesGridOperation(request, kind, operation) : undefined);
    let observed;
    let failure;
    try {
        if (store) {
            const start = await page.evaluate(() => performance.timeOrigin + performance.now());
            const value = await page.evaluate(switchConfigurationScope, store);
            if (!value) throw new Error('Configuration scope control is unavailable');
            observed = await waitForScope(page, value, initial.timeOrigin, route, timeout);
            observed.readyMs = observed.timeOrigin + observed.readyMs - start;
        } else if (operation || configSearch) {
            const start = await page.evaluate(() => performance.timeOrigin + performance.now());
            const started = configSearch ? await page.evaluate(findConfiguration, configSearch) : await page.evaluate(updateGrid, operation);
            if (!started) throw new Error(`${name} control is unavailable`);
            observed = await waitFor(`${name} did not produce results`, async () => {
                if (operation && !network.isOperationComplete()) return null;
                const result = await page.evaluate(probe, kind, route, null, initial.rowIdentity, operation);
                return !scenario.total || result?.total === scenario.total ? result : null;
            }, timeout);
            observed.readyMs = observed.timeOrigin + observed.readyMs - start;
            observed.ttfbMs = null;
            observed.firstContentfulPaintMs = null;
        } else {
            observed = await navigate(target, kind, route);
        }
    } catch (error) {
        failure = error;
        throw error;
    } finally {
        const counters = await network.done();
        if (observed) Object.assign(observed, counters);
        if (failure) failure.benchmark = { ...counters, matchedGridResponse: !!network.isOperationComplete() };
    }
    const { rowIds, rowIdentity, detail, timeOrigin, entityId, fieldValue, stockViewDirty, stockBookmarkDirty, ...sample } = observed;
    if (entityId) sample.entityDigest = digest(entityId);
    if (typeof fieldValue === 'string') sample.fieldDigest = digest(fieldValue);
    sample.jsCssBytes = sample.jsBytes + sample.cssBytes;
    if (rowIds) {
        sample.rowIdsAvailable = rowIds.filter(Boolean).length;
        sample.rowDigest = sample.rowIdsAvailable === rowIds.length ? digest(rowIds) : null;
    }
    return sample;
}

function summarise(samples) {
    const groups = Map.groupBy(samples, sample => [sample.scenario, sample.cache, sample.concurrency, sample.renderer ?? 'unavailable'].join('/'));
    return Array.from(groups, ([group, list]) => {
        const successful = list.filter(sample => !sample.error);
        const percentiles = key => quantiles(successful, key);
        return {
            group, samples: list.length, failures: list.length - successful.length,
            readyMs: percentiles('readyMs'), ttfbMs: percentiles('ttfbMs'), requests: percentiles('requests'),
            htmlBytes: percentiles('htmlBytes'), jsBytes: percentiles('jsBytes'), cssBytes: percentiles('cssBytes'),
            jsCssBytes: percentiles('jsCssBytes'),
        };
    });
}

const { values: options } = parseArgs({ options: {
    stack: { type: 'string' }, output: { type: 'string' }, chrome: { type: 'string' }, credentials: { type: 'string' },
    scenarios: { type: 'string', default: 'products,orders,categories,configuration' }, cases: { type: 'string' },
    concurrency: { type: 'string', default: '1' }, repeats: { type: 'string', default: '5' },
    cache: { type: 'string', default: 'cold,warm' }, timeout: { type: 'string', default: '90' },
    width: { type: 'string', default: '1440' }, height: { type: 'string', default: '940' },
    detail: { type: 'boolean' }, page: { type: 'string' }, 'product-search': { type: 'string' },
    'order-search': { type: 'string' }, 'product-sort': { type: 'string' }, 'order-sort': { type: 'string' },
    'insecure-local-tls': { type: 'boolean' }, 'config-store': { type: 'string' }, 'config-search': { type: 'string' },
    'products-filter': { type: 'string' }, 'orders-filter': { type: 'string' },
    'expect-products': { type: 'string' }, 'expect-orders': { type: 'string' },
    'expect-products-filter': { type: 'string' }, 'expect-orders-filter': { type: 'string' },
    'expect-order-search': { type: 'string' },
} });

async function run() {
    if (!['stock', 'hyva'].includes(options.stack) || !options.output) throw new Error('Provide --stack stock|hyva and --output');
    const credentialPath = options.credentials ?? process.env.HYVA_BENCH_CREDENTIALS;
    const config = credentialPath ? JSON.parse(await readFile(credentialPath, 'utf8')) : {};
    const origin = new URL(process.env.HYVA_BENCH_URL ?? config.baseUrl).origin;
    const host = new URL(origin).hostname;
    if (options['insecure-local-tls'] && !host.endsWith('.test') && !['localhost', '127.0.0.1', '[::1]'].includes(host)) {
        throw new Error('Local TLS override requires a local benchmark host');
    }
    const adminPath = process.env.HYVA_BENCH_ADMIN_PATH ?? config.adminPath ?? '/admin/';
    safeUrl(adminPath, origin);
    const accounts = config.accounts?.length ? config.accounts : [{
        username: process.env.HYVA_BENCH_ADMIN_USER ?? config.username,
        password: process.env.HYVA_BENCH_ADMIN_PASSWORD ?? config.password,
    }];
    const concurrency = options.concurrency.split(',').map(value => positive(value, 'concurrency', 32));
    if (accounts.length < Math.max(...concurrency) || accounts.some(account => !account.username || !account.password)) {
        throw new Error('Provide a separate benchmark account for each concurrent session');
    }
    const repeats = positive(options.repeats, 'repeats', 500);
    const timeout = positive(options.timeout, 'timeout', 600) * 1000;
    const width = positive(options.width, 'width', 3840);
    const height = positive(options.height, 'height', 2160);
    const cacheModes = options.cache.split(',');
    if (cacheModes.some(cache => !['cold', 'warm'].includes(cache))) throw new Error('Cache mode must be cold, warm or cold,warm');
    const configured = options.scenarios.split(',').flatMap(kind => {
        if (!Object.hasOwn(routes, kind)) throw new Error('Invalid benchmark scenario');
        const expected = options[`expect-${kind}`];
        const cases = [{ name: kind, kind, total: expected ? positive(expected, `${kind} total`, 10_000_000) : undefined }];
        if (kind === 'configuration' && options['config-store']) {
            cases.push({ name: 'configuration-scope', kind, store: options['config-store'] });
        }
        if (kind === 'configuration' && options.stack === 'hyva' && options['config-search']) {
            cases.push({ name: 'configuration-search', kind: 'configuration-search', from: 'configuration', configSearch: options['config-search'] });
        }
        if (!Object.hasOwn(detailRoutes, kind)) return cases;
        const prefix = kind === 'products' ? 'product' : 'order';
        if (options[`${kind}-filter`]) {
            const filtered = options[`expect-${kind}-filter`];
            cases.push({ name: `${kind}-filter`, kind, operation: { filters: readFilters(options[`${kind}-filter`], kind) },
                total: filtered ? positive(filtered, `${kind} filtered total`, 10_000_000) : undefined });
        }
        if (options.detail) cases.push({ name: `${prefix}-detail`, kind: `${prefix}-detail`, from: kind });
        if (options.page) cases.push({ name: `${kind}-deep-page`, kind, operation: { page: positive(options.page, 'page', 100000) } });
        if (options[`${prefix}-search`]) cases.push({ name: `${kind}-search`, kind,
            operation: { search: options[`${prefix}-search`] },
            total: kind === 'orders' && options['expect-order-search']
                ? positive(options['expect-order-search'], 'order search total', 1000000) : undefined });
        if (options[`${prefix}-sort`]) cases.push({ name: `${kind}-sort`, kind, operation: { sort: options[`${prefix}-sort`] } });
        return cases;
    });
    const selected = options.cases?.split(',');
    const scenarios = selected ? configured.filter(scenario => selected.includes(scenario.name)) : configured;
    if (selected && selected.some(name => !scenarios.some(scenario => scenario.name === name))) {
        throw new Error('A requested case is missing its workload options');
    }
    const executable = options.chrome ?? process.env.HYVA_BENCH_CHROME;
    if (!executable) throw new Error('Provide --chrome or HYVA_BENCH_CHROME');
    const browser = await launchChrome(executable, options['insecure-local-tls']);
    const samples = [];
    const rounds = [];
    const totals = Object.fromEntries(configured.filter(scenario => scenario.total && scenario.name === scenario.kind)
        .map(({ kind, total }) => [kind, total]));
    try {
        for (const concurrent of concurrency) {
            const sessions = await Promise.all(accounts.slice(0, concurrent).map(account => signIn(browser, { origin, adminPath }, account, width, height, timeout)));
            try {
                for (const cache of cacheModes) {
                    for (const scenario of scenarios) {
                        for (let iteration = 1; iteration <= repeats; iteration++) {
                            const ready = await Promise.allSettled(sessions.map(session => prepare(session, scenario, cache, timeout, origin, options.stack, totals)));
                            const started = performance.now();
                            const observations = await Promise.all(ready.map(async (setup, index) => {
                                const context = { scenario: scenario.name, cache, concurrency: concurrent, iteration, session: index + 1 };
                                try {
                                    if (setup.status === 'rejected') throw setup.reason;
                                    const sample = await measure(setup.value, scenario, timeout);
                                    if (scenario.total !== undefined && sample.total !== scenario.total) {
                                        return { ...context, ...sample, error: 'Grid count differs from the fixture' };
                                    }
                                    return { ...context, ...sample };
                                } catch (error) {
                                    const route = setup.status === 'fulfilled' ? setup.value.route : routes[scenario.from ?? scenario.kind];
                                    const pageState = await sessions[index].page.evaluate(failedPageState, route).catch(() => null);
                                    return { ...context, ...error.benchmark, pageState, error: error.message.replace(/https?:\/\/\S+/g, '[url]') };
                                }
                            }));
                            samples.push(...observations);
                            const elapsedMs = performance.now() - started;
                            const success = observations.filter(sample => !sample.error).length;
                            rounds.push({ scenario: scenario.name, cache, concurrency: concurrent, iteration, elapsedMs, success,
                                throughputsPerSecond: success * 1000 / elapsedMs });
                        }
                        const count = samples.filter(s => s.scenario === scenario.name && s.cache === cache && s.concurrency === concurrent && !s.error).length;
                        console.log(`${options.stack} ${scenario.name} ${cache} ${concurrent} sessions: ${count}/${concurrent * repeats} completed`);
                    }
                }
            } finally {
                await Promise.all(sessions.map(({ page }) => page.close()));
            }
        }
    } finally {
        await browser.close();
    }
    const result = {
        stack: options.stack, browser: browser.product,
        environment: { width, height, cacheModes, repeats, concurrency, workload: digest(scenarios.filter(scenario => !scenario.configSearch)) },
        recordedAt: new Date().toISOString(), samples, rounds, summary: summarise(samples),
    };
    await writeFile(options.output, JSON.stringify(result, null, 2) + '\n', { encoding: 'utf8', mode: 0o600, flag: 'wx' });
    if (samples.some(sample => sample.error || options.stack === 'stock' && sample.renderer !== 'stock')) process.exitCode = 1;
}

run().catch(error => {
    console.error(error.message.replace(/https?:\/\/\S+/g, '[url]'));
    process.exitCode = 1;
});
