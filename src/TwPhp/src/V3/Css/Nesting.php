<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Css;

use Hyva\TwPhp\Util\Str;
use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\Css\Decl;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\Css\Rule;

/**
 * Flattens nested rules like `tailwindcss/nesting` (postcss-nested) does: `&` stands for the parent selector, nested
 * conditional at-rules bubble out around a copy of the parent rule, and the nested rules follow their parent.
 */
final class Nesting
{
    private const BUBBLE = ['media', 'supports', 'container', 'layer', 'screen', 'starting-style'];

    /**
     * @param list<Node> $nodes
     * @return list<Node>
     */
    public static function flatten(array $nodes): array
    {
        if (!self::needed($nodes)) {
            return $nodes;
        }
        $out = [];
        foreach ($nodes as $n) {
            if ($n instanceof Rule) {
                foreach (self::rule($n, null) as $x) {
                    $out[] = $x;
                }
            } elseif ($n instanceof AtRule && $n->nodes !== null) {
                $copy = new AtRule($n->name, $n->params, self::flatten($n->nodes));
                $out[] = $copy;
            } else {
                $out[] = $n;
            }
        }
        return $out;
    }

    /** @param list<Node> $nodes */
    private static function needed(array $nodes): bool
    {
        foreach ($nodes as $n) {
            if ($n instanceof Rule) {
                foreach ($n->nodes as $c) {
                    if (!$c instanceof Decl && !($c instanceof AtRule && $c->nodes === null && $c->name === 'apply')) {
                        return true;
                    }
                }
            } elseif ($n instanceof AtRule && $n->nodes !== null && self::needed($n->nodes)) {
                return true;
            }
        }
        return false;
    }

    private static function isContainer(AtRule $a): bool
    {
        return in_array($a->name, self::BUBBLE, true) || $a->name === 'layer';
    }

    /**
     * Declarations stay in a rule of their own; whatever is nested follows in source order, and declarations that come
     * after a nested block form a new rule after it (postcss-nested semantics).
     *
     * @return list<Node>
     */
    private static function rule(Rule $rule, ?string $parent): array
    {
        $selector = $parent === null ? $rule->selector : self::combine($parent, $rule->selector);
        /** @var list<Node> $result */
        $result = [];
        /** @var list<Node> $own */
        $own = [];
        $flush = static function () use (&$own, &$result, $selector): void {
            if ($own !== []) {
                $result[] = new Rule($selector, $own);
                $own = [];
            }
        };
        $nested = false;
        foreach ($rule->nodes as $c) {
            if ($c instanceof Rule) {
                $flush();
                $nested = true;
                foreach (self::rule($c, $selector) as $x) {
                    $result[] = $x;
                }
            } elseif ($c instanceof AtRule && $c->nodes !== null && (self::isContainer($c) || self::isUnwrapped($c))) {
                $flush();
                $nested = true;
                $result[] = self::isContainer($c) ? self::bubble($c, $selector) : $c;
            } else {
                $own[] = $c;
            }
        }
        $flush();
        if ($result === [] && !$nested) {
            $result[] = new Rule($selector, []);
        }
        return $result;
    }

    /** postcss-nested unwraps these: they move out of the rule unchanged (no rule wrapper around their content). */
    private static function isUnwrapped(AtRule $a): bool
    {
        return in_array($a->name, ['document', 'font-face', 'keyframes', '-webkit-keyframes', '-moz-keyframes'], true);
    }

    /**
     * `@media x { decls; .b {…}; more }` inside `.a` becomes `@media x { .a { decls; more } .a .b {…} }`: everything that is
     * not a rule or a bubbling at-rule moves into one rule at the start of the at-rule (postcss-nested's atruleChilds).
     */
    private static function bubble(AtRule $at, string $selector): AtRule
    {
        $own = [];
        $rest = [];
        foreach ($at->nodes ?? [] as $c) {
            if ($c instanceof Rule) {
                foreach (self::rule($c, $selector) as $x) {
                    $rest[] = $x;
                }
            } elseif ($c instanceof AtRule && $c->nodes !== null && self::isContainer($c)) {
                $rest[] = self::bubble($c, $selector);
            } else {
                $own[] = $c;
            }
        }
        return new AtRule($at->name, $at->params, array_merge($own === [] ? [] : [new Rule($selector, $own)], $rest));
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
