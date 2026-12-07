<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Utils\InferDataType;
use Hyva\TwPhp\V4\Utils\JsNumber;

/** The standalone helpers of utilities.ts: opacity/colour handling shared by utilities, variants and the design system. */
final class UtilityHelpers
{
    /** Format a JavaScript number the way `${n}` does. */
    public static function jsNumber(float $n): string
    {
        return JsNumber::toString($n);
    }

    public static function property(string $ident, ?string $initialValue = null, ?string $syntax = null): AtRule
    {
        $nodes = [
            new Declaration('syntax', $syntax !== null && $syntax !== '' ? '"' . $syntax . '"' : '"*"'),
            new Declaration('inherits', 'false'),
        ];
        // If there's no initial value, it's important to omit it rather than use an empty value (Safari doesn't
        // support an empty `initial-value` properly)
        if ($initialValue !== null && $initialValue !== '') {
            $nodes[] = new Declaration('initial-value', $initialValue);
        }
        return new AtRule('@property', $ident, $nodes);
    }

    /** Apply opacity to a colour using `color-mix`. */
    public static function withAlpha(string $value, ?string $alpha): string
    {
        if ($alpha === null) {
            return $value;
        }
        // Convert numeric values (like `0.5`) to percentages (like `50%`) so they work with `color-mix`;
        // anything that isn't a number is passed through, like `var(--my-opacity)`.
        $n = JsNumber::parse($alpha);
        if ($n !== null) {
            $alpha = JsNumber::toString($n * 100) . '%';
        }
        // no need for `color-mix` if the alpha is `100%`
        if ($alpha === '100%') {
            return $value;
        }
        return 'color-mix(in oklab, ' . $value . ' ' . $alpha . ', transparent)';
    }

    public static function replaceAlpha(string $value, string $alpha): string
    {
        $n = JsNumber::parse($alpha);
        if ($n !== null) {
            $alpha = JsNumber::toString($n * 100) . '%';
        }
        return 'oklab(from ' . $value . ' l a b / ' . $alpha . ')';
    }

    /** Resolve a colour value + optional opacity modifier to a final colour. */
    public static function asColor(string $value, ?CandidateModifier $modifier, Theme $theme): ?string
    {
        if ($modifier === null) {
            return $value;
        }
        if ($modifier->kind === 'arbitrary') {
            return self::withAlpha($value, $modifier->value);
        }
        // the modifier may exist in the `opacity` theme configuration
        $alpha = $theme->resolve($modifier->value, ['--opacity']);
        if ($alpha !== null && $alpha !== '') {
            return self::withAlpha($value, $alpha);
        }
        if (!InferDataType::isValidOpacityValue($modifier->value)) {
            return null;
        }
        // a bare value like `50`: convert to `50%`
        return self::withAlpha($value, $modifier->value . '%');
    }

    /**
     * Finds a colour in the theme under one of the given keys matching the candidate value. `inherit`, `transparent`
     * and `current` are universal and are not resolved from the theme.
     *
     * @param list<string> $themeKeys
     */
    public static function resolveThemeColor(Candidate $candidate, Theme $theme, array $themeKeys): ?string
    {
        $v = $candidate->value;
        switch ($v->value) {
            case 'inherit':
                $value = 'inherit';
                break;
            case 'transparent':
                $value = 'transparent';
                break;
            case 'current':
                $value = 'currentcolor';
                break;
            default:
                $value = $theme->resolve($v->value, $themeKeys);
                break;
        }
        return $value !== null && $value !== '' ? self::asColor($value, $candidate->modifier, $theme) : null;
    }

    /** @return list<\Hyva\TwPhp\V4\Ast\Node> see UtilityParts\Part4 */
    public static function alphaReplacedDropShadowProperties(string $property, string $value, ?string $alpha, callable $varInjector, string $prefix = ''): array
    {
        return UtilityParts\Part4::alphaReplacedDropShadowProperties($property, $value, $alpha, $varInjector, $prefix);
    }

    /** @return list<\Hyva\TwPhp\V4\Ast\Node> see UtilityParts\Part4 */
    public static function alphaReplacedShadowProperties(string $property, string $value, ?string $alpha, callable $varInjector, string $prefix = ''): array
    {
        return UtilityParts\Part4::alphaReplacedShadowProperties($property, $value, $alpha, $varInjector, $prefix);
    }
}
