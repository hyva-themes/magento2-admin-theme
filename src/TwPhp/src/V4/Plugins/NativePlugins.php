<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Plugins;

use Hyva\TwPhp\TailwindPlugins\Animate;
use Hyva\TwPhp\TailwindPlugins\AspectRatio;
use Hyva\TwPhp\TailwindPlugins\ContainerQueries;
use Hyva\TwPhp\TailwindPlugins\Forms;
use Hyva\TwPhp\TailwindPlugins\Typography;

/**
 * The native PHP ports of the official plugins under the npm package names a stylesheet uses, so that
 * `@plugin "@tailwindcss/typography";` works without Node. Every entry is a v4 plugin that accepts the options of the
 * `@plugin` block like the JavaScript package does.
 */
final class NativePlugins
{
    /** @return array<string,mixed> package name => plugin module */
    public static function registry(): array
    {
        return [
            '@tailwindcss/forms' => LegacyPlugin::factory(static function (array $o) {
                return new Forms($o);
            }),
            '@tailwindcss/typography' => LegacyPlugin::factory(static function (array $o) {
                return new Typography($o);
            }),
            '@tailwindcss/aspect-ratio' => LegacyPlugin::adapt(new AspectRatio()),
            '@tailwindcss/container-queries' => LegacyPlugin::adapt(new ContainerQueries()),
            'tailwindcss-animate' => LegacyPlugin::adapt(new Animate()),
        ];
    }

    /**
     * The advice printed whenever a Tailwind CSS 4 `@plugin` loads one of these plugins, through its port or through Node:
     * v4 projects should not need them (the ports exist for v3 configs and as the fallback without Node). Null for
     * plugins without advice.
     */
    public static function notice(string $id): ?string
    {
        switch ($id) {
            case '@tailwindcss/forms':
            case '@tailwindcss/typography':
                return "`@plugin \"$id\"` is not needed with Tailwind CSS 4: prefer the "
                    . 'forms and prose styles of Hyvä (`@import "@hyva-themes/hyva-modules/css";`) or your own `@utility` rules.';
            case '@tailwindcss/aspect-ratio':
                return "`@plugin \"$id\"` is not needed with Tailwind CSS 4: the `aspect-*` utilities are built in. "
                    . 'The plugin only adds the legacy `aspect-w-*` / `aspect-h-*` classes.';
            case '@tailwindcss/container-queries':
                return "`@plugin \"$id\"` is not needed with Tailwind CSS 4: `@container` and the `@sm:` ... `@7xl:` "
                    . 'variants are built in. Remove the `@plugin` line.';
        }
        return null;
    }
}
