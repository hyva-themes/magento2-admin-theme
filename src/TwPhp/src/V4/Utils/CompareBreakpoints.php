<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** Port of `utils/compare-breakpoints.ts`. */
final class CompareBreakpoints
{
    /**
     * @param string $direction 'asc' | 'desc'
     * @return int
     */
    public static function compareBreakpoints(string $a, string $z, string $direction): int
    {
        if ($a === $z) {
            return 0;
        }

        // Assumption: when a `(` exists, we are dealing with a CSS function. E.g.: `calc(100% - 1rem)`
        $aIsCssFunction = strpos($a, '(');
        $zIsCssFunction = strpos($z, '(');

        $aBucket = $aIsCssFunction === false
            // No CSS function found, bucket by unit instead
            ? (string) preg_replace('/[\d.]+/', '', $a)
            // CSS function found, bucket by function name
            : substr($a, 0, $aIsCssFunction);

        $zBucket = $zIsCssFunction === false
            ? (string) preg_replace('/[\d.]+/', '', $z)
            : substr($z, 0, $zIsCssFunction);

        // Compare by bucket name, then (if equal) by value
        $order = $aBucket === $zBucket ? 0 : (strcmp($aBucket, $zBucket) < 0 ? -1 : 1);
        if ($order === 0) {
            $pa = self::parseInt($a);
            $pz = self::parseInt($z);
            // NaN when either side is not a number
            if ($pa === null || $pz === null) {
                // Falls back to a string comparison to keep sorting deterministic (e.g. `calc(100%-1rem)`).
                return strcmp($a, $z) < 0 ? -1 : 1;
            }
            $diff = $direction === 'asc' ? $pa - $pz : $pz - $pa;
            if ($diff === 0.0) {
                return 0;
            }
            return $diff < 0 ? -1 : 1;
        }

        return $order;
    }

    /** JavaScript `parseInt(string)` (radix 10 / `0x` prefix); null = NaN. */
    private static function parseInt(string $s): ?float
    {
        $s = ltrim($s, " \t\n\r\x0B\x0C");
        if (preg_match('/^([+-]?)0[xX]([0-9a-fA-F]+)/', $s, $m)) {
            $n = (float) hexdec($m[2]);
            return $m[1] === '-' ? -$n : $n;
        }
        if (preg_match('/^[+-]?\d+/', $s, $m)) {
            return (float) $m[0];
        }
        return null;
    }
}
