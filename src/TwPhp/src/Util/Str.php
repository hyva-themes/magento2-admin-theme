<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

final class Str
{
    /**
     * Split on a separator, ignoring separators nested in (), [], {} or quotes.
     *
     * @return list<string>
     */
    public static function splitTop(string $s, string $sep): array
    {
        if (strpbrk($s, '([{"\'\\') === false) {
            return explode($sep, $s);
        }
        $out = [];
        $depth = 0;
        $quote = '';
        $start = 0;
        $n = strlen($s);
        $sl = strlen($sep);
        $s0 = $sep[0];
        for ($i = 0; $i < $n; $i++) {
            $c = $s[$i];
            if ($c === '\\') {
                $i++;
                continue;
            }
            if ($quote !== '') {
                if ($c === $quote) {
                    $quote = '';
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $quote = $c;
                continue;
            }
            if ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
            } elseif ($c === ')' || $c === ']' || $c === '}') {
                if ($depth > 0) {
                    $depth--;
                }
            } elseif ($depth === 0 && $c === $s0 && ($sl === 1 || (string) substr($s, $i, $sl) === $sep)) {
                $out[] = (string) substr($s, $start, $i - $start);
                $start = $i + $sl;
                $i += $sl - 1;
            }
        }
        $out[] = (string) substr($s, $start);
        return $out;
    }

    /** Position of the last top-level occurrence of $ch, or null. */
    public static function lastTop(string $s, string $ch): ?int
    {
        $depth = 0;
        $pos = null;
        $n = strlen($s);
        for ($i = 0; $i < $n; $i++) {
            $c = $s[$i];
            if ($c === '\\') {
                $i++;
            } elseif ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
            } elseif ($c === ')' || $c === ']' || $c === '}') {
                if ($depth > 0) {
                    $depth--;
                }
            } elseif ($depth === 0 && $c === $ch) {
                $pos = $i;
            }
        }
        return $pos;
    }

    /**
     * Escape a string for use as a CSS class identifier: Tailwind's `escapeClassName` = `cssesc(value, {isIdentifier: true})`
     * (non-printable and non-ASCII characters as upper-case `\HEX ` escapes) followed by `escapeCommas`.
     */
    public static function escapeClass(string $s): string
    {
        // fast paths: nothing to escape / only ASCII punctuation to escape
        if (preg_match('/^(?![0-9]|-[-0-9])[A-Za-z0-9_\-]+$/D', $s)) {
            return $s;
        }
        if ($s !== '' && !preg_match('/[^\x20-\x7e]|^[0-9]|^-[-0-9]|,/', $s)) {
            return (string)preg_replace('/[^A-Za-z0-9_\-]/', '\\\\$0', $s);
        }
        $out = '';
        $utf8 = (bool)preg_match('//u', $s);
        foreach ($utf8 ? (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: []) : str_split($s) as $c) {
            $o = $utf8 ? (int)mb_ord($c, 'UTF-8') : ord($c);
            if ($o < 0x20 || $o > 0x7e) {
                $out .= '\\' . strtoupper(dechex($o)) . ' ';
            } elseif ($c === '\\' || preg_match('/[ -,.\/:-@\[\]^`{-~]/', $c)) {
                $out .= '\\' . $c;
            } else {
                $out .= $c;
            }
        }
        if (preg_match('/^-[-\d]/', $out)) {
            $out = '\\-' . substr($out, 1);
        } elseif ($s !== '' && $s[0] >= '0' && $s[0] <= '9') {
            $out = '\\3' . $s[0] . ' ' . substr($out, 1);
        }
        // a space after a `\HEX` escape is redundant unless a hex digit or space follows (a raw space only ever follows an escape here)
        $out = (string)preg_replace('/(\\\\[A-F0-9]{1,6}) (?![a-fA-F0-9 ])/', '$1', $out);
        return str_replace('\\,', '\\2c ', $out);
    }

    public static function kebab(string $s): string
    {
        if ($s === '' || strncmp($s, '--', strlen('--')) === 0 || !preg_match('/[A-Z]/', $s)) {
            return $s;
        }
        $s = preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $s);
        $s = strtolower($s);
        if (preg_match('/^(webkit|moz|ms|o)-/', $s)) {
            $s = '-' . $s;
        }
        return $s;
    }

    private const NO_FORMAT_KEYWORDS = [
        'min-content', 'max-content', 'fit-content',
        'safe-area-inset-top', 'safe-area-inset-right', 'safe-area-inset-bottom', 'safe-area-inset-left',
        'titlebar-area-x', 'titlebar-area-y', 'titlebar-area-width', 'titlebar-area-height',
        'keyboard-inset-top', 'keyboard-inset-right', 'keyboard-inset-bottom', 'keyboard-inset-left',
        'keyboard-inset-width', 'keyboard-inset-height',
        'radial-gradient', 'linear-gradient', 'conic-gradient',
        'repeating-radial-gradient', 'repeating-linear-gradient', 'repeating-conic-gradient',
        'anchor-size',
    ];

    /** Properties that accept a `<dashed-ident>`: a bare `--x` must not become `var(--x)` there. */
    private const NO_VAR_INJECTION = [
        'scroll-timeline-name', 'timeline-scope', 'view-timeline-name', 'font-palette', 'anchor-name',
        'anchor-scope', 'position-anchor', 'position-try-options', 'scroll-timeline', 'animation-timeline',
        'view-timeline', 'position-try',
    ];

    /**
     * Normalise the inside of an arbitrary value (port of Tailwind's `normalize`):
     * `_` → space, `--x` → var(--x), spacing around operators in math functions.
     */
    public static function normalize(string $v, bool $root = true, ?string $property = null): string
    {
        if (strncmp($v, '--', strlen('--')) === 0 && !($property !== null && in_array($property, self::NO_VAR_INJECTION, true))) {
            return 'var(' . $v . ')';
        }
        if (strpos($v, 'url(') !== false) {
            $parts = preg_split('/(url\(.*?\))/', $v, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [$v];
            // An unterminated `url(` leaves the string unsplit: fall through instead of recursing forever.
            if (!(count($parts) === 1 && $parts[0] === $v && !preg_match('/^url\(.*?\)$/', $v))) {
                $o = '';
                foreach ($parts as $p) {
                    $o .= preg_match('/^url\(.*?\)$/', $p) ? $p : self::normalize($p, false, $property);
                }
                return $o;
            }
        }
        $v = preg_replace_callback('/([^\\\\])(_+)/', static fn(array $m) => $m[1] . str_repeat(' ', strlen($m[2])), $v);
        $v = preg_replace('/^_/', ' ', $v);
        $v = str_replace('\\_', '_', $v);
        if ($root) {
            $v = trim($v);
        }
        return self::mathSpacing($v);
    }

    /** Tailwind's normalizeMathOperatorSpacing: spaces around + - * / inside calc()/min()/max()/clamp(). */
    private static function mathSpacing(string $value): string
    {
        if (!preg_match('/(?:calc|min|max|clamp)\(/', $value)) {
            return $value;
        }
        return (string)preg_replace_callback('/(calc|min|max|clamp)\(.+\)/', static function (array $m): string {
            $match = $m[0];
            $n = strlen($match);
            $result = '';
            $peek = static function (string $word, int $i) use ($match): bool {
                return (string) substr($match, $i, strlen($word)) === $word;
            };
            $consumeUntil = static function (array $chars, int &$i) use ($match, $n): string {
                $min = $n;
                foreach ($chars as $c) {
                    $idx = strpos($match, $c, $i);
                    if ($idx !== false && $idx < $min) {
                        $min = $idx;
                    }
                }
                $r = (string) substr($match, $i, $min - $i);
                $i += strlen($r) - 1;
                return $r;
            };
            for ($i = 0; $i < $n; $i++) {
                $char = $match[$i];
                if ($peek('var', $i)) {
                    $result .= $consumeUntil([')', ','], $i);
                    continue;
                }
                $kw = null;
                foreach (self::NO_FORMAT_KEYWORDS as $k) {
                    if ($peek($k, $i)) {
                        $kw = $k;
                        break;
                    }
                }
                if ($kw !== null) {
                    $result .= $kw;
                    $i += strlen($kw) - 1;
                } elseif ($peek('theme', $i)) {
                    $result .= $consumeUntil([')'], $i);
                } elseif ($char === '[') {
                    $result .= $consumeUntil([']'], $i);
                } elseif (in_array($char, ['+', '-', '*', '/'], true)) {
                    $t = rtrim($result);
                    $last = $t === '' ? '' : $t[strlen($t) - 1];
                    if (!in_array($last, ['(', '+', '-', '*', '/', ','], true)) {
                        $result .= ' ' . $char . ' ';
                    } else {
                        $result .= $char;
                    }
                } else {
                    $result .= $char;
                }
            }
            return (string)preg_replace('/\s+/', ' ', $result);
        }, $value);
    }

    /** Tailwind's negateValue(): null when the value can't be negated. */
    public static function negate(string $value): ?string
    {
        if ($value === '0') {
            return '0';
        }
        if (preg_match('/^[+-]?(\d+|\d*\.\d+)(e[+-]?\d+)?(%|\w+)?$/', $value)) {
            return preg_replace_callback('/^[+-]?/', static fn(array $m) => $m[0] === '-' ? '' : '-', $value);
        }
        foreach (['var', 'calc', 'min', 'max', 'clamp'] as $fn) {
            if (strpos($value, $fn . '(') !== false) {
                return 'calc(' . $value . ' * -1)';
            }
        }
        return null;
    }

    public static function num(float $f, int $precision = 6): string
    {
        $s = rtrim(rtrim(number_format($f, $precision, '.', ''), '0'), '.');
        return $s === '' || $s === '-0' ? '0' : $s;
    }

    /**
     * Approximates the strictness of postcss-selector-parser: selectors with unbalanced brackets/parentheses/quotes,
     * unescaped `;` or `!`, or a dangling `:` are invalid (Tailwind then silently drops the candidate).
     */
    public static function validSelector(string $sel): bool
    {
        // fast path: simple selectors made of escaped identifiers, pseudo-classes and combinators
        if (preg_match('/^(?:[\w\-.#*>+~ ,%\x80-\xff]|\\.|:{1,2}[A-Za-z\-_])+$/D', $sel)) {
            return true;
        }
        $n = strlen($sel);
        $stack = [];
        $q = null;
        for ($i = 0; $i < $n; $i++) {
            $c = $sel[$i];
            if ($c === '\\') {
                $i++;
                continue;
            }
            if ($q !== null) {
                if ($c === $q) {
                    $q = null;
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $q = $c;
            } elseif ($c === '(' || $c === '[') {
                $stack[] = $c;
            } elseif ($c === ')' || $c === ']') {
                $open = array_pop($stack);
                if ($open !== ($c === ')' ? '(' : '[')) {
                    return false;
                }
            } elseif ($c === ';') {
                return false;
            } elseif ($c === '!' && end($stack) !== '[') {
                return false;
            } elseif ($c === ':' && end($stack) !== '[') {
                if (($sel[$i + 1] ?? '') === ':') {
                    $i++;
                }
                $next = $sel[$i + 1] ?? '';
                if ($next === '' || !(ctype_alpha($next) || $next === '-' || $next === '_' || $next === '\\' || ord($next) >= 0x80)) {
                    return false;
                }
            }
        }
        return $q === null && $stack === [];
    }
}
