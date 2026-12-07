<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\DesignSystem;
use Hyva\TwPhp\V4\Theme;
use Hyva\TwPhp\V4\ThemeOptions;
use Hyva\TwPhp\V4\Utils\Escape;
use Hyva\TwPhp\V4\Utils\ToKeyPath;
use Hyva\TwPhp\V4\UtilityHelpers;

/**
 * Port of `compat/plugin-functions.ts`: the v3 compatible `theme()` function used by plugins, configs and `theme()` in CSS.
 *
 * JavaScript objects are PHP arrays here: a string-keyed (or empty) array is an object, a non-empty list is an array.
 * `undefined` and `null` are both `null`.
 */
final class PluginFunctions
{
    /**
     * @param callable():(array|null) $configTheme
     * @param callable(mixed):mixed $resolveValue
     * @return \Closure(string,mixed=):mixed
     */
    public static function createThemeFn(DesignSystem $designSystem, callable $configTheme, callable $resolveValue): \Closure
    {
        return static function (string $path, $defaultValue = null) use ($designSystem, $configTheme, $resolveValue) {
            // Extract an eventual modifier from the path. e.g.:
            // - "colors.red.500 / 50%" -> "50%"
            // - "foo/bar/baz/50%"      -> "50%"
            $lastSlash = strrpos($path, '/');
            $modifier = null;
            if ($lastSlash !== false) {
                $modifier = trim(substr($path, $lastSlash + 1));
                $path = trim(substr($path, 0, $lastSlash));
            }

            $resolvedValue = self::resolve($designSystem, $configTheme, $resolveValue, $path);

            // Apply the opacity modifier if present
            if ($modifier !== null && $modifier !== '' && is_string($resolvedValue)) {
                $resolvedValue = UtilityHelpers::withAlpha($resolvedValue, $modifier);
            }

            return $resolvedValue ?? $defaultValue;
        };
    }

    /** JavaScript `typeof x === 'object'` (null, arrays and objects). */
    private static function isObject($x): bool
    {
        return $x === null || is_array($x);
    }

    /** `Array.isArray` (an empty array is treated as an object, see the class comment). */
    private static function isJsArray($x): bool
    {
        return is_array($x) && $x !== [] && array_is_list($x);
    }

    /** @return mixed */
    private static function resolve(DesignSystem $designSystem, callable $configTheme, callable $resolveValue, string $path)
    {
        $keypath = ToKeyPath::toKeyPath($path);
        [$cssValue, $options] = self::readFromCss($designSystem->theme, $keypath);

        $configValue = $resolveValue(self::get($configTheme() ?? [], $keypath) ?? null);

        if (is_string($configValue)) {
            // `String.prototype.replace` with a string pattern replaces the first occurrence only
            $pos = strpos($configValue, '<alpha-value>');
            if ($pos !== false) {
                $configValue = substr($configValue, 0, $pos) . '1' . substr($configValue, $pos + 13);
            }
        }

        // Resolved to a primitive value.
        if (!self::isObject($cssValue)) {
            if (!is_array($options) && ($options & ThemeOptions::DEFAULT)) {
                return $configValue ?? $cssValue;
            }

            return $cssValue;
        }

        if ($configValue !== null && is_array($configValue) && !self::isJsArray($configValue)) {
            // The TS deep-merges into a fresh object with a customizer that always wins: a shallow copy, which PHP
            // arrays are by value.
            $configValueCopy = $configValue;

            // There is no `cssValue`, which means we can back-fill it with values from the `configValue`.
            if ($cssValue === null && array_key_exists('__CSS_VALUES__', $configValue)) {
                $localCssValue = [];
                foreach ((array) $configValue['__CSS_VALUES__'] as $key => $_) {
                    $localCssValue[$key] = $configValue[$key] ?? null;
                    unset($configValueCopy[$key]);
                }
                $cssValue = $localCssValue;
            }

            foreach ((array) $cssValue as $key => $value) {
                $key = (string) $key;
                if ($key === '__CSS_VALUES__') {
                    continue;
                }

                // If the value is coming from a default source (`@theme default`), then we keep the value from the
                // JS config (which is also a default source, but wins over the built-in defaults).
                $cssOptions = $configValue['__CSS_VALUES__'][$key] ?? 0;
                if (is_int($cssOptions) && ($cssOptions & ThemeOptions::DEFAULT) && self::get($configValueCopy, explode('-', $key)) !== null) {
                    continue;
                }

                // CSS values from `@theme` win over values from the config
                $configValueCopy[Escape::unescape($key)] = $value;
            }

            return $configValueCopy;
        }

        // Handle the tuple case
        if (self::isJsArray($cssValue) && self::isJsArray($options) && self::isJsArray($configValue)) {
            $base = $cssValue[0];
            $extra = $cssValue[1];

            // Values from the config overwrite any default values from the CSS theme
            if ($options[0] & ThemeOptions::DEFAULT) {
                $base = $configValue[0] ?? $base;
            }

            foreach (array_keys($extra) as $key) {
                if (($options[1][$key] ?? 0) & ThemeOptions::DEFAULT) {
                    $extra[$key] = ($configValue[1][$key] ?? null) ?? $extra[$key];
                }
            }

            return [$base, $extra];
        }

        // If `--color-foo` and `--color-foo-bar` are both defined, `colors.foo` produces a synthetic object:
        // `{ DEFAULT: 'red', bar: 'blue', __CSS_VALUES__: { DEFAULT: 0, bar: 0 } }`. Prefer `DEFAULT` instead of
        // exposing the object to plugin code.
        if ($cssValue !== null && is_array($cssValue) && !self::isJsArray($cssValue) && array_key_exists('DEFAULT', $cssValue)) {
            return $cssValue['DEFAULT'];
        }

        // Values from CSS take precedence over values from the config
        return $cssValue ?? $configValue;
    }

    /**
     * @param list<string> $path
     * @return array{0:mixed,1:mixed} [value: string|null|array, options: int|array]
     */
    private static function readFromCss(Theme $theme, array $path): array
    {
        // `--color-red-500` should resolve to the theme variable directly, no look up and handling of nested objects
        // is required.
        if (count($path) === 1 && strncmp($path[0], '--', 2) === 0) {
            return [$theme->get([$path[0]]), $theme->getOptions($path[0])];
        }

        $themeKey = ApplyConfigToTheme::keyPathToCssProperty($path);

        /** @var array<string,mixed> $map key ('' = null) => string | [main, extra] */
        $map = [];
        /** @var array<string,array<string,array{0:string,1:int}>> $nested */
        $nested = [];

        $ns = $theme->namespace('--' . $themeKey);
        if (count($ns) === 0) {
            return [null, ThemeOptions::NONE];
        }

        $options = [];

        foreach ($ns as $key => $value) {
            $key = (string) $key;
            // Non-nested values can be set directly
            if ($key === '' || strpos($key, '--') === false) {
                $map[$key] = $value;
                $options[$key] = $theme->getOptions($key === '' ? '--' . $themeKey : '--' . $themeKey . '-' . $key);
                continue;
            }

            // Nested values are stored separately
            $nestedIndex = strpos($key, '--');

            $mainKey = substr($key, 0, $nestedIndex);
            $nestedKey = substr($key, $nestedIndex + 2);

            // Make `nestedKey` camel case:
            $nestedKey = preg_replace_callback('/-([a-z])/', static function (array $m): string {
                return strtoupper($m[1]);
            }, $nestedKey);

            $nested[$mainKey][$nestedKey] = [$value, $theme->getOptions('--' . $themeKey . $key)];
        }

        $baseOptions = $theme->getOptions('--' . $themeKey);
        foreach ($nested as $key => $extra) {
            $key = (string) $key;
            $value = $map[$key] ?? null;
            if (!is_string($value)) {
                continue;
            }

            $extraObj = [];
            $extraOptionsObj = [];

            foreach ($extra as $nestedKey => [$nestedValue, $nestedOptions]) {
                $extraObj[$nestedKey] = $nestedValue;
                $extraOptionsObj[$nestedKey] = $nestedOptions;
            }

            $map[$key] = [$value, $extraObj];
            $options[$key] = [$baseOptions, $extraOptionsObj];
        }

        // We have to turn the map into object-like structure for v3 compatibility
        $obj = [];
        $optionsObj = [];

        foreach ($map as $key => $value) {
            self::set($obj, [$key === '' ? 'DEFAULT' : (string) $key], $value);
        }

        foreach ($options as $key => $value) {
            self::set($optionsObj, [$key === '' ? 'DEFAULT' : (string) $key], $value);
        }

        // If the request looked like `theme('animation.DEFAULT')` it would have been turned into a lookup for
        // `--animation-*` so we should extract the value for the `DEFAULT` key from the list of possible values. If
        // there is no `DEFAULT` in the list, there is no match so return `null`.
        if ($path[count($path) - 1] === 'DEFAULT') {
            return [$obj['DEFAULT'] ?? null, $optionsObj['DEFAULT'] ?? ThemeOptions::NONE];
        }

        // The request looked like `theme('animation.spin')` and was turned into a lookup for `--animation-spin-*`
        // which had only one entry which means it should be returned directly.
        if (array_key_exists('DEFAULT', $obj) && count($obj) === 1) {
            return [$obj['DEFAULT'], $optionsObj['DEFAULT'] ?? ThemeOptions::NONE];
        }

        // Attach the CSS values to the object for later use. This object could be mutated by the user so we want to
        // keep the original CSS values around.
        $obj['__CSS_VALUES__'] = $optionsObj;

        return [$obj, $optionsObj];
    }

    /**
     * @param mixed $obj
     * @param list<string> $path
     * @return mixed
     */
    private static function get($obj, array $path)
    {
        $n = count($path);
        for ($i = 0; $i < $n; ++$i) {
            $key = $path[$i];

            // The key does not exist so concatenate it with the next key
            $exists = is_array($obj) && array_key_exists($key, $obj);
            if (!$exists) {
                if (!isset($path[$i + 1])) {
                    return null;
                }

                $path[$i + 1] = $key . '-' . $path[$i + 1];
                continue;
            }

            $obj = $obj[$key];
        }

        return $obj;
    }

    /**
     * @param array<string,mixed> $obj
     * @param list<string> $path
     * @param mixed $value
     */
    private static function set(array &$obj, array $path, $value): void
    {
        $ref = &$obj;
        $last = count($path) - 1;
        for ($i = 0; $i < $last; ++$i) {
            if (!isset($ref[$path[$i]])) {
                $ref[$path[$i]] = [];
            }
            $ref = &$ref[$path[$i]];
        }
        $ref[$path[$last]] = $value;
    }
}
