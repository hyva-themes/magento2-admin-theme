<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Utils\Dimensions;
use Hyva\TwPhp\V4\Utils\LocaleCompare;

/** Port of `canonicalize-calc-expressions.ts` (Tailwind CSS 4.3): puts the operands of `*` and `+` in `calc(…)` in one order. */
final class CanonicalizeCalcExpressions
{
    // Assumption: We already assume that we receive somewhat valid `calc()` expressions. So we will see `calc(1 + 1)`
    // and not `calc(1+1)`
    /**
     * Canonicalizes the value AST in place and returns whether anything changed.
     *
     * @param list<array<string,mixed>> $ast
     */
    public static function canonicalizeCalcExpressionsAst(array &$ast): bool
    {
        $canonicalized = false;
        self::walk($ast, $canonicalized);

        return $canonicalized;
    }

    /**
     * Post-order walk (the TS code uses an `exit` hook with `ReplaceSkip`).
     *
     * @param list<array<string,mixed>> $nodes
     */
    private static function walk(array &$nodes, bool &$canonicalized): void
    {
        foreach ($nodes as $i => $node) {
            if ($node['kind'] === 'function') {
                self::walk($nodes[$i]['nodes'], $canonicalized);
                $node = $nodes[$i];
            } else {
                continue;
            }

            // We are only interested in binary expressions in `calc(…)` and `(…)`, and only with the `*` or `+`
            // operators.
            if ($node['value'] !== 'calc' && $node['value'] !== '') {
                continue;
            }
            if (count($node['nodes']) !== 5) {
                continue;
            }
            if ($node['nodes'][2]['kind'] !== 'word') {
                continue;
            }
            if ($node['nodes'][2]['value'] !== '*' && $node['nodes'][2]['value'] !== '+') {
                continue;
            }

            $lhs = $node['nodes'][0];
            $rhs = $node['nodes'][4];

            if (self::shouldSwap($lhs, $rhs)) {
                $canonicalized = true;

                $nodes[$i] = [
                    'kind' => 'function',
                    'value' => $node['value'],
                    'nodes' => [
                        $rhs, // Now lhs
                        $node['nodes'][1], // Separator
                        $node['nodes'][2], // Operator
                        $node['nodes'][3], // Separator
                        $lhs, // Now rhs
                    ],
                ];
            }
        }
    }

    /**
     * @param array<string,mixed> $lhs
     * @param array<string,mixed> $rhs
     */
    private static function shouldSwap(array $lhs, array $rhs): bool
    {
        $lhsDimension = $lhs['kind'] === 'word' ? Dimensions::get($lhs['value']) : null;
        $rhsDimension = $rhs['kind'] === 'word' ? Dimensions::get($rhs['value']) : null;

        if ($lhsDimension !== null && $rhsDimension === null) {
            return true;
        }
        if ($lhsDimension === null && $rhsDimension !== null) {
            return false;
        }

        if ($lhsDimension !== null && $rhsDimension !== null) {
            [$lhsValue, $lhsUnit] = $lhsDimension;
            [$rhsValue, $rhsUnit] = $rhsDimension;

            // Within dimensions, keep unit-bearing values ahead of unitless numbers so `1rem` sorts before `1`.
            if ($lhsUnit === null && $rhsUnit !== null) {
                return true;
            }
            if ($lhsUnit !== null && $rhsUnit === null) {
                return false;
            }

            // Then sort dimensions numerically, and finally by unit for ties.
            if ($lhsValue != $rhsValue) {
                return $lhsValue - $rhsValue > 0;
            }

            if ($lhsUnit !== $rhsUnit) {
                return LocaleCompare::compare($lhsUnit ?? '', $rhsUnit ?? '') > 0;
            }
        }

        // Both nodes are unknown values (not dimensions), sort them as strings
        return LocaleCompare::compare(ValueParser::toCss([$lhs]), ValueParser::toCss([$rhs])) > 0;
    }
}
