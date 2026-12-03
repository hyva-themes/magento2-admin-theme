<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\DesignSystem;

/**
 * Port of `compat/config/resolve-config.ts` (and the shapes of `config/types.ts`).
 *
 * Config shapes (PHP arrays, see {@see Js} for the JS object model; `?` = optional):
 *
 * UserConfig:
 *   presets?:   list<UserConfig>   (an empty list is an error)
 *   theme?:     ThemeConfig
 *   plugins?:   list<Plugin>
 *   content?:   list<ContentFile>|array{relative?:bool,files:list<ContentFile>}   ContentFile = string|array{raw:string,extension?:string}
 *   darkMode?:  false|'media'|'class'|['class',string]|'selector'|['selector',string]|['variant',string|list<string>]
 *   prefix?:    string
 *   blocklist?: list<string>
 *   important?: bool|string
 *   future?:    'all'|array<string,bool>
 *
 * ThemeConfig: array<string,ThemeValue> plus `extend?: array<string,ThemeValue>`
 *   ThemeValue: array<string,mixed> | null | \Closure(PluginUtils $utils): array|null   (see {@see PluginUtils})
 *
 * Plugin (what `plugins` may hold):
 *   - a callable/Closure                         plain function plugin: `handler`
 *   - array{handler:callable, config?:UserConfig}   `plugin(handler, config)` / `plugin.withOptions()(options)`
 *   - CallableWithProps with `__isOptionsFunction`  `plugin.withOptions()` used without options: invoked with no
 *                                                   arguments, returns array{handler, config?} (see {@see Plugin})
 *
 * PluginWithConfig (entries of the resolved `plugins`): array{handler:callable, config?:UserConfig, reference:bool, src:?array}
 *
 * ConfigFile: array{path?:string, base:string, config:UserConfig, reference:bool, src:?array}
 *
 * ResolvedConfig: array{blocklist:list<string>, future:array, prefix:string, important:bool|string,
 *   darkMode:mixed|null, theme:array<string,mixed>, plugins:list<PluginWithConfig>,
 *   content:array{files:list<array{base:string,pattern:string}|array{raw:string,extension?:string}>}}
 *
 * Differences from JS: an explicitly present key set to null (`darkMode => null`) counts as set (JS distinguishes
 * `undefined`); `replacedThemeKeys` is a `list<string>` (an ordered set).
 */
final class ResolveConfig
{
    /**
     * @param list<array<string,mixed>> $files list of ConfigFile
     * @return array{resolvedConfig:array<string,mixed>,replacedThemeKeys:list<string>}
     */
    public static function resolveConfig(DesignSystem $design, array $files): array
    {
        $ctx = new ResolutionContext($design);

        foreach ($files as $file) {
            self::extractConfigs($ctx, $file);
        }

        // Merge top level keys
        foreach ($ctx->configs as $config) {
            if (array_key_exists('darkMode', $config)) {
                $ctx->darkMode = $config['darkMode'] ?? null;
            }

            if (array_key_exists('prefix', $config)) {
                $ctx->prefix = $config['prefix'] ?? '';
            }

            if (array_key_exists('blocklist', $config)) {
                $ctx->blocklist = $config['blocklist'] ?? [];
            }

            if (array_key_exists('important', $config)) {
                $ctx->important = $config['important'] ?? false;
            }
        }

        // Merge themes
        $replacedThemeKeys = self::mergeTheme($ctx);

        return [
            'resolvedConfig' => [
                'blocklist' => $ctx->blocklist,
                'future' => $ctx->future,
                'prefix' => $ctx->prefix,
                'important' => $ctx->important,
                'darkMode' => $ctx->darkMode,
                'theme' => $ctx->theme,
                'plugins' => $ctx->plugins,
                'content' => $ctx->content,
            ],
            'replacedThemeKeys' => $replacedThemeKeys,
        ];
    }

    /**
     * @param mixed $themeValue
     * @param mixed $extensionValue
     * @return mixed null where the TS returns `undefined` (default merge behavior)
     */
    public static function mergeThemeExtension($themeValue, $extensionValue)
    {
        // When we have an array of objects, we do want to merge it
        if (Js::isArray($themeValue) && Js::isPlainObject($themeValue[0])) {
            return Js::isArray($extensionValue) ? array_merge($themeValue, $extensionValue) : array_merge($themeValue, [$extensionValue]);
        }

        // When the incoming value is an array, and the existing config is an object,
        // prepend the existing object
        if (Js::isArray($extensionValue) && Js::isPlainObject($extensionValue[0]) && Js::isPlainObject($themeValue)) {
            return array_merge([$themeValue], $extensionValue);
        }

        // Override arrays (for example for font-families, box-shadows, ...)
        if (Js::isArray($extensionValue)) {
            return $extensionValue;
        }

        // Execute default behavior
        return null;
    }

    /** @param array<string,mixed> $file */
    private static function extractConfigs(ResolutionContext $ctx, array $file): void
    {
        $config = $file['config'];
        $base = $file['base'];
        $path = $file['path'] ?? null;
        $reference = (bool) ($file['reference'] ?? false);
        $src = $file['src'] ?? null;

        $plugins = [];

        // Normalize plugins so they share the same shape
        // (the three plugin shapes are described in {@see Plugin}: `plugin.withOptions()` used without options is
        // invoked, `plugin(…)` / `withOptions()(options)` arrays are copied, a plain function becomes the handler)
        foreach ($config['plugins'] ?? [] as $plugin) {
            $plugins[] = Plugin::normalize($plugin, $reference, $src);
        }

        // Apply configs from presets
        if (array_key_exists('presets', $config) && is_array($config['presets']) && count($config['presets']) === 0) {
            throw new \Exception('Error in the config file/plugin/preset. An empty preset (`preset: []`) is not currently supported.');
        }

        foreach ($config['presets'] ?? [] as $preset) {
            self::extractConfigs($ctx, ['path' => $path, 'base' => $base, 'config' => $preset, 'reference' => $reference, 'src' => $src]);
        }

        // Apply configs from plugins
        foreach ($plugins as $plugin) {
            $ctx->plugins[] = $plugin;

            if (!empty($plugin['config'])) {
                self::extractConfigs($ctx, [
                    'path' => $path,
                    'base' => $base,
                    'config' => $plugin['config'],
                    'reference' => !empty($plugin['reference']),
                    'src' => $plugin['src'] ?? $src,
                ]);
            }
        }

        // Merge in content paths from multiple configs
        $content = $config['content'] ?? [];
        $contentFiles = Js::isArray($content) || $content === [] ? $content : ($content['files'] ?? []);

        foreach ($contentFiles as $contentFile) {
            $ctx->content['files'][] = is_array($contentFile) ? $contentFile : ['base' => $base, 'pattern' => $contentFile];
        }

        // Then apply the "user" config
        $ctx->configs[] = $config;
    }

    /** @return list<string> */
    private static function mergeTheme(ResolutionContext $ctx): array
    {
        $replacedThemeKeys = [];

        $resolveValue = null;
        $themeFn = PluginFunctions::createThemeFn($ctx->design, static function () use ($ctx) {
            return $ctx->theme;
        }, static function ($value) use (&$resolveValue) {
            return $resolveValue($value);
        });
        $theme = new PluginUtils($themeFn, Colors::colors());

        $resolveValue = static function ($value) use ($theme) {
            if (Js::isFunction($value)) {
                return $value($theme) ?? null;
            }

            return $value ?? null;
        };

        foreach ($ctx->configs as $config) {
            $configTheme = $config['theme'] ?? [];
            $extend = $configTheme['extend'] ?? [];

            // Keep track of all theme keys that were reset
            foreach ($configTheme as $key => $_) {
                $key = (string) $key;
                if ($key === 'extend') {
                    continue;
                }
                $replacedThemeKeys[$key] = true;
            }

            // Shallow merge themes so latest "group" wins
            foreach ($configTheme as $key => $value) {
                $ctx->theme[$key] = $value;
            }
            $ctx->theme = Js::normalize($ctx->theme);

            // Collect extensions by key so each group can be lazily deep merged
            foreach ($extend as $key => $value) {
                $ctx->extend[$key][] = $value;
            }
        }

        // Remove the `extend` key from the theme It's only used for merging and
        // should not be present in the resolved theme
        unset($ctx->theme['extend']);

        // Deep merge every `extend` key into the theme
        foreach ($ctx->extend as $key => $extensions) {
            $values = array_merge([$ctx->theme[$key] ?? null], $extensions);

            $ctx->theme[$key] = static function () use ($values, $resolveValue) {
                $v = array_map($resolveValue, $values);

                return DeepMerge::deepMerge([], $v, [self::class, 'mergeThemeExtension']);
            };
        }
        $ctx->theme = Js::normalize($ctx->theme);

        // `for (let key in ctx.theme)`: the keys are fixed up front, the values resolved one after the other (a
        // theme() call in a callback sees the already resolved ones and resolves the rest on its own)
        foreach (array_keys($ctx->theme) as $key) {
            $ctx->theme[$key] = $resolveValue($ctx->theme[$key]);
        }

        // Turn {min: '123px'} into '123px' in screens
        if (isset($ctx->theme['screens']) && is_array($ctx->theme['screens'])) {
            foreach (array_keys($ctx->theme['screens']) as $key) {
                $screen = $ctx->theme['screens'][$key];
                if (!Js::truthy($screen)) {
                    continue;
                }
                if (!is_array($screen)) {
                    continue;
                }

                if (array_key_exists('raw', $screen)) {
                    continue;
                }
                if (array_key_exists('max', $screen)) {
                    continue;
                }
                if (!array_key_exists('min', $screen)) {
                    continue;
                }

                $ctx->theme['screens'][$key] = $screen['min'];
            }
        }

        return array_map('strval', array_keys($replacedThemeKeys));
    }
}
