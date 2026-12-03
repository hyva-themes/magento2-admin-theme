<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Css;

/** Port of Tailwind's pseudoElements.js (movePseudos) and applyImportantSelector.js. */
final class Pseudo
{
    private const T = 'terminal';
    private const A = 'actionable';
    private const J = 'jumpable';

    /** @return array<string,list<string>> */
    private static function props(): array
    {
        static $p = null;
        return $p ??= [
            '::after' => [self::T, self::J], '::backdrop' => [self::T, self::J], '::before' => [self::T, self::J],
            '::cue' => [self::T], '::cue-region' => [self::T], '::first-letter' => [self::T, self::J],
            '::first-line' => [self::T, self::J], '::grammar-error' => [self::T], '::marker' => [self::T, self::J],
            '::part' => [self::T, self::A], '::placeholder' => [self::T, self::J], '::selection' => [self::T, self::J],
            '::slotted' => [self::T], '::spelling-error' => [self::T], '::target-text' => [self::T],
            '::file-selector-button' => [self::T, self::A],
            '::deep' => [self::A], '::v-deep' => [self::A], '::ng-deep' => [self::A],
            ':after' => [self::T, self::J], ':before' => [self::T, self::J], ':first-letter' => [self::T, self::J],
            ':first-line' => [self::T, self::J],
            ':where' => [], ':is' => [], ':has' => [],
        ];
    }

    /** @return list<string> */
    private static function propsFor(SelNode $n): array
    {
        return self::props()[$n->value] ?? [self::T, self::A];
    }

    private static function isPseudoElement(SelNode $n): bool
    {
        return strncmp($n->value, '::', 2) === 0 || isset(self::props()[$n->value]);
    }

    private static function isMovable(SelNode $n): bool
    {
        return self::isPseudoElement($n) && in_array(self::T, self::propsFor($n), true);
    }

    private static function isAttachable(SelNode $n, SelNode $pseudo): bool
    {
        if ($n->type !== 'pseudo' || self::isPseudoElement($n)) {
            return false;
        }
        return in_array(self::A, self::propsFor($pseudo), true);
    }

    /**
     * Moves terminal pseudo-elements (with their attached pseudo-classes) to the end of the selector.
     */
    public static function move(SelSelector $sel): SelSelector
    {
        [$pseudos] = self::movable($sel);
        foreach ($pseudos as [$owner, $pseudo]) {
            foreach ($owner->nodes as $i => $n) {
                if ($n === $pseudo) {
                    array_splice($owner->nodes, $i, 1);
                    break;
                }
            }
        }
        foreach ($pseudos as [, $pseudo]) {
            $sel->nodes[] = $pseudo;
        }
        return $sel;
    }

    /**
     * @return array{0:list<array{0:SelSelector,1:SelNode,2:?SelNode}>,1:?SelNode}
     */
    private static function movable(SelSelector $sel): array
    {
        $buffer = [];
        $last = null;
        foreach ($sel->nodes as $node) {
            if ($node->type === 'comb') {
                $buffer = array_values(array_filter($buffer, static fn($b) => in_array(self::J, self::propsFor($b[1]), true)));
                $last = null;
            } elseif ($node->type === 'pseudo') {
                if (self::isMovable($node)) {
                    $last = $node;
                    $buffer[] = [$sel, $node, null];
                } elseif ($last !== null && self::isAttachable($node, $last)) {
                    $buffer[] = [$sel, $node, $last];
                } else {
                    $last = null;
                }
                foreach ($node->args ?? [] as $sub) {
                    [$movable, $lastInSub] = self::movable($sub);
                    $last = $lastInSub ?? $last;
                    foreach ($movable as $m) {
                        $buffer[] = $m;
                    }
                }
            }
        }
        return [$buffer, $last];
    }

    /** Port of applyImportantSelector(): `#app .a` => `#app :is(.a b)` when there is a top-level combinator. */
    public static function applyImportant(string $selector, string $important): string
    {
        $list = Selector::parse($selector);
        foreach ($list as $sel) {
            $wrap = false;
            foreach ($sel->nodes as $n) {
                if ($n->type === 'comb') {
                    $wrap = true;
                    break;
                }
            }
            if ($wrap) {
                $inner = clone $sel;
                $inner->before = '';
                $inner->after = '';
                $pseudo = new SelNode('pseudo', ':is', ':is');
                $pseudo->args = [$inner];
                $sel->nodes = [$pseudo];
            }
            self::move($sel);
        }
        return $important . ' ' . Selector::stringify($list);
    }
}
