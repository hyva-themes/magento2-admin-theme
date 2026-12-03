<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Css;

use InvalidArgumentException;

/**
 * A small selector AST (the part of postcss-selector-parser Tailwind relies on): selector lists, compound/complex
 * selectors, classes, tags, ids, attributes, pseudos (with nested selector lists) and combinators. Spacing is kept, so
 * an untouched selector prints exactly like it was written.
 *
 * Node arrays are `list<SelNode>`; every selector in a list is a SelSelector.
 */
final class Selector
{
    /** @return list<SelSelector> */
    public static function parse(string $s): array
    {
        $i = 0;
        $list = self::parseList($s, $i, false);
        if ($i < strlen($s)) {
            throw new InvalidArgumentException('Unexpected token in selector');
        }
        return $list;
    }

    /** @param list<SelSelector> $list */
    public static function stringify(array $list): string
    {
        return implode(',', array_map(static fn(SelSelector $s) => $s->toString(), $list));
    }

    /**
     * Walks every class node (including those inside pseudo arguments). The callback gets the class node, the
     * selector that directly contains it and the node's index in it; returning false stops the walk.
     *
     * @param list<SelSelector> $list
     * @param callable(SelNode,SelSelector,int):mixed $cb
     */
    public static function walkClasses(array $list, callable $cb): bool
    {
        foreach ($list as $sel) {
            for ($i = 0; $i < count($sel->nodes); $i++) {
                $n = $sel->nodes[$i];
                if ($n->type === 'class') {
                    $before = count($sel->nodes);
                    if ($cb($n, $sel, $i) === false) {
                        return false;
                    }
                    // the callback may have replaced the node by several: continue after them
                    $i += count($sel->nodes) - $before;
                } elseif ($n->type === 'pseudo' && $n->args !== null) {
                    if (!self::walkClasses($n->args, $cb)) {
                        return false;
                    }
                }
            }
        }
        return true;
    }

    // ------------------------------------------------------------------ parser

    /** @return list<SelSelector> */
    private static function parseList(string $s, int &$i, bool $inParen): array
    {
        $out = [];
        while (true) {
            $out[] = self::parseSelector($s, $i, $inParen);
            if ($i < strlen($s) && $s[$i] === ',') {
                $i++;
                continue;
            }
            break;
        }
        return $out;
    }

    private static function parseSelector(string $s, int &$i, bool $inParen): SelSelector
    {
        $n = strlen($s);
        $sel = new SelSelector();
        $j = $i;
        while ($j < $n && ctype_space($s[$j])) {
            $j++;
        }
        $sel->before = substr($s, $i, $j - $i);
        $i = $j;
        $blanks = [];
        while ($i < $n) {
            $c = $s[$i];
            if ($c === ',' || ($c === ')' && $inParen)) {
                break;
            }
            if ($c === "\x05") {
                // zero-width node boundary left by the engine's string-based variant composition (`.a` + `div` stay two nodes)
                $i++;
                continue;
            }
            if ($c === "\x06") {
                // a blank in front of the next node that is not a combinator (see SelectorReorder)
                $blanks[count($sel->nodes)] = true;
                $i++;
                continue;
            }
            if (ctype_space($c)) {
                $j = $i;
                while ($j < $n && ctype_space($s[$j])) {
                    $j++;
                }
                if ($j >= $n || $s[$j] === ',' || ($s[$j] === ')' && $inParen)) {
                    $sel->after = substr($s, $i, $j - $i);
                    $i = $j;
                    break;
                }
                if ($s[$j] === '>' || $s[$j] === '+' || $s[$j] === '~') {
                    $k = $j + 1;
                    while ($k < $n && ctype_space($s[$k])) {
                        $k++;
                    }
                    $sel->nodes[] = new SelNode('comb', substr($s, $i, $k - $i), $s[$j]);
                    $i = $k;
                } else {
                    $sel->nodes[] = new SelNode('comb', substr($s, $i, $j - $i), ' ');
                    $i = $j;
                }
                continue;
            }
            if ($c === '>' || $c === '+' || $c === '~') {
                $k = $i + 1;
                while ($k < $n && ctype_space($s[$k])) {
                    $k++;
                }
                $sel->nodes[] = new SelNode('comb', substr($s, $i, $k - $i), $c);
                $i = $k;
                continue;
            }
            if ($c === '.') {
                $j = self::ident($s, $i + 1);
                if ($j === $i + 1) {
                    throw new InvalidArgumentException('Expected a class name');
                }
                $sel->nodes[] = new SelNode('class', substr($s, $i, $j - $i), self::unescape(substr($s, $i + 1, $j - $i - 1)));
                $i = $j;
                continue;
            }
            if ($c === '#') {
                $j = self::ident($s, $i + 1);
                $sel->nodes[] = new SelNode('id', substr($s, $i, $j - $i), self::unescape(substr($s, $i + 1, $j - $i - 1)));
                $i = $j;
                continue;
            }
            if ($c === '[') {
                $j = self::balanced($s, $i, '[', ']');
                $raw = substr($s, $i, $j - $i);
                $sel->nodes[] = new SelNode('attr', $raw, $raw);
                $i = $j;
                continue;
            }
            if ($c === ':') {
                $j = $i + 1;
                if ($j < $n && $s[$j] === ':') {
                    $j++;
                }
                $k = self::ident($s, $j);
                if ($k === $j) {
                    throw new InvalidArgumentException('Expected a pseudo-class or pseudo-element.');
                }
                $node = new SelNode('pseudo', substr($s, $i, $k - $i), substr($s, $i, $k - $i));
                $i = $k;
                if ($i < $n && $s[$i] === '(') {
                    $i++;
                    $node->args = self::parseList($s, $i, true);
                    if ($i >= $n || $s[$i] !== ')') {
                        throw new InvalidArgumentException('Expected a closing parenthesis.');
                    }
                    $i++;
                }
                $sel->nodes[] = $node;
                continue;
            }
            if ($c === '*') {
                $sel->nodes[] = new SelNode('univ', '*', '*');
                $i++;
                continue;
            }
            if ($c === '&') {
                $sel->nodes[] = new SelNode('nest', '&', '&');
                $i++;
                continue;
            }
            $j = self::ident($s, $i);
            if ($j === $i) {
                throw new InvalidArgumentException("Unexpected '$c'. Escaping special characters with \\ may help.");
            }
            $sel->nodes[] = new SelNode('tag', substr($s, $i, $j - $i), substr($s, $i, $j - $i));
            $i = $j;
        }
        foreach ($blanks as $at => $_) {
            if (isset($sel->nodes[$at])) {
                $sel->nodes[$at]->before = ' ';
            }
        }
        return $sel;
    }

    private static function ident(string $s, int $i): int
    {
        $n = strlen($s);
        while ($i < $n) {
            $c = $s[$i];
            if ($c === '\\' && $i + 1 < $n) {
                if (ctype_xdigit($s[$i + 1])) {
                    // hex escape: up to six digits and one optional terminating whitespace
                    $i++;
                    $k = 0;
                    while ($i < $n && $k < 6 && ctype_xdigit($s[$i])) {
                        $i++;
                        $k++;
                    }
                    if ($i < $n && ctype_space($s[$i])) {
                        $i++;
                    }
                } else {
                    $i += 2;
                }
                continue;
            }
            if (ctype_alnum($c) || $c === '-' || $c === '_' || $c === '%' || $c === '|' || ord($c) >= 0x80) {
                $i++;
                continue;
            }
            break;
        }
        return $i;
    }

    private static function balanced(string $s, int $i, string $open, string $close): int
    {
        $n = strlen($s);
        $depth = 0;
        $q = null;
        for (; $i < $n; $i++) {
            $c = $s[$i];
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
            } elseif ($c === $open) {
                $depth++;
            } elseif ($c === $close && --$depth === 0) {
                return $i + 1;
            }
        }
        throw new InvalidArgumentException('Expected a closing bracket.');
    }

    /** CSS unescape of an identifier (`\3a ` => `:`, `\:` => `:`). */
    public static function unescape(string $s): string
    {
        if (strpos($s, '\\') === false) {
            return $s;
        }
        return (string)preg_replace_callback('/\\\\(?:([0-9a-fA-F]{1,6})[ \t\n\r\f]?|(.))/s', static function (array $m): string {
            if (($m[1] ?? '') !== '') {
                $cp = hexdec($m[1]);
                return $cp === 0 || $cp > 0x10FFFF || ($cp >= 0xD800 && $cp <= 0xDFFF) ? "\u{FFFD}" : mb_chr($cp, 'UTF-8');
            }
            return $m[2];
        }, $s);
    }
}
