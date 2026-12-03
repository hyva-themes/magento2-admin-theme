<?php

declare(strict_types=1);

namespace Hyva\TwPhp\TailwindPlugins;

use Hyva\TwPhp\Plugin\PluginApi;
use Hyva\TwPhp\Plugin\PluginInterface;

/**
 * Port of `@tailwindcss/aspect-ratio`: `aspect-w-*` / `aspect-h-*` and `aspect-none`.
 *
 *   'plugins' => [new \Hyva\TwPhp\TailwindPlugins\AspectRatio()],
 */
final class AspectRatio implements PluginInterface
{
    public function config(): array
    {
        return ['theme' => ['aspectRatio' => array_combine(range(1, 16), array_map('strval', range(1, 16)))]];
    }

    public function register(PluginApi $api): void
    {
        $base = ['position' => 'relative', 'paddingBottom' => 'calc(var(--tw-aspect-h) / var(--tw-aspect-w) * 100%)'];
        $child = ['position' => 'absolute', 'height' => '100%', 'width' => '100%', 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0'];
        $api->matchComponents([
            'aspect-w' => static fn($value) => [$base + ['--tw-aspect-w' => $value], ['> *' => $child]],
            'aspect-h' => static fn($value) => ['--tw-aspect-h' => $value],
        ], ['values' => $api->theme('aspectRatio')]);
        $api->addComponents([
            '.aspect-none' => ['position' => 'static', 'paddingBottom' => '0'],
            '.aspect-none > *' => ['position' => 'static', 'height' => 'auto', 'width' => 'auto', 'top' => 'auto', 'right' => 'auto', 'bottom' => 'auto', 'left' => 'auto'],
        ]);
    }
}
