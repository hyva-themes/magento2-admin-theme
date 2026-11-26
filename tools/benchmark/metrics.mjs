export function quantiles(samples, key) {
    const values = samples.map(sample => sample[key]).filter(Number.isFinite).sort((a, b) => a - b);
    return Object.fromEntries([50, 95, 99].map(percentile => [
        `p${percentile}`, values.length ? values[Math.ceil(values.length * percentile / 100) - 1] : null,
    ]));
}
