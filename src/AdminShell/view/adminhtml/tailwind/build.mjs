/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

import { copyFileSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { compile, optimize } from '@tailwindcss/node';
import { Scanner } from '@tailwindcss/oxide';
import { transform } from 'lightningcss';

const directory = dirname(fileURLToPath(import.meta.url));
const shell = resolve(directory, '../../..');
const dependencies = join(directory, 'node_modules');
const [target, input, output] = process.argv.slice(2);
const { devDependencies } = JSON.parse(readFileSync(join(directory, 'package.json'), 'utf8'));

for (const [name, version] of Object.entries(devDependencies)) {
    const installed = JSON.parse(readFileSync(join(dependencies, name, 'package.json'), 'utf8'));
    if (installed.version !== version) {
        throw new Error(`Install the locked build dependencies before compiling (${name} ${version} required).`);
    }
}

async function compileStyles(source, destination, notice = '') {
    const compiler = await compile(source, {
        base: directory,
        onDependency() {},
    });
    const scanner = new Scanner({ sources: compiler.sources });
    const stylesheet = optimize(compiler.build(scanner.scan()), { minify: true });
    mkdirSync(dirname(destination), { recursive: true });
    writeFileSync(destination, notice + stylesheet.code);
    return stylesheet.code;
}

function buildCompatibilityStyles(code, destination) {
    const magentoRootScale = 0.625;
    let inDeclaration = false;
    const result = transform({
        filename: destination,
        code: Buffer.from(code),
        minify: true,
        visitor: {
            Declaration() { inDeclaration = true; },
            DeclarationExit() { inDeclaration = false; },
            Length(length) {
                if (inDeclaration && length.unit === 'rem') {
                    return { ...length, value: length.value / magentoRootScale };
                }
            },
        },
    });
    writeFileSync(destination, result.code);
}

async function buildShipped(moduleRoot) {
    const isHost = moduleRoot === shell;
    const manifest = JSON.parse(readFileSync(
        join(moduleRoot, 'view/adminhtml/tailwind/hyva-admin.json'),
        'utf8'
    ));

    const quote = JSON.stringify;
    const imports = isHost ? [] : [
        '@layer theme, base, components, utilities;',
        `@import ${quote(join(dependencies, 'tailwindcss/theme.css'))} theme(reference);`,
        `@reference ${quote(join(directory, 'theme.css'))};`,
        `@import ${quote(join(dependencies, 'tailwindcss/utilities.css'))} layer(utilities) source(none);`,
    ];
    imports.push(`@import ${quote(join(moduleRoot, manifest.source))};`);

    const sources = manifest.scan.map(path => `@source ${quote(join(moduleRoot, path))};`);
    const stylesheet = await compileStyles(
        [...imports, ...sources].join('\n'),
        join(moduleRoot, 'view/adminhtml/web', manifest.asset)
    );

    if (isHost) {
        buildCompatibilityStyles(stylesheet, join(moduleRoot, 'view/adminhtml/web/css/admin-compatibility.css'));
        const verificationNotice = readFileSync(join(directory, 'verification.css'), 'utf8')
            .match(/^\/\*\*.*?\*\/\n\n/s)?.[0] ?? '';
        await compileStyles(
            '@import "./verification.css";',
            join(moduleRoot, 'theme/admin/web/css/verification.css'),
            verificationNotice
        );
        await compileStyles('@import "./sign-in.css";', join(moduleRoot, 'theme/admin/web/css/sign-in.css'));
        const loginFonts = join(moduleRoot, 'theme/admin/web/fonts');
        mkdirSync(loginFonts, { recursive: true });
        for (const font of ['inter-hum-latin.woff2', 'inter-hum-latin-ext.woff2']) {
            copyFileSync(join(moduleRoot, 'view/adminhtml/web/fonts', font), join(loginFonts, font));
        }
        const alpine = join(shell, 'view/adminhtml/web/js/alpine-csp.min.js');
        mkdirSync(dirname(alpine), { recursive: true });
        copyFileSync(join(dependencies, '@alpinejs/csp/dist/cdn.min.js'), alpine);
    }
}

if (target === '--aggregate') {
    await compileStyles(readFileSync(input, 'utf8'), output);
} else {
    await buildShipped(resolve(target ?? shell));
}
