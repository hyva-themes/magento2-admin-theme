<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

/**
 * V8's Array.prototype.sort (TimSort) for short arrays: one natural run followed by binary insertion sort. Tailwind
 * sorts selector nodes with a comparator that is not a total order, so the result depends on the algorithm; using the
 * same one gives the same output as Node.
 */
final class V8Sort
{
    /**
     * @param list<mixed> $a
     * @param callable(mixed,mixed):int $cmp
     * @return list<mixed>
     */
    public static function sort(array $a, callable $cmp): array
    {
        $a = array_values($a);
        $n = count($a);
        if ($n < 2) {
            return $a;
        }
        if ($n >= 64) {
            // stable fallback for long arrays (usort is stable)
            usort($a, $cmp);
            return $a;
        }
        // CountAndMakeRun
        $run = 2;
        $desc = $cmp($a[1], $a[0]) < 0;
        $prev = $a[1];
        for ($i = 2; $i < $n; $i++) {
            $order = $cmp($a[$i], $prev);
            if ($desc) {
                if ($order >= 0) {
                    break;
                }
            } elseif ($order < 0) {
                break;
            }
            $prev = $a[$i];
            $run++;
        }
        if ($desc) {
            $rev = array_reverse(array_slice($a, 0, $run));
            for ($i = 0; $i < $run; $i++) {
                $a[$i] = $rev[$i];
            }
        }
        // BinaryInsertionSort
        for ($start = $run; $start < $n; $start++) {
            $left = 0;
            $right = $start;
            $pivot = $a[$start];
            while ($left < $right) {
                $mid = $left + (($right - $left) >> 1);
                if ($cmp($pivot, $a[$mid]) < 0) {
                    $right = $mid;
                } else {
                    $left = $mid + 1;
                }
            }
            for ($p = $start; $p > $left; $p--) {
                $a[$p] = $a[$p - 1];
            }
            $a[$left] = $pivot;
        }
        return $a;
    }
}
