<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Css;

use InvalidArgumentException;
use Hyva\TwPhp\Util\Str;
use Hyva\TwPhp\Util\V8Sort;

/**
 * Port of Tailwind's formatVariantSelector.js: composes the selector formats of the variants of a candidate
 * (`&:hover`, `:merge(.group):hover &`, `.dark &`, …) and substitutes the result for the candidate's class in the
 * selector of a rule.
 */
final class VariantSelector
{
    private const MERGE = ':merge';

    /**
     * @param list<array{format:string,respectPrefix:bool}> $formats
     * @return list<SelSelector> a one-selector list holding the composed format
     * @throws InvalidArgumentException when a format is not a valid selector
     */
    public static function format(array $formats, string $candidate, string $prefix = ''): array
    {
        $parsed = [];
        foreach ($formats as $f) {
            $ast = Selector::parse($f['format']);
            if (!empty($f['respectPrefix']) && $prefix !== '') {
                self::prefixClasses($ast, $prefix);
            }
            $parsed[] = $ast;
        }
        $first = new SelNode('class', '.' . Str::escapeClass($candidate), $candidate);
        $formatAst = [new SelSelector()];
        $formatAst[0]->nodes = [$first];
        foreach ($parsed as $ast) {
            [$formatAst, $ast] = self::handleMerge($formatAst, $ast);
            // every `&` stands for the selector composed so far
            foreach ($ast as $sel) {
                self::replaceNesting($sel, $formatAst[0]->nodes);
            }
            $formatAst = $ast;
        }
        return $formatAst;
    }

    /**
     * @param list<SelSelector> $ast
     */
    private static function prefixClasses(array $ast, string $prefix): void
    {
        Selector::walkClasses($ast, static function (SelNode $c) use ($prefix): void {
            $c->value = $prefix . $c->value;
            $c->raw = '.' . Str::escapeClass($c->value);
        });
    }

    /** @param list<SelNode> $with */
    private static function replaceNesting(SelSelector $sel, array $with): void
    {
        $out = [];
        foreach ($sel->nodes as $n) {
            if ($n->type === 'nest') {
                foreach ($with as $w) {
                    $out[] = clone $w;
                }
                continue;
            }
            if ($n->type === 'pseudo' && $n->args !== null) {
                foreach ($n->args as $a) {
                    self::replaceNesting($a, $with);
                }
            }
            $out[] = $n;
        }
        $sel->nodes = $out;
    }

    /**
     * `:merge(.group)` in an earlier format absorbs what a later format attaches to the same `:merge(.group)`.
     *
     * @param list<SelSelector> $selector
     * @param list<SelSelector> $format
     * @return array{0:list<SelSelector>,1:list<SelSelector>}
     */
    private static function handleMerge(array $selector, array $format): array
    {
        $merges = [];
        $collect = static function (array $list) use (&$collect, &$merges): void {
            foreach ($list as $sel) {
                foreach ($sel->nodes as $n) {
                    if ($n->type === 'pseudo' && $n->value === self::MERGE && $n->args !== null) {
                        $merges[] = [$n, $sel, Selector::stringify($n->args)];
                    }
                    if ($n->type === 'pseudo' && $n->args !== null) {
                        $collect($n->args);
                    }
                }
            }
        };
        $collect($selector);
        if ($merges === []) {
            return [$selector, $format];
        }
        $walk = static function (array $list) use (&$walk, &$merges): void {
            foreach ($list as $sel) {
                for ($i = 0; $i < count($sel->nodes); $i++) {
                    $n = $sel->nodes[$i];
                    if ($n->type === 'pseudo' && $n->value === self::MERGE && $n->args !== null) {
                        $value = Selector::stringify($n->args);
                        $existing = null;
                        foreach ($merges as $m) {
                            if ($m[2] === $value) {
                                $existing = $m;
                                break;
                            }
                        }
                        if ($existing !== null) {
                            // everything after :merge() up to the next combinator is attached to the existing one
                            $attach = [];
                            $j = $i + 1;
                            while ($j < count($sel->nodes) && $sel->nodes[$j]->type !== 'comb') {
                                $attach[] = $sel->nodes[$j];
                                $j++;
                            }
                            $hasComb = $j < count($sel->nodes);
                            [$pseudo, $owner] = $existing;
                            $pos = array_search($pseudo, $owner->nodes, true);
                            array_splice($owner->nodes, $pos + 1, 0, array_map(static fn(SelNode $a) => clone $a, $attach));
                            // drop the :merge() itself, its attachments and the combinator that followed them
                            array_splice($sel->nodes, $i, count($attach) + 1 + ($hasComb ? 1 : 0));
                            $i--;
                            continue;
                        }
                    }
                    if ($n->type === 'pseudo' && $n->args !== null) {
                        $walk($n->args);
                    }
                }
            }
        };
        $walk($format);
        return [$selector, $format];
    }

    /**
     * Port of finalizeSelector().
     *
     * @param string|list<SelSelector>|list<array{format:string,respectPrefix:bool}> $formats raw formats, or `null`-less
     * @return string|null null when the candidate is irrelevant to the selector
     * @throws InvalidArgumentException on invalid selectors
     */
    public static function finalize(string $current, array $formats, string $candidate, ?string $base = null, string $separator = ':', string $prefix = ''): ?string
    {
        if ($base === null) {
            $parts = Str::splitTop($candidate, $separator);
            $base = (string)end($parts);
        }
        $selector = Selector::parse($current);

        // normalise escapes of the base class so it can be found by value
        Selector::walkClasses($selector, static function (SelNode $c) use ($base): void {
            if (strpos($c->value, $base) !== false) {
                $c->raw = '.' . Str::escapeClass($c->value);
            }
        });

        // remove selectors that don't contain the base class
        $kept = [];
        foreach ($selector as $sel) {
            $has = false;
            Selector::walkClasses([$sel], static function (SelNode $c) use ($base, &$has) {
                if ($c->value === $base) {
                    $has = true;
                    return false;
                }
                return null;
            });
            if ($has) {
                $kept[] = $sel;
            }
        }
        $selector = $kept;
        if ($selector === []) {
            return null;
        }
        $formatAst = isset($formats[0]) && $formats[0] instanceof SelSelector ? $formats : self::format($formats, $candidate, $prefix);
        $formatNodes = $formatAst[0]->nodes;

        Selector::walkClasses($selector, static function (SelNode $node, SelSelector $parent, int $idx) use ($base, $formatNodes): void {
            if ($node->value !== $base) {
                return;
            }
            // the whitespace around a replaced node goes with it (`.a, .a` => `.x,.x`); when another node stands first, the
            // blank stays with that node and moves with it when the compound is re-sorted (`.a.b, .c.a` => `.x.b,.x .c`)
            if ($idx === 0) {
                $parent->before = '';
            } elseif ($parent->before !== '' && count($parent->nodes) > 1) {
                $parent->nodes[0]->before = $parent->before . $parent->nodes[0]->before;
                $parent->before = '';
            }
            if ($idx === count($parent->nodes) - 1) {
                $parent->after = '';
            }
            if (count($parent->nodes) === 1) {
                array_splice($parent->nodes, 0, 1, array_map(static fn(SelNode $n) => clone $n, $formatNodes));
                return;
            }
            self::replaceInCompound($parent, $idx, $formatNodes);
        });

        // :merge(.group) placeholders are replaced by what they wrap
        self::unwrapMerge($selector);

        foreach ($selector as $sel) {
            Pseudo::move($sel);
        }
        return Selector::stringify($selector);
    }

    /** @param list<SelNode> $formatNodes */
    private static function replaceInCompound(SelSelector $parent, int $idx, array $formatNodes): void
    {
        $nodes = $parent->nodes;
        // the simple selector (compound) the class is part of
        $start = $idx;
        while ($start > 0 && $nodes[$start - 1]->type !== 'comb') {
            $start--;
        }
        $end = $idx;
        while ($end + 1 < count($nodes) && $nodes[$end + 1]->type !== 'comb') {
            $end++;
        }
        $mark = static fn() => new SelNode('comment', '', '');
        $simple = array_slice($nodes, $start, $end - $start + 1);
        $simple = array_values(array_filter($simple, static fn($n) => $n !== $nodes[$idx]));
        $seq = array_merge([$mark()], array_map(static fn(SelNode $n) => clone $n, $formatNodes), $simple, [$mark()]);
        // the sorted segment runs from the start marker up to the first combinator
        $segLen = 0;
        foreach ($seq as $k => $n) {
            if ($n->type === 'comb') {
                break;
            }
            $segLen = $k + 1;
        }
        $segment = V8Sort::sort(array_slice($seq, 0, $segLen), self::resortCompare($seq));
        $rest = array_slice($seq, $segLen);
        $new = array_merge(array_slice($nodes, 0, $start), $segment, $rest, array_slice($nodes, $end + 1));
        $parent->nodes = array_values(array_filter($new, static fn($n) => $n->type !== 'comment'));
    }

    /** @param list<SelNode> $original */
    private static function resortCompare(array $original): \Closure
    {
        $index = [];
        foreach ($original as $i => $n) {
            $index[spl_object_id($n)] = $i;
        }
        return static function (SelNode $a, SelNode $b) use ($index): int {
            if ($a->type === 'tag' && $b->type === 'class') {
                return -1;
            }
            if ($a->type === 'class' && $b->type === 'tag') {
                return 1;
            }
            if ($a->type === 'class' && $b->type === 'pseudo' && strncmp($b->value, '::', 2) === 0) {
                return -1;
            }
            if ($a->type === 'pseudo' && strncmp($a->value, '::', 2) === 0 && $b->type === 'class') {
                return 1;
            }
            return $index[spl_object_id($a)] - $index[spl_object_id($b)];
        };
    }

    /** @param list<SelSelector> $list */
    private static function unwrapMerge(array $list): void
    {
        foreach ($list as $sel) {
            $out = [];
            foreach ($sel->nodes as $n) {
                if ($n->type === 'pseudo' && $n->args !== null) {
                    self::unwrapMerge($n->args);
                    if ($n->value === self::MERGE) {
                        foreach ($n->args as $a) {
                            foreach ($a->nodes as $an) {
                                $out[] = $an;
                            }
                        }
                        continue;
                    }
                }
                $out[] = $n;
            }
            $sel->nodes = $out;
        }
    }
}
