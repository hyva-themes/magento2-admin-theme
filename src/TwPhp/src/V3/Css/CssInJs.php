<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Css;

use Hyva\TwPhp\Util\Str;
use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\Css\Decl;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\Css\Parser;
use Hyva\TwPhp\Css\Rule;

/**
 * Converts PHP arrays shaped like postcss-js objects into flat CSS nodes.
 *
 *   ['.btn' => ['padding' => '1rem', '&:hover' => ['color' => 'red']]]
 *
 * Nested rules are flattened (postcss-nested semantics) and at-rules bubble.
 */
final class CssInJs
{
    /** postcss-js: numbers get `px` except for these properties (and 0). */
    private const UNITLESS = [
        'box-flex', 'box-flex-group', 'column-count', 'flex', 'flex-grow', 'flex-positive', 'flex-shrink', 'flex-negative',
        'font-weight', 'line-clamp', 'line-height', 'opacity', 'order', 'orphans', 'tab-size', 'widows', 'z-index', 'zoom',
        'fill-opacity', 'stroke-dashoffset', 'stroke-opacity', 'stroke-width',
    ];

    private const LITERAL = ['keyframes', '-webkit-keyframes', 'font-face', 'page', 'property', 'counter-style', 'font-feature-values'];

    /**
     * @param array<mixed> $css
     * @return list<Node>
     */
    public static function toNodes(array $css, ?string $sel = null, bool $literal = false): array
    {
        // fast path: a flat list of declarations for one selector
        if ($sel !== null && !$literal) {
            $flat = [];
            foreach ($css as $key => $val) {
                if (!is_string($key) || $key === '' || $key[0] === '@' || $key === '__css' || (is_array($val) && !self::isValueList($val))) {
                    $flat = null;
                    break;
                }
                $prop = Str::kebab($key);
                foreach (is_array($val) ? $val : [$val] as $v) {
                    $s = self::value($v, $prop);
                    if ($s !== null) {
                        $imp = false;
                        if (strpos($s, '!') !== false && preg_match('/\s*!important\s*$/i', $s, $m)) {
                            $imp = true;
                            $s = (string) substr($s, 0, -strlen($m[0]));
                        }
                        $flat[] = new Decl($prop, $s, $imp);
                    }
                }
            }
            if ($flat !== null) {
                return $flat === [] ? [] : [new Rule($sel, $flat)];
            }
        }
        $decls = [];
        $items = [];
        // Like postcss-nested, declarations that follow a nested rule end up in a rule of their own after it.
        $flush = static function () use (&$decls, &$items, $sel, $literal): void {
            if ($decls === []) {
                return;
            }
            if ($literal && $sel === null) {
                foreach ($decls as $d) {
                    $items[] = $d;
                }
            } elseif ($sel !== null) {
                $items[] = new Rule($sel, $decls);
            }
            $decls = [];
        };
        // A nested `@keyframes` is unwrapped by postcss-nested: it follows the rule it was nested in, like a nested rule.
        $push = static function (Node $n) use (&$items, $flush): void {
            $flush();
            $items[] = $n;
        };
        foreach ($css as $key => $val) {
            if ($key === '__css' && is_string($val)) {
                // a raw PostCSS node sent by the JS bridge (as CSS text)
                $text = trim($val);
                $parsed = strpbrk($text, '{@') === false ? (Parser::parse('a{' . $text . '}')[0]->nodes ?? []) : Parser::parse($text);
                foreach ($parsed as $n) {
                    $push($n);
                }
                continue;
            }
            if (is_int($key)) {
                if (is_array($val)) {
                    foreach (self::toNodes($val, $sel, $literal) as $n) {
                        $push($n);
                    }
                }
                continue;
            }
            if (is_array($val) && !self::isValueList($val)) {
                if ($key !== '' && $key[0] === '@') {
                    if (preg_match('/^@([^\s({]+)\s*(.*)$/s', $key, $m)) {
                        $name = $m[1];
                        $params = trim($m[2]);
                    } else {
                        $name = (string) substr($key, 1);
                        $params = '';
                    }
                    $push(new AtRule($name, $params, self::toNodes($val, $sel, $literal || in_array($name, self::LITERAL, true))));
                } else {
                    $childSel = ($sel === null || $literal) ? $key : self::combine($sel, $key);
                    foreach (self::toNodes($val, $childSel, $literal) as $n) {
                        $push($n);
                    }
                }
                continue;
            }
            if ($key !== '' && $key[0] === '@') {
                // statement at-rule, e.g. '@apply' handled elsewhere; '@import' => 'url'
                $push(new AtRule((string) substr($key, 1), is_array($val) ? implode(' ', $val) : (string)$val, null));
                continue;
            }
            $prop = Str::kebab((string)$key);
            foreach (is_array($val) ? $val : [$val] as $v) {
                $s = self::value($v, $prop);
                if ($s !== null) {
                    // like postcss-js: a trailing `!important` becomes the declaration's flag
                    $imp = false;
                    if (preg_match('/\s*!important\s*$/i', $s, $m)) {
                        $imp = true;
                        $s = (string) substr($s, 0, -strlen($m[0]));
                    }
                    $decls[] = new Decl($prop, $s, $imp);
                }
            }
        }
        $flush();
        return $items;
    }

    private static function isValueList(array $v): bool
    {
        if ($v === [] || !array_is_list($v)) {
            return false;
        }
        foreach ($v as $x) {
            if (is_array($x)) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param mixed $v
     */
    private static function value($v, string $prop): ?string
    {
        if ($v === null || $v === false) {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            $n = Str::num((float)$v);
            return $v == 0 || in_array($prop, self::UNITLESS, true) ? $n : $n . 'px';
        }
        return (string)$v;
    }

    private static function combine(string $parent, string $key): string
    {
        $out = [];
        foreach (Str::splitTop($parent, ',') as $p) {
            $p = trim($p);
            foreach (Str::splitTop($key, ',') as $k) {
                $k = trim($k);
                $out[] = strpos($k, '&') !== false ? str_replace('&', $p, $k) : $p . ' ' . $k;
            }
        }
        return implode(', ', $out);
    }
}
