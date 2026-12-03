<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\DesignSystem;
use Hyva\TwPhp\V4\UtilityValue;

/** Port of `compat/theme-variants.ts`: `theme.aria`, `theme.supports` and `theme.data` of a JS config. */
final class ThemeVariants
{
    /** @param array{theme:array<string,mixed>} $config a ResolvedConfig */
    public static function registerThemeVariantOverrides(array $config, DesignSystem $designSystem): void
    {
        foreach (['aria', 'supports', 'data'] as $name) {
            $overrides = $config['theme'][$name] ?? [];
            if (!is_array($overrides) || count($overrides) === 0) {
                continue;
            }

            $core = $designSystem->variants->get($name);
            $applyFn = $core !== null ? $core->applyFn : null;
            $options = $core !== null ? ['compounds' => $core->compounds] : [];

            $designSystem->variants->functional(
                $name,
                static function ($ruleNode, $variant) use ($overrides, $applyFn) {
                    $value = $variant->value;
                    if ($value !== null && $value->kind === 'named' && array_key_exists($value->value, $overrides)) {
                        $copy = clone $variant;
                        $copy->value = UtilityValue::variantArbitrary(Js::toStr($overrides[$value->value]));

                        return $applyFn !== null ? $applyFn($ruleNode, $copy) : null;
                    }

                    return $applyFn !== null ? $applyFn($ruleNode, $variant) : null;
                },
                $options
            );
        }
    }
}
