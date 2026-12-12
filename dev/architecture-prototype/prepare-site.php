<?php

declare(strict_types=1);

[$script, $site, $db] = $argv;
$source = '/var/www/html';
$packages = dirname(__DIR__, 3);
if (realpath($packages . '/magento2-admin-theme/dev/architecture-prototype') !== __DIR__
    || !str_starts_with($site, '/tmp/hyva-admin-prototype.') || !is_dir($site) || count(scandir($site)) !== 2) {
    throw new RuntimeException('Expected an empty disposable directory and the sibling prototype packages.');
}

function directory(string $path): void
{
    if (!is_dir($path) && !mkdir($path, 0700, true)) {
        throw new RuntimeException('Cannot create ' . $path);
    }
}

function populate(string $source, string $destination, array $skip = [], bool $copyFiles = false): void
{
    directory($destination);
    foreach (new FilesystemIterator($source) as $file) {
        $name = $file->getFilename();
        if (in_array($name, $skip, true)) {
            continue;
        }
        $target = $destination . '/' . $name;
        if ($copyFiles && $file->isFile()) {
            copy($file->getPathname(), $target);
        } else {
            symlink($file->getPathname(), $target);
        }
    }
}

foreach (['composer.json', 'composer.lock', 'setup'] as $name) {
    symlink($source . '/' . $name, $site . '/' . $name);
}
populate($source . '/app', $site . '/app', ['etc', 'code', 'design'], true);
populate($source . '/app/etc', $site . '/app/etc', ['env.php'], true);
populate($source . '/bin', $site . '/bin', [], true);
foreach (['generated/code', 'generated/metadata', 'pub/static', 'pub/media', 'var/log', 'var/cache', 'var/session'] as $dir) {
    directory($site . '/' . $dir);
}
directory($site . '/app/design/frontend/Prototype/preview');
copy(__DIR__ . '/cms-theme.xml', $site . '/app/design/frontend/Prototype/preview/theme.xml');
file_put_contents($site . '/app/design/frontend/Prototype/preview/registration.php', <<<'REG'
<?php
Magento\Framework\Component\ComponentRegistrar::register(
    Magento\Framework\Component\ComponentRegistrar::THEME, 'frontend/Prototype/preview', __DIR__
);
REG);
copy($source . '/pub/index.php', $site . '/pub/index.php');
// phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- a CLI script loads Magento's bootstrap or its own helper.
$env = require $source . '/app/etc/env.php';
$env['db']['connection'] = ['default' => [
    'host' => $db, 'dbname' => 'prototype', 'username' => 'root', 'password' => getenv('PROTOTYPE_DB_PASSWORD'),
    'active' => '1', 'model' => 'mysql4', 'engine' => 'innodb', 'initStatements' => 'SET NAMES utf8mb4;',
]];
unset($env['cache'], $env['cache_types'], $env['queue'], $env['config']['async'], $env['remote_storage']);
$env['lock'] = ['provider' => 'file', 'config' => ['path' => $site . '/var/locks']];
$env['session'] = ['save' => 'files', 'save_path' => $site . '/var/session'];
$env['MAGE_MODE'] = 'developer';
$env['system']['default']['admin']['hyva_admin']['enabled'] = 1;
$env['system']['default']['admin']['hyva_admin']['theme'] = 'Hyva/admin';
file_put_contents($site . '/app/etc/env.php', "<?php\nreturn " . var_export($env, true) . ";\n");
