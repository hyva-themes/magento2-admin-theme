<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port;

use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Ast\StyleRule;
use Hyva\TwPhp\V4\Utils\Segment;

/**
 * The PHP stand-in for the Lightning CSS pass that `@tailwindcss/cli` runs after `compile()` (see optimize.ts in
 * `@tailwindcss/node`). It performs the transformations that change the structure of the output:
 *
 *  - CSS nesting is flattened (`.a { &:hover { @media (…) { x } } }` becomes `@media (…) { .a:hover { x } }`),
 *  - range media queries are lowered (`(width >= 48rem)` → `(min-width: 48rem)`, `not (hover: hover)` →
 *    `not all and (hover: hover)`),
 *  - adjacent rules / at-rules with identical preludes are merged (Lightning runs twice to get this after flattening).
 *
 * It does not re-serialise values (colour/number normalisation, `calc()` folding) like Lightning does: the output is
 * equivalent CSS for the browsers Tailwind 4 supports, not byte-identical.
 */
final class Optimizer
{
    /**
     * @param list<Node> $ast the AST returned by `optimizeAst()`
     * @return list<Node>
     */
    public static function optimize(array $ast): array
    {
        $out = self::flatten($ast, null);
        $out = self::merge($out);
        return $out;
    }

    /**
     * @param list<Node> $nodes
     * @return list<Node>
     */
    private static function flatten(array $nodes, ?string $parent): array
    {
        $out = [];
        foreach ($nodes as $node) {
            if ($node instanceof StyleRule) {
                $selector = $parent === null ? $node->selector : self::resolve($node->selector, $parent);
                $decls = [];
                $flush = static function () use (&$decls, &$out, $selector): void {
                    if ($decls !== []) {
                        $out[] = new StyleRule($selector, $decls);
                        $decls = [];
                    }
                };
                foreach ($node->nodes as $child) {
                    if ($child instanceof Declaration || $child->kind() === 'comment') {
                        $decls[] = $child;
                        continue;
                    }
                    $flush();
                    foreach (self::flatten([$child], $selector) as $x) {
                        $out[] = $x;
                    }
                }
                // a rule without declarations or children stays (empty rules are removed by optimizeAst already)
                if ($decls !== [] || ($node->nodes === [])) {
                    if ($decls === [] && $node->nodes === []) {
                        $out[] = new StyleRule($selector, []);
                    } else {
                        $flush();
                    }
                }
                continue;
            }

            if ($node instanceof AtRule) {
                if ($node->nodes === []) {
                    $out[] = $node; // statement at-rule (`@layer a, b;`, `@import …;`)
                    continue;
                }
                $params = $node->name === '@media' ? self::lowerMediaQuery($node->params) : $node->params;

                if ($parent === null || !in_array($node->name, ['@media', '@supports', '@container', '@layer', '@scope', '@starting-style'], true)) {
                    $copy = new AtRule($node->name, $params, self::flatten($node->nodes, $node->name === '@keyframes' || $node->name === '@property' || $node->name === '@font-face' ? null : $parent));
                    $copy->src = $node->src;
                    $out[] = $copy;
                    continue;
                }

                // a conditional at-rule inside a rule: declarations are wrapped in the parent selector again
                $inner = [];
                $decls = [];
                foreach ($node->nodes as $child) {
                    if ($child instanceof Declaration || $child->kind() === 'comment') {
                        $decls[] = $child;
                        continue;
                    }
                    if ($decls !== []) {
                        $inner[] = new StyleRule($parent, $decls);
                        $decls = [];
                    }
                    foreach (self::flatten([$child], $parent) as $x) {
                        $inner[] = $x;
                    }
                }
                if ($decls !== []) {
                    $inner[] = new StyleRule($parent, $decls);
                }
                $copy = new AtRule($node->name, $params, $inner);
                $copy->src = $node->src;
                $out[] = $copy;
                continue;
            }

            $out[] = $node;
        }
        return $out;
    }

    /**
     * Resolves a nested selector list against the parent selector: `&` stands for the parent; a selector without `&`
     * is a descendant of it. A parent that is a list or contains combinators/pseudo-elements is wrapped in `:is()`
     * where it is used inside a compound selector.
     */
    private static function resolve(string $selector, string $parent): string
    {
        $parents = Segment::segment($parent, ',');
        $simpleParent = count($parents) === 1;
        $out = [];
        foreach (Segment::segment($selector, ',') as $sel) {
            $sel = trim($sel);
            if (!self::hasNesting($sel)) {
                foreach ($parents as $p) {
                    $out[] = trim($p) . ' ' . $sel;
                }
                continue;
            }
            if ($simpleParent) {
                // like Lightning CSS: a single compound parent (`.a`, `div.a:hover`) is inlined; a complex one (`.a .b`) only
                // where `&` starts the selector, elsewhere it is wrapped (`.c &` -> `.c :is(.a .b)`: `.c .a .b` would mean
                // something else)
                $parent1 = trim($parents[0]);
                $out[] = self::replaceNesting($sel, $parent1, self::isSimpleCompound($parent1));
            } else {
                $out[] = self::replaceNesting($sel, ':is(' . implode(', ', array_map('trim', $parents)) . ')', true);
            }
        }
        return implode(', ', $out);
    }

    private static function hasNesting(string $sel): bool
    {
        $n = strlen($sel);
        for ($i = 0; $i < $n; $i++) {
            $c = $sel[$i];
            if ($c === '\\') {
                $i++;
            } elseif ($c === '&') {
                return true;
            } elseif ($c === '"' || $c === "'") {
                $q = $c;
                for ($i++; $i < $n && $sel[$i] !== $q; $i++) {
                    if ($sel[$i] === '\\') {
                        $i++;
                    }
                }
            }
        }
        return false;
    }

    /** `.a` / `.a.b` / `div.a:hover`: a compound selector (no combinators, no pseudo-elements) */
    private static function isSimpleCompound(string $sel): bool
    {
        if (preg_match('/[\s>+~]/', preg_replace('/\\\\.|\[[^\]]*\]|\([^)]*\)/', '', $sel) ?? $sel)) {
            return false;
        }
        return strpos($sel, '::') === false;
    }

    private static function replaceNesting(string $sel, string $parent, bool $simple): string
    {
        $out = '';
        $n = strlen($sel);
        for ($i = 0; $i < $n; $i++) {
            $c = $sel[$i];
            if ($c === '\\') {
                $out .= $c . ($sel[$i + 1] ?? '');
                $i++;
            } elseif ($c === '&') {
                // a leading `&` is always inlined, also the first one inside a functional pseudo-class (`:where(& > b)`,
                // `:is(.x, &)`): the parent stays a complete selector there
                $prev = rtrim(substr($sel, 0, $i));
                $leading = $prev === '' || substr($prev, -1) === '(' || substr($prev, -1) === ',';
                $out .= $simple || $leading ? $parent : ':is(' . $parent . ')';
            } elseif ($c === '"' || $c === "'") {
                $q = $c;
                $out .= $c;
                for ($i++; $i < $n && $sel[$i] !== $q; $i++) {
                    $out .= $sel[$i];
                    if ($sel[$i] === '\\' && $i + 1 < $n) {
                        $out .= $sel[++$i];
                    }
                }
                if ($i < $n) {
                    $out .= $q;
                }
            } else {
                $out .= $c;
            }
        }
        return $out;
    }

    /** Lowers media query level 4 range syntax and `not (…)` to what older parsers understand (as Lightning does). */
    public static function lowerMediaQuery(string $params): string
    {
        $queries = Segment::segment($params, ',');
        foreach ($queries as $i => $q) {
            $q = trim($q);
            // `not (hover: hover)` → `not all and (hover: hover)`
            if (preg_match('/^not\s*\(/i', $q)) {
                $q = 'not all and ' . ltrim(substr($q, 3));
            }
            // single comparisons on a feature: `(width >= 48rem)`, `(width < 48rem)`, `(48rem <= width)` …
            $q = (string) preg_replace_callback('/\(\s*([a-z-]+)\s*(>=|<=|>|<|=)\s*([^()\s][^()]*?)\s*\)/i', static function (array $m): string {
                return self::range($m[1], $m[2], trim($m[3]), false);
            }, $q);
            $q = (string) preg_replace_callback('/\(\s*([^()\s][^()]*?)\s*(>=|<=|>|<|=)\s*([a-z-]+)\s*\)/i', static function (array $m): string {
                return self::range($m[3], $m[2], trim($m[1]), true);
            }, $q);
            // a query that is nothing but one exclusive range reads `not all and (…)` (`not` can only start a query)
            if (preg_match('/^\(not (\((?:min|max)-[^()]*\))\)$/', $q, $m)) {
                $q = 'not all and ' . $m[1];
            }
            $queries[$i] = $q;
        }
        return implode(', ', $queries);
    }

    private static function range(string $feature, string $op, string $value, bool $reversed): string
    {
        if ($reversed) {
            $op = ['>=' => '<=', '<=' => '>=', '>' => '<', '<' => '>', '=' => '='][$op];
        }
        switch ($op) {
            case '>=':
                return '(min-' . $feature . ': ' . $value . ')';
            case '<=':
                return '(max-' . $feature . ': ' . $value . ')';
            case '>':
                return '(not (max-' . $feature . ': ' . $value . '))';
            case '<':
                return '(not (min-' . $feature . ': ' . $value . '))';
            default:
                return '(' . $feature . ': ' . $value . ')';
        }
    }

    /**
     * Merges adjacent rules with the same selector and adjacent at-rules with the same name and parameters.
     *
     * @param list<Node> $nodes
     * @return list<Node>
     */
    private static function merge(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $node) {
            if ($node instanceof AtRule && $node->nodes !== []) {
                $node->nodes = self::merge($node->nodes);
            }
            $last = $out === [] ? null : $out[count($out) - 1];
            if ($last instanceof StyleRule && $node instanceof StyleRule && $last->selector === $node->selector) {
                $last->nodes = array_merge($last->nodes, $node->nodes);
                continue;
            }
            if ($last instanceof AtRule && $node instanceof AtRule && $last->name === $node->name && $last->params === $node->params
                && $node->nodes !== [] && $last->nodes !== [] && in_array($node->name, ['@media', '@supports', '@container', '@layer'], true)) {
                $last->nodes = self::merge(array_merge($last->nodes, $node->nodes));
                continue;
            }
            $out[] = $node;
        }
        return $out;
    }
}
