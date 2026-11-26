import { readFile } from 'node:fs/promises';

const [stockFile, hyvaFile] = process.argv.slice(2);
if (!stockFile || !hyvaFile) throw new Error('Usage: node compare.mjs stock.json hyva.json');
const [stock, hyva] = await Promise.all([stockFile, hyvaFile].map(async file => JSON.parse(await readFile(file, 'utf8'))));
if (stock.stack !== 'stock' || hyva.stack !== 'hyva' || stock.browser !== hyva.browser
    || JSON.stringify(stock.environment) !== JSON.stringify(hyva.environment)) {
    throw new Error('Mismatched benchmark stacks, browser or environment');
}

const groups = report => Map.groupBy(report.samples, sample => [sample.scenario, sample.cache, sample.concurrency].join('/'));
const workloadRates = report => Map.groupBy(report.rounds ?? [], round => [round.scenario, round.cache, round.concurrency].join('/'));
const baseline = groups(stock);
const next = groups(hyva);
const stockRates = workloadRates(stock);
const nativeRates = workloadRates(hyva);
const names = new Set([...baseline.keys(), ...next.keys()]);

function throughput(rounds) {
    if (!rounds?.length) return null;
    const elapsed = rounds.reduce((total, round) => total + round.elapsedMs, 0);
    const successes = rounds.reduce((total, round) => total + round.success, 0);
    return successes * 1000 / elapsed;
}

function semanticOutcome(sample) {
    if ('rows' in sample) {
        if (sample.total === null || sample.rows > 0 && !sample.rowDigest) return null;
        return JSON.stringify([sample.rows, sample.total, sample.pageNumber, sample.rowDigest]);
    }
    if (sample.scenario.endsWith('-detail') && !sample.entityDigest) return null;
    if (sample.scenario === 'configuration-scope' && !sample.scope) return null;
    if (['product-detail', 'categories'].includes(sample.scenario)) {
        if (!sample.fieldDigest || !Number.isInteger(sample.storeId)) return null;
        return JSON.stringify([sample.storeId, sample.entityDigest, sample.fieldDigest]);
    }
    return JSON.stringify([sample.section, sample.scope, sample.entityDigest]);
}

const differences = [];
for (const name of names) {
    const oldSamples = baseline.get(name) ?? [];
    const newSamples = next.get(name) ?? [];
    if (!oldSamples.length && name.startsWith('configuration-search/')) {
        const metrics = hyva.summary.find(item => item.group === `${name}/native`);
        const failed = newSamples.filter(sample => sample.error || sample.firstPartyFailures || sample.renderer !== 'native').length;
        differences.push({ scenario: name, nativeOnly: true, samples: newSamples.length, failed, native: metrics?.readyMs ?? null });
        continue;
    }
    const native = newSamples.filter(sample => sample.renderer === 'native');
    const filters = {
        missing: !oldSamples.length || !newSamples.length || oldSamples.length !== newSamples.length,
        failed: [...oldSamples, ...newSamples].filter(sample => sample.error).length,
        failedRequests: [...oldSamples, ...newSamples].reduce((total, sample) => total + (sample.firstPartyFailures ?? 0), 0),
        nonStock: oldSamples.filter(sample => !sample.error && sample.renderer !== 'stock').length,
        fallback: newSamples.filter(sample => !sample.error && sample.renderer !== 'native').length,
    };
    const oldSet = new Set(oldSamples.filter(sample => !sample.error).map(semanticOutcome));
    const newSet = new Set(native.map(semanticOutcome));
    const comparable = !filters.missing && !filters.failed && !filters.failedRequests && !filters.nonStock && !filters.fallback
        && oldSet.size === 1 && newSet.size === 1 && !oldSet.has(null) && newSet.has([...oldSet][0]);
    const oldMetrics = stock.summary.find(item => item.group === `${name}/stock`);
    const newMetrics = hyva.summary.find(item => item.group === `${name}/native`);
    differences.push({
        scenario: name, comparable, ...filters,
        stockSamples: oldSamples.length, nativeSamples: newSamples.length, stockOutcomes: oldSet.size, nativeOutcomes: newSet.size,
        ...(comparable && oldMetrics && newMetrics ? {
            readyMs: { stock: oldMetrics.readyMs, native: newMetrics.readyMs },
            ttfbMs: { stock: oldMetrics.ttfbMs, native: newMetrics.ttfbMs },
            completedPerSecond: { stock: throughput(stockRates.get(name)), native: throughput(nativeRates.get(name)) },
            browserRequests: { stock: oldMetrics.requests.p50, native: newMetrics.requests.p50 },
            encodedHtmlBytes: { stock: oldMetrics.htmlBytes.p50, native: newMetrics.htmlBytes.p50 },
            encodedScriptAndCssBytes: {
                stock: oldMetrics.jsCssBytes.p50,
                native: newMetrics.jsCssBytes.p50,
            },
        } : {}),
    });
}

console.log(JSON.stringify(differences, null, 2));
if (differences.some(result => result.nativeOnly ? result.failed > 0 : !result.comparable)) process.exitCode = 1;
