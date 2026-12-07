<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** Port of `utils/compare.ts`. */
final class Compare
{
    /**
     * Compares two strings alphanumerically, where numbers are compared as numbers instead of strings.
     *
     * @return int|float
     */
    public static function compare(string $a, string $z)
    {
        $aLen = strlen($a);
        $zLen = strlen($z);
        $minLen = $aLen < $zLen ? $aLen : $zLen;

        for ($i = 0; $i < $minLen; $i++) {
            $aCode = ord($a[$i]);
            $zCode = ord($z[$i]);

            // If both are numbers, compare them as numbers instead of strings.
            if ($aCode >= 48 && $aCode <= 57 && $zCode >= 48 && $zCode <= 57) {
                $aEnd = $i + 1;
                $zEnd = $i + 1;

                while ($aEnd < $aLen && ord($a[$aEnd]) >= 48 && ord($a[$aEnd]) <= 57) {
                    $aEnd++;
                }
                while ($zEnd < $zLen && ord($z[$zEnd]) >= 48 && ord($z[$zEnd]) <= 57) {
                    $zEnd++;
                }

                $aNumber = substr($a, $i, $aEnd - $i);
                $zNumber = substr($z, $i, $zEnd - $i);

                $diff = (float) $aNumber - (float) $zNumber;
                if ($diff != 0.0) {
                    return $diff;
                }

                // Same number but different representation (`0123` vs `123`): fall back to string sorting.
                $cmp = strcmp($aNumber, $zNumber);
                if ($cmp < 0) {
                    return -1;
                }
                if ($cmp > 0) {
                    return 1;
                }

                continue;
            }

            if ($aCode === $zCode) {
                continue;
            }

            return $aCode - $zCode;
        }

        // Equal up to the length of the shortest string: the shortest string comes first.
        return $aLen - $zLen;
    }
}
