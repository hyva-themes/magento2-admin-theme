<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** JavaScript's `Number(string)` conversion (NaN is reported as null). */
final class JsNumber
{
    /** @return float|null null when JavaScript would give NaN */
    public static function parse(string $s): ?float
    {
        $t = trim($s, " \t\n\r\x0B\x0C");
        // other JS whitespace (NBSP, BOM, line separators …)
        $t = preg_replace('/^[\x{00A0}\x{FEFF}\x{2028}\x{2029}\x{1680}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]+|[\x{00A0}\x{FEFF}\x{2028}\x{2029}\x{1680}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]+$/u', '', $t) ?? $t;
        if ($t === '') {
            return 0.0;
        }
        if (preg_match('/^0[xX]([0-9a-fA-F]+)$/', $t, $m)) {
            return (float) hexdec($m[1]);
        }
        if (preg_match('/^0[oO]([0-7]+)$/', $t, $m)) {
            return (float) octdec($m[1]);
        }
        if (preg_match('/^0[bB]([01]+)$/', $t, $m)) {
            return (float) bindec($m[1]);
        }
        if ($t === 'Infinity' || $t === '+Infinity') {
            return INF;
        }
        if ($t === '-Infinity') {
            return -INF;
        }
        if (preg_match('/^[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?$/', $t)) {
            return (float) $t;
        }
        return null;
    }

    /** `String(n)` of JavaScript: shortest round-trip digits, decimal notation for 1e-7 <= |n| < 1e21. */
    public static function toString(float $n): string
    {
        if (is_nan($n)) {
            return 'NaN';
        }
        if ($n === INF) {
            return 'Infinity';
        }
        if ($n === -INF) {
            return '-Infinity';
        }
        if ($n == 0.0) {
            return '0';
        }
        $sign = $n < 0 ? '-' : '';
        $a = abs($n);
        $old = ini_set('serialize_precision', '-1');
        $r = (string) json_encode($a);
        if ($old !== false) {
            ini_set('serialize_precision', $old);
        }
        // split into digits and the decimal exponent
        $exp = 0;
        if (($e = stripos($r, 'e')) !== false) {
            $exp = (int) substr($r, $e + 1);
            $r = substr($r, 0, $e);
        }
        $dot = strpos($r, '.');
        $int = $dot === false ? $r : substr($r, 0, $dot);
        $frac = $dot === false ? '' : substr($r, $dot + 1);
        $digits = $int . $frac;
        $point = strlen($int) + $exp; // position of the decimal point relative to the start of $digits
        $lead = strlen($digits) - strlen(ltrim($digits, '0'));
        $digits = ltrim($digits, '0');
        $point -= $lead;
        $digits = rtrim($digits, '0');
        if ($digits === '') {
            return '0';
        }
        $k = strlen($digits);
        $nExp = $point; // value = 0.DIGITS * 10^point  =>  JS exponent n = point
        if ($k <= $nExp && $nExp <= 21) {
            return $sign . $digits . str_repeat('0', $nExp - $k);
        }
        if (0 < $nExp && $nExp <= 21) {
            return $sign . substr($digits, 0, $nExp) . '.' . substr($digits, $nExp);
        }
        if (-6 < $nExp && $nExp <= 0) {
            return $sign . '0.' . str_repeat('0', -$nExp) . $digits;
        }
        $e = $nExp - 1;
        $es = ($e < 0 ? '-' : '+') . abs($e);
        return $sign . ($k === 1 ? $digits : $digits[0] . '.' . substr($digits, 1)) . 'e' . $es;
    }
}
