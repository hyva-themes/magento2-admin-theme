<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\DesignSystem;
use Hyva\TwPhp\V4\ThemeOptions;

/** Port of `compat/apply-config-to-theme.ts`. */
final class ApplyConfigToTheme
{
    /** @param mixed $value */
    private static function resolveThemeValue($value, ?string $subValue = null): ?string
    {
        if (
            Js::isArray($value)
            && count($value) === 2
            && is_array($value[1])
        ) {
            if ($subValue !== null && $subValue !== '') {
                $v = $value[1][$subValue] ?? null;
                return $v === null ? null : Js::toStr($v);
            }
            return $value[0] === null ? null : Js::toStr($value[0]);
        } elseif (Js::isArray($value) && $subValue === null) {
            return implode(', ', array_map([Js::class, 'toStr'], $value));
        } elseif (is_string($value) && $subValue === null) {
            return $value;
        }

        return null;
    }

    /**
     * @param array{theme:array<string,mixed>} $resolvedConfig
     * @param list<string> $replacedThemeKeys
     * @return array<string,mixed> the resolved theme
     */
    public static function applyConfigToTheme(DesignSystem $designSystem, array $resolvedConfig, array $replacedThemeKeys): array
    {
        $theme = $resolvedConfig['theme'];

        foreach ($replacedThemeKeys as $replacedThemeKey) {
            $name = self::keyPathToCssProperty([(string) $replacedThemeKey]);
            if ($name === null || $name === '') {
                continue;
            }

            $designSystem->theme->clearNamespace('--' . $name, ThemeOptions::DEFAULT);
        }

        foreach (self::themeableValues($theme) as [$path, $value]) {
            if (!is_string($value) && !is_int($value) && !is_float($value)) {
                continue;
            }

            // Replace `<alpha-value>` with `1`
            if (is_string($value)) {
                $value = str_replace('<alpha-value>', '1', $value);
            }

            // Convert `opacity` namespace from decimal to percentage values
            if ($path[0] === 'opacity') {
                $numValue = is_string($value) ? Js::parseFloat($value) : (float) $value;

                if ($numValue !== null && $numValue >= 0 && $numValue <= 1) {
                    $value = Js::toStr($numValue * 100) . '%';
                }
            }

            $name = self::keyPathToCssProperty($path);
            if ($name === null || $name === '') {
                continue;
            }

            $designSystem->theme->add(
                '--' . $name,
                Js::toStr($value),
                ThemeOptions::INLINE | ThemeOptions::REFERENCE | ThemeOptions::DEFAULT
            );
        }

        // If someone has updated `fontFamily.sans` or `fontFamily.mono` in a JS
        // config, we need to make sure variables like `--default-font-family` and
        // `--default-font-feature-settings` are updated to match those explicit
        // values, because variables like `--font-family-sans` and
        // `--font-family-sans--feature-settings` (which the `--default-font-*`
        // variables reference) won't exist in the generated CSS.
        if (array_key_exists('fontFamily', $theme)) {
            $options = ThemeOptions::INLINE | ThemeOptions::DEFAULT;
            $fontFamilies = is_array($theme['fontFamily']) ? $theme['fontFamily'] : [];

            // Replace `--default-font-*` with `fontFamily.sans` values
            {
                $sans = $fontFamilies['sans'] ?? null;
                $fontFamily = self::resolveThemeValue($sans);
                if ($fontFamily !== null && $fontFamily !== '' && $designSystem->theme->hasDefault('--font-sans')) {
                    $designSystem->theme->add('--default-font-family', $fontFamily, $options);
                    $designSystem->theme->add(
                        '--default-font-feature-settings',
                        self::resolveThemeValue($sans, 'fontFeatureSettings') ?? 'normal',
                        $options
                    );
                    $designSystem->theme->add(
                        '--default-font-variation-settings',
                        self::resolveThemeValue($sans, 'fontVariationSettings') ?? 'normal',
                        $options
                    );
                }
            }

            // Replace `--default-mono-font-*` with `fontFamily.mono` values
            {
                $mono = $fontFamilies['mono'] ?? null;
                $fontFamily = self::resolveThemeValue($mono);
                if ($fontFamily !== null && $fontFamily !== '' && $designSystem->theme->hasDefault('--font-mono')) {
                    $designSystem->theme->add('--default-mono-font-family', $fontFamily, $options);
                    $designSystem->theme->add(
                        '--default-mono-font-feature-settings',
                        self::resolveThemeValue($mono, 'fontFeatureSettings') ?? 'normal',
                        $options
                    );
                    $designSystem->theme->add(
                        '--default-mono-font-variation-settings',
                        self::resolveThemeValue($mono, 'fontVariationSettings') ?? 'normal',
                        $options
                    );
                }
            }
        }

        return $theme;
    }

    /**
     * @param array<int|string,mixed> $config the resolved theme
     * @return list<array{0:list<string>,1:mixed}>
     */
    public static function themeableValues(array $config): array
    {
        $toAdd = [];

        self::walk($config, [], static function ($value, array $path) use (&$toAdd): int {
            if (is_int($value) || is_float($value) || is_string($value)) {
                $toAdd[] = [$path, $value];

                return 1; // Skip
            }

            if (self::isValidThemeTuple($value)) {
                $toAdd[] = [$path, $value[0]];

                foreach ($value[1] as $key => $nested) {
                    $toAdd[] = [array_merge($path, ['-' . $key]), $nested];
                }

                return 1;
            }

            if (Js::isArray($value) && self::allStrings($value)) {
                if ($path[0] === 'fontSize') {
                    $toAdd[] = [$path, $value[0]];

                    if (count($value) >= 2) {
                        $toAdd[] = [array_merge($path, ['-line-height']), $value[1]];
                    }
                } else {
                    $toAdd[] = [$path, implode(', ', $value)];
                }

                return 1;
            }

            return 0;
        });

        return $toAdd;
    }

    /** @param array<int,mixed> $list */
    private static function allStrings(array $list): bool
    {
        foreach ($list as $v) {
            if (!is_string($v)) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<int|string,mixed> $obj
     * @param list<string> $path
     * @param callable(mixed,list<string>):int $callback 0 = continue, 1 = skip, 2 = stop
     */
    private static function walk(array $obj, array $path, callable $callback): int
    {
        foreach ($obj as $key => $value) {
            if ($value === null) {
                continue;
            }

            $keyPath = $path;
            $keyPath[] = (string) $key;

            $result = $callback($value, $keyPath);

            if ($result === 1) {
                continue;
            }
            if ($result === 2) {
                return 2;
            }

            if (!is_array($value)) {
                continue;
            }

            if (self::walk($value, $keyPath, $callback) === 2) {
                return 2;
            }
        }

        return 0;
    }

    private const SPECIAL_DEFAULT_KEYS = [
        'borderWidth' => 'border-width',
        'outlineWidth' => 'outline-width',
        'ringColor' => 'ring-color',
        'ringWidth' => 'ring-width',
        'transitionDuration' => 'transition-duration',
        'transitionTimingFunction' => 'transition-timing-function',
    ];

    private const OLD_TO_NEW_NAMESPACE = [
        'animation' => 'animate',
        'aspectRatio' => 'aspect',
        'borderRadius' => 'radius',
        'boxShadow' => 'shadow',
        'colors' => 'color',
        'containers' => 'container',
        'fontFamily' => 'font',
        'fontSize' => 'text',
        'letterSpacing' => 'tracking',
        'lineHeight' => 'leading',
        'maxWidth' => 'container',
        'screens' => 'breakpoint',
        'transitionTimingFunction' => 'ease',
    ];

    private const IS_VALID_KEY = '/^[a-zA-Z0-9\-_%\/.]+$/D';

    /** @param list<string> $path */
    public static function keyPathToCssProperty(array $path): ?string
    {
        // In some special cases the `DEFAULT` key did not map to a "default" utility e.g. `ringColor.DEFAULT` wasn't
        // *just* used for `ring`. It was used for all ring utilities as the color when one wasn't specified.
        //
        // We place these specialty values under the `--default-*` namespace to signal that they are defaults used by
        // (potentially) multiple utilities.
        $specialDefault = self::SPECIAL_DEFAULT_KEYS[$path[0]] ?? null;
        if ($specialDefault !== null && ($path[1] ?? null) === 'DEFAULT') {
            return 'default-' . $specialDefault;
        }

        // The legacy container component config should not be included in the Theme
        if ($path[0] === 'container') {
            return null;
        }

        foreach ($path as $part) {
            if (!preg_match(self::IS_VALID_KEY, $part)) {
                return null;
            }
        }

        // Map old v3 namespaces to new theme namespaces
        $ns = self::OLD_TO_NEW_NAMESPACE[$path[0]] ?? null;
        if ($ns !== null) {
            $path[0] = $ns;
        }

        $last = count($path) - 1;
        $parts = [];
        foreach ($path as $idx => $part) {
            // [1] should move into the nested object tuple. To create the CSS variable
            // name for this, we replace it with an empty string that will result in two
            // subsequent dashes when joined.
            //
            // E.g.:
            // - `fontSize.xs.1.lineHeight` -> `font-size-xs--line-height`
            // - `spacing.1` -> `--spacing-1`
            if ($part === '1' && $idx !== $last) {
                $part = '';
            }

            // Resolve the key path to a CSS variable segment
            $part = str_replace('.', '_', $part);

            // The first "namespace" part should be converted to kebab-case (`backgroundColor` -> `background-color`),
            // any tuple nested key (identified with a leading `-`) too, and `lineHeight` is a special case in which it
            // does not always begin with a leading `-` even when it is a nested tuple key.
            if ($idx === 0 || ($part !== '' && $part[0] === '-') || $part === 'lineHeight') {
                $part = (string) preg_replace_callback('/([a-z])([A-Z])/', static function (array $m): string {
                    return $m[1] . '-' . strtolower($m[2]);
                }, $part);
            }

            // Remove the `DEFAULT` key at the end of a path
            // We're reading from CSS anyway so it'll be a string
            if ($part === 'DEFAULT' && $idx === $last) {
                continue;
            }

            $parts[] = $part;
        }

        return implode('-', $parts);
    }

    /** @param mixed $value */
    private static function isValidThemeTuple($value): bool
    {
        // Check for tuple values of the form
        // `[string, Record<string, string | number>]`
        if (!Js::isArray($value)) {
            return false;
        }
        if (count($value) !== 2) {
            return false;
        }

        // A string or number as the "value"
        if (!is_string($value[0]) && !is_int($value[0]) && !is_float($value[0])) {
            return false;
        }

        // An object as the nested theme values
        if (!is_array($value[1])) {
            return false;
        }

        foreach ($value[1] as $nested) {
            if (!is_string($nested) && !is_int($nested) && !is_float($nested)) {
                return false;
            }
        }

        return true;
    }
}
