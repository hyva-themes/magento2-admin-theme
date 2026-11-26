import { spawn } from 'node:child_process';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { StringDecoder } from 'node:string_decoder';
import { setTimeout as delay } from 'node:timers/promises';

export async function waitFor(label, observe, timeout) {
    const deadline = performance.now() + timeout;
    while (performance.now() < deadline) {
        const result = await Promise.resolve().then(observe).catch(() => false);
        if (result) return result;
        await delay(50);
    }
    throw new Error(label);
}

export async function launchChrome(executable, insecure = false) {
    const profile = await mkdtemp(join(tmpdir(), 'hyva-admin-bench-'));
    const child = spawn(executable, [
        '--headless', '--remote-debugging-pipe', '--disable-gpu', '--no-first-run',
        '--no-default-browser-check', '--disable-background-networking', '--disable-component-update',
        `--user-data-dir=${profile}`, ...(insecure ? ['--ignore-certificate-errors'] : []), 'about:blank',
    ], { stdio: ['ignore', 'ignore', 'ignore', 'pipe', 'pipe'] });
    const pending = new Map();
    const subscribers = new Map();
    const decoder = new StringDecoder('utf8');
    let id = 0;
    let buffer = '';
    let stopped = false;

    const fail = () => {
        stopped = true;
        for (const command of pending.values()) command.reject(new Error('Chromium control pipe closed'));
        pending.clear();
    };
    child.once('error', fail);
    child.once('exit', fail);
    child.stdio[3].on('error', fail);
    child.stdio[4].on('error', fail);
    child.stdio[4].on('data', chunk => {
        buffer += decoder.write(chunk);
        let end;
        while ((end = buffer.indexOf('\0')) !== -1) {
            const raw = buffer.slice(0, end);
            buffer = buffer.slice(end + 1);
            if (!raw) continue;
            const message = JSON.parse(raw);
            if (message.id) {
                const command = pending.get(message.id);
                pending.delete(message.id);
                if (message.error) command?.reject(new Error(`Chromium ${command.method} failed`));
                else command?.resolve(message.result);
            } else {
                subscribers.get(message.sessionId)?.(message.method, message.params);
            }
        }
    });

    function call(method, params = {}, sessionId) {
        if (stopped) return Promise.reject(new Error('Chromium is not running'));
        return new Promise((resolve, reject) => {
            const commandId = ++id;
            const timeout = setTimeout(() => {
                pending.delete(commandId);
                reject(new Error(`Chromium ${method} timed out`));
            }, 30000);
            pending.set(commandId, {
                method,
                resolve(value) { clearTimeout(timeout); resolve(value); },
                reject(error) { clearTimeout(timeout); reject(error); },
            });
            child.stdio[3].write(JSON.stringify({ id: commandId, method, params, sessionId }) + '\0');
        });
    }

    const close = async () => {
        if (!stopped) await Promise.race([call('Browser.close').catch(() => {}), delay(1000)]);
        if (child.exitCode === null && child.signalCode === null && !stopped) child.kill();
        await rm(profile, { recursive: true, force: true, maxRetries: 10, retryDelay: 100 });
    };

    try {
        const { product } = await call('Browser.getVersion');
        return {
            product,
            close,
            async newPage(width, height) {
                const { browserContextId } = await call('Target.createBrowserContext', { disposeOnDetach: true });
                const { targetId } = await call('Target.createTarget', { url: 'about:blank', browserContextId });
                const { sessionId } = await call('Target.attachToTarget', { targetId, flatten: true });
                const invoke = (method, params) => call(method, params, sessionId);
                await Promise.all([
                    invoke('Page.enable'), invoke('Network.enable'),
                    invoke('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: false }),
                ]);
                return {
                    call: invoke,
                    events(listener) { subscribers.set(sessionId, listener); },
                    async evaluate(fn, ...args) {
                        const expression = `(${fn})(...${JSON.stringify(args)})`;
                        const response = await invoke('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
                        if (response.exceptionDetails) throw new Error('Benchmark page evaluation failed');
                        return response.result?.value;
                    },
                    async goto(url) {
                        const result = await invoke('Page.navigate', { url });
                        if (result.errorText) throw new Error('Benchmark navigation failed');
                    },
                    async close() {
                        subscribers.delete(sessionId);
                        await call('Target.disposeBrowserContext', { browserContextId });
                    },
                };
            },
        };
    } catch (error) {
        await close();
        throw error;
    }
}
