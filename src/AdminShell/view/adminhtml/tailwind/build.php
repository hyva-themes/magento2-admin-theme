<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Rebuilds the stylesheets shipped in view/adminhtml/web/css with the bundled PHP Tailwind compiler. For package
 * maintainers; stores build their admin stylesheet with bin/magento hyva:admin:build or on first use.
 *
 *   php build.php
 *
 * - admin.css and admin-compatibility.css: the host on its own, used when a store has no build yet and the build
 *   failed;
 * - sign-in.css and verification.css: the sign-in and two-step verification pages, which never trigger a build.
 */

declare(strict_types=1);

use Hyva\AdminFoundation\Model\Style\RemScale;
use Hyva\TwPhp\V4\Compiler;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$tailwind = __DIR__;
$shell = dirname($tailwind, 3);
$src = dirname($shell);
require_once $src . '/TwPhp/autoload.php';
require_once $src . '/AdminFoundation/Model/Style/RemScale.php';

const HOST_SCAN = [
    'view/adminhtml/theme', 'Ui/ControlClasses.php', 'view/adminhtml/layout', 'view/adminhtml/templates/admin',
    'view/adminhtml/templates/dashboard', 'view/adminhtml/web/js/shell.js', 'view/adminhtml/web/js/tooltips.js',
    'view/adminhtml/web/js/toasts.js', 'view/adminhtml/web/js/composer.js',
];

$compile = static function (string $css) use ($tailwind): string {
    $compiler = new Compiler(['base' => $tailwind, 'css' => $css, 'node' => false, 'allowNode' => false, 'safe' => true]);
    return $compiler->build(null, null, true);
};
$quote = static fn (string $path): string => json_encode($path, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$write = static function (string $name, string $css) use ($shell): void {
    $path = $shell . '/view/adminhtml/web/css/' . $name;
    file_put_contents($path, $css);
    printf("%-26s %7d bytes\n", $name, strlen($css));
};

$host = '@import ' . $quote($tailwind . '/host.css') . ";\n";
foreach (HOST_SCAN as $path) {
    $host .= '@source ' . $quote($shell . '/' . $path) . ";\n";
}
$admin = $compile($host);
$write('admin.css', $admin);
$write('admin-compatibility.css', (new RemScale())->apply($admin));

preg_match('~^/\*\*.*?\*/\n\n~s', (string) file_get_contents($tailwind . '/verification.css'), $notice);
$write('verification.css', ($notice[0] ?? '') . $compile('@import "./verification.css";'));
$write('sign-in.css', $compile('@import "./sign-in.css";'));
