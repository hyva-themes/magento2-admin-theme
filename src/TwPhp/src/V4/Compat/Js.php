<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\Utils\JsNumber;

/**
 * JavaScript object semantics for the compat layer (configs are JS objects in the TypeScript code).
 *
 * Data model used for configs and theme values in PHP:
 *  - a JS object is a PHP associative array (insertion ordered; keys that look like integers become PHP int keys, so
 *    always `(string)` cast keys you read), a JS array is a PHP list (`array_is_list()`). An empty PHP array is treated
 *    as an (empty) object. An object whose keys are exactly `0..n-1` cannot be told from an array: avoid it.
 *  - JS `undefined` and `null` are both PHP `null`; a function is a `\Closure` (or any object with `__invoke`).
 *  - JavaScript orders the keys of an object with integer-like keys ("0", "10") first, ascending, and the other keys by
 *    insertion; {@see Js::normalize()} reproduces that, and every helper that builds objects applies it.
 */
final class Js
{
    /** Is this an integer-like key that JS orders first? (canonical array index) */
    private static function isIndexKey($k): bool
    {
        return is_int($k) && $k >= 0 && $k < 4294967295;
    }

    /**
     * Reorders an object the way JS enumerates own keys: array-index keys ascending, then the others in insertion order.
     *
     * @param array<int|string,mixed> $a
     * @return array<int|string,mixed>
     */
    public static function normalize(array $a): array
    {
        $needs = false;
        $seenString = false;
        $prev = -1;
        foreach ($a as $k => $_) {
            if (self::isIndexKey($k)) {
                if ($seenString || $k < $prev) {
                    $needs = true;
                    break;
                }
                $prev = $k;
            } else {
                $seenString = true;
            }
        }
        if (!$needs) {
            return $a;
        }
        $ints = [];
        $rest = [];
        foreach ($a as $k => $v) {
            if (self::isIndexKey($k)) {
                $ints[$k] = $v;
            } else {
                $rest[$k] = $v;
            }
        }
        ksort($ints, SORT_NUMERIC);
        return $ints + $rest;
    }

    /**
     * `{ ...a, ...b, ... }`: later values override earlier ones but keep the position of the first insertion.
     * Non-objects (null, strings, functions…) spread nothing.
     *
     * @param mixed ...$parts
     * @return array<int|string,mixed>
     */
    public static function merge(...$parts): array
    {
        $result = [];
        foreach ($parts as $part) {
            if (!is_array($part)) {
                continue;
            }
            foreach ($part as $k => $v) {
                $result[$k] = $v;
            }
        }
        return self::normalize($result);
    }

    /** `isPlainObject()` of deep-merge.ts: an object (not an array, not a function, not a primitive). */
    public static function isPlainObject($value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }

    /** `Array.isArray()` */
    public static function isArray($value): bool
    {
        return is_array($value) && $value !== [] && array_is_list($value);
    }

    /** `typeof value === 'function'` */
    public static function isFunction($value): bool
    {
        return $value instanceof \Closure || (is_object($value) && method_exists($value, '__invoke'));
    }

    /** `typeof value === 'object' && value !== null` (arrays included) */
    public static function isObject($value): bool
    {
        return is_array($value);
    }

    /** JavaScript truthiness of the values a config can hold. */
    public static function truthy($value): bool
    {
        if ($value === null || $value === false || $value === '' || $value === 0 || $value === 0.0) {
            return false;
        }
        return !(is_float($value) && is_nan($value));
    }

    /** `parseFloat(string)`: null is NaN. */
    public static function parseFloat(string $s): ?float
    {
        if (!preg_match('/^[\s\x{FEFF}\x{A0}]*([+-]?(?:Infinity|(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?))/u', $s, $m)) {
            return null;
        }
        $n = $m[1];
        if (substr($n, -8) === 'Infinity') {
            return $n[0] === '-' ? -INF : INF;
        }
        return (float) $n;
    }

    /** `'' + value` for the primitives a theme can hold. */
    public static function toStr($value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return JsNumber::toString($value);
        }
        if ($value === true) {
            return 'true';
        }
        if ($value === false) {
            return 'false';
        }
        return '';
    }
}
