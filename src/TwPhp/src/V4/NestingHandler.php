<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Ast\StyleRule;
use Hyva\TwPhp\V4\Utils\Segment;

/**
 * Port of `handleNesting` in `ast.ts` (Tailwind CSS 4.3): flattens nested rules and hoists at-rules itself, so the output
 * no longer relies on Lightning CSS for nesting.
 *
 * JavaScript array identity matters in the original (`nodes` is the list of the node that was just created, later pushes
 * must land in it): the current list is kept as a PHP reference into that node (`$this->nodes`), its owner in
 * `$this->owner`.
 */
final class NestingHandler
{
    // A set of at-rules that can be hoisted to the top without any repercussions. Typically at-rules that rely on the
    // environment, not parent information and contain other rules/declarations.
    private const HOISTABLE_AT_RULES = [
        '@container' => true, '@layer' => true, '@media' => true, '@page' => true, '@starting-style' => true,
        '@supports' => true, '@view-transition' => true,
    ];

    // At-rules that can be dropped if they don't contain any nodes.
    private const DROPPABLE_IF_EMPTY_AT_RULES = [
        '@container' => true, '@media' => true, '@page' => true, '@starting-style' => true, '@supports' => true,
        '@view-transition' => true,
    ];

    /** @var list<array{0:string,1:?array,2:?array}> [selector, src, dst] of the open rules */
    private $selectorStack = [];
    /** @var list<array{0:string,1:string,2:?array,3:?array}> [name, params, src, dst] of the open at-rules */
    private $atRuleStack = [];
    /** @var array<mixed>|null the list nodes are pushed to (a reference into its owner), null = start a new level */
    private $nodes = null;
    /** @var Node|null the node whose list `$this->nodes` is (null for a detached list) */
    private $owner = null;
    /** @var array<string,true> */
    private $seenDeclarationProperties = [];
    /** @var array<int,Node> owners of the lists in which declarations have to be deduped (by object id) */
    private $dedupeOwners = [];
    /** @var list<Node> */
    private $result = [];
    /** @var array<int,true> */
    private $skipExit = [];
    /** @var array<string,list<array<string,mixed>>> */
    private $parseCache = [];

    /**
     * @param list<Node> $ast
     * @return list<Node>
     */
    public static function handle(array $ast): array
    {
        $h = new self();
        $h->run($ast);

        return $h->result;
    }

    /** @param list<Node> $ast */
    private function run(array $ast): void
    {
        Walk::walk($ast, [
            'enter' => function ($node) {
                return $this->enter($node);
            },
            'exit' => function ($node) {
                $this->exit($node);

                return null;
            },
        ]);

        // Dedupe declarations that we've already seen before if they match the `property`, `value` and `important`
        // information.
        foreach ($this->dedupeOwners as $owner) {
            $seen = [];
            $nodes = &$owner->nodes;
            for ($i = count($nodes) - 1; $i >= 0; --$i) {
                $node = $nodes[$i];
                if (!($node instanceof Declaration)) {
                    continue;
                }

                $id = $node->property . "\0" . $node->value . "\0" . ($node->important ? 'true' : 'false');

                if (isset($seen[$id])) {
                    array_splice($nodes, $i, 1);
                } else {
                    $seen[$id] = true;
                }
            }
            unset($nodes);
        }
    }

    /** @return WalkAction|null */
    private function enter(Node $node)
    {
        if ($node instanceof StyleRule) {
            $this->clearNodes(); // Start a new level

            // First time we see a rule
            if ($this->selectorStack === []) {
                // A rule with a selector containing `&` should replace the `&` with `:scope` if there is no parent
                // rule.
                if (strpos($node->selector, '&') !== false) {
                    $ast = SelectorParser::parse($node->selector);
                    $changed = false;
                    self::replaceNestingWithScope($ast, $changed);

                    if ($changed) {
                        $this->selectorStack[] = [SelectorParser::toCss($ast), $node->src, $node->dst];
                    } else {
                        $this->selectorStack[] = [$node->selector, $node->src, $node->dst];
                    }
                }

                // No nesting markers, track as-is
                else {
                    $this->selectorStack[] = [$node->selector, $node->src, $node->dst];
                }
            }

            // Nested rule, ensure `&` is present in each selector. Then track the selector.
            else {
                // A rule with just `&` can be replaced by its children. Let's ignore this node and keep walking its
                // children.
                if ($node->selector === '&') {
                    $this->skipExit[spl_object_id($node)] = true;

                    return null;
                }

                $lastSelector = $this->selectorStack[count($this->selectorStack) - 1][0];
                $parts = [];
                foreach (Segment::segment($node->selector, ',') as $selector) {
                    $parts[] = $this->resolveNestedSelector($selector, $lastSelector);
                }
                $this->selectorStack[] = [implode(', ', $parts), $node->src, $node->dst];
            }

            // Once we hit a rule that has at least one declaration, then we can stop handling the nested selectors.
            //
            // This ensures that browser devtools can at least show _something_ for a given rule. This also means that we
            // can leverage CSS nesting which is better for gzip results due to increased repetition.
            foreach ($node->nodes as $child) {
                if ($child instanceof Declaration) {
                    // Emitting each child instead of the node itself because we do want to flatten the current node and
                    // its selector that is already pushed to the stack.
                    foreach ($node->nodes as $c) {
                        $this->emit($c);
                    }

                    return WalkAction::skip();
                }
            }

            return null;
        }

        if ($node instanceof AtRule) {
            $this->clearNodes(); // Start a new level

            // `@layer` is hoistable, but when it's empty then we have to make sure that we still emit it because this
            // might influence the layer order. We can't just get rid of it.
            if ($node->nodes === [] && !isset(self::DROPPABLE_IF_EMPTY_AT_RULES[$node->name])) {
                $this->emit($node);
                $this->skipExit[spl_object_id($node)] = true;

                return WalkAction::skip();
            }

            // Hoist at-rules
            if (isset(self::HOISTABLE_AT_RULES[$node->name])) {
                $this->atRuleStack[] = [$node->name, $node->params, $node->src, $node->dst];

                return null;
            }

            // If we can't hoist them, emit them immediately as-is
            $this->emit($node);
            $this->skipExit[spl_object_id($node)] = true;

            return WalkAction::skip();
        }

        // `declaration` and `comment` are emitted; `context` and `at-root` are not expected here
        if ($node instanceof Declaration || $node instanceof \Hyva\TwPhp\V4\Ast\Comment) {
            $this->emit($node);
        }

        return null;
    }

    private function exit(Node $node): void
    {
        $id = spl_object_id($node);
        if (isset($this->skipExit[$id])) {
            unset($this->skipExit[$id]);

            return;
        }

        if ($node instanceof StyleRule) {
            $this->clearNodes();
            array_pop($this->selectorStack);
        } elseif ($node instanceof AtRule) {
            $this->clearNodes();
            array_pop($this->atRuleStack);
        }
    }

    private function clearNodes(): void
    {
        // `$this->nodes` may be a reference into a node: unbind it first, assigning would write through
        unset($this->nodes);
        $this->nodes = null;
        $this->owner = null;
    }

    /** `walk(ast, node => { if (node.kind === 'selector' && node.value === '&') { changed = true; node.value = ':scope' } })` */
    private static function replaceNestingWithScope(array &$nodes, bool &$changed): void
    {
        foreach ($nodes as $i => $node) {
            if ($node['kind'] === 'selector' && $node['value'] === '&') {
                $changed = true;
                $nodes[$i]['value'] = ':scope';
            }
            if (isset($node['nodes']) && $node['nodes'] !== []) {
                self::replaceNestingWithScope($nodes[$i]['nodes'], $changed);
            }
        }
    }

    /** @return list<array<string,mixed>> */
    private function parsed(string $selector): array
    {
        return $this->parseCache[$selector] ?? ($this->parseCache[$selector] = SelectorParser::parse($selector));
    }

    private function isListSelector(string $selector): bool
    {
        $ast = $this->parsed($selector);

        return count($ast) === 1 && $ast[0]['kind'] === 'list';
    }

    /** Substitutes the parent selector for `&` in one comma separated part of a nested rule's selector. */
    private function resolveNestedSelector(string $selector, string $lastSelector): string
    {
        // Fast path: we know there isn't an `&` so we can prepend the parent selector immediately.
        if (strpos($selector, '&') === false) {
            return ($this->isListSelector($lastSelector) ? ':is(' . $lastSelector . ')' : $lastSelector) . ' ' . $selector;
        }

        // Slow path: we need to replace the `&` with the parent selector. A simple `replaceAll(…)` won't work because a
        // `&` could be escaped, or could be part of an attribute selector. Much safer to parse the selector and replace
        // the `&` that way.
        $ast = SelectorParser::parse($selector);
        $changed = false;
        $parentAst = $this->parsed($lastSelector);
        $this->substituteNesting($ast, null, null, 0, $lastSelector, $parentAst, $changed);

        if ($changed) {
            return SelectorParser::toCss($ast);
        }

        // It could be that `&` was not found as an actual selector, in that case we still have to prepend the parent
        // selector.
        return ($this->isListSelector($lastSelector) ? ':is(' . $lastSelector . ')' : $lastSelector) . ' ' . $selector;
    }

    /**
     * The `enter`/`exit` hooks of the selector walk in `handleNesting`, as a recursion. `$parentKind` is the kind of the
     * node whose children `$list` are (null: the root list), `$grandKind` the kind of that node's parent and
     * `$parentIndex` the position of the parent node in its own list.
     *
     * @param list<array<string,mixed>> $list
     * @param list<array<string,mixed>> $parentAst
     */
    private function substituteNesting(array &$list, ?string $parentKind, ?string $grandKind, int $parentIndex, string $lastSelector, array $parentAst, bool &$changed): void
    {
        $parentIsList = count($parentAst) === 1 && $parentAst[0]['kind'] === 'list';

        $i = 0;
        while ($i < count($list)) {
            // enter
            if ($list[$i]['kind'] === 'selector' && $list[$i]['value'] === '&') {
                $changed = true;

                // Safest option: use `is(…)` semantics when substituting `&` for the parent selector.
                $list[$i]['value'] = ':is(' . $lastSelector . ')';

                // Optimizations (we should always have a parent, so this shouldn't happen otherwise)
                if ($parentKind !== null && !$parentIsList) {
                    $this->optimizeNestingSubstitution($list, $i, $parentKind, $grandKind, $parentIndex, $lastSelector, $parentAst);
                }
            }

            // children
            if (isset($list[$i]['nodes']) && $list[$i]['nodes'] !== []) {
                $this->substituteNesting($list[$i]['nodes'], $list[$i]['kind'], $parentKind, $i, $lastSelector, $parentAst, $changed);
            }

            // exit: we can remove the universal selector `*` if it's part of a compound selector. E.g.: `*:hover` →
            // `:hover`, `*[attribute]` → `[attribute]`. Except when the `*` is a namespace, e.g.: `*|div`, because `*|div`
            // (any namespace) and `|div` (no namespace) have different meanings.
            if ($i === 0 && count($list) > 1 && $parentKind === 'compound' && SelectorParser::isUniversalSelector($list[$i])) {
                $next = $list[1];
                if (!($next['kind'] === 'selector' && $next['value'] !== '' && ord($next['value'][0]) === 0x7c)) {
                    array_splice($list, $i, 1);
                    continue;
                }
            }

            $i++;
        }
    }

    /**
     * @param list<array<string,mixed>> $list
     * @param list<array<string,mixed>> $parentAst
     */
    private function optimizeNestingSubstitution(array &$list, int $i, string $parentKind, ?string $grandKind, int $parentIndex, string $lastSelector, array $parentAst): void
    {
        $count = count($list);

        // 2. We know that `&` is standalone when it's inside of a complex selector. E.g. `[before] & [after]`
        if ($parentKind === 'complex') {
            // `& [after]`: `:is(…)` semantics are not required, because `:is(.a > .b) [after]` → `.a > .b [after]`
            if ($i === 0) {
                $list[$i]['value'] = $lastSelector;

                return;
            }

            // `[before] &` and `[before] & [after]`: `:is(…)` semantics are required if we're dealing with a complex
            // parent selector, otherwise the meaning of the selector could change.
            if ($parentAst[0]['kind'] === 'complex') {
                return; // Keep `:is(…)` semantics
            }

            $list[$i]['value'] = $lastSelector;

            return;
        }

        // 3. We know that `&` is attached to some other selector when it's inside of a compound selector. E.g.
        //    `[before]&[after]`
        if ($parentKind === 'compound') {
            if ($parentAst[0]['kind'] === 'complex') {
                // When our compound parent is part of a complex selector, and it's not the very first node, then we
                // can't safely get rid of the `:is(…)` if the last selector is a complex selector as well.
                if ($grandKind === 'complex' && $parentIndex !== 0) {
                    return; // Keep `:is(…)` semantics
                }
            }

            // `&*` and `&div` are invalid CSS so these should stay invalid. They should be written as `*&` and `div&`
            // instead.
            for ($j = $i + 1; $j < $count; $j++) {
                if (SelectorParser::isUniversalSelector($list[$j]) || SelectorParser::isTypeSelector($list[$j])) {
                    return; // Keep `:is(…)` semantics
                }
            }

            // `&[after]`: `:is(…)` semantics are not required
            if ($i === 0) {
                $list[$i]['value'] = $lastSelector;

                return;
            }

            // `[before]&` and `[before]&[after]`: `:is(…)` semantics are required for a complex parent selector, a
            // universal selector (because `*` needs to be first) and a type selector (because `div` needs to be first).
            if (
                $parentAst[0]['kind'] === 'complex'
                || SelectorParser::isUniversalSelector($parentAst[0])
                || SelectorParser::isTypeSelector($parentAst[0])
            ) {
                return; // Keep `:is(…)` semantics
            }

            $list[$i]['value'] = $lastSelector;

            return;
        }

        // 4. When the current node is a function argument (e.g. `:not(&)`), then we can drop the `:is(…)` entirely. The
        //    only exception is when the parent has multiple selectors, which is handled before.
        if ($parentKind === 'function') {
            $list[$i]['value'] = $lastSelector;
        }
    }

    /** `emit(node)` */
    private function emit(Node $node): void
    {
        // Existing nodes are available, emit into those nodes
        if ($this->nodes !== null) {
            // Optimization: track used declarations in the current node.
            if ($node instanceof Declaration) {
                if (isset($this->seenDeclarationProperties[$node->property])) {
                    if ($this->owner !== null) {
                        $this->dedupeOwners[spl_object_id($this->owner)] = $this->owner;
                    }
                } else {
                    $this->seenDeclarationProperties[$node->property] = true;
                }
            }

            $this->nodes[] = $node;

            return;
        }

        // Nothing available, setup a fresh node

        // There are no parent rules or at-rules available, which means that we can emit the node as-is.
        if ($this->selectorStack === [] && $this->atRuleStack === []) {
            $n = count($this->result);
            $lastNode = $n > 0 ? $this->result[$n - 1] : null;

            // Optimization: when the current and last node are the same, ignore the new node entirely otherwise we will
            // get unnecessary duplicate results.
            //
            // We only care about at-rules with no body because some of them (such as `@charset` or `@layer`) need to be
            // emitted. A normal rule that's empty doesn't need to be emitted. At-rules _with_ a body (such as
            // `@font-face` or `@keyframes`) can share the same prelude while containing different bodies, so they must
            // all be emitted.
            if (
                $lastNode instanceof AtRule
                && $node instanceof AtRule
                && $lastNode->nodes === []
                && $node->nodes === []
                && $lastNode->name === $node->name
                && $lastNode->params === $node->params
            ) {
                return;
            }

            $this->result[] = $node;

            return;
        }

        // Track the new "parent" nodes
        $fresh = [$node];
        $this->nodes = &$fresh;
        $this->owner = null;
        unset($fresh);

        // Clear out seen declarations from the previous work in progress nodes
        $this->seenDeclarationProperties = [];

        // Track new declaration
        if ($node instanceof Declaration) {
            $this->seenDeclarationProperties[$node->property] = true;
        }

        // Track the new root node that we build up to store in the final AST
        $root = null;

        $target = &$this->result;
        $atRuleOffset = 0;

        // Optimization: merge adjacent at-rules
        //
        // Figure out whether we can push our new node into a previous node that was already emitted. We have to make sure
        // that the order stays the same, so therefore we only ever have to look at the last node that was emitted.
        {
            $n = count($target);
            $lastNode = $n > 0 ? $target[$n - 1] : null;
            if ($lastNode instanceof AtRule) {
                for ($i = 0, $c = count($this->atRuleStack); $i < $c; $i++) {
                    $atRule = $this->atRuleStack[$i];
                    if (!($lastNode instanceof AtRule)) {
                        break;
                    }
                    if ($lastNode->name !== $atRule[0]) {
                        break;
                    }
                    if ($lastNode->params !== $atRule[1]) {
                        break;
                    }

                    $atRuleOffset++;
                    $holder = $lastNode;
                    unset($target);
                    $target = &$holder->nodes;
                    $n = count($target);
                    $lastNode = $n > 0 ? $target[$n - 1] : null;
                    unset($holder);
                }
            }
        }

        // Build up the rule
        if ($this->selectorStack !== []) {
            [$selector, $src, $dst] = $this->selectorStack[count($this->selectorStack) - 1];

            // Optimization: merge adjacent rules with the same selector
            //
            // Figure out whether we can push into an existing rule. If we have some at-rules that we have to keep into
            // account, then we definitely can't.
            if (count($this->atRuleStack) - $atRuleOffset <= 0) {
                $n = count($target);
                $lastNode = $n > 0 ? $target[$n - 1] : null;
                if ($lastNode instanceof StyleRule && $lastNode->selector === $selector) {
                    foreach ($this->nodes as $child) {
                        $lastNode->nodes[] = $child;
                    }

                    // Ensure that our current nodes points to the nodes of the `lastNode`, otherwise we will lose
                    // information.
                    unset($this->nodes);
                    $this->nodes = &$lastNode->nodes;
                    $this->owner = $lastNode;

                    // We appended a group that could contain declarations already in the existing rule, so let the final
                    // dedupe pass handle it once.
                    $this->dedupeOwners[spl_object_id($lastNode)] = $lastNode;

                    // We know that we don't have to handle any more at-rules, so we can bail early since we just merged
                    // the nodes with the same selector.
                    unset($target);

                    return;
                }
            }

            // Can't push into existing node, create a new node
            $root = new StyleRule($selector, $this->nodes);
            unset($this->nodes);
            $this->nodes = &$root->nodes;
            $this->owner = $root;
            if ($src !== null || $dst !== null) {
                $root->src = $src;
                $root->dst = $dst;
            }
        }

        // Wrap in at-rules, if we can push into an existing node then we can ignore `offset` amount of nodes since the
        // `root`/`nodes` will already point to a nested node.
        for ($i = count($this->atRuleStack) - 1; $i >= $atRuleOffset; --$i) {
            [$name, $params, $src, $dst] = $this->atRuleStack[$i];

            if ($root !== null) {
                $atRule = new AtRule($name, $params, [$root]);
            } else {
                // The innermost at-rule takes over the current list (same array in the TS)
                $atRule = new AtRule($name, $params, $this->nodes);
                unset($this->nodes);
                $this->nodes = &$atRule->nodes;
                $this->owner = $atRule;
            }
            $root = $atRule;
            if ($src !== null || $dst !== null) {
                $root->src = $src;
                $root->dst = $dst;
            }
        }

        // Track the root node in the AST
        if ($root !== null) {
            $target[] = $root;
        }

        // We didn't build up any new root, so we can move our node directly into the target. This can happen when we
        // emit a node that is not a declaration or a comment.
        else {
            foreach ($this->nodes as $child) {
                $target[] = $child;
            }
        }

        unset($target);
    }
}
