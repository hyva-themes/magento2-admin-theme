<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** Small helpers reproducing JavaScript string method semantics on (UTF-8) byte strings. */
final class JsString
{
    /** Characters removed by `String.prototype.trim` (ASCII subset). */
    public const WS = " \t\n\r\f\x0B";

    /** `s.slice(start, end)` (negative indexes count from the end; `end` null = to the end). */
    public static function slice(string $s, int $start, ?int $end = null): string
    {
        $len = strlen($s);
        if ($start < 0) {
            $start = max(0, $len + $start);
        } elseif ($start > $len) {
            $start = $len;
        }
        if ($end === null || $end > $len) {
            $end = $len;
        } elseif ($end < 0) {
            $end = max(0, $len + $end);
        }
        if ($start >= $end) {
            return '';
        }
        return (string) substr($s, $start, $end - $start);
    }

    /** Non-ASCII whitespace `String.prototype.trim` also removes (NBSP, BOM, line/paragraph separators, Unicode spaces). */
    private const UNICODE_WS = '\x{00A0}\x{FEFF}\x{2028}\x{2029}\x{1680}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}';

    /** `s.trim()` */
    public static function trim(string $s): string
    {
        $s = trim($s, self::WS);
        if (!self::hasHighBytes($s)) {
            return $s;
        }
        $t = preg_replace('/^[' . self::UNICODE_WS . self::ASCII_CLASS . ']+|[' . self::UNICODE_WS . self::ASCII_CLASS . ']+$/Du', '', $s);
        return $t ?? $s; // invalid UTF-8: the ASCII result
    }

    /** `s.trimEnd()` */
    public static function trimEnd(string $s): string
    {
        $s = rtrim($s, self::WS);
        if (!self::hasHighBytes($s)) {
            return $s;
        }
        $t = preg_replace('/[' . self::UNICODE_WS . self::ASCII_CLASS . ']+$/Du', '', $s);
        return $t ?? $s;
    }

    private const ASCII_CLASS = ' \t\n\r\f\x0B';

    private static function hasHighBytes(string $s): bool
    {
        return preg_match('/[\x80-\xFF]/', $s) === 1;
    }

    /** `s.replace(search, replacement)` with a string pattern: first occurrence, `$` patterns in the replacement. */
    public static function replaceFirst(string $s, string $search, string $replacement): string
    {
        $pos = $search === '' ? 0 : strpos($s, $search);
        if ($pos === false) {
            return $s;
        }
        if (strpos($replacement, '$') !== false) {
            $before = substr($s, 0, $pos);
            $after = (string) substr($s, $pos + strlen($search));
            $replacement = (string) preg_replace_callback('/\$([$&`\'])/', static function (array $m) use ($search, $before, $after): string {
                switch ($m[1]) {
                    case '$':
                        return '$';
                    case '&':
                        return $search;
                    case '`':
                        return $before;
                    default:
                        return $after;
                }
            }, $replacement);
        }
        return substr($s, 0, $pos) . $replacement . substr($s, $pos + strlen($search));
    }
}
