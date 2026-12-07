<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port\Scan;

/**
 * Glob helpers of the oxide scanner: bash-style brace expansion (`bexpand`), `split_pattern` (glob.rs), and a glob ->
 * PCRE translation shared by the gitignore matcher (globset flavour, literal separators) and `glob_match` (fast-glob).
 */
final class Glob
{
    /** Bounds for user controlled patterns */
    private const MAX_EXPANSIONS = 4096;
    private const MAX_DEPTH = 16;

    /** @var array<string,string|null> */
    private static $reCache = [];

    /**
     * Brace expansion. Returns null when the expression is invalid (the Rust code then keeps the pattern as is).
     *
     * @return list<string>|null
     */
    public static function expandBraces(string $pattern): ?array
    {
        if (strpos($pattern, '{') === false) {
            return [$pattern];
        }
        $count = 0;
        $r = self::expand($pattern, 0, $count);

        return $r;
    }

    /**
     * @return list<string>|null
     */
    private static function expand(string $s, int $depth, int &$count): ?array
    {
        if ($depth > self::MAX_DEPTH) {
            return null;
        }
        $n = strlen($s);
        $open = -1;
        for ($i = 0; $i < $n; $i++) {
            $c = $s[$i];
            if ($c === '\\') {
                $i++;
            } elseif ($c === '{') {
                $open = $i;
                break;
            }
        }
        if ($open < 0) {
            return [$s];
        }
        // matching close
        $d = 0;
        $close = -1;
        $commas = [];
        for ($i = $open; $i < $n; $i++) {
            $c = $s[$i];
            if ($c === '\\') {
                $i++;
                continue;
            }
            if ($c === '{') {
                $d++;
            } elseif ($c === '}') {
                $d--;
                if ($d === 0) {
                    $close = $i;
                    break;
                }
            } elseif ($c === ',' && $d === 1) {
                $commas[] = $i;
            }
        }
        if ($close < 0) {
            return null;
        }
        $pre = substr($s, 0, $open);
        $post = substr($s, $close + 1);
        $inner = substr($s, $open + 1, $close - $open - 1);
        $alts = [];
        if ($commas) {
            $prev = $open + 1;
            foreach ($commas as $cpos) {
                $alts[] = substr($s, $prev, $cpos - $prev);
                $prev = $cpos + 1;
            }
            $alts[] = substr($s, $prev, $close - $prev);
        } elseif (preg_match('/^(-?\d+)\.\.(-?\d+)(?:\.\.(-?\d+))?$/', $inner, $m) === 1) {
            $a = (int) $m[1];
            $b = (int) $m[2];
            $step = isset($m[3]) ? abs((int) $m[3]) : 1;
            if ($step === 0) {
                $step = 1;
            }
            $pad = (strlen(ltrim($m[1], '-')) > 1 && $m[1][strlen($m[1]) - strlen(ltrim($m[1], '-'))] === '0') || (strlen(ltrim($m[2], '-')) > 1 && ltrim($m[2], '-')[0] === '0')
                ? max(strlen($m[1]), strlen($m[2])) : 0;
            if (abs($b - $a) / $step > self::MAX_EXPANSIONS) {
                return null;
            }
            for ($v = $a; $a <= $b ? $v <= $b : $v >= $b; $v += $a <= $b ? $step : -$step) {
                $alts[] = $pad > 0 ? sprintf('%0' . $pad . 'd', $v) : (string) $v;
            }
        } elseif (preg_match('/^([a-zA-Z])\.\.([a-zA-Z])$/', $inner, $m) === 1) {
            $a = ord($m[1]);
            $b = ord($m[2]);
            for ($v = $a; $a <= $b ? $v <= $b : $v >= $b; $v += $a <= $b ? 1 : -1) {
                $alts[] = chr($v);
            }
        } else {
            // not an expansion: keep the braces literally and go on after them
            $rest = self::expand($post, $depth + 1, $count);
            if ($rest === null) {
                return null;
            }
            $out = [];
            foreach ($rest as $r) {
                $out[] = $pre . '{' . $inner . '}' . $r;
            }

            return $out;
        }
        $out = [];
        foreach ($alts as $alt) {
            $sub = self::expand($pre . $alt . $post, $depth + 1, $count);
            if ($sub === null) {
                return null;
            }
            foreach ($sub as $x) {
                $out[] = $x;
                if (++$count > self::MAX_EXPANSIONS) {
                    return null;
                }
            }
        }

        return $out;
    }

    /** `glob_match(pattern, path)` of the fast-glob crate. */
    public static function match(string $pattern, string $path): bool
    {
        if (!isset(self::$reCache[$pattern])) {
            if (count(self::$reCache) > 2048) {
                self::$reCache = [];
            }
            $re = self::toRegex($pattern);
            self::$reCache[$pattern] = $re === null ? null : '~^(?:' . $re . ')\z~s';
        }
        $re = self::$reCache[$pattern];

        return $re !== null && preg_match($re, $path) === 1;
    }

    /**
     * Glob -> PCRE fragment (delimiter `~`, unanchored). Separators are literal (`*`/`?` never match `/`), `**` as a
     * whole segment matches any number of segments.
     */
    public static function toRegex(string $g, int $depth = 0): ?string
    {
        if ($depth > self::MAX_DEPTH) {
            return null;
        }
        $n = strlen($g);
        $out = '';
        $i = 0;
        while ($i < $n) {
            $c = $g[$i];
            if ($c === '\\') {
                if ($i + 1 < $n) {
                    $out .= preg_quote($g[$i + 1], '~');
                    $i += 2;
                } else {
                    $out .= '\\\\';
                    $i++;
                }
            } elseif ($c === '?') {
                $out .= '[^/]';
                $i++;
            } elseif ($c === '*') {
                $j = $i;
                while ($j < $n && $g[$j] === '*') {
                    $j++;
                }
                if ($j - $i >= 2) {
                    $startOk = $i === 0 || $g[$i - 1] === '/' || $g[$i - 1] === '{' || $g[$i - 1] === ',';
                    $endOk = $j >= $n || $g[$j] === '/' || $g[$j] === '}' || $g[$j] === ',';
                    if ($startOk && $endOk) {
                        if ($j < $n && $g[$j] === '/') {
                            $out .= '(?:.*/)?';
                            $j++;
                        } else {
                            $out .= '.*';
                        }
                    } else {
                        $out .= '[^/]*';
                    }
                } else {
                    $out .= '[^/]*';
                }
                $i = $j;
            } elseif ($c === '[') {
                $j = $i + 1;
                $neg = false;
                if ($j < $n && ($g[$j] === '!' || $g[$j] === '^')) {
                    $neg = true;
                    $j++;
                }
                $cls = '';
                $first = true;
                $closed = false;
                while ($j < $n) {
                    $d = $g[$j];
                    if ($d === ']' && !$first) {
                        $closed = true;
                        break;
                    }
                    $first = false;
                    if ($d === '\\' && $j + 1 < $n) {
                        $cls .= preg_quote($g[$j + 1], '~');
                        $j += 2;
                        continue;
                    }
                    if ($d === '-' && $cls !== '' && $j + 1 < $n && $g[$j + 1] !== ']') {
                        $cls .= '-';
                    } else {
                        $cls .= preg_quote($d, '~');
                    }
                    $j++;
                }
                if (!$closed) {
                    $out .= '\\[';
                    $i++;
                } else {
                    $out .= '[' . ($neg ? '^/' : '') . $cls . ']';
                    $i = $j + 1;
                }
            } elseif ($c === '{') {
                $d = 0;
                $close = -1;
                $parts = [];
                $prev = $i + 1;
                for ($j = $i; $j < $n; $j++) {
                    $e = $g[$j];
                    if ($e === '\\') {
                        $j++;
                        continue;
                    }
                    if ($e === '{') {
                        $d++;
                    } elseif ($e === '}') {
                        $d--;
                        if ($d === 0) {
                            $close = $j;
                            break;
                        }
                    } elseif ($e === ',' && $d === 1) {
                        $parts[] = substr($g, $prev, $j - $prev);
                        $prev = $j + 1;
                    }
                }
                if ($close < 0) {
                    $out .= '\\{';
                    $i++;
                } else {
                    $parts[] = substr($g, $prev, $close - $prev);
                    $alts = [];
                    foreach ($parts as $p) {
                        $r = self::toRegex($p, $depth + 1);
                        if ($r === null) {
                            return null;
                        }
                        $alts[] = $r;
                    }
                    $out .= '(?:' . implode('|', $alts) . ')';
                    $i = $close + 1;
                }
            } else {
                $out .= preg_quote($c, '~');
                $i++;
            }
        }

        return $out;
    }
}
