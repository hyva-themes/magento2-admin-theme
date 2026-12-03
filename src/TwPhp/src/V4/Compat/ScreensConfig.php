<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\AstUtil;
use Hyva\TwPhp\V4\DesignSystem;

/** Port of `compat/screens-config.ts`. */
final class ScreensConfig
{
    /** @param array{theme:array<string,mixed>} $userConfig a ResolvedConfig */
    public static function registerScreensConfig(array $userConfig, DesignSystem $designSystem): void
    {
        $screens = $userConfig['theme']['screens'] ?? [];
        if (!Js::truthy($screens)) {
            $screens = [];
        }

        // We want to insert the breakpoints in the right order as best we can. In the
        // core utility, all static breakpoint variants and the `min-*` functional
        // variant are registered inside a group. Since all the variants within a
        // group share the same order, we can use the always-defined `min-*` variant
        // as the order.
        $minVariant = $designSystem->variants->get('min');
        $coreOrder = $minVariant !== null ? $minVariant->order : 0;

        /** @var list<callable(int):void> $additionalVariants */
        $additionalVariants = [];

        // Register static breakpoint variants for everything that comes from the user
        // theme config.
        foreach ($screens as $name => $value) {
            $name = (string) $name;
            $coreVariant = $designSystem->variants->get($name);

            // Ignore it if there's a CSS value that takes precedence over the JS config
            // and the static utilities are already registered.
            //
            // This happens when a `@theme { }` block is used that overwrites all JS
            // config options. We rely on the resolution order of the Theme for
            // resolving this. If Theme has a different value, we know that this is not
            // coming from the JS plugin and thus we don't need to handle it explicitly.
            $cssValue = $designSystem->theme->resolveValue($name, ['--breakpoint']);
            if ($coreVariant !== null && Js::truthy($cssValue) && !$designSystem->theme->hasDefault('--breakpoint-' . $name)) {
                continue;
            }

            $deferInsert = true;

            if (is_string($value)) {
                $deferInsert = false;
            }

            $query = self::buildMediaQuery($value);

            $insert = static function (int $order) use ($designSystem, $name, $query): void {
                // `min-*` and `max-*` rules do not need to be reconfigured, as they are
                // reading the latest values from the theme.
                $designSystem->variants->static(
                    $name,
                    static function ($ruleNode) use ($query) {
                        $ruleNode->nodes = [AstUtil::atRule('@media', $query, $ruleNode->nodes)];
                    },
                    ['order' => $order]
                );
            };

            if ($deferInsert) {
                $additionalVariants[] = $insert;
            } else {
                $insert($coreOrder);
            }
        }

        // Reserve and insert slots for the additional variants
        if (count($additionalVariants) === 0) {
            return;
        }

        $count = count($additionalVariants);
        foreach ($designSystem->variants->variants as $variant) {
            if ($variant->order > $coreOrder) {
                $variant->order += $count;
            }
        }

        $compareFns = [];
        foreach ($designSystem->variants->compareFns as $key => $value) {
            if ($key > $coreOrder) {
                $key += $count;
            }
            $compareFns[$key] = $value;
        }
        $designSystem->variants->compareFns = $compareFns;

        foreach ($additionalVariants as $index => $callback) {
            $callback($coreOrder + $index + 1);
        }
    }

    /**
     * @param mixed $values a screen (string min width, or array{min?:string,max?:string,raw?:string}) or a list of them
     */
    public static function buildMediaQuery($values): string
    {
        $list = Js::isArray($values) ? $values : [$values];

        $queries = [];
        foreach ($list as $value) {
            if (is_string($value)) {
                $screen = ['min' => $value];
            } elseif (Js::truthy($value) && is_array($value)) {
                $screen = $value;
            } else {
                continue;
            }

            if (array_key_exists('raw', $screen)) {
                $query = $screen['raw'];
                if (Js::truthy($query)) {
                    $queries[] = Js::toStr($query);
                }
                continue;
            }

            $query = '';

            if (($screen['max'] ?? null) !== null) {
                $query .= Js::toStr($screen['max']) . ' >= ';
            }

            $query .= 'width';

            if (($screen['min'] ?? null) !== null) {
                $query .= ' >= ' . Js::toStr($screen['min']);
            }

            $queries[] = '(' . $query . ')';
        }

        return implode(', ', $queries);
    }
}
