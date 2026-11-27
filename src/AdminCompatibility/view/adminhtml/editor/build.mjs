/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

import { readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { build } from 'esbuild';

const { metafile } = await build({
    entryPoints: ['tiptap.js'],
    outfile: '../web/js/tiptap.js',
    bundle: true,
    format: 'esm',
    minify: true,
    supported: { 'template-literal': false },
    legalComments: 'eof',
    metafile: true
});

const packages = new Set(Object.keys(metafile.inputs)
    .map(file => file.match(/^node_modules\/(?:@[^/]+\/)?[^/]+/)?.[0])
    .filter(Boolean));
const notices = new Map();
for (const directory of [...packages].sort()) {
    const file = readdirSync(directory).find(name => /^licen[cs]e(?:\.|$)/i.test(name));
    if (!file) throw new Error(`Missing license for ${directory}`);
    const notice = readFileSync(`${directory}/${file}`, 'utf8').trim();
    const names = notices.get(notice) ?? [];
    names.push(directory.slice('node_modules/'.length));
    notices.set(notice, names);
}
const lines = [...notices].map(([license, names]) => `${names.join(', ')}\n\n${license}`);
writeFileSync('THIRD-PARTY-LICENSES.txt', lines.join('\n\n--------------------\n\n') + '\n');
