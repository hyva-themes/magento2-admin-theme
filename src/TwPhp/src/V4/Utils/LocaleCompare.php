<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/**
 * `a.localeCompare(b)` (ICU root collation, what Node uses) for the ASCII subset Tailwind sorts: punctuation < digits <
 * letters, letters compare case-insensitively first and lowercase sorts before uppercase on a tie. Non-ASCII bytes
 * sort after ASCII by byte value (an approximation).
 */
final class LocaleCompare
{
    /** CLDR root order of the ASCII symbols (after whitespace, before digits). */
    private const SYMBOLS = "_-,;:!?.'\"()[]{}@*/\\&#%`^+<=>|~$";

    /** @var array<int,int>|null */
    private static $primary;

    public static function compare(string $a, string $b): int
    {
        if ($a === $b) {
            return 0;
        }
        if (self::$primary === null) {
            self::$primary = [];
            $w = 1;
            foreach ([9, 10, 11, 12, 13, 32] as $c) {
                self::$primary[$c] = $w++;
            }
            for ($i = 0, $n = strlen(self::SYMBOLS); $i < $n; $i++) {
                self::$primary[ord(self::SYMBOLS[$i])] = $w++;
            }
            for ($c = 48; $c <= 57; $c++) {
                self::$primary[$c] = $w++;
            }
            for ($c = 97; $c <= 122; $c++) {
                self::$primary[$c] = $w;
                self::$primary[$c - 32] = $w;
                $w++;
            }
        }
        $p = self::$primary;
        $la = strlen($a);
        $lb = strlen($b);
        $n = $la < $lb ? $la : $lb;
        for ($i = 0; $i < $n; $i++) {
            $ca = ord($a[$i]);
            $cb = ord($b[$i]);
            $pa = $p[$ca] ?? (1000 + $ca);
            $pb = $p[$cb] ?? (1000 + $cb);
            if ($pa !== $pb) {
                return $pa < $pb ? -1 : 1;
            }
        }
        if ($la !== $lb) {
            return $la < $lb ? -1 : 1;
        }
        // tertiary difference: lowercase before uppercase
        for ($i = 0; $i < $n; $i++) {
            $ca = ord($a[$i]);
            $cb = ord($b[$i]);
            if ($ca !== $cb) {
                return $ca > $cb ? -1 : 1; // lowercase (higher byte value) first
            }
        }
        return 0;
    }
}
