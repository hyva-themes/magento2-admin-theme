/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
let pending = Promise.resolve();

async function request(endpoint, params, options = {}) {
    const url = new URL(endpoint, location.href);
    url.searchParams.set('isAjax', '1');
    for (const [name, value] of Object.entries(params)) url.searchParams.set(name, value);
    const response = await fetch(url, {
        headers, mode: 'same-origin', cache: 'no-store', redirect: 'error',
        signal: AbortSignal.timeout(15000), ...options,
    });
    const result = await response.json();
    if (!response.ok || result?.success !== true) throw new Error('Media Gallery request failed');
    return result;
}

export async function searchMediaAssets(endpoint, parameters, signal) {
    const result = await request(endpoint, parameters, { signal });
    if (!Array.isArray(result.items) || !Number.isSafeInteger(result.total_count) || result.total_count < 0) {
        throw new Error('Invalid Media Gallery result');
    }
    return result;
}

async function getSettings(endpoint, signal = AbortSignal.timeout(15000)) {
    const result = await request(endpoint, {}, { signal });
    if (!result.settings || typeof result.settings !== 'object' || Array.isArray(result.settings)) {
        throw new Error('Invalid Media Gallery settings');
    }
    return result.settings;
}

export async function readMediaSettings(endpoint, signal) {
    await pending;
    return getSettings(endpoint, signal);
}

function validFolderPath(path) {
    return typeof path === 'string' && path.length <= 1024 && !/[\\\x00-\x1f\x7f]/.test(path)
        && path.split('/').every(part => part && part !== '.' && part !== '..');
}

function recentMediaFolders(settings) {
    const folders = settings?.recent_folders;
    return [...new Set((Array.isArray(folders) ? folders : []).slice(0, 8))].filter(validFolderPath);
}

async function loadMediaFolders(endpoint, parent, wholeTree, signal) {
    const url = new URL(endpoint, location.href);
    url.searchParams.set('loadWholeTree', wholeTree ? '1' : '0');
    if (parent) url.searchParams.set('path', parent);
    const response = await fetch(url, { headers, mode: 'same-origin', redirect: 'error', signal });
    const data = response.ok ? await response.json() : null;
    if (!Array.isArray(data)) throw new Error('Invalid Media Gallery folders');
    return parseMediaFolders(data, parent, wholeTree);
}

function parseMediaFolders(data, parent, wholeTree) {
    return data.flatMap(item => {
        const path = item?.path;
        if (!validFolderPath(path) || (parent && (!path.startsWith(parent + '/')
            || path.slice(parent.length + 1).includes('/')))) return [];
        const text = typeof item.text === 'string' && item.text ? item.text : path.split('/').at(-1);
        const children = wholeTree
            ? parseMediaFolders(Array.isArray(item.children) ? item.children : [], path, true)
            : item.children === true;
        return [{ path, text, children }];
    });
}

export function getMediaFolderChildren(endpoint, parent, signal) {
    return loadMediaFolders(endpoint, parent, false, signal);
}

export function getMediaFolderTree(endpoint, signal) {
    return loadMediaFolders(endpoint, '', true, signal);
}

export async function resolveMediaFolders(paths, roots, loadChildren) {
    const parents = new Map();
    function findFolder(path, root) {
        if (path === root.path) return Promise.resolve(root);
        const parent = path.slice(0, path.lastIndexOf('/'));
        if (!parents.has(parent)) {
            parents.set(parent, findFolder(parent, root).then(folder =>
                folder && folder.children !== false ? loadChildren(parent) : []
            ).catch(() => []));
        }
        return parents.get(parent).then(items => items.find(folder => folder.path === path));
    }

    const candidates = await Promise.all(paths.map(path => {
        if (!validFolderPath(path)) return null;
        const root = roots.find(folder => path === folder.path)
            ?? roots.find(folder => path.startsWith(folder.path + '/'));
        return root ? findFolder(path, root) : null;
    }));
    return candidates.filter(Boolean);
}

export function resolveRecentMediaFolders(settings, roots, loadChildren) {
    return resolveMediaFolders(recentMediaFolders(settings), roots, loadChildren);
}

export async function resolveStartingMediaFolder(settings, roots, loadChildren) {
    const preferences = settings.preferences;
    if (!preferences) return null;
    const requested = preferences.default_folder_mode === 'fixed'
        ? [preferences.default_folder] : recentMediaFolders(settings);
    const folders = await resolveMediaFolders([...new Set([...requested, 'wysiwyg'])], roots, loadChildren);
    return folders[0] ?? null;
}

export function rememberMediaFolder(config, path) {
    return updateMediaSettings(config, settings => {
        const folders = recentMediaFolders(settings);
        if (folders[0] === path) return null;
        return { recent_folders: [path, ...folders.filter(folder => folder !== path)].slice(0, 8) };
    });
}

export async function searchMediaLibrary({ endpoint, settingsUrl }, view, params, signal) {
    const query = { all: '1', ...params };
    if (view === 'images') {
        return searchMediaAssets(endpoint, { contentType: 'image/', ...query }, signal);
    }
    if (view === 'duplicates') {
        return searchMediaAssets(endpoint, { ...query, duplicatesOnly: '1' }, signal);
    }

    const settings = await readMediaSettings(settingsUrl, signal);
    const entries = view === 'favourites' ? settings.favourites : settings.recent_assets;
    const ids = (Array.isArray(entries) ? entries : [])
        .map(entry => view === 'favourites' ? entry : entry?.id)
        .filter(id => Number.isSafeInteger(id) && id > 0);
    if (!ids.length) return { items: [], total_count: 0 };
    const data = await searchMediaAssets(endpoint, { ...query, ids: ids.join(',') }, signal);
    if (view === 'recent') data.items.sort((a, b) => ids.indexOf(a?.id) - ids.indexOf(b?.id));
    return data;
}

export function updateMediaSettings(config, createPatch) {
    const update = pending.then(async () => {
        const settings = await getSettings(config.read);
        const patch = createPatch(settings);
        if (!patch) return settings;
        const body = new URLSearchParams({ form_key: config.formKey, settings: JSON.stringify(patch) });
        const result = await request(config.save, {}, { method: 'POST', body });
        return result.settings;
    });
    pending = update.catch(() => {});
    return update;
}
