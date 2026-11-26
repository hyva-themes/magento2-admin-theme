import { execFile, spawn } from 'node:child_process';
import { once } from 'node:events';
import { writeFile } from 'node:fs/promises';
import { setTimeout as delay } from 'node:timers/promises';
import { parseArgs, promisify } from 'node:util';

const docker = promisify(execFile);

async function readCgroup(container) {
    const { stdout } = await docker('docker', ['exec', container, 'cat',
        '/sys/fs/cgroup/cpu.stat', '/sys/fs/cgroup/memory.current'], { timeout: 3000 });
    const usage = stdout.match(/^usage_usec (\d+)$/m);
    const memory = stdout.trim().split('\n').at(-1);
    if (!usage || !/^\d+$/.test(memory)) throw new Error('Docker cgroup v2 data is unavailable');
    return { cpuUs: Number(usage[1]), memoryBytes: Number(memory) };
}

async function main() {
    const args = process.argv.slice(2);
    const separator = args.indexOf('--');
    if (separator === -1) throw new Error('Pass the benchmark command after --');
    const [executable, ...commandArgs] = args.slice(separator + 1);
    const { values } = parseArgs({ args: args.slice(0, separator), options: {
        container: { type: 'string', multiple: true },
        output: { type: 'string' },
        interval: { type: 'string', default: '1000' },
    } });
    const containers = [...new Set(values.container ?? [])];
    const interval = Number(values.interval);
    if (!executable || !values.output || !containers.length || !containers.every(name => /^admin-benchmark-[\w-]+$/.test(name))
        || !Number.isInteger(interval) || interval < 500 || interval > 10000) {
        throw new Error('Provide --container admin-benchmark-<name>, --output <file>, and an optional --interval 500–10000');
    }

    const baseline = await Promise.allSettled(containers.map(readCgroup));
    if (baseline.some(result => result.status === 'rejected')) {
        const failed = containers.filter((_, index) => baseline[index].status === 'rejected');
        throw new Error(`Could not read cgroup v2 counters for ${failed.join(', ')}`);
    }
    const stats = Object.fromEntries(containers.map((container, index) => [container, {
        baseline: baseline[index].value, latest: baseline[index].value,
        peakBytes: baseline[index].value.memoryBytes, samples: 1, failures: 0,
    }]));

    async function sample() {
        const observations = await Promise.allSettled(containers.map(readCgroup));
        observations.forEach((result, index) => {
            const counter = stats[containers[index]];
            if (result.status === 'rejected') {
                counter.failures++;
                counter.lastSampleFailed = true;
            } else {
                counter.latest = result.value;
                counter.peakBytes = Math.max(counter.peakBytes, result.value.memoryBytes);
                counter.samples++;
                counter.lastSampleFailed = false;
            }
        });
    }

    const started = performance.now();
    const child = spawn(executable, commandArgs, { stdio: 'inherit' });
    const finished = once(child, 'exit');
    const monitor = new AbortController();
    const sampling = (async () => {
        for (;;) {
            await delay(interval, undefined, { signal: monitor.signal });
            await sample();
        }
    })().catch(error => { if (error.name !== 'AbortError') throw error; });

    let exitCode;
    let signal;
    try {
        [exitCode, signal] = await finished;
    } finally {
        monitor.abort();
        await sampling;
    }
    const elapsedMs = performance.now() - started;
    await sample();
    const report = {
        elapsedMs, intervalMs: interval, commandExitCode: exitCode, commandSignal: signal,
        containers: Object.fromEntries(Object.entries(stats).map(([container, counter]) => {
            const cpuUs = counter.latest.cpuUs - counter.baseline.cpuUs;
            return [container, {
                cpuMs: counter.lastSampleFailed || cpuUs < 0 ? null : cpuUs / 1000,
                initialMemoryBytes: counter.baseline.memoryBytes, finalMemoryBytes: counter.lastSampleFailed ? null : counter.latest.memoryBytes,
                peakSampledMemoryBytes: counter.peakBytes, samples: counter.samples, sampleFailures: counter.failures,
            }];
        })),
    };
    await writeFile(values.output, JSON.stringify(report, null, 2) + '\n', { encoding: 'utf8', flag: 'wx', mode: 0o600 });
    process.exitCode = exitCode || (signal || Object.values(report.containers).some(counter => counter.cpuMs === null) ? 1 : 0);
}

main().catch(error => {
    console.error(error.code === 'ENOENT' ? 'The benchmark command or Docker is missing' : error.message);
    process.exitCode = 1;
});
