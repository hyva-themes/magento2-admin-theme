<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\Theme;

/** Port of `compat/config/create-compat-config.ts`. */
final class CreateCompatConfig
{
    /** @return array{theme:array<string,mixed>} a UserConfig (see {@see ResolveConfig}) */
    public static function createCompatConfig(Theme $cssTheme): array
    {
        $theme = DefaultTheme::defaultTheme();

        // In the defaultTheme config, the `colors` key is not a function but a
        // shallow object. We don't want to define the color namespace unless it
        // is in the CSS theme so here we explicitly overwrite the defaultTheme
        // and only allow colors from the CSS theme.
        $theme['colors'] = static function ($u) {
            return $u->theme('color', []);
        };

        $fromNamespace = static function (string $namespace): \Closure {
            return static function ($u) use ($namespace) {
                return Js::merge($u->theme($namespace, []));
            };
        };

        $theme['extend'] = [
            'fontSize' => $fromNamespace('text'),
            'boxShadow' => $fromNamespace('shadow'),
            'animation' => $fromNamespace('animate'),
            'aspectRatio' => $fromNamespace('aspect'),
            'borderRadius' => $fromNamespace('radius'),
            'screens' => $fromNamespace('breakpoint'),
            'letterSpacing' => $fromNamespace('tracking'),
            'lineHeight' => $fromNamespace('leading'),
            'transitionDuration' => [
                'DEFAULT' => $cssTheme->get(['--default-transition-duration']),
            ],
            'transitionTimingFunction' => [
                'DEFAULT' => $cssTheme->get(['--default-transition-timing-function']),
            ],
            'maxWidth' => $fromNamespace('container'),
        ];

        return ['theme' => $theme];
    }
}
