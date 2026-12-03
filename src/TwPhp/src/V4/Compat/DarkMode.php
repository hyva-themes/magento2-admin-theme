<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

/** Port of `compat/dark-mode.ts`: the built-in plugin that registers the `dark` variant from the `darkMode` config. */
final class DarkMode
{
    /**
     * A plugin handler: `function (PluginApi $api): void` (uses `addVariant` and `config`). Register it as
     * `['plugins' => [[DarkMode::class, 'darkModePlugin']]]`.
     *
     * @param PluginApi $api
     */
    public static function darkModePlugin($api): void
    {
        $darkMode = $api->config('darkMode', null);
        $mode = Js::isArray($darkMode) ? $darkMode[0] : $darkMode;
        $selector = Js::isArray($darkMode) && count($darkMode) > 1 && $darkMode[1] !== null ? $darkMode[1] : '.dark';

        if ($mode === 'variant') {
            $formats = null;

            if (Js::isArray($selector)) {
                $formats = $selector;
            } elseif (Js::isFunction($selector)) {
                $formats = $selector;
            } elseif (is_string($selector)) {
                $formats = [$selector];
            }

            if (Js::isArray($formats)) {
                foreach ($formats as $format) {
                    if ($format === '.dark') {
                        $mode = false;
                        error_log('When using `variant` for `darkMode`, you must provide a selector.' . "\n" . 'Example: `darkMode: ["variant", ".your-selector &"]`');
                    } elseif (strpos((string) $format, '&') === false) {
                        $mode = false;
                        error_log('When using `variant` for `darkMode`, your selector must contain `&`.' . "\n" . 'Example `darkMode: ["variant", ".your-selector &"]`');
                    }
                }
            }

            $selector = $formats;
        }

        if ($mode === null) {
            // Do nothing
        } elseif ($mode === 'selector') {
            // New preferred behavior
            $api->addVariant('dark', '&:where(' . $selector . ', ' . $selector . ' *)');
        } elseif ($mode === 'media') {
            $api->addVariant('dark', '@media (prefers-color-scheme: dark)');
        } elseif ($mode === 'variant') {
            $api->addVariant('dark', $selector);
        } elseif ($mode === 'class') {
            // Old behavior
            $api->addVariant('dark', '&:is(' . $selector . ' *)');
        }
    }
}
