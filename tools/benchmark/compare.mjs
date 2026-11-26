import { readFile } from 'node:fs/promises';
import { quantiles } from './metrics.mjs';

const files = process.argv.slice(2);
if (!files.length || files.length % 2) throw new Error('Usage: node compare.mjs stock.json hyva.json [stock.json hyva.json ...]');
if (new Set(files).size !== files.length) throw new Error('Provide distinct benchmark reports for each arm');
const reports = await Promise.all(files.map(async file => JSON.parse(await readFile(file, 'utf8'))));
const first = reports[0];
if (reports.some((report, index) => report.stack !== (index % 2 ? 'hyva' : 'stock') || report.browser !== first.browser
    || JSON.stringify(report.environment) !== JSON.stringify(first.environment))) {
    throw new Error('Mismatched benchmark stacks, browser or environment');
}

const grouped = (stack, key) => Map.groupBy(reports.filter(report => report.stack === stack).flatMap(report => report[key] ?? []),
    entry => [entry.scenario, entry.cache, entry.concurrency].join('/'));
const baseline = grouped('stock', 'samples');
const next = grouped('hyva', 'samples');
const stockRates = grouped('stock', 'rounds');
const nativeRates = grouped('hyva', 'rounds');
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
    if (sample.scenario === 'configuration-scope') {
        return sample.scopeStore ? JSON.stringify([sample.section, sample.scopeStore]) : null;
    }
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
        const clean = newSamples.filter(sample => !sample.error && !sample.firstPartyFailures && sample.renderer === 'native');
        differences.push({ scenario: name, nativeOnly: true, samples: newSamples.length,
            failed: newSamples.length - clean.length, native: quantiles(clean, 'readyMs') });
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
    differences.push({
        scenario: name, comparable, ...filters,
        stockSamples: oldSamples.length, nativeSamples: newSamples.length, stockOutcomes: oldSet.size, nativeOutcomes: newSet.size,
        ...(comparable ? {
            readyMs: { stock: quantiles(oldSamples, 'readyMs'), native: quantiles(newSamples, 'readyMs') },
            ttfbMs: { stock: quantiles(oldSamples, 'ttfbMs'), native: quantiles(newSamples, 'ttfbMs') },
            completedPerSecond: { stock: throughput(stockRates.get(name)), native: throughput(nativeRates.get(name)) },
            browserRequests: { stock: quantiles(oldSamples, 'requests').p50, native: quantiles(newSamples, 'requests').p50 },
            encodedHtmlBytes: { stock: quantiles(oldSamples, 'htmlBytes').p50, native: quantiles(newSamples, 'htmlBytes').p50 },
            encodedScriptAndCssBytes: {
                stock: quantiles(oldSamples, 'jsCssBytes').p50,
                native: quantiles(newSamples, 'jsCssBytes').p50,
            },
        } : {}),
    });
}

console.log(JSON.stringify(differences, null, 2));
if (differences.some(result => result.nativeOnly ? result.failed > 0 : !result.comparable)) process.exitCode = 1;
