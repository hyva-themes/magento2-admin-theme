<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(ComponentRegistrar::MODULE, 'Hyva_AdminFoundation', __DIR__);

// The admin theme bundles tw-php until it ships as its own Composer package. An installed package takes precedence.
if (!class_exists(\Hyva\TwPhp\V4\Compiler::class) && is_file(__DIR__ . '/../TwPhp/autoload.php')) {
    require_once __DIR__ . '/../TwPhp/autoload.php';
}
