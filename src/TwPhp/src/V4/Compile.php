<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use SplObjectStorage;
use Hyva\TwPhp\Util\CssSafety;
use Hyva\TwPhp\Util\V8Sort;
use Hyva\TwPhp\V4\Ast\AtRoot;
use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Ast\StyleRule;
use Hyva\TwPhp\V4\Utils\Compare;
use Hyva\TwPhp\V4\Utils\Escape;

/** Port of compile.ts: turns candidates into AST nodes and sorts them the way Tailwind does. */
final class Compile
{
    /** @var array<string,int>|null property name => index in the global property order */
    private static $propertyIndex;

    /**
     * @param iterable<string> $rawCandidates
     * @param array{onInvalidCandidate?:callable,respectImportant?:bool,budget?:Budget,untrusted?:bool,blockRemoteUrls?:bool} $options
     * @return array{astNodes:list<Node>,nodeSorting:SplObjectStorage}
     */
    public static function compileCandidates(iterable $rawCandidates, DesignSystem $designSystem, array $options = []): array
    {
        $onInvalid = $options['onInvalidCandidate'] ?? null;
        $respectImportant = $options['respectImportant'] ?? true;
        // candidates that come from untrusted content (the Compiler facade): rules with script-capable or active-content values are dropped
        $untrusted = !empty($options['untrusted']);
        $blockRemote = !empty($options['blockRemoteUrls']);
        /** @var Budget|null $budget resource caps of one compile request (candidates, time, memory, output bytes) */
        $budget = $options['budget'] ?? null;

        /** @var SplObjectStorage $nodeSorting node => ['properties'=>['order'=>list<int>,'count'=>int],'variants'=>VariantBits,'candidate'=>string] */
        $nodeSorting = new SplObjectStorage();
        $astNodes = [];
        /** @var array<string,list<Candidate>> $matches */
        $matches = [];

        // parse candidates and variants
        foreach ($rawCandidates as $rawCandidate) {
            $rawCandidate = (string) $rawCandidate;
            if (isset($designSystem->invalidCandidates[$rawCandidate])) {
                if ($onInvalid) {
                    $onInvalid($rawCandidate);
                }
                continue; // bail, invalid candidate
            }
            $candidates = $designSystem->parseCandidate($rawCandidate);
            if ($candidates === []) {
                if ($onInvalid) {
                    $onInvalid($rawCandidate);
                }
                continue;
            }
            $matches[$rawCandidate] = $candidates;
            if ($budget !== null) {
                $budget->assertCandidates(count($matches));
                $budget->tick();
            }
        }

        $flags = CompileAstFlags::NONE;
        if ($respectImportant) {
            $flags |= CompileAstFlags::RESPECT_IMPORTANT;
        }

        $variantOrderMap = $designSystem->getVariantOrder();

        // create the AST
        foreach ($matches as $rawCandidate => $candidates) {
            $rawCandidate = (string) $rawCandidate;
            $found = false;
            if ($budget !== null) {
                $budget->tick();
            }
            foreach ($candidates as $candidate) {
                $rules = $designSystem->compileAstNodes($candidate, $flags);
                if ($untrusted && $rules !== []) {
                    $rules = array_values(array_filter($rules, static function (array $r) use ($blockRemote): bool {
                        return !self::isUnsafe($r['node'], $blockRemote);
                    }));
                }
                if ($rules === []) {
                    continue;
                }
                $found = true;
                foreach ($rules as $r) {
                    // track the variant order: each bit represents a variant, which lets rules sort by variant order
                    $variantOrder = new VariantBits();
                    foreach ($candidate->variants as $variant) {
                        $variantOrder->add($variantOrderMap[$variant]);
                    }
                    $nodeSorting[$r['node']] = [
                        'properties' => $r['propertySort'],
                        'variants' => $variantOrder,
                        'candidate' => $rawCandidate,
                    ];
                    $astNodes[] = $r['node'];
                    if ($budget !== null) {
                        $budget->addOutput($r['node']);
                    }
                }
            }
            if (!$found && $onInvalid) {
                $onInvalid($rawCandidate);
            }
        }

        $astNodes = V8Sort::sort($astNodes, static function (Node $a, Node $z) use ($nodeSorting): int {
            $aSorting = $nodeSorting[$a];
            $zSorting = $nodeSorting[$z];

            // sort by variant order first
            $v = $aSorting['variants']->compare($zSorting['variants']);
            if ($v !== 0) {
                return $v;
            }

            // find the first property that is different between the two rules
            $aOrder = $aSorting['properties']['order'];
            $zOrder = $zSorting['properties']['order'];
            $offset = 0;
            $na = count($aOrder);
            $nz = count($zOrder);
            while ($offset < $na && $offset < $nz && $aOrder[$offset] === $zOrder[$offset]) {
                $offset++;
            }

            // lowest property index first (a missing entry counts as Infinity; Infinity - Infinity is NaN = falsy)
            $ai = $offset < $na ? $aOrder[$offset] : INF;
            $zi = $offset < $nz ? $zOrder[$offset] : INF;
            $d = $ai - $zi;
            if ($d !== 0.0 && !is_nan((float) $d)) {
                return $d < 0 ? -1 : 1;
            }
            // most properties first, then fewest
            $d = $zSorting['properties']['count'] - $aSorting['properties']['count'];
            if ($d !== 0) {
                return $d;
            }
            // sort alphabetically
            $c = Compare::compare($aSorting['candidate'], $zSorting['candidate']);
            return $c < 0 ? -1 : ($c > 0 ? 1 : 0);
        });

        return ['astNodes' => $astNodes, 'nodeSorting' => $nodeSorting];
    }

    /**
     * Whether a generated rule carries text that could run script or load active content (F-04): the selector (which holds the
     * escaped class name), properties, values and at-rule names and parameters are checked with the deny-list both engines
     * share ({@see CssSafety}); with `$blockRemote` also `url()`s that leave the host.
     */
    public static function isUnsafe(Node $node, bool $blockRemote = false): bool
    {
        $queue = [$node];
        while ($queue !== []) {
            $n = array_pop($queue);
            if ($n instanceof StyleRule) {
                if (CssSafety::isUnsafeName((string) $n->selector, false)) {
                    return true;
                }
                foreach ($n->nodes as $c) {
                    $queue[] = $c;
                }
            } elseif ($n instanceof AtRule) {
                if (CssSafety::isUnsafeName((string) $n->name, false) || CssSafety::isUnsafeName((string) $n->params, false)
                    || ($blockRemote && CssSafety::hasRemoteUrl((string) $n->params))) {
                    return true;
                }
                foreach ($n->nodes as $c) {
                    $queue[] = $c;
                }
            } elseif ($n instanceof Declaration) {
                $value = (string) $n->value;
                if (CssSafety::isUnsafeProperty((string) $n->property, false) || CssSafety::isUnsafe($value, false)
                    || ($blockRemote && CssSafety::hasRemoteUrl($value))) {
                    return true;
                }
            } elseif (isset($n->nodes) && is_array($n->nodes)) {
                foreach ($n->nodes as $c) {
                    $queue[] = $c;
                }
            }
        }
        return false;
    }

    /**
     * @return list<array{node:Node,propertySort:array{order:list<int>,count:int}}>
     */
    public static function compileAstNodes(Candidate $candidate, DesignSystem $designSystem, int $flags): array
    {
        $asts = self::compileBaseUtility($candidate, $designSystem);
        if ($asts === []) {
            return [];
        }

        $respectImportant = $designSystem->important && ($flags & CompileAstFlags::RESPECT_IMPORTANT) !== 0;

        $rules = [];
        $selector = '.' . Escape::escape($candidate->raw);

        foreach ($asts as $nodes) {
            $propertySort = self::getPropertySort($nodes);

            // an important candidate always marks the utility important; a design system can opt out (`@apply`)
            if ($candidate->important || $respectImportant) {
                self::applyImportant($nodes);
            }

            $node = new StyleRule($selector, $nodes);

            foreach ($candidate->variants as $variant) {
                $result = self::applyVariant($node, $variant, $designSystem->variants);
                // `false` (TS `null`): the variant cannot be applied to the rule, discard the candidate
                if ($result === false) {
                    return [];
                }
            }

            $rules[] = ['node' => $node, 'propertySort' => $propertySort];
        }

        return $rules;
    }

    /**
     * @param StyleRule|AtRule $node
     * @return false|null false = the variant cannot be applied (the TS `null`)
     */
    public static function applyVariant($node, Variant $variant, Variants $variants, int $depth = 0)
    {
        if ($variant->kind === 'arbitrary') {
            // relative selectors are only valid as part of a compound variant (`has-[>img]`), not as a whole
            if ($variant->relative && $depth === 0) {
                return false;
            }
            $node->nodes = [AstUtil::rule((string) $variant->selector, $node->nodes)];
            return null;
        }

        $applyFn = $variants->get((string) $variant->root)->applyFn;

        if ($variant->kind === 'compound') {
            // Some variants traverse the AST to mutate the nodes (`group-*` prefixes every selector with `.group`),
            // so the inner variant is applied to an isolated placeholder, then the real nodes replace the placeholder.
            $isolatedNode = new AtRule('@slot');

            $result = self::applyVariant($isolatedNode, $variant->variant, $variants, $depth + 1);
            if ($result === false) {
                return false;
            }

            if ($variant->root === 'not' && count($isolatedNode->nodes) > 1) {
                // `not` cannot negate sibling rules / at-rules (an OR relationship)
                return false;
            }

            foreach ($isolatedNode->nodes as $i => $child) {
                // only some variants wrap children in rules; a declaration means the variant doesn't apply
                if ($child->kind() !== 'rule' && $child->kind() !== 'at-rule') {
                    return false;
                }
                $r = $applyFn($child, $variant);
                if ($r === false) {
                    return false;
                }
                // a variant may turn a rule into another kind of node (JS `Object.assign`): it returns the replacement
                if ($r instanceof Node && $r !== $child) {
                    $isolatedNode->nodes[$i] = $r;
                }
            }

            // replace the placeholder node with the actual node
            $nodes = $node->nodes;
            Walk::walk($isolatedNode->nodes, static function ($child) use ($nodes) {
                if (($child->kind() === 'rule' || $child->kind() === 'at-rule') && count($child->nodes) <= 0) {
                    $child->nodes = $nodes;
                    return WalkAction::skip();
                }
                return null;
            });
            $node->nodes = $isolatedNode->nodes;
            return null;
        }

        // all other variants
        if ($applyFn($node, $variant) === false) {
            return false;
        }
        return null;
    }

    private static function isFallbackUtility(Utility $utility): bool
    {
        $types = $utility->options['types'] ?? [];
        return count($types) > 1 && in_array('any', $types, true);
    }

    /** @return list<list<Node>> */
    private static function compileBaseUtility(Candidate $candidate, DesignSystem $designSystem): array
    {
        if ($candidate->kind === 'arbitrary') {
            $value = $candidate->value;

            // an arbitrary property with a modifier: assume an opacity modifier
            if ($candidate->modifier !== null) {
                $value = UtilityHelpers::asColor((string) $value, $candidate->modifier, $designSystem->theme);
            }
            if ($value === null) {
                return [];
            }
            return [[new Declaration((string) $candidate->property, (string) $value)]];
        }

        $utilities = $designSystem->utilities->get((string) $candidate->root);

        $asts = [];

        foreach ($utilities as $utility) {
            if (self::isFallbackUtility($utility) || $utility->kind !== $candidate->kind) {
                continue;
            }
            $compiled = ($utility->compileFn)($candidate);
            if ($compiled === null) {
                continue; // JS `undefined`
            }
            if ($compiled === false) {
                // JS `null` means that the result is invalid and that this plugin should not result in any CSS, but
                // that doesn't mean that subsequent plugins are invalid as well.
                //
                // However, for backwards compatibility with `matchUtilities` this means that we do need to bail entirely:
                // plugins that handle a specific arbitrary value type prevent falling through to other plugins if the
                // result is invalid for that plugin.
                if (!empty($utility->options['types'])) {
                    return $asts;
                }

                continue;
            }
            $asts[] = $compiled;
        }

        if ($asts !== []) {
            return $asts;
        }

        foreach ($utilities as $utility) {
            if (!self::isFallbackUtility($utility) || $utility->kind !== $candidate->kind) {
                continue;
            }
            $compiled = ($utility->compileFn)($candidate);
            if ($compiled === null) {
                continue;
            }
            if ($compiled === false) {
                if (!empty($utility->options['types'])) {
                    return $asts;
                }

                continue;
            }
            $asts[] = $compiled;
        }

        return $asts;
    }

    /** @param list<Node> $ast */
    private static function applyImportant(array $ast): void
    {
        foreach ($ast as $node) {
            // skip `AtRoot` nodes: the contents of `@keyframes` or `@property` must not become important
            if ($node instanceof AtRoot) {
                continue;
            }
            if ($node instanceof Declaration) {
                $node->important = true;
            } elseif ($node instanceof StyleRule || $node instanceof AtRule) {
                self::applyImportant($node->nodes);
            }
        }
    }

    /**
     * @param list<Node> $nodes
     * @return array{order:list<int>,count:int}
     */
    private static function getPropertySort(array $nodes): array
    {
        if (self::$propertyIndex === null) {
            self::$propertyIndex = array_flip(PropertyOrder::ORDER);
        }
        $index = self::$propertyIndex;

        // determine sort order based on the properties used
        $order = [];
        $count = 0;
        $q = $nodes;
        $seenTwSort = false;

        while ($q !== []) {
            $node = array_shift($q);
            if ($node instanceof Declaration) {
                // empty strings still count (`--tw-foo:;` is valid)
                if ($node->value === null) {
                    continue;
                }
                $count++;
                if ($seenTwSort) {
                    continue;
                }
                if ($node->property === '--tw-sort') {
                    if (isset($index[$node->value])) {
                        $order[$index[$node->value]] = true;
                        $seenTwSort = true;
                        continue;
                    }
                }
                if (isset($index[$node->property])) {
                    $order[$index[$node->property]] = true;
                }
            } elseif ($node instanceof StyleRule || $node instanceof AtRule) {
                foreach ($node->nodes as $child) {
                    $q[] = $child;
                }
            }
        }

        $keys = array_keys($order);
        sort($keys);
        return ['order' => array_map('intval', $keys), 'count' => $count];
    }
}
