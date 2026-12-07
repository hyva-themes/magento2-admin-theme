<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Plugins;

use Hyva\TwPhp\Plugin\PluginInterface;
use Hyva\TwPhp\V4\Compat\CallableWithProps;
use Hyva\TwPhp\V4\Compat\Plugin;
use Hyva\TwPhp\V4\Compat\PluginApi;
use Hyva\TwPhp\V4\Compat\PluginUtils;

/**
 * Adapters that let plugins written for the PHP Tailwind CSS 3 API (`Hyva\TwPhp\Plugin\PluginInterface`: `new Forms()`,
 * `new Typography()`, ...) run in a Tailwind 4 stylesheet:
 *
 *   `@plugin "./plugins/forms.php";`            with `<?php return new \Hyva\TwPhp\TailwindPlugins\Forms();`
 *   `new Compiler(['plugins' => ['@tailwindcss/forms' => new Forms()]])` then `@plugin "@tailwindcss/forms";`
 *
 * {@see self::adapt()} turns an instance into a v4 plugin (`['handler' => …, 'config' => …]`); {@see self::factory()} makes
 * a plugin that accepts options from the stylesheet (`@plugin "x" { strategy: class; }`).
 */
final class LegacyPlugin
{
    /**
     * @return array{handler:callable,config:array}
     */
    public static function adapt(PluginInterface $plugin): array
    {
        return Plugin::create(self::handler($plugin), self::config($plugin));
    }

    /**
     * A plugin with options (the equivalent of `plugin.withOptions()`).
     *
     * @param callable(array):PluginInterface $make receives the options of the `@plugin` block (empty without a block)
     */
    public static function factory(callable $make): CallableWithProps
    {
        return Plugin::withOptions(
            static function ($options = null) use ($make): callable {
                return self::handler($make(is_array($options) ? $options : []));
            },
            static function ($options = null) use ($make): array {
                return self::config($make(is_array($options) ? $options : []));
            }
        );
    }

    private static function handler(PluginInterface $plugin): \Closure
    {
        return static function (PluginApi $api) use ($plugin): void {
            $plugin->register(new LegacyPluginApi($api));
        };
    }

    /** @return array<string,mixed> */
    private static function config(PluginInterface $plugin): array
    {
        return self::wrapThemeClosures($plugin->config());
    }

    /**
     * v3 theme callbacks are typed `Closure $theme`; v4 hands them a {@see PluginUtils} (invokable object).
     *
     * @param array<mixed> $config
     * @return array<mixed>
     */
    private static function wrapThemeClosures(array $config): array
    {
        foreach ($config as $k => $v) {
            if ($v instanceof \Closure) {
                $config[$k] = static function ($utils = null, ...$rest) use ($v) {
                    return $v($utils instanceof PluginUtils ? \Closure::fromCallable($utils) : $utils, ...$rest);
                };
            } elseif (is_array($v)) {
                $config[$k] = self::wrapThemeClosures($v);
            }
        }
        return $config;
    }
}
