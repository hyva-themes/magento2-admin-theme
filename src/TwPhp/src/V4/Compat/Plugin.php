<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

/**
 * Port of `plugin.ts`: how plugins are declared. A plugin is one of
 *  - a callable `function (PluginApi $api): void`                       (PluginFn)
 *  - an array `['handler' => callable, 'config' => array|null]`          (PluginWithConfig, from {@see Plugin::create()})
 *  - the {@see CallableWithProps} returned by {@see Plugin::withOptions()} (it is a function `options => PluginWithConfig`
 *    whose `__isOptionsFunction` property is true)
 *
 * A config is a plain PHP array (`theme`, `plugins`, `presets`, `prefix`, `important`, `darkMode`, `content`, `blocklist`...);
 * theme values may be closures `function (PluginUtils $u)`.
 */
final class Plugin
{
    /**
     * `plugin(handler, config)`.
     *
     * @param callable(PluginApi):void $handler
     * @param array<string,mixed>|null $config
     * @return array{handler:callable,config:?array}
     */
    public static function create(callable $handler, ?array $config = null): array
    {
        return ['handler' => $handler, 'config' => $config];
    }

    /**
     * `plugin.withOptions(pluginFunction, configFunction)`.
     *
     * @param callable(mixed):callable $pluginFunction options => PluginFn
     * @param callable(mixed):array|null $configFunction options => config
     */
    public static function withOptions(callable $pluginFunction, ?callable $configFunction = null): CallableWithProps
    {
        return new CallableWithProps(
            static function ($options = null) use ($pluginFunction, $configFunction): array {
                return [
                    'handler' => $pluginFunction($options),
                    'config' => $configFunction === null ? [] : $configFunction($options),
                ];
            },
            ['__isOptionsFunction' => true]
        );
    }

    /** `'__isOptionsFunction' in plugin` */
    public static function isOptionsFunction($plugin): bool
    {
        return $plugin instanceof CallableWithProps && array_key_exists('__isOptionsFunction', $plugin->props);
    }

    /** `'handler' in plugin` (a PluginWithConfig) */
    public static function isPluginWithConfig($plugin): bool
    {
        return is_array($plugin) && array_key_exists('handler', $plugin);
    }

    /**
     * Normalizes any plugin to a PluginWithConfig array (`extractConfigs` in resolve-config.ts does this inline).
     *
     * @param mixed $src
     * @return array{handler:callable,config:?array,reference:bool,src:mixed}
     */
    public static function normalize($plugin, bool $reference = false, $src = null): array
    {
        if (self::isOptionsFunction($plugin)) {
            // Happens with `plugin.withOptions()` when no options were passed
            $p = $plugin();
        } elseif (self::isPluginWithConfig($plugin)) {
            $p = $plugin;
        } else {
            // Just a plain function without using the plugin(…) API
            $p = ['handler' => $plugin];
        }
        if (!is_array($p) || !self::isFunctionValue($p['handler'] ?? null)) {
            throw new \Exception('Invalid plugin: expected a function (a closure or an invokable object).');
        }
        $p['reference'] = $reference;
        $p['src'] = $src;
        return $p;
    }

    /**
     * SECURITY (CWE-94): a plugin handler must be a function value. Strings (`"system"`, `"var_dump"`) and
     * `["Class", "method"]` arrays are callable in PHP but can come from a JSON `@config` (data only, also in `safe`
     * mode), so they are refused. `[$object, 'method']` stays allowed: an object never comes from data.
     *
     * @param mixed $v
     */
    public static function isFunctionValue($v): bool
    {
        if ($v instanceof \Closure || (is_object($v) && method_exists($v, '__invoke'))) {
            return true;
        }
        return is_array($v) && count($v) === 2 && isset($v[0], $v[1]) && is_object($v[0]) && is_string($v[1]) && is_callable($v);
    }
}
