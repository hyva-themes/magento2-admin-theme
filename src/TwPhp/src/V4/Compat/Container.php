<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\AstUtil;
use Hyva\TwPhp\V4\DesignSystem;
use Hyva\TwPhp\V4\Utils\CompareBreakpoints;
use Hyva\TwPhp\Util\V8Sort;

/** Port of `compat/container.ts`: the `container` key of a JS config. */
final class Container
{
    /** @param array{theme:array<string,mixed>} $userConfig a ResolvedConfig */
    public static function registerContainerCompat(array $userConfig, DesignSystem $designSystem): void
    {
        $container = $userConfig['theme']['container'] ?? [];
        if (!Js::truthy($container)) {
            $container = [];
        }

        if (!is_array($container)) {
            return;
        }

        $rules = self::buildCustomContainerUtilityRules($container, $designSystem);

        if (count($rules) === 0) {
            return;
        }

        $designSystem->utilities->static('container', static function () use ($rules): array {
            return array_map([AstUtil::class, 'cloneAstNode'], $rules);
        });
    }

    /**
     * @param array{center?:bool,padding?:string|array<string,string>,screens?:array<string,mixed>} $container
     * @return list<Node>
     */
    public static function buildCustomContainerUtilityRules(array $container, DesignSystem $designSystem): array
    {
        $center = $container['center'] ?? null;
        $padding = $container['padding'] ?? null;
        $screens = $container['screens'] ?? null;

        $rules = [];
        /** @var array<string,AtRule>|null $breakpointOverwrites */
        $breakpointOverwrites = null;

        if (Js::truthy($center)) {
            $rules[] = AstUtil::decl('margin-inline', 'auto');
        }

        if (is_string($padding) || (is_array($padding) && array_key_exists('DEFAULT', $padding))) {
            $rules[] = AstUtil::decl('padding-inline', is_string($padding) ? $padding : Js::toStr($padding['DEFAULT']));
        }

        if (is_array($screens)) {
            $breakpointOverwrites = [];

            // When setting the `screens` in v3, you were overwriting the default
            // screens config. To do this in v4, you have to manually unset all core
            // screens.

            $breakpoints = [];
            foreach ($designSystem->theme->namespace('--breakpoint') as $key => $value) {
                $breakpoints[] = [(string) $key, $value];
            }
            $breakpoints = V8Sort::sort($breakpoints, static function ($a, $z): int {
                return CompareBreakpoints::compareBreakpoints($a[1], $z[1], 'asc');
            });
            if (count($breakpoints) > 0) {
                $key = $breakpoints[0][0];
                // Unset all default breakpoints
                $rules[] = AstUtil::atRule('@media', '(width >= --theme(--breakpoint-' . $key . '))', [AstUtil::decl('max-width', 'none')]);
            }

            foreach ($screens as $key => $value) {
                $key = (string) $key;
                if (is_array($value)) {
                    if (array_key_exists('min', $value)) {
                        $value = $value['min'];
                    } else {
                        continue;
                    }
                }
                $value = Js::toStr($value);

                // We're inlining the breakpoint values because the screens configured in
                // the `container` option do not have to match the ones defined in the
                // root `screen` setting.
                $breakpointOverwrites[$key] = AstUtil::atRule('@media', '(width >= ' . $value . ')', [AstUtil::decl('max-width', $value)]);
            }
        }

        if (is_array($padding)) {
            $breakpoints = [];
            foreach ($padding as $key => $value) {
                $key = (string) $key;
                if ($key === 'DEFAULT') {
                    continue;
                }
                $breakpoints[] = [$key, $designSystem->theme->resolveValue($key, ['--breakpoint']), $value];
            }
            $breakpoints = V8Sort::sort($breakpoints, static function ($a, $z): int {
                return CompareBreakpoints::compareBreakpoints($a[1], $z[1], 'asc');
            });

            foreach ($breakpoints as [$key, , $value]) {
                $value = Js::toStr($value);
                if ($breakpointOverwrites !== null && array_key_exists($key, $breakpointOverwrites)) {
                    $overwrite = $breakpointOverwrites[$key];
                    $overwrite->nodes[] = AstUtil::decl('padding-inline', $value);
                } elseif ($breakpointOverwrites !== null) {
                    // The breakpoint does not exist in the overwritten breakpoints list, so
                    // we skip rendering it.
                    continue;
                } else {
                    $rules[] = AstUtil::atRule('@media', '(width >= theme(--breakpoint-' . $key . '))', [
                        AstUtil::decl('padding-inline', $value),
                    ]);
                }
            }
        }

        if ($breakpointOverwrites !== null) {
            foreach ($breakpointOverwrites as $rule) {
                $rules[] = $rule;
            }
        }

        return $rules;
    }
}
