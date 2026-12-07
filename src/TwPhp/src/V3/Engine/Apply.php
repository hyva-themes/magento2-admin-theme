<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Engine;

use InvalidArgumentException;
use Hyva\TwPhp\CompileException;
use Hyva\TwPhp\V3\Config;
use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\Css\Decl;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\V3\Css\Pseudo;
use Hyva\TwPhp\Css\Rule;
use Hyva\TwPhp\V3\Css\SelNode;
use Hyva\TwPhp\V3\Css\Selector;
use Hyva\TwPhp\V3\Css\SelSelector;
use Hyva\TwPhp\Util\V8Sort;

/**
 * Port of Tailwind's expandApplyAtRules: `@apply` is replaced by copies of the applied rules (user CSS or
 * utilities/components), rewritten to the selector of the rule that contains the `@apply`.
 */
final class Apply
{
    /** Position of the user's own CSS between the utilities and the variants layer (like Tailwind's offsets). */
    private const USER_LAYER = 2.5;

    private Generator $gen;
    private Config $cfg;
    /** @var list<Node> */
    private array $root = [];
    /** @var array<string,list<array{sort:array,node:Node,important?:bool}>>|null */
    private ?array $local = null;
    private int $userOrder = 0;
    /** @var array<string,list<array{sort:array,node:Node,important?:bool}>> */
    private array $generatedCache = [];

    public function __construct(Generator $gen, Config $cfg)
    {
        $this->gen = $gen;
        $this->cfg = $cfg;
    }

    /**
     * @param list<Node> $root the whole stylesheet
     * @return list<Node>
     */
    public function process(array $root): array
    {
        if (!self::hasApply($root)) {
            return $root;
        }
        $root = self::partition($root);
        $this->root = $root;
        $depth = 0;
        while (self::hasApply($root)) {
            if ($depth++ > $this->cfg->limits->maxNesting) {
                throw new CompileException('Too many nested @apply expansions (circular dependency?).');
            }
            $root = $this->expandList($root);
        }
        return $root;
    }

    /**
     * Port of partitionApplyAtRules: a rule mixing `@apply` with other nodes is split into one rule per group, so the
     * applied rules keep their position relative to the declarations around them.
     *
     * @param list<Node> $nodes
     * @return list<Node>
     */
    public static function partition(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $n) {
            if ($n instanceof Rule) {
                $groups = [];
                $last = [];
                foreach ($n->nodes as $c) {
                    if ($c instanceof AtRule && $c->name === 'apply' && $c->nodes === null) {
                        if ($last !== []) {
                            $groups[] = $last;
                            $last = [];
                        }
                        $groups[] = [$c];
                    } else {
                        $last[] = $c;
                    }
                }
                if ($last !== []) {
                    $groups[] = $last;
                }
                if (count($groups) > 1) {
                    foreach ($groups as $g) {
                        $copy = new Rule($n->selector, self::partition($g));
                        $copy->twLayer = $n->twLayer;
                        $out[] = $copy;
                    }
                    continue;
                }
                $n->nodes = self::partition($n->nodes);
            } elseif ($n instanceof AtRule && $n->nodes !== null) {
                $n->nodes = self::partition($n->nodes);
            }
            $out[] = $n;
        }
        return $out;
    }

    /** @param list<Node> $nodes */
    private static function hasApply(array $nodes): bool
    {
        foreach ($nodes as $n) {
            if ($n instanceof AtRule) {
                if ($n->name === 'apply' && $n->nodes === null) {
                    return true;
                }
                if ($n->nodes !== null && self::hasApply($n->nodes)) {
                    return true;
                }
            } elseif ($n instanceof Rule && self::hasApply($n->nodes)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<Node> $list
     * @return list<Node>
     */
    private function expandList(array $list): array
    {
        $out = [];
        foreach ($list as $node) {
            if ($node instanceof Rule) {
                $applies = [];
                $rest = [];
                foreach ($node->nodes as $c) {
                    if ($c instanceof AtRule && $c->name === 'apply' && $c->nodes === null) {
                        $applies[] = $c;
                    } else {
                        $rest[] = $c;
                    }
                }
                if ($applies === []) {
                    $node->nodes = $this->expandList($node->nodes);
                    $out[] = $node;
                    continue;
                }
                $siblings = $this->expandRule($node, $applies);
                $node->nodes = $this->expandList($rest);
                if ($node->nodes !== []) {
                    $out[] = $node;
                }
                foreach ($siblings as $s) {
                    $out[] = $s;
                }
                continue;
            }
            if ($node instanceof AtRule && $node->nodes !== null) {
                foreach ($node->nodes as $c) {
                    if ($c instanceof AtRule && $c->name === 'apply' && $c->nodes === null) {
                        [$cands] = self::candidates($c->params);
                        if ($node->name === 'screen') {
                            throw new CompileException('@apply is not supported within nested at-rules like @screen. We suggest you write this as @apply '
                                . implode(' ', array_map(static fn($x) => $node->params . ':' . $x, $cands)) . ' instead.');
                        }
                        throw new CompileException("@apply is not supported within nested at-rules like @{$node->name}. You can fix this by un-nesting @{$node->name}.");
                    }
                }
                $node->nodes = $this->expandList($node->nodes);
            }
            $out[] = $node;
        }
        return $out;
    }

    /** @return array{0:list<string>,1:bool} */
    private static function candidates(string $params): array
    {
        $c = preg_split('/[\s\t\n]+/', $params);
        if ($c !== [] && end($c) === '!important') {
            array_pop($c);
            return [$c, true];
        }
        return [$c, false];
    }

    /**
     * @param list<AtRule> $applies
     * @return list<Node> rules to insert after the parent, in output order
     */
    private function expandRule(Rule $parent, array $applies): array
    {
        $prefix = $this->gen->prefix();
        $sep = $this->cfg->separator;
        $collected = [];
        foreach ($applies as $apply) {
            [$cands, $important] = self::candidates($apply->params);
            foreach ($cands as $cand) {
                if ($cand === $prefix . 'group' || $cand === $prefix . 'peer') {
                    throw new CompileException("@apply should not be used with the '$cand' utility");
                }
                $rules = $this->rulesFor($cand);
                if ($rules === []) {
                    throw new CompileException("The `$cand` class does not exist. If `$cand` is a custom class, make sure it is defined within a `@layer` directive.");
                }
                foreach ($rules as $r) {
                    if ($r['node'] instanceof Rule && self::hasNestedRule($r['node'])) {
                        throw new CompileException("The `$cand` class cannot be used with `@apply` because `@apply` does not currently support nested CSS.\nRewrite the selector without nesting or configure the `tailwindcss/nesting` plugin:\nhttps://tailwindcss.com/docs/using-with-preprocessors#nesting");
                    }
                }
                $collected[] = [$cand, $important, $rules];
            }
        }

        $importantSelector = is_string($this->cfg->important) ? $this->cfg->important : null;
        $isGenerated = $parent->twLayer !== null;
        $parentClasses = self::extractClasses($parent)['classes'];
        $siblings = [];
        foreach ($collected as [$cand, $important, $rules]) {
            $potential = array_merge([$cand], self::baseCandidates([$cand], $sep));
            foreach ($rules as $r) {
                $node = $r['node'];
                $nodeInfo = self::extractClasses($node);
                $nodeClasses = [];
                foreach ($nodeInfo['groups'] as $group) {
                    if (array_intersect($group, $potential) !== []) {
                        foreach ($group as $g) {
                            $nodeClasses[] = $g;
                        }
                    }
                }
                $nodeClasses = array_merge($nodeClasses, self::baseCandidates($nodeClasses, $sep));
                if (array_intersect($parentClasses, $nodeClasses) !== []) {
                    throw new CompileException("You cannot `@apply` the `$cand` utility here because it creates a circular dependency.");
                }

                $clone = clone $node;
                if (!($clone instanceof AtRule && $clone->name === 'keyframes')) {
                    if (!$this->rewrite($clone, $parent, $cand, $important || !empty($r['important']), $importantSelector, $isGenerated)) {
                        continue;
                    }
                }
                $siblings[] = [$r['sort'], $clone, count($siblings)];
            }
        }
        foreach ($siblings as $i => $sib) {
            $siblings[$i][0][2] = $this->gen->remapVariantKey($sib[0][2]);
        }
        usort($siblings, static fn($a, $b) => self::compareSort($a[0], $b[0]) ?: $a[2] <=> $b[2]);
        return array_map(static fn($s) => $s[1], $siblings);
    }

    /**
     * Rewrites the rules inside $node (a clone) so that the applied class becomes the parent's selector.
     *
     * @return bool false when the node is a rule that doesn't contain the applied class
     */
    private function rewrite(Node $node, Rule $parent, string $cand, bool $important, ?string $importantSelector, bool $isGenerated): bool
    {
        if ($node instanceof AtRule) {
            if ($node->nodes === null) {
                return true;
            }
            $kids = [];
            foreach ($node->nodes as $c) {
                if ($this->rewrite($c, $parent, $cand, $important, $importantSelector, $isGenerated)) {
                    $kids[] = $c;
                }
            }
            // an emptied at-rule stays, like in PostCSS (`@keyframes spin {}` inside the `@media` of `md:animate-spin`)
            $node->keepEmpty = $node->keepEmpty || ($kids === [] && $node->nodes !== []);
            $node->nodes = $kids;
            return true;
        }
        if (!$node instanceof Rule) {
            return true;
        }
        if (!in_array($cand, self::extractClasses($node)['classes'], true)) {
            return false;
        }
        $parentSelector = $parent->selector;
        if ($isGenerated && $importantSelector !== null && strpos($parentSelector, $importantSelector) === 0) {
            $parentSelector = (string) substr($parentSelector, strlen($importantSelector));
        }
        if ($parentSelector === '') {
            $parentSelector = $parent->selector;
        }
        $node->selector = self::replaceSelector($parentSelector, $node->selector, $cand);
        if ($importantSelector !== null && $parentSelector !== $parent->selector) {
            $node->selector = Pseudo::applyImportant($node->selector, $importantSelector);
        }
        self::setImportant($node, $important);
        try {
            $list = Selector::parse($node->selector);
            foreach ($list as $sel) {
                Pseudo::move($sel);
            }
            $node->selector = Selector::stringify($list);
        } catch (InvalidArgumentException $e) {
            // keep the selector as is
        }
        return true;
    }

    private static function setImportant(Node $n, bool $important): void
    {
        if ($n instanceof Decl) {
            $n->important = $important;
        } elseif ($n instanceof Rule) {
            foreach ($n->nodes as $c) {
                self::setImportant($c, $important);
            }
        } elseif ($n instanceof AtRule && $n->nodes !== null) {
            foreach ($n->nodes as $c) {
                self::setImportant($c, $important);
            }
        }
    }

    private static function hasNestedRule(Rule $r): bool
    {
        foreach ($r->nodes as $c) {
            if ($c instanceof Rule || ($c instanceof AtRule && self::containsRule($c))) {
                return true;
            }
        }
        return false;
    }

    private static function containsRule(AtRule $a): bool
    {
        foreach ($a->nodes ?? [] as $c) {
            if ($c instanceof Rule || ($c instanceof AtRule && self::containsRule($c))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Port of replaceSelector(): every selector of the parent replaces the applied class in a copy of each
     * utility selector.
     */
    public static function replaceSelector(string $selector, string $utilitySelectors, string $candidate): string
    {
        try {
            $selectorList = Selector::parse($selector);
            $utilityList = Selector::parse($utilitySelectors);
        } catch (InvalidArgumentException $e) {
            return $selector;
        }
        $result = [];
        foreach ($selectorList as $sel) {
            $replaced = [];
            foreach ($utilityList as $us) {
                $us = clone $us;
                $has = false;
                Selector::walkClasses([$us], static function (SelNode $node, SelSelector $parent, int $idx) use ($candidate, $sel, &$has, &$replaced, $us): void {
                    if ($node->value !== $candidate || $has) {
                        return;
                    }
                    $new = array_map(static fn(SelNode $n) => clone $n, $sel->nodes);
                    // like postcss-selector-parser, the whitespace around a selector travels with its first/last node
                    if ($new !== [] && ($sel->before !== '' || $sel->after !== '')) {
                        $new[0]->raw = $sel->before . $new[0]->raw;
                        $new[count($new) - 1]->raw .= $sel->after;
                    }
                    array_splice($parent->nodes, $idx, 1, $new);
                    $replaced[spl_object_id($us)] = $us;
                    $has = true;
                });
            }
            foreach ($replaced as $us) {
                self::sortGroups($us);
                $result[] = $us;
            }
        }
        return Selector::stringify($result);
    }

    /** Sorts tags before classes (per compound), like Tailwind. */
    private static function sortGroups(SelSelector $sel): void
    {
        $groups = [[]];
        foreach ($sel->nodes as $n) {
            if ($n->type === 'comb') {
                $groups[] = $n;
                $groups[] = [];
            } else {
                $groups[count($groups) - 1][] = $n;
            }
        }
        $cmp = static function (SelNode $a, SelNode $b): int {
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
            return 0;
        };
        $nodes = [];
        foreach ($groups as $g) {
            if (is_array($g)) {
                foreach (V8Sort::sort($g, $cmp) as $n) {
                    $nodes[] = $n;
                }
            } else {
                $nodes[] = $g;
            }
        }
        $sel->nodes = $nodes;
    }

    // ------------------------------------------------------------------ class extraction

    /**
     * @return array{classes:list<string>,groups:list<list<string>>}
     */
    private static function extractClasses(Node $node): array
    {
        $groups = [];
        $walk = static function (Node $n) use (&$walk, &$groups): void {
            if ($n instanceof Rule) {
                try {
                    $list = Selector::parse($n->selector);
                } catch (InvalidArgumentException $e) {
                    $list = [];
                }
                Selector::walkClasses($list, static function (SelNode $c, SelSelector $parent) use (&$groups): void {
                    $key = $parent->toString();
                    if (!isset($groups[$key]) || !in_array($c->value, $groups[$key], true)) {
                        $groups[$key][] = $c->value;
                    }
                });
                foreach ($n->nodes as $k) {
                    $walk($k);
                }
            } elseif ($n instanceof AtRule && $n->nodes !== null) {
                foreach ($n->nodes as $k) {
                    $walk($k);
                }
            }
        };
        $walk($node);
        $flat = [];
        foreach ($groups as $g) {
            foreach ($g as $c) {
                $flat[] = $c;
            }
        }
        return ['classes' => $flat, 'groups' => array_values($groups)];
    }

    /**
     * @param list<string> $candidates
     * @return list<string>
     */
    private static function baseCandidates(array $candidates, string $separator): array
    {
        $out = [];
        foreach ($candidates as $c) {
            $parts = explode($separator, $c);
            $out[(string)end($parts)] = true;
        }
        return array_map('strval', array_keys($out));
    }

    // ------------------------------------------------------------------ rule lookup

    /**
     * @return list<array{sort:array,node:Node,important?:bool}>
     */
    private function rulesFor(string $cand): array
    {
        return array_merge($this->local()[$cand] ?? [], $this->generated($cand));
    }

    /** @return list<array{sort:array,node:Node,important?:bool}> */
    private function generated(string $cand): array
    {
        if (isset($this->generatedCache[$cand])) {
            return $this->generatedCache[$cand];
        }
        $out = [];
        $parts = \Hyva\TwPhp\Util\Str::splitTop($cand, $this->cfg->separator);
        $bang = substr((string)end($parts), 0, 1) === '!';
        foreach ($this->gen->generate($cand, true, false) as $gr) {
            foreach ($gr->nodes as $n) {
                $out[] = ['sort' => [(float)$gr->layer, (float)$gr->parentLayer, $gr->variantKey, $gr->order, $gr->property ?? ''], 'node' => $n, 'important' => $bang];
            }
        }
        return $this->generatedCache[$cand] = $out;
    }

    /**
     * The user's own CSS (not generated by Tailwind), indexed by class name.
     *
     * @return array<string,list<array{sort:array,node:Node,important?:bool}>>
     */
    private function local(): array
    {
        if ($this->local !== null) {
            return $this->local;
        }
        $this->local = [];
        foreach ($this->root as $top) {
            if ($top->twLayer === null) {
                $this->collectLocal($top, []);
            }
        }
        return $this->local;
    }

    /** @param list<Node> $ancestors */
    private function collectLocal(Node $n, array $ancestors): void
    {
        if ($n instanceof Rule) {
            $container = clone $n;
            foreach (array_reverse($ancestors) as $a) {
                $shallow = $a instanceof Rule ? new Rule($a->selector) : new AtRule($a->name, $a->params, []);
                $shallow->nodes = [$container];
                $container = $shallow;
            }
            $sort = [self::USER_LAYER, self::USER_LAYER, [], $this->userOrder++, ''];
            foreach (self::extractClasses($n)['classes'] as $cls) {
                $this->local[$cls][] = ['sort' => $sort, 'node' => $container];
            }
            foreach ($n->nodes as $c) {
                $this->collectLocal($c, array_merge($ancestors, [$n]));
            }
        } elseif ($n instanceof AtRule && $n->nodes !== null) {
            foreach ($n->nodes as $c) {
                $this->collectLocal($c, array_merge($ancestors, [$n]));
            }
        }
    }

    private static function compareSort(array $a, array $b): int
    {
        return $a[0] <=> $b[0]
            ?: $a[1] <=> $b[1]
            ?: Variant::compare($a[2], $b[2])
            ?: $a[3] <=> $b[3]
            ?: strcmp($a[4], $b[4]);
    }
}
