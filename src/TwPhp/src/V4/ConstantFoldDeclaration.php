<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Utils\Dimensions;
use Hyva\TwPhp\V4\Utils\InferDataType;
use Hyva\TwPhp\V4\Utils\JsNumber;

/** Port of `constant-fold-declaration.ts`. */
final class ConstantFoldDeclaration
{
    /**
     * Assumption: we receive somewhat valid `calc()` expressions, so `calc(1 + 1)` and not `calc(1+1)`.
     */
    public static function constantFoldDeclaration(string $input, ?float $rem = null, bool $normalizeUnit = true): string
    {
        $valueAst = ValueParser::parse($input);
        $folded = self::constantFoldDeclarationAst($valueAst, $rem, $normalizeUnit);

        return $folded ? ValueParser::toCss($valueAst) : $input;
    }

    /**
     * `constantFoldDeclarationAst`: folds the value AST in place and returns whether anything changed.
     *
     * @param list<array<string,mixed>> $ast
     */
    public static function constantFoldDeclarationAst(array &$ast, ?float $rem = null, bool $normalizeUnit = true): bool
    {
        $folded = false;
        self::fold($ast, $rem, $normalizeUnit, $folded, false);

        return $folded;
    }

    /**
     * Post-order walk (the TS code uses an `exit` hook with `ReplaceSkip`); `$parentIsFunction` is `ctx.parent?.kind === 'function'`.
     *
     * @param list<array<string,mixed>> $nodes
     */
    private static function fold(array &$nodes, ?float $rem, bool $normalizeUnit, bool &$folded, bool $parentIsFunction): void
    {
        foreach ($nodes as $i => $node) {
            if ($node['kind'] === 'function') {
                self::fold($nodes[$i]['nodes'], $rem, $normalizeUnit, $folded, true);
                $node = $nodes[$i];
            }
            $replacement = self::visit($node, $rem, $normalizeUnit, $folded, $parentIsFunction);
            if ($replacement !== null) {
                $nodes[$i] = $replacement;
            }
        }
    }

    /**
     * @param array<string,mixed> $valueNode
     * @return array<string,mixed>|null
     */
    private static function visit(array $valueNode, ?float $rem, bool $normalizeUnit, bool &$folded, bool $parentIsFunction): ?array
    {
        // Canonicalize dimensions to their simplest form. This includes:
        // - Convert `-0`, `+0`, `0.0`, … to `0`
        // - Convert `-0px`, `+0em`, `0.0rem`, … to `0<unit>`
        // - Convert units to an equivalent unit
        if ($valueNode['kind'] === 'word' && $valueNode['value'] !== '0') {
            $canonical = self::canonicalizeDimension($valueNode['value'], $rem, $normalizeUnit);
            if ($canonical === null) {
                return null; // Couldn't be canonicalized, nothing to do
            }
            if ($canonical === $valueNode['value']) {
                return null; // Already in canonical form, nothing to do
            }

            // We need to be careful with `0` because `0<unit>` can only be converted to `0` if we're dealing with a
            // `<length>` type. Inside of a function such as `calc(…)` this isn't always safe.
            if ($canonical === '0' && $parentIsFunction) {
                $withUnit = self::canonicalizeDimension($valueNode['value'], $rem, false);
                if ($withUnit === null) {
                    return null;
                }

                $folded = true;
                return ValueParser::word($withUnit);
            }

            $folded = true;
            return ValueParser::word($canonical);
        }

        // Constant fold `calc()` expressions with two operands and one operator
        if ($valueNode['kind'] === 'function' && ($valueNode['value'] === 'calc' || $valueNode['value'] === '')) {
            $nodes = $valueNode['nodes'];
            if (count($nodes) !== 5) {
                return null;
            }
            if ($nodes[2]['kind'] !== 'word') {
                return null;
            }

            $lhsNode = $nodes[0];
            $operator = $nodes[2]['value'];
            $rhsNode = $nodes[4];

            $lhs = $lhsNode['kind'] === 'word' ? Dimensions::get($lhsNode['value']) : null;
            $rhs = $rhsNode['kind'] === 'word' ? Dimensions::get($rhsNode['value']) : null;

            // Nullify the entire expression when multiplying by `0`, e.g.: `calc(0 * 100vw)` -> `0`
            if (
                $operator === '*'
                && (($lhs !== null && $lhs[0] == 0.0 && $lhs[1] === null) // 0 * something
                    || ($rhs !== null && $rhs[0] == 0.0 && $rhs[1] === null)) // something * 0
            ) {
                $folded = true;
                return ValueParser::word('0');
            }

            // Fold `0<unit> * something-without-unit` to just `0<unit>`, inside of a function such as `calc(…)`
            if ($operator === '*' && $lhs !== null && $lhs[0] == 0.0 && $lhs[1] !== null && $rhs !== null && $rhs[1] === null) {
                $folded = true;
                return ValueParser::word($parentIsFunction ? '0' . $lhs[1] : '0');
            }

            // Fold `something-without-unit * 0<unit>` to just `0<unit>`, inside of a function such as `calc(…)`
            if ($operator === '*' && $rhs !== null && $rhs[0] == 0.0 && $rhs[1] !== null && $lhs !== null && $lhs[1] === null) {
                $folded = true;
                return ValueParser::word($parentIsFunction ? '0' . $rhs[1] : '0');
            }

            if ($operator === '*') {
                // Multiplying by `1` can always unwrap the other side, even when that side is an expression like
                // `var(--foo)` that we can't fully fold.
                if ($lhs !== null && $lhs[0] == 1.0 && $lhs[1] === null) {
                    $folded = true;
                    return $rhsNode;
                }

                if ($rhs !== null && $rhs[0] == 1.0 && $rhs[1] === null) {
                    $folded = true;
                    return $lhsNode;
                }
            }

            if ($operator === '*' || $operator === '+') {
                // If only one side is known, and the unknown side is itself another binary expression with the same
                // operator, try to combine the two known parts and keep the unknown part in place.
                //
                // - `calc(2rem * calc(3    * var(--foo)))` → `calc(6rem * var(--foo))`
                // - `calc(2rem + calc(3rem + var(--foo)))` → `calc(5rem + var(--foo))`
                $constant = $lhs ?? $rhs;
                $nestedNode = $lhs === null ? $lhsNode : ($rhs === null ? $rhsNode : null);

                if (
                    $constant !== null
                    && $nestedNode !== null
                    && $nestedNode['kind'] === 'function'
                    && ($nestedNode['value'] === 'calc' || $nestedNode['value'] === '')
                    && count($nestedNode['nodes']) === 5
                    && $nestedNode['nodes'][2]['kind'] === 'word'
                    && $nestedNode['nodes'][2]['value'] === $operator
                ) {
                    $nestedLhsNode = $nestedNode['nodes'][0];
                    $nestedRhsNode = $nestedNode['nodes'][4];
                    $nestedLhs = $nestedLhsNode['kind'] === 'word' ? Dimensions::get($nestedLhsNode['value']) : null;
                    $nestedRhs = $nestedRhsNode['kind'] === 'word' ? Dimensions::get($nestedRhsNode['value']) : null;

                    $known = $nestedLhs ?? $nestedRhs;
                    $unknown = $nestedLhs === null ? $nestedLhsNode : ($nestedRhs === null ? $nestedRhsNode : null);

                    if ($known !== null && $unknown !== null) {
                        // `*` requires both values being unitless, or one of them. Both values having a unit is invalid.
                        if (
                            $operator === '*'
                            && !(($constant[1] === null && $known[1] === null)
                                || ($constant[1] === null && $known[1] !== null)
                                || ($constant[1] !== null && $known[1] === null))
                        ) {
                            return null;
                        }

                        // `+` requires that both values are unitless, or both have a unit. Mixed units are valid, but
                        // we won't fold these.
                        if ($operator === '+' && !($constant[1] === $known[1])) {
                            return null;
                        }

                        // Re-associate nested expressions so we can still fold the known part of `x op (y op z)` when
                        // `z` is unknown.
                        $unit = $constant[1] ?? $known[1] ?? '';
                        if ($operator === '*') {
                            $combined = JsNumber::toString($constant[0] * $known[0]) . $unit;
                        } else {
                            $combined = JsNumber::toString($constant[0] + $known[0]) . $unit;
                        }

                        $folded = true;

                        if ($operator === '*' && $combined === '1') {
                            return $unknown;
                        }

                        return [
                            'kind' => 'function',
                            'value' => $valueNode['value'],
                            'nodes' => [ValueParser::word($combined), $nodes[1], $nodes[2], $nodes[3], $unknown],
                        ];
                    }
                }
            }

            // We're not dealing with dimensions, so we can't fold this
            if ($lhs === null || $rhs === null) {
                return null;
            }

            switch ($operator) {
                case '*':
                    if (
                        $lhs[1] === $rhs[1] // same units, e.g.: `1rem * 2rem`, `8 * 6`
                        || ($lhs[1] === null && $rhs[1] !== null) // unitless * unit
                        || ($lhs[1] !== null && $rhs[1] === null) // unit * unitless
                    ) {
                        $folded = true;
                        return ValueParser::word(JsNumber::toString($lhs[0] * $rhs[0]) . ($lhs[1] ?? $rhs[1] ?? ''));
                    }
                    break;

                case '+':
                    if ($lhs[1] === $rhs[1]) {
                        $folded = true;
                        return ValueParser::word(JsNumber::toString($lhs[0] + $rhs[0]) . ($lhs[1] ?? ''));
                    }
                    break;

                case '-':
                    if ($lhs[1] === $rhs[1]) {
                        $folded = true;
                        return ValueParser::word(JsNumber::toString($lhs[0] - $rhs[0]) . ($lhs[1] ?? ''));
                    }
                    break;

                case '/':
                    if (
                        $rhs[0] != 0.0 // don't divide by zero
                        && (($lhs[1] === null && $rhs[1] === null) // unitless / unitless
                            || ($lhs[1] !== null && $rhs[1] === null)) // unit / unitless
                    ) {
                        $computed = $lhs[0] / $rhs[0];

                        // Only fold with .xx precision, anything beyond that might be a bit too much.
                        // E.g. 100% / 3.5 = 28.571428571428573%, which is correct but not as user friendly.
                        if (self::jsRound($computed * 100) / 100 !== $computed) {
                            break;
                        }

                        $folded = true;
                        return ValueParser::word(JsNumber::toString($computed) . ($lhs[1] ?? ''));
                    }
                    break;
            }
        }

        return null;
    }

    /** JavaScript's `Math.round`: halves round towards +Infinity. */
    private static function jsRound(float $v): float
    {
        return floor($v + 0.5);
    }

    private static function canonicalizeDimension(string $input, ?float $rem = null, bool $normalizeUnit = true): ?string
    {
        $dimension = Dimensions::get($input);
        if ($dimension === null) {
            return null; // This shouldn't happen
        }

        [$value, $unit] = $dimension;
        if ($unit === null) {
            return JsNumber::toString($value); // Already unitless
        }

        // Replace `0<length>` units with just `0`
        if ($value == 0.0 && InferDataType::isLength($input)) {
            return $normalizeUnit ? '0' : '0' . $unit; // Keep the unit when asked to
        }

        // Only normalize into base units when necessary
        if (!$normalizeUnit) {
            return $input;
        }

        switch (strtolower($unit)) {
            // <length> to px
            case 'in':
                return JsNumber::toString($value * 96) . 'px';
            case 'cm':
                return JsNumber::toString($value * 96 / 2.54) . 'px';
            case 'mm':
                return JsNumber::toString($value * 96 / 2.54 / 10) . 'px';
            case 'q':
                return JsNumber::toString($value * 96 / 2.54 / 10 / 4) . 'px';
            case 'pc':
                return JsNumber::toString($value * 96 / 6) . 'px';
            case 'pt':
                return JsNumber::toString($value * 96 / 72) . 'px';
            case 'rem':
                return $rem !== null ? JsNumber::toString($value * $rem) . 'px' : null;

            // <angle> to deg
            case 'grad':
                return JsNumber::toString($value * 0.9) . 'deg';
            case 'rad':
                return JsNumber::toString($value * 180 / M_PI) . 'deg';
            case 'turn':
                return JsNumber::toString($value * 360) . 'deg';

            // <time> to s
            case 'ms':
                return JsNumber::toString($value / 1000) . 's';

            // <frequency> to hz
            case 'khz':
                return JsNumber::toString($value * 1000) . 'hz';

            default:
                return JsNumber::toString($value) . $unit; // No canonicalization possible, return as-is
        }
    }
}
