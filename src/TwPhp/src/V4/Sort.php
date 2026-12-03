<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/** Port of sort.ts. */
final class Sort
{
    /**
     * Returns `[className, order|null][]`: `null` marks a class Tailwind does not know about. The TS order is a
     * `bigint`; here it is a plain int (the JSON adapter turns it into a decimal string).
     *
     * @param list<string> $classes
     * @return list<array{0:string,1:int|null}>
     */
    public static function getClassOrder(DesignSystem $design, array $classes): array
    {
        // Generate a sorted AST
        $compiled = Compile::compileCandidates(array_values($classes), $design);
        $astNodes = $compiled['astNodes'];
        $nodeSorting = $compiled['nodeSorting'];

        // Map class names to their order in the AST
        // `null` indicates a non-Tailwind class
        $sorted = [];
        foreach ($classes as $className) {
            $sorted[(string) $className] = null;
        }

        // Assign each class a unique, sorted number
        $idx = 0;

        foreach ($astNodes as $node) {
            if (!isset($nodeSorting[$node])) {
                continue;
            }
            $candidate = $nodeSorting[$node]['candidate'] ?? null;
            if ($candidate === null || $candidate === '') {
                continue;
            }

            // When multiple rules match a candidate always take the position of the first one
            $sorted[$candidate] = $sorted[$candidate] ?? $idx++;
        }

        // Pair classes with their assigned sorting number
        $result = [];
        foreach ($classes as $className) {
            $result[] = [(string) $className, $sorted[(string) $className] ?? null];
        }
        return $result;
    }
}
