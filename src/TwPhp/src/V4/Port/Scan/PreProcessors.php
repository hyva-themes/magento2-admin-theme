<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port\Scan;

/**
 * Port of oxide's `extractor/pre_processors/*`: per-extension rewrites that keep the content length and replace
 * template-language syntax with spaces so the candidate extractor can see the classes.
 */
final class PreProcessors
{
    /** Max nesting of embedded languages (vue -> pug, ruby -> vue ...) */
    private const MAX_DEPTH = 8;

    /** @var int */
    private static $depth = 0;

    public static function process(string $content, string $extension): string
    {
        switch ($extension) {
            case 'clj':
            case 'cljs':
            case 'cljc':
                return self::clojure($content);
            case 'heex':
            case 'eex':
            case 'ex':
            case 'exs':
                return self::elixir($content);
            case 'cshtml':
            case 'razor':
                return str_replace('@("@")', '     @', str_replace('@@', ' @', $content));
            case 'haml':
                return self::haml($content);
            case 'json':
            case 'jsonl':
            case 'ndjson':
                return self::json($content);
            case 'md':
            case 'mdx':
                return self::markdown($content);
            case 'pug':
                return self::pug($content);
            case 'rb':
            case 'erb':
                return self::ruby($content);
            case 'slim':
            case 'slang':
                return self::slim($content);
            case 'svelte':
                return self::svelte($content);
            case 'rs':
                return self::rust($content);
            case 'tt':
            case 'tt2':
            case 'tx':
                return self::templateToolkit($content);
            case 'twig':
                return self::twig($content);
            case 'vue':
                return self::vue($content);
            default:
                return $content;
        }
    }

    /** Embedded-language recursion guard (the Rust code recurses on user controlled nesting). */
    private static function nested(string $content, string $extension): string
    {
        if (self::$depth >= self::MAX_DEPTH) {
            return $content;
        }
        self::$depth++;
        try {
            return self::process($content, $extension);
        } finally {
            self::$depth--;
        }
    }

    private static function ws(int $c): bool
    {
        return $c === 32 || $c === 10 || $c === 9 || $c === 13 || $c === 12;
    }

    /** @return array<int,int> */
    private static function bytes(string $s): array
    {
        return array_values(unpack('C*', $s . "\0\0\0\0\0\0\0\0"));
    }

    private static function svelte(string $c): string
    {
        return str_replace("\nclass:", ' class ', str_replace("\tclass:", ' class ', str_replace(' class:', ' class ', $c)));
    }

    private static function json(string $content): string
    {
        $len = strlen($content);
        if ($len === 0) {
            return $content;
        }
        $b = self::bytes($content);
        $r = $content;
        $p = 0;
        while ($p < $len) {
            $c = $b[$p];
            if ($c === 34) {
                $p++;
                while ($p < $len) {
                    $c2 = $b[$p];
                    if ($c2 === 92) {
                        $p += 2;
                    } elseif ($c2 === 34) {
                        break;
                    } else {
                        $p++;
                    }
                }
            } elseif ($c === 91 || $c === 123 || $c === 93 || $c === 125) {
                $r[$p] = ' ';
            }
            $p++;
        }

        return $r;
    }

    private static function markdown(string $content): string
    {
        $len = strlen($content);
        $r = $content;
        $in = false;
        // (a plain `Vec` in the Rust: any closing bracket pops one entry, whatever it opened)
        $depth = 0;
        for ($p = 0; $p < $len; $p++) {
            $c = $content[$p];
            if (!$in && $c === '{') {
                $r[$p] = ' ';
                $in = true;
            } elseif ($in && ($c === '(' || $c === '[' || $c === '{' || $c === '<')) {
                $depth++;
            } elseif ($in && ($c === ')' || $c === ']' || $c === '}' || $c === '>') && $depth > 0) {
                $depth--;
            } elseif ($in && $c === '}') {
                $r[$p] = ' ';
                $in = false;
            } elseif ($in && $c === '.' && $depth === 0) {
                $r[$p] = ' ';
            }
        }

        return $r;
    }

    private static function vue(string $content): string
    {
        $result = $content;
        // <template lang=['"]([^"']*)['"]>([\s\S]*)<\/template>  (greedy: ends at the last closing tag)
        $off = 0;
        if (strpos($content, '<template lang=') === false) {
            return $result;
        }
        $last = strrpos($content, '</template>');
        if ($last === false) {
            return $result;
        }
        while (preg_match('~<template lang=[\'"]([^"\']*)[\'"]>~', $content, $m, PREG_OFFSET_CAPTURE, $off) === 1) {
            $hdrEnd = $m[0][1] + strlen($m[0][0]);
            if ($last < $hdrEnd) {
                break;
            }
            $lang = $m[1][0];
            $body = substr($content, $hdrEnd, $last - $hdrEnd);
            if ($body !== '') {
                $replaced = self::nested($body, $lang);
                $result = str_replace($body, $replaced, $result);
            }
            break; // the greedy match consumes the rest of the input
        }

        return $result;
    }

    private static function templateToolkit(string $content): string
    {
        $len = strlen($content);
        $r = $content;
        for ($p = 0; $p < $len; $p++) {
            $c = $content[$p];
            $n = $p + 1 < $len ? $content[$p + 1] : '';
            if ($c === '[' && $n === '%') {
                $r[$p] = ' ';
            } elseif ($c === '%' && $n === ']') {
                $r[$p + 1] = ' ';
            }
        }

        return $r;
    }

    private static function twig(string $content): string
    {
        $len = strlen($content);
        $r = $content;
        $depth = 0;

        for ($p = 0; $p < $len; $p++) {
            $c = $content[$p];

            if ($depth === 0) {
                // addClass(
                //         ^
                // removeClass(
                //            ^
                if ($c === '(' && (
                    ($p >= 8 && substr($content, $p - 8, 8) === 'addClass')
                    || ($p >= 11 && substr($content, $p - 11, 11) === 'removeClass')
                )) {
                    $depth++;
                    $r[$p] = ' ';
                }
            } elseif ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                $depth--;

                if ($depth === 0) {
                    $r[$p] = ' ';
                }
            }
        }

        return $r;
    }

    private static function rust(string $content): string
    {
        $c = str_replace("\nclass:", ' class ', str_replace("\tclass:", ' class ', str_replace(' class:', ' class ', $content)));
        if (strpos($c, 'html!') === false) {
            return $c;
        }
        $len = strlen($c);
        $b = self::bytes($c);
        $r = $c;
        $st = new BracketStack();
        $x = Extractor::variantAt($c);
        $p = 0;
        while ($p < $len) {
            $ch = $b[$p];
            if ($ch === 92) {
                $p += 2;
                continue;
            }
            if ($ch === 34) {
                $r[$p] = ' ';
                $p++;
                while ($p < $len) {
                    $c2 = $b[$p];
                    if ($c2 === 92) {
                        $p += 2;
                    } elseif ($c2 === 34) {
                        $r[$p] = ' ';
                        break;
                    } else {
                        $p++;
                    }
                }
            } elseif ($ch === 46) {
                if (!$st->isEmpty()) {
                    $p++;
                    continue;
                }
                if (self::digit($p > 0 ? $b[$p - 1] : 0) && self::digit($b[$p + 1])) {
                    if ($x->isVariant($p + 1)) {
                        $r[$p] = ' ';
                    }
                } else {
                    $r[$p] = ' ';
                }
            } elseif ($ch === 91) {
                $st->push($ch);

                // Handle `p.flex[condition]`. If there is a `-` before it, it will likely be an arbitrary value e.g.
                // `text-[red]`
                if (($p === 0 ? 0 : $b[$p - 1]) !== 45) {
                    $r[$p] = ' ';
                }
            } elseif ($ch === 93 && !$st->isEmpty()) {
                $st->pop($ch);
            }
            $p++;
        }

        return $r;
    }

    private static function digit(int $c): bool
    {
        return $c >= 48 && $c <= 57;
    }

    /** Shared by pug / slim / haml: the `.` handling. Returns true if the dot arm ran (caller continues). */
    private static function pug(string $content): string
    {
        $len = strlen($content);
        $b = self::bytes($content);
        $r = $content;
        $st = new BracketStack();
        $x = Extractor::variantAt($content);
        $p = 0;
        while ($p < $len) {
            $c = $b[$p];
            if ($c === 46) {
                if (!$st->isEmpty()) {
                    $p++;
                    continue;
                }
                if (self::digit($p > 0 ? $b[$p - 1] : 0) && self::digit($b[$p + 1])) {
                    if ($x->isVariant($p + 1)) {
                        $r[$p] = ' ';
                    }
                } else {
                    $r[$p] = ' ';
                }
            } elseif ($c === 40 && $st->isEmpty() && !self::dashSlash($p > 0 ? $b[$p - 1] : 0)) {
                $r[$p] = ' ';
                $st->push($c);
            } elseif ($c === 40 || $c === 91 || $c === 123) {
                $st->push($c);
            } elseif (($c === 41 || $c === 93 || $c === 125) && !$st->isEmpty()) {
                $st->pop($c);
            }
            $p++;
        }

        return $r;
    }

    private static function dashSlash(int $c): bool
    {
        return $c === 45 || $c === 47;
    }

    private static function slim(string $content): string
    {
        $len = strlen($content);
        $b = self::bytes($content);
        $r = $content;
        $st = new BracketStack();
        $x = Extractor::variantAt($content);
        $p = 0;
        while ($p < $len) {
            $c = $b[$p];
            $prev = $p > 0 ? $b[$p - 1] : 0;
            if ($c === 46) {
                if (!$st->isEmpty()) {
                    $p++;
                    continue;
                }
                if (self::digit($prev) && self::digit($b[$p + 1])) {
                    if ($x->isVariant($p + 1)) {
                        $r[$p] = ' ';
                    }
                } else {
                    $r[$p] = ' ';
                }
            } elseif ($c === 37 && ($b[$p + 1] === 119 || $b[$p + 1] === 87)
                && $p + 2 < $len && ($b[$p + 2] === 91 || $b[$p + 2] === 40 || $b[$p + 2] === 123)) {
                $r[$p] = ' ';
                $r[$p + 1] = ' ';
                $r[$p + 2] = ' ';
                $st->push($b[$p + 2]);
                $p += 3;
                continue;
            } elseif ($c === 91 && $st->isEmpty() && (($prev >= 97 && $prev <= 122) || ($prev >= 65 && $prev <= 90) || ($prev >= 48 && $prev <= 57))) {
                $r[$p] = ' ';
                $st->push($c);
            } elseif ($c === 40 && $st->isEmpty() && !self::dashSlash($prev)) {
                $r[$p] = ' ';
                $st->push($c);
            } elseif ($c === 40 || $c === 91 || $c === 123) {
                $st->push($c);
            } elseif (($c === 41 || $c === 93 || $c === 125) && !$st->isEmpty()) {
                $st->pop($c);
            }
            $p++;
        }

        return $r;
    }

    private static function elixir(string $content): string
    {
        $len = strlen($content);
        $b = self::bytes($content);
        $r = $content;
        $st = new BracketStack();
        $p = 0;
        while ($p < $len) {
            if ($b[$p] !== 126) {
                $p++;
                continue;
            }
            $n = $b[$p + 1];
            if (!($n === 99 || $n === 67 || $n === 115 || $n === 83 || $n === 119 || $n === 87)) {
                $p++;
                continue;
            }
            $p += 2;
            $c = $b[$p];
            if (!($c === 40 || $c === 91 || $c === 123)) {
                continue;
            }
            $r[$p] = ' ';
            $st->push($c);
            while ($p < $len) {
                $p++;
                $c = $b[$p];
                if ($c === 92) {
                    $p += 2;
                    // Rust: advance_twice, then the loop's advance() runs at the top of the next iteration
                } elseif ($c === 40 || $c === 91 || $c === 123) {
                    $st->push($c);
                } elseif (($c === 41 || $c === 93 || $c === 125) && !$st->isEmpty()) {
                    $st->pop($c);
                    if ($st->isEmpty()) {
                        $r[$p] = ' ';
                        break;
                    }
                }
            }
        }

        return $r;
    }

    private static function isKeywordChar(int $c): bool
    {
        return $c === 33 || $c === 35 || $c === 37 || $c === 42 || $c === 43 || $c === 45 || $c === 46 || $c === 47
            || $c === 58 || $c === 95 || ($c >= 48 && $c <= 57) || ($c >= 65 && $c <= 90) || ($c >= 97 && $c <= 122);
    }

    private static function stringRun(array $b, int $len, string &$r, int &$p): void
    {
        // at the opening quote
        $r[$p] = ' ';
        $p++;
        while ($p < $len) {
            $c2 = $b[$p];
            if ($c2 === 92) {
                $p += 2;
            } elseif ($c2 === 34) {
                $r[$p] = ' ';
                break;
            } else {
                $p++;
            }
        }
    }

    private static function clojure(string $content): string
    {
        // ":class" is replaced first, so ":className" never matches the second pattern (same as the Rust code)
        $content = str_replace(':className', '          ', str_replace(':class', '      ', $content));
        $len = strlen($content);
        $b = self::bytes($content);
        $r = $content;
        $p = 0;
        while ($p < $len) {
            $c = $b[$p];
            if ($c === 34) {
                self::stringRun($b, $len, $r, $p);
            } elseif ($c === 59 && $b[$p + 1] === 59) {
                while ($p < $len && $b[$p] !== 10) {
                    $r[$p] = ' ';
                    $p++;
                }
            } elseif ($c === 58) {
                $r[$p] = ' ';
                $p++;
                while ($p < $len) {
                    $c2 = $b[$p];
                    if ($c2 === 46) {
                        if (!(self::digit($b[$p - 1]) && self::digit($b[$p + 1]))) {
                            $r[$p] = ' ';
                        }
                    } elseif (!self::isKeywordChar($c2)) {
                        $r[$p] = ' ';
                        break;
                    }
                    $p++;
                }
            } elseif ($c === 39 && ($b[$p + 1] === 91 || $b[$p + 1] === 40)) {
                $r[$p] = ' ';
                $p++;
                $r[$p] = ' ';
                $end = $b[$p] === 91 ? 93 : 41;
                while ($p < $len) {
                    $c2 = $b[$p];
                    if ($c2 === $end) {
                        $r[$p] = ' ';
                        break;
                    }
                    if ($c2 === 34) {
                        self::stringRun($b, $len, $r, $p);
                    }
                    $p++;
                }
            } elseif ($c === 39 && !self::ws($b[$p + 1])) {
                $r[$p] = ' ';
                $p++;
                while ($p < $len) {
                    if (!self::isKeywordChar($b[$p])) {
                        $r[$p] = ' ';
                        break;
                    }
                    $p++;
                }
            } else {
                $r[$p] = ' ';
            }
            $p++;
        }

        return $r;
    }

    private static function ruby(string $content): string
    {
        $len = strlen($content);
        $r = $content;

        // Embedded template languages (view_component style heredocs)
        if (strpos($content, '_template') !== false
            && preg_match_all('#\s*([a-z0-9_-]+)_template\s*<<[-~]?([A-Z]+)$#mu', $content, $starts, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {
            preg_match_all('#^\s*([A-Z]+)#mu', $content, $ends, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($starts as $start) {
                $lang = $start[1][0];
                $delimiterStart = $start[2][0];
                $bodyStart = $start[0][1] + strlen($start[0][0]);
                foreach ($ends as $end) {
                    $bodyEnd = $end[0][1];
                    if ($bodyEnd < $bodyStart) {
                        continue;
                    }
                    if ($end[1][0] !== $delimiterStart) {
                        continue;
                    }
                    $body = substr($content, $bodyStart, $bodyEnd - $bodyStart);
                    $replaced = self::nested($body, strtolower($lang));
                    $r = substr_replace($r, $replaced, $bodyStart, $bodyEnd - $bodyStart);
                    break;
                }
            }
        }

        // Ruby extraction
        $b = self::bytes($content);
        $st = new BracketStack();
        $p = 0;
        while ($p < $len) {
            $c = $b[$p];

            // Strings are skipped as a whole
            if ($c === 34 || $c === 39) {
                $p++;
                while ($p < $len) {
                    if ($b[$p] === 92) {
                        $p += 2; // Escaped character, skip ahead to the next character
                    } elseif ($b[$p] === $c) {
                        break; // End of the string
                    } else {
                        $p++;
                    }
                }
                $p++;
                continue;
            }

            // Replace comments in Ruby files
            //
            // Except for strict locals, these are defined in a `<%# locals: … %>`. Checking if the comment is preceded by
            // a `%` should be enough without having to perform more parsing logic. Worst case we _do_ scan a few
            // comments.
            //
            // We also want to skip interpolation syntax, which look like `#{…}`.
            if ($c === 35 && ($p === 0 ? 0 : $b[$p - 1]) !== 37 && $b[$p + 1] !== 123) {
                $r[$p] = ' ';
                $p++;

                while ($p < $len) {
                    if ($b[$p] === 10) {
                        break; // End of the comment
                    }

                    // Everything else is part of the comment and replaced
                    $r[$p] = ' ';
                    $p++;
                }

                $p++;
                continue;
            }

            // Looking for `%w`, `%W`, or `%p`
            if ($c !== 37 || !($b[$p + 1] === 119 || $b[$p + 1] === 87 || $b[$p + 1] === 112)) {
                $p++;
                continue;
            }
            $p += 2;

            // Boundary character
            $c = $b[$p];
            if ($c === 91) {
                $boundary = 93;
            } elseif ($c === 40) {
                $boundary = 41;
            } elseif ($c === 123) {
                $boundary = 125;
            } elseif ($c === 35) {
                $boundary = 35;
            } elseif ($c === 32) {
                $boundary = 10;
            } else {
                $p++;
                continue;
            }
            $st->reset();

            // Replace the current character with a space
            $r[$p] = ' ';

            // Skip the boundary character
            $p++;

            while ($p < $len) {
                $c = $b[$p];
                if ($c === 92) {
                    // Use backslash to embed spaces in the strings.
                    if ($b[$p + 1] === 32) {
                        $r[$p] = ' ';
                    }
                    $p++;
                } elseif ($c === 91 || $c === 40 || $c === 123) {
                    $st->push($c);
                } elseif (($c === 93 || $c === 41 || $c === 125) && !$st->isEmpty()) {
                    if (!$st->pop($c)) {
                        $p++; // Unbalanced
                    }
                } elseif ($c === $boundary) {
                    // End of the pattern, replace the boundary character with a space
                    if ($boundary !== 10) {
                        $r[$p] = ' ';
                    }
                    break;
                }
                $p++;
            }
        }

        return $r;
    }

    private static function allWs(string $content, int $from, int $to): bool
    {
        $n = $to - $from;

        return $n <= 0 || strspn($content, " \t\n\r\x0c", $from, $n) === $n;
    }

    private static function haml(string $content): string
    {
        $len = strlen($content);
        $b = self::bytes($content);
        $r = $content;
        $st = new BracketStack();
        $x = Extractor::variantAt($content);
        $lastNl = 0;
        $p = 0;
        while ($p < $len) {
            $c = $b[$p];
            if ($c === 92) {
                $p += 2;
                continue;
            }
            if ($c === 10) {
                $lastNl = $p;
                $p++;
                continue;
            }
            if ($c === 45 && $b[$p + 1] === 35 && self::allWs($content, $lastNl, $p)) {
                $lastNl = self::hamlSkip($b, $len, $p, $lastNl);
            } elseif ($c === 47 && self::allWs($content, $lastNl, $p)) {
                $lastNl = self::hamlSkip($b, $len, $p, $lastNl);
            } elseif (($c === 45 || $c === 61 || $c === 126) && self::allWs($content, $lastNl, $p)) {
                $start = $p;
                $end = self::hamlSkip($b, $len, $p, $lastNl);
                $start++;
                $lastNl = $end;
                if ($end >= $start) {
                    $code = substr($content, $start, $end - $start);
                    $r = substr_replace($r, self::nested($code, 'rb'), $start, $end - $start);
                }
            } elseif ($c === 46) {
                if (!$st->isEmpty()) {
                    $p++;
                    continue;
                }
                if (self::digit($p > 0 ? $b[$p - 1] : 0) && self::digit($b[$p + 1])) {
                    if ($x->isVariant($p + 1)) {
                        $r[$p] = ' ';
                    }
                } else {
                    $r[$p] = ' ';
                }
            } elseif (($c === 35 || $c === 61) && $st->isEmpty()) {
                $r[$p] = ' ';
            } elseif ($c === 40 || $c === 91 || $c === 123) {
                if ($st->isEmpty()) {
                    $r[$p] = ' ';
                }
                $st->push($c);
            } elseif (($c === 41 || $c === 93 || $c === 125) && !$st->isEmpty()) {
                $st->pop($c);
                if ($st->isEmpty()) {
                    $r[$p] = ' ';
                }
            }
            $p++;
        }

        return $r;
    }

    /**
     * @param array<int,int> $b
     */
    private static function hamlSkip(array $b, int $len, int &$p, int $lastKnown): int
    {
        $evalType = $b[$p];
        $blockIndent = max(0, max(0, $p - $lastKnown) - 1);
        $lastNl = $lastKnown;

        while ($p < $len && $b[$p] !== 10) {
            $p++;
        }
        $prev = $p > 0 ? $b[$p - 1] : 0;
        if ($evalType === 61 && $prev !== 44) {
            return $p;
        }

        while ($p < $len) {
            $c = $b[$p];
            if ($c === 92) {
                $p += 2;
                continue;
            }
            if ($c === 10) {
                $lastNl = $p;
                if ($evalType === 61 && ($p > 0 ? $b[$p - 1] : 0) !== 44) {
                    break;
                }
                $p++;
                continue;
            }
            if (self::ws($c)) {
                while ($p < $len && self::ws($b[$p])) {
                    if ($b[$p] === 10) {
                        $lastNl = $p;
                        if ($evalType === 61 && ($p > 0 ? $b[$p - 1] : 0) !== 44) {
                            break 2;
                        }
                    }
                    $p++;
                }
                $indent = max(0, max(0, $p - $lastNl) - 1);
                if ($indent < $blockIndent) {
                    break;
                }
            } else {
                break;
            }
            $p++;
        }

        if ($lastKnown === $lastNl) {
            return $p;
        }
        $p = min($lastNl, $len);

        return $lastNl;
    }
}
