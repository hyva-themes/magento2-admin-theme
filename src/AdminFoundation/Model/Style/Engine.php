<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

use Hyva\TwPhp\V4\Compiler;
use Hyva\TwPhp\V4\Polyfills;
use Magento\Framework\Exception\LocalizedException;
use Throwable;

/**
 * The only class that talks to tw-php, so the bundled copy can be replaced by the Composer package without
 * touching the rest of the style system.
 */
class Engine
{
    public function isAvailable(): bool
    {
        return class_exists(Compiler::class);
    }

    /**
     * Compile a Tailwind 4 entry stylesheet. Imports and @source paths in the entry are absolute.
     *
     * @throws LocalizedException
     */
    public function compile(string $css, string $base, ?string $cacheDirectory = null): string
    {
        if (!$this->isAvailable()) {
            throw new LocalizedException(__('The bundled PHP Tailwind compiler (tw-php) is missing.'));
        }
        // tw-php scans large source sets in parallel `php` processes. Web requests scan in-process instead.
        if (PHP_SAPI !== 'cli') {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Restore the compiler's setting after this build.
            $workers = getenv('TWPHP_SCAN_WORKERS');
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- The scanner reads this process environment variable.
            putenv('TWPHP_SCAN_WORKERS=1');
        }
        try {
            $compiler = new Compiler([
                'base' => $base,
                'css' => $css,
                'node' => false,
                'allowNode' => false,
                'safe' => true,
                'cacheDir' => $cacheDirectory,
                // No color-mix() fallbacks: every browser without color-mix() also lacks the Popover API the admin
                // needs, and the static fallbacks would bake light-theme colours into dark mode.
                'polyfills' => Polyfills::AT_PROPERTY,
            ]);
            $output = $compiler->build(null, null, true);
        } catch (Throwable $exception) {
            throw new LocalizedException(__('Tailwind could not compile the admin styles: %1', $exception->getMessage()), $exception);
        } finally {
            if (isset($workers)) {
                // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Restore the original process environment.
                putenv($workers === false ? 'TWPHP_SCAN_WORKERS' : 'TWPHP_SCAN_WORKERS=' . $workers);
            }
        }
        if (trim($output) === '') {
            throw new LocalizedException(__('Tailwind returned an empty admin stylesheet.'));
        }

        return $output;
    }
}
