<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem\Driver\File;

ComponentRegistrar::register(ComponentRegistrar::MODULE, 'Hyva_AdminFoundation', __DIR__);

// Magento 2.4.6 lacks ResetAfterRequestInterface, which theme classes implement. Declare it before any of them loads.
// phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- Load the interface polyfill.
require_once __DIR__ . '/Polyfill/ResetAfterRequestInterface.php';

// The admin theme bundles tw-php until it ships as its own Composer package. An installed package takes precedence.
if (!class_exists(\Hyva\TwPhp\V4\Compiler::class) && (new File())->isFile(__DIR__ . '/../TwPhp/autoload.php')) {
    // phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- Load the bundled compiler for app/code installations.
    require_once __DIR__ . '/../TwPhp/autoload.php';
}
