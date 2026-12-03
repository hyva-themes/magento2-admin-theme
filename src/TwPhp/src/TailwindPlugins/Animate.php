<?php

declare(strict_types=1);

namespace Hyva\TwPhp\TailwindPlugins;

use Closure;
use Hyva\TwPhp\Plugin\PluginApi;
use Hyva\TwPhp\Plugin\PluginInterface;

/**
 * Port of `tailwindcss-animate` (the animation utilities used by shadcn/ui):
 * animate-in/out, fade-*, zoom-*, spin-*, slide-*-from/to-*, duration/delay/ease, fill-mode, …
 *
 *   'plugins' => [new \Hyva\TwPhp\TailwindPlugins\Animate()],
 */
final class Animate implements PluginInterface
{
    public function config(): array
    {
        // `{ ...theme('x') }` of the JavaScript original: a missing theme key spreads to nothing
        $spread = static fn(?array ...$arrays): array => array_replace(...array_map(static fn($a) => $a ?? [], $arrays));
        return ['theme' => ['extend' => [
            'animationDelay' => static fn(Closure $theme) => $theme('transitionDelay'),
            'animationDuration' => static fn(Closure $theme) => $spread(['0' => '0ms'], $theme('transitionDuration')),
            'animationTimingFunction' => static fn(Closure $theme) => $theme('transitionTimingFunction'),
            'animationFillMode' => ['none' => 'none', 'forwards' => 'forwards', 'backwards' => 'backwards', 'both' => 'both'],
            'animationDirection' => ['normal' => 'normal', 'reverse' => 'reverse', 'alternate' => 'alternate', 'alternate-reverse' => 'alternate-reverse'],
            'animationOpacity' => static fn(Closure $theme) => $spread(['DEFAULT' => '0'], $theme('opacity')),
            'animationTranslate' => static fn(Closure $theme) => $spread(['DEFAULT' => '100%'], $theme('translate')),
            'animationScale' => static fn(Closure $theme) => $spread(['DEFAULT' => '0'], $theme('scale')),
            'animationRotate' => static fn(Closure $theme) => $spread(['DEFAULT' => '30deg'], $theme('rotate')),
            'animationRepeat' => ['0' => '0', '1' => '1', 'infinite' => 'infinite'],
            'keyframes' => [
                'enter' => ['from' => [
                    'opacity' => 'var(--tw-enter-opacity, 1)',
                    'transform' => 'translate3d(var(--tw-enter-translate-x, 0), var(--tw-enter-translate-y, 0), 0) scale3d(var(--tw-enter-scale, 1), var(--tw-enter-scale, 1), var(--tw-enter-scale, 1)) rotate(var(--tw-enter-rotate, 0))',
                ]],
                'exit' => ['to' => [
                    'opacity' => 'var(--tw-exit-opacity, 1)',
                    'transform' => 'translate3d(var(--tw-exit-translate-x, 0), var(--tw-exit-translate-y, 0), 0) scale3d(var(--tw-exit-scale, 1), var(--tw-exit-scale, 1), var(--tw-exit-scale, 1)) rotate(var(--tw-exit-rotate, 0))',
                ]],
            ],
        ]]];
    }

    public function register(PluginApi $api): void
    {
        $api->addUtilities([
            '@keyframes enter' => $api->theme('keyframes.enter'),
            '@keyframes exit' => $api->theme('keyframes.exit'),
            '.animate-in' => [
                'animationName' => 'enter',
                'animationDuration' => $api->theme('animationDuration.DEFAULT'),
                '--tw-enter-opacity' => 'initial',
                '--tw-enter-scale' => 'initial',
                '--tw-enter-rotate' => 'initial',
                '--tw-enter-translate-x' => 'initial',
                '--tw-enter-translate-y' => 'initial',
            ],
            '.animate-out' => [
                'animationName' => 'exit',
                'animationDuration' => $api->theme('animationDuration.DEFAULT'),
                '--tw-exit-opacity' => 'initial',
                '--tw-exit-scale' => 'initial',
                '--tw-exit-rotate' => 'initial',
                '--tw-exit-translate-x' => 'initial',
                '--tw-exit-translate-y' => 'initial',
            ],
        ]);

        $api->matchUtilities([
            'fade-in' => static fn($v) => ['--tw-enter-opacity' => $v],
            'fade-out' => static fn($v) => ['--tw-exit-opacity' => $v],
        ], ['values' => $api->theme('animationOpacity')]);

        $api->matchUtilities([
            'zoom-in' => static fn($v) => ['--tw-enter-scale' => $v],
            'zoom-out' => static fn($v) => ['--tw-exit-scale' => $v],
        ], ['values' => $api->theme('animationScale')]);

        $api->matchUtilities([
            'spin-in' => static fn($v) => ['--tw-enter-rotate' => $v],
            'spin-out' => static fn($v) => ['--tw-exit-rotate' => $v],
        ], ['values' => $api->theme('animationRotate')]);

        $api->matchUtilities([
            'slide-in-from-top' => static fn($v) => ['--tw-enter-translate-y' => "-$v"],
            'slide-in-from-bottom' => static fn($v) => ['--tw-enter-translate-y' => $v],
            'slide-in-from-left' => static fn($v) => ['--tw-enter-translate-x' => "-$v"],
            'slide-in-from-right' => static fn($v) => ['--tw-enter-translate-x' => $v],
            'slide-out-to-top' => static fn($v) => ['--tw-exit-translate-y' => "-$v"],
            'slide-out-to-bottom' => static fn($v) => ['--tw-exit-translate-y' => $v],
            'slide-out-to-left' => static fn($v) => ['--tw-exit-translate-x' => "-$v"],
            'slide-out-to-right' => static fn($v) => ['--tw-exit-translate-x' => $v],
        ], ['values' => $api->theme('animationTranslate')]);

        $withoutDefault = static function ($values): array {
            $values = (array)$values;
            unset($values['DEFAULT']);
            return $values;
        };

        $api->matchUtilities(['duration' => static fn($v) => ['animationDuration' => $v]], ['values' => $withoutDefault($api->theme('animationDuration'))]);
        $api->matchUtilities(['delay' => static fn($v) => ['animationDelay' => $v]], ['values' => $api->theme('animationDelay')]);
        $api->matchUtilities(['ease' => static fn($v) => ['animationTimingFunction' => $v]], ['values' => $withoutDefault($api->theme('animationTimingFunction'))]);

        $api->addUtilities([
            '.running' => ['animationPlayState' => 'running'],
            '.paused' => ['animationPlayState' => 'paused'],
        ]);

        $api->matchUtilities(['fill-mode' => static fn($v) => ['animationFillMode' => $v]], ['values' => $api->theme('animationFillMode')]);
        $api->matchUtilities(['direction' => static fn($v) => ['animationDirection' => $v]], ['values' => $api->theme('animationDirection')]);
        $api->matchUtilities(['repeat' => static fn($v) => ['animationIterationCount' => $v]], ['values' => $api->theme('animationRepeat')]);
    }
}
