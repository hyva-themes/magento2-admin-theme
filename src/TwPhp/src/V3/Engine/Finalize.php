<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Engine;

use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\Css\Decl;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\Css\Rule;
use Hyva\TwPhp\Util\Str;

/**
 * Tree-wide post-processing passes, in Tailwind's order: resolveDefaultsAtRules, collapseAdjacentRules,
 * collapseDuplicateDeclarations.
 */
final class Finalize
{
    /**
     * Resolves `@defaults <group> { … }` universals and `@defaults <group>;` markers.
     *
     * @param list<Node> $nodes
     * @return list<Node>
     */
    public static function resolveDefaults(array $nodes, bool $optimize): array
    {
        $universals = [];
        $rulesByGroup = [];
        self::scanDefaults($nodes, null, $universals, $rulesByGroup);
        if ($universals === [] && $rulesByGroup === []) {
            return $nodes;
        }
        $replace = [];
        if ($optimize) {
            foreach ($universals as $u) {
                $selectorGroups = [];
                foreach ($rulesByGroup[$u->params] ?? [] as $rule) {
                    foreach (self::elementSelectors($rule->selector) as $sel) {
                        $name = (strpos($sel, ':-') !== false || strpos($sel, '::-') !== false || strpos($sel, ':has') !== false)
                            ? $sel : '__DEFAULT__';
                        $selectorGroups[$name][$sel] = true;
                    }
                }
                $list = [];
                foreach ($selectorGroups as $selectors) {
                    $list[] = new Rule(implode(', ', array_keys($selectors)), array_map(static fn(Node $n) => clone $n, $u->nodes));
                }
                $replace[spl_object_id($u)] = $list;
            }
        } elseif ($universals !== []) {
            $decls = [];
            foreach ($universals as $u) {
                foreach ($u->nodes as $d) {
                    $decls[] = $d;
                }
            }
            $first = true;
            foreach ($universals as $u) {
                $replace[spl_object_id($u)] = $first
                    ? [new Rule('*, ::before, ::after', $decls), new Rule('::backdrop', array_map(static fn(Node $n) => clone $n, $decls))]
                    : [];
                $first = false;
            }
        }
        return self::rebuildDefaults($nodes, $replace);
    }

    /**
     * @param list<Node> $nodes
     * @param list<AtRule> $universals
     * @param array<string,list<Rule>> $rulesByGroup
     */
    private static function scanDefaults(array $nodes, ?Node $parent, array &$universals, array &$rulesByGroup): void
    {
        foreach ($nodes as $n) {
            if ($n instanceof AtRule && $n->name === 'defaults') {
                if ($n->nodes !== null && $n->nodes !== []) {
                    $universals[] = $n;
                } elseif ($parent instanceof Rule) {
                    $rulesByGroup[$n->params][spl_object_id($parent)] = $parent;
                }
                continue;
            }
            if ($n instanceof Rule) {
                self::scanDefaults($n->nodes, $n, $universals, $rulesByGroup);
            } elseif ($n instanceof AtRule && $n->nodes !== null) {
                self::scanDefaults($n->nodes, $n, $universals, $rulesByGroup);
            }
        }
    }

    /**
     * @param list<Node> $nodes
     * @param array<int,list<Node>> $replace
     * @return list<Node>
     */
    private static function rebuildDefaults(array $nodes, array $replace): array
    {
        $out = [];
        foreach ($nodes as $n) {
            if ($n instanceof AtRule && $n->name === 'defaults') {
                if (isset($replace[spl_object_id($n)])) {
                    foreach ($replace[spl_object_id($n)] as $r) {
                        $out[] = $r;
                    }
                }
                continue; // markers are dropped
            }
            if ($n instanceof Rule || ($n instanceof AtRule && $n->nodes !== null)) {
                $n->nodes = self::rebuildDefaults($n->nodes, $replace);
            }
            $out[] = $n;
        }
        return $out;
    }

    /**
     * Port of the element-selector extraction used by `optimizeUniversalDefaults`.
     *
     * @return list<string>
     */
    public static function elementSelectors(string $selector): array
    {
        $out = [];
        foreach (Str::splitTop($selector, ',') as $sel) {
            $nodes = self::selectorNodes(trim($sel));
            // the part after the last descendant combinator
            $chunk = [];
            foreach ($nodes as $n) {
                if ($n['t'] === 'comb' && trim($n['s']) === '') {
                    $chunk = [];
                } else {
                    $chunk[] = $n;
                }
            }
            $out[] = self::minimumImpactSelector($chunk);
        }
        return $out;
    }

    /**
     * @param list<array{t:string,s:string,v?:string,args?:bool}> $nodes
     */
    private static function minimumImpactSelector(array $nodes): string
    {
        $rest = [];
        foreach ($nodes as $n) {
            if ($n['t'] === 'pseudo' && !$n['args']) {
                $isElement = strncmp($n['s'], '::', 2) === 0 || in_array($n['s'], [':before', ':after', ':first-line', ':first-letter'], true);
                if (!$isElement) {
                    continue;
                }
            }
            $rest[] = $n;
        }
        $rest = array_reverse($rest);
        $split = -1;
        foreach ($rest as $i => $n) {
            if (in_array($n['t'], ['tag', 'class', 'id', 'attr'], true)) {
                $split = $i;
                break;
            }
        }
        if ($split === -1) {
            return trim(implode('', array_map(static fn($n) => $n['s'], array_reverse($rest))));
        }
        $node = $rest[$split];
        $best = $node['t'] === 'id' ? '[id=' . substr($node['s'], 1) . ']' : $node['s'];
        $rest = array_slice($rest, 0, $split);
        $comb = -1;
        foreach ($rest as $i => $n) {
            if ($n['t'] === 'comb' && trim($n['s']) === '>') {
                $comb = $i;
                break;
            }
        }
        if ($comb !== -1) {
            $rest = array_slice($rest, $comb);
            array_unshift($rest, ['t' => 'univ', 's' => '*']);
        }
        return trim($best . implode('', array_map(static fn($n) => $n['s'], array_reverse($rest))));
    }

    /**
     * Minimal selector tokenizer: tag, class, id, attribute, pseudo (with optional argument list), combinator, universal.
     *
     * @return list<array{t:string,s:string,args:bool}>
     */
    public static function selectorNodes(string $sel): array
    {
        $nodes = [];
        $blanks = [];
        $n = strlen($sel);
        $i = 0;
        while ($i < $n) {
            $c = $sel[$i];
            if ($c === "\x05") {
                // node boundary marker (see SelectorReorder): stays with the node before it
                if ($nodes !== []) {
                    $nodes[count($nodes) - 1]['s'] .= $c;
                }
                $i++;
                continue;
            }
            if ($c === "\x06") {
                // a blank in front of the next node (not a combinator): it moves with that node
                $blanks[count($nodes)] = true;
                $i++;
                continue;
            }
            if ($c === ' ' || $c === "\t" || $c === "\n" || $c === '>' || $c === '+' || $c === '~') {
                $j = $i;
                while ($j < $n && strpos(" \t\n>+~", $sel[$j]) !== false) {
                    $j++;
                }
                $raw = substr($sel, $i, $j - $i);
                $nodes[] = ['t' => 'comb', 's' => trim($raw) === '' ? ' ' : $raw, 'args' => false];
                $i = $j;
                continue;
            }
            $start = $i;
            if ($c === '%' && substr($sel, $i, 3) === '%C%') {
                $i += 3;
                $nodes[] = ['t' => 'class', 's' => '%C%', 'args' => false];
            } elseif ($c === '[') {
                $i = self::skipBalanced($sel, $i, '[', ']');
                $nodes[] = ['t' => 'attr', 's' => substr($sel, $start, $i - $start), 'args' => false];
            } elseif ($c === ':') {
                $i++;
                if ($i < $n && $sel[$i] === ':') {
                    $i++;
                }
                $i = self::skipIdent($sel, $i);
                $args = false;
                if ($i < $n && $sel[$i] === '(') {
                    $i = self::skipBalanced($sel, $i, '(', ')');
                    $args = true;
                }
                $nodes[] = ['t' => 'pseudo', 's' => substr($sel, $start, $i - $start), 'args' => $args];
            } elseif ($c === '.' || $c === '#') {
                $i = self::skipIdent($sel, $i + 1);
                $nodes[] = ['t' => $c === '.' ? 'class' : 'id', 's' => substr($sel, $start, $i - $start), 'args' => false];
            } elseif ($c === '*') {
                $i++;
                $nodes[] = ['t' => 'univ', 's' => '*', 'args' => false];
            } elseif ($c === '&') {
                $i++;
                $nodes[] = ['t' => 'nest', 's' => '&', 'args' => false];
            } else {
                $i = self::skipIdent($sel, $i);
                if ($i === $start) {
                    $i++;
                }
                $nodes[] = ['t' => 'tag', 's' => substr($sel, $start, $i - $start), 'args' => false];
            }
        }
        foreach ($blanks as $at => $_) {
            if (isset($nodes[$at])) {
                $nodes[$at]['s'] = "\x06" . $nodes[$at]['s'];
            }
        }
        return $nodes;
    }

    private static function skipIdent(string $s, int $i): int
    {
        $n = strlen($s);
        while ($i < $n) {
            $c = $s[$i];
            if ($c === '\\' && $i + 1 < $n) {
                $i += 2;
                continue;
            }
            if (ctype_alnum($c) || $c === '-' || $c === '_' || ord($c) >= 0x80) {
                $i++;
                continue;
            }
            break;
        }
        return $i;
    }

    private static function skipBalanced(string $s, int $i, string $open, string $close): int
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
        return $n;
    }

    /**
     * Port of collapseAdjacentRules: merges neighbouring rules with the same selector and at-rules with the
     * same name and params (at the top level and inside at-rules).
     *
     * @param list<Node> $nodes
     * @return list<Node>
     */
    public static function collapseAdjacent(array $nodes): array
    {
        $out = [];
        $cur = null;
        $norm = static fn(string $s): string => (string)preg_replace('/\s+/', ' ', $s);
        foreach ($nodes as $n) {
            if (!$n instanceof Rule && !$n instanceof AtRule) {
                $out[] = $n;
                $cur = null;
                continue;
            }
            if ($cur === null || ($n instanceof AtRule && $n->name === 'font-face')) {
                $cur = $n;
                $out[] = $n;
                continue;
            }
            $same = $n instanceof Rule
                ? $cur instanceof Rule && $norm($n->selector) === $norm($cur->selector)
                : $cur instanceof AtRule && $n->name === $cur->name && $norm($n->params) === $norm($cur->params);
            if ($same) {
                if ($n->nodes !== null) {
                    $cur->nodes = array_merge($cur->nodes ?? [], $n->nodes);
                }
                continue;
            }
            $cur = $n;
            $out[] = $n;
        }
        foreach ($out as $n) {
            if ($n instanceof AtRule && $n->nodes !== null) {
                $n->nodes = self::collapseAdjacent($n->nodes);
            }
        }
        return $out;
    }

    /**
     * Port of collapseDuplicateDeclarations (shallow per rule).
     *
     * @param list<Node> $nodes
     */
    public static function collapseDuplicates(array $nodes): void
    {
        foreach ($nodes as $n) {
            if ($n instanceof Rule) {
                $n->nodes = self::collapseDecls($n->nodes);
                self::collapseDuplicates($n->nodes);
            } elseif ($n instanceof AtRule && $n->nodes !== null) {
                self::collapseDuplicates($n->nodes);
            }
        }
    }

    /**
     * @param list<Node> $nodes
     * @return list<Node>
     */
    public static function collapseDecls(array $nodes): array
    {
        $seen = [];
        $drop = [];
        $by = [];
        foreach ($nodes as $i => $d) {
            if (!$d instanceof Decl) {
                continue;
            }
            if (isset($seen[$d->prop])) {
                if ($nodes[$seen[$d->prop]]->value === $d->value) {
                    $drop[$seen[$d->prop]] = true;
                    $seen[$d->prop] = $i;
                    continue;
                }
                $by[$d->prop][$seen[$d->prop]] = true;
                $by[$d->prop][$i] = true;
            }
            $seen[$d->prop] = $i;
        }
        foreach ($by as $idxs) {
            $units = [];
            foreach (array_keys($idxs) as $i) {
                if (preg_match('/^-?\d*.?\d+([\w%]+)?$/', $nodes[$i]->value, $m)) {
                    $units[$m[1] ?? ''][] = $i;
                }
            }
            foreach ($units as $list) {
                array_pop($list);
                foreach ($list as $i) {
                    $drop[$i] = true;
                }
            }
        }
        if ($drop === []) {
            return $nodes;
        }
        $out = [];
        foreach ($nodes as $i => $n) {
            if (!isset($drop[$i])) {
                $out[] = $n;
            }
        }
        return $out;
    }
}
