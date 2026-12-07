/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * User settings: the signed-in admin's own settings documents, one per registered code, kept on the server
 * (hyva_admin_user) and copied into this browser's localStorage as `hyva-admin:<code>:<scope>` for fast pages.
 * Runs in the head, before appearance.js; printed (with its configuration) only while an admin is signed in.
 *
 *   hyvaAdminUserSettings.get(code)          the local copy (an object), or null
 *   hyvaAdminUserSettings.load(code)         a promise of the server's copy, reconciled with the local one
 *   hyvaAdminUserSettings.set(code, value)   saves locally now and on the server shortly after
 *   hyvaAdminUserSettings.merge(code, patch) applies a JSON Merge Patch (null removes a key) and saves the result
 *   hyvaAdminUserSettings.delete(code)       forgets the document here and on the server
 *   hyvaAdminUserSettings.flush()            sends pending changes now
 *   hyvaAdminUserSettings.onChange(code, fn) fn(value, source) on every change; returns a function that stops it
 *
 * A script that may run first queues itself: (window.hyvaAdminUserSettings ||= []).push(api => ...).
 *
 * Reconciling (on every page for inline codes, from load() for the rest): a document equal to the local copy
 * marks it synced. The local copy wins while it has changes the server hasn't confirmed, if the server is still at
 * the version those changes started from or they are newer than the server's (by the server's clock); anything
 * else takes the server's copy. With no server row, a local copy that was never synced (the first page after an
 * upgrade) is sent up once; one that was synced was deleted elsewhere and goes too. Last write wins.
 */
(() => {
    const queued = Array.isArray(window.hyvaAdminUserSettings) ? window.hyvaAdminUserSettings : [];
    const scope = document.querySelector('meta[name="hyva-admin-appearance-scope"]')?.content;
    let config = null;
    try {
        config = JSON.parse(document.getElementById('hyva-admin-user-settings')?.textContent || 'null');
    } catch {
        // Without its configuration the client stays out of the way; scripts keep their own local copies.
    }
    if (!scope || !config?.url || typeof config.codes !== 'object') return;

    const codes = config.codes;
    const delay = 600;
    const skew = config.now ? Date.now() - Number(config.now) * 1000 : 0;
    const serverNow = () => Date.now() - skew;
    const cacheKey = code => `hyva-admin:${code}:${scope}`;
    const syncKey = `hyva-admin:user-settings:${scope}`;
    const memory = new Map();
    const listeners = new Set();
    const timers = new Map();
    const inflight = new Map();
    const loads = new Map();

    const isObject = value => value !== null && typeof value === 'object' && !Array.isArray(value);
    // PHP writes an empty object as [], so an empty array and an empty object are the same document.
    const normalise = value => (Array.isArray(value) && value.length === 0 ? {} : value);
    const copy = value => (value === null || value === undefined ? null : JSON.parse(JSON.stringify(value)));

    function equal(first, second) {
        first = normalise(first);
        second = normalise(second);
        if (first === second) return true;
        if (typeof first !== 'object' || typeof second !== 'object' || first === null || second === null
            || Array.isArray(first) !== Array.isArray(second)) {
            return false;
        }
        const keys = Object.keys(first);
        return keys.length === Object.keys(second).length
            && keys.every(key => Object.hasOwn(second, key) && equal(first[key], second[key]));
    }

    function mergePatch(target, patch) {
        if (!isObject(patch)) return copy(patch);
        const result = isObject(normalise(target)) ? { ...normalise(target) } : {};
        for (const [key, value] of Object.entries(patch)) {
            if (value === null) {
                delete result[key];
            } else {
                result[key] = mergePatch(result[key], value);
            }
        }
        return result;
    }

    /* ---------- Local copies ---------- */

    function read(key) {
        try {
            const raw = window.localStorage.getItem(key);
            return raw === null ? undefined : JSON.parse(raw);
        } catch {
            return memory.get(key);
        }
    }

    function write(key, value) {
        memory.set(key, value);
        try {
            if (value === undefined) {
                window.localStorage.removeItem(key);
            } else {
                window.localStorage.setItem(key, JSON.stringify(value));
            }
        } catch {
            // Storage is full or unavailable: this page keeps its copy in memory.
        }
    }

    function readLocal(code) {
        const value = read(cacheKey(code));
        return value === undefined || value === null ? undefined : normalise(value);
    }

    // Per code: the server version last seen, its time, and whether local changes still need sending.
    function readSync(code) {
        const sync = read(syncKey);
        return isObject(sync) && isObject(sync[code]) ? sync[code] : null;
    }

    function writeSync(code, state) {
        const sync = read(syncKey);
        const next = isObject(sync) ? { ...sync } : {};
        if (state) {
            next[code] = state;
        } else {
            delete next[code];
        }
        write(syncKey, next);
    }

    function notify(code, value, source) {
        listeners.forEach(listener => {
            if (listener.code === code) {
                try {
                    listener.callback(copy(value), source);
                } catch (error) {
                    console.error(error);
                }
            }
        });
        window.dispatchEvent(new CustomEvent('hyva-admin-user-settings-change', {
            detail: { code, value: copy(value), source },
        }));
    }

    /* ---------- The server ---------- */

    function body(code, value) {
        const params = new URLSearchParams({ form_key: config.formKey || window.FORM_KEY || '', isAjax: 'true', code });
        if (value === undefined) {
            params.set('action', 'delete');
        } else {
            params.set('action', 'set');
            params.set('value', JSON.stringify(value));
        }
        return params;
    }

    function request(params, keepalive = false) {
        return fetch(config.url, {
            method: 'POST',
            body: params,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            keepalive,
        }).then(async response => {
            const data = await response.json().catch(() => null);
            if (!data?.ok) {
                const error = new Error(data?.message || `User settings request failed (${response.status}).`);
                error.status = response.status;
                throw error;
            }
            return data;
        });
    }

    function confirmed(code, changedAt, data) {
        // Only when nothing changed while the request was out; a later change sends itself.
        if (readSync(code)?.changedAt !== changedAt) return;
        writeSync(code, data.version ? { version: data.version, updatedAt: data.updatedAt, pending: false } : null);
    }

    function push(code, keepalive = false) {
        window.clearTimeout(timers.get(code));
        timers.delete(code);
        const sync = readSync(code);
        if (!sync?.pending) return Promise.resolve();
        if (inflight.has(code) && !keepalive) {
            return inflight.get(code).then(() => push(code));
        }

        const params = body(code, readLocal(code));
        const changedAt = sync.changedAt;
        // A browser without keepalive fetch sends a beacon instead, which outlives the page but has no answer.
        const sent = keepalive && !('keepalive' in Request.prototype) && navigator.sendBeacon
            ? Promise.resolve(navigator.sendBeacon(config.url, params)).then(() => null)
            : request(params, keepalive);
        const done = sent.then(data => {
            if (data) confirmed(code, changedAt, data);
        }).catch(error => {
            // A rejected document stays local; a network failure is sent again on the next change or page.
            if (error?.status >= 400 && error.status < 500 && error.status !== 403) {
                console.warn(`User setting "${code}" was not saved: ${error.message}`);
                if (readSync(code)?.changedAt === changedAt) writeSync(code, { ...readSync(code), pending: false });
            }
        }).finally(() => {
            if (inflight.get(code) === done) inflight.delete(code);
        });
        inflight.set(code, done);

        return done;
    }

    function schedule(code) {
        window.clearTimeout(timers.get(code));
        timers.set(code, window.setTimeout(() => push(code), delay));
    }

    function store(code, value) {
        const base = readSync(code);
        write(cacheKey(code), value);
        writeSync(code, { version: base?.version ?? null, updatedAt: base?.updatedAt ?? null, pending: true,
            changedAt: serverNow() });
        notify(code, value ?? null, 'local');
        schedule(code);
    }

    /* ---------- Reconciling ---------- */

    // entry: the server's {value, version, updatedAt}, or null when it has none.
    function reconcile(code, entry) {
        const local = readLocal(code);
        const sync = readSync(code);
        if (entry === null) {
            if (local === undefined) {
                if (!sync?.pending) writeSync(code, null);
                else schedule(code);
            } else if (sync?.pending || !sync?.version) {
                if (!sync?.pending) writeSync(code, { version: null, updatedAt: null, pending: true, changedAt: serverNow() });
                schedule(code);
            } else {
                write(cacheKey(code), undefined);
                writeSync(code, null);
                notify(code, null, 'server');
            }
            return;
        }

        const value = normalise(entry.value);
        const synced = { version: entry.version, updatedAt: entry.updatedAt, pending: false };
        if (local !== undefined && equal(local, value)) {
            writeSync(code, synced);
        } else if (sync?.pending && (sync.version === entry.version || sync.changedAt > entry.updatedAt * 1000)) {
            schedule(code);
        } else {
            write(cacheKey(code), value);
            writeSync(code, synced);
            notify(code, value, 'server');
        }
    }

    Object.entries(config.entries || {}).forEach(([code, entry]) => {
        if (codes[code]?.inline) reconcile(code, entry && typeof entry === 'object' ? entry : null);
    });

    /* ---------- API ---------- */

    function check(code) {
        if (Object.hasOwn(codes, code)) return true;
        console.warn(`User setting "${String(code)}" isn't registered.`);
        return false;
    }

    const api = {
        has: code => Object.hasOwn(codes, code),
        get(code) {
            return Object.hasOwn(codes, code) ? copy(readLocal(code) ?? null) : null;
        },
        load(code) {
            if (!check(code)) return Promise.resolve(null);
            if (codes[code].inline) return Promise.resolve(api.get(code));
            if (!loads.has(code)) {
                const params = new URLSearchParams({ form_key: config.formKey || '', isAjax: 'true', code, action: 'get' });
                loads.set(code, request(params).then(data => {
                    reconcile(code, data.version ? data : null);
                    return api.get(code);
                }).catch(error => {
                    loads.delete(code);
                    console.warn(`User setting "${code}" could not be loaded: ${error.message}`);
                    return api.get(code);
                }));
            }
            return loads.get(code);
        },
        set(code, value) {
            if (!check(code) || value === null || typeof value !== 'object') return false;
            const json = JSON.stringify(value);
            if (json.length > codes[code].maxSize) {
                console.warn(`User setting "${code}" is too large to save.`);
                return false;
            }
            store(code, JSON.parse(json));
            return true;
        },
        merge(code, patch) {
            if (!check(code) || !isObject(patch)) return null;
            const value = mergePatch(readLocal(code) ?? {}, patch);
            return api.set(code, value) ? copy(value) : null;
        },
        delete(code) {
            if (!check(code)) return false;
            store(code, undefined);
            return true;
        },
        flush() {
            return Promise.all(Object.keys(codes).map(code => push(code)));
        },
        onChange(code, callback) {
            const listener = { code, callback };
            listeners.add(listener);
            return () => listeners.delete(listener);
        },
        mergePatch,
        // Queued callbacks and late ones alike get the API.
        push(callback) {
            try {
                callback(api);
            } catch (error) {
                console.error(error);
            }
        },
    };
    window.hyvaAdminUserSettings = api;

    // Another tab changed a local copy.
    window.addEventListener('storage', event => {
        if (!event.key?.startsWith('hyva-admin:') || !event.key.endsWith(`:${scope}`)) return;
        const code = event.key.slice('hyva-admin:'.length, -(scope.length + 1));
        if (!Object.hasOwn(codes, code)) return;
        notify(code, readLocal(code) ?? null, 'storage');
    });

    // Leaving the page sends this page's changes at once, with keepalive so they outlive it. Older unconfirmed
    // changes wait for the next reconcile, which can tell whether the server moved on meanwhile.
    const leave = () => [...timers.keys()].forEach(code => push(code, true));
    window.addEventListener('pagehide', leave);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') leave();
    });

    queued.forEach(callback => typeof callback === 'function' && api.push(callback));
})();
