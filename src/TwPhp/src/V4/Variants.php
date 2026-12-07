<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\Node;

/**
 * Port of the `Variants` class in variants.ts (registry + ordering). The registrations themselves (`createVariants`)
 * live in {@see CreateVariants}.
 *
 * apply functions receive `(Node $rule, Variant $variant)` and return `false` where the TS returns `null`
 * ("this variant cannot be applied"); any other return value means success.
 */
final class Variants
{
    public const IS_VALID_VARIANT_NAME = '/^@?[a-z0-9][a-zA-Z0-9_-]*(?<![_-])$/';

    /** @var array<int,callable> order => compare(Variant $a, Variant $z): int */
    public $compareFns = [];
    /** @var array<string,VariantInfo> */
    public $variants = [];
    /** @var array<string,callable> */
    private $completions = [];
    /** @var int|null */
    private $groupOrder = null;
    /** @var int */
    private $lastOrder = 0;

    /** @param array{compounds?:int,order?:int} $options */
    public function static(string $name, callable $applyFn, array $options = []): void
    {
        $this->set($name, 'static', $applyFn, Compounds::NEVER, $options['compounds'] ?? Compounds::STYLE_RULES, $options['order'] ?? null);
    }

    /** @param list<Node> $ast */
    public function fromAst(string $name, array $ast, DesignSystem $designSystem): void
    {
        $selectors = [];
        $usesAtVariant = false;
        Walk::walk($ast, static function ($node) use (&$selectors, &$usesAtVariant) {
            if ($node->kind() === 'rule') {
                $selectors[] = $node->selector;
            } elseif ($node->kind() === 'at-rule' && $node->name === '@variant') {
                $usesAtVariant = true;
            } elseif ($node->kind() === 'at-rule' && $node->name !== '@slot') {
                $selectors[] = $node->name . ' ' . $node->params;
            }
            return null;
        });

        $this->static(
            $name,
            static function ($r) use ($ast, $usesAtVariant, $designSystem) {
                $body = array_map(static function (Node $n): Node {
                    return clone $n;
                }, $ast);
                if ($usesAtVariant) {
                    CreateVariants::substituteAtVariant($body, $designSystem);
                }
                CreateVariants::substituteAtSlot($body, $r->nodes);
                $r->nodes = $body;
            },
            ['compounds' => self::compoundsForSelectors($selectors)]
        );
    }

    /** @param array{compounds?:int,order?:int} $options */
    public function functional(string $name, callable $applyFn, array $options = []): void
    {
        $this->set($name, 'functional', $applyFn, Compounds::NEVER, $options['compounds'] ?? Compounds::STYLE_RULES, $options['order'] ?? null);
    }

    /** @param array{compounds?:int,order?:int} $options */
    public function compound(string $name, int $compoundsWith, callable $applyFn, array $options = []): void
    {
        $this->set($name, 'compound', $applyFn, $compoundsWith, $options['compounds'] ?? Compounds::STYLE_RULES, $options['order'] ?? null);
    }

    public function group(callable $fn, ?callable $compareFn = null): void
    {
        $this->groupOrder = $this->nextOrder();
        if ($compareFn !== null) {
            $this->compareFns[$this->groupOrder] = $compareFn;
        }
        $fn();
        $this->groupOrder = null;
    }

    public function has(string $name): bool
    {
        return isset($this->variants[$name]);
    }

    public function get(string $name): ?VariantInfo
    {
        return $this->variants[$name] ?? null;
    }

    public function kind(string $name): ?string
    {
        return isset($this->variants[$name]) ? $this->variants[$name]->kind : null;
    }

    /** @param string|Variant $child */
    public function compoundsWith(string $parent, $child): bool
    {
        $parentInfo = $this->variants[$parent] ?? null;
        if (is_string($child)) {
            $childCompounds = isset($this->variants[$child]) ? $this->variants[$child]->compounds : null;
        } elseif ($child->kind === 'arbitrary') {
            // not strictly necessary, but lets candidate parsing bail quickly
            $childCompounds = self::compoundsForSelectors([$child->selector]);
        } else {
            $childCompounds = isset($this->variants[$child->root]) ? $this->variants[$child->root]->compounds : null;
        }

        // one of the variants doesn't exist
        if ($parentInfo === null || $childCompounds === null) {
            return false;
        }
        // the parent variant is not a compound variant
        if ($parentInfo->kind !== 'compound') {
            return false;
        }
        // the child can never compound
        if ($childCompounds === Compounds::NEVER) {
            return false;
        }
        if ($parentInfo->compoundsWith === Compounds::NEVER) {
            return false;
        }
        // any rule `child` may generate must be supported by `parent`
        if (($parentInfo->compoundsWith & $childCompounds) === 0) {
            return false;
        }
        return true;
    }

    public function suggest(string $name, callable $suggestions): void
    {
        $this->completions[$name] = $suggestions;
    }

    /** @return list<string> */
    public function getCompletions(string $name): array
    {
        return isset($this->completions[$name]) ? ($this->completions[$name])() : [];
    }

    public function compare(?Variant $a, ?Variant $z): int
    {
        if ($a === $z) {
            return 0;
        }
        if ($a === null) {
            return -1;
        }
        if ($z === null) {
            return 1;
        }

        if ($a->kind === 'arbitrary' && $z->kind === 'arbitrary') {
            // the selectors are unique (a list of de-duped variants is sorted)
            return strcmp((string) $a->selector, (string) $z->selector) < 0 ? -1 : 1;
        } elseif ($a->kind === 'arbitrary') {
            return 1;
        } elseif ($z->kind === 'arbitrary') {
            return -1;
        }

        $aOrder = $this->variants[$a->root]->order;
        $zOrder = $this->variants[$z->root]->order;

        $orderedByVariant = $aOrder - $zOrder;
        if ($orderedByVariant !== 0) {
            return $orderedByVariant;
        }

        if ($a->kind === 'compound' && $z->kind === 'compound') {
            $order = $this->compare($a->variant, $z->variant);
            if ($order !== 0) {
                return $order;
            }
            if ($a->modifier !== null && $z->modifier !== null) {
                return strcmp($a->modifier->value, $z->modifier->value) < 0 ? -1 : 1;
            } elseif ($a->modifier !== null) {
                return 1;
            } elseif ($z->modifier !== null) {
                return -1;
            }
            return 0;
        }

        if (isset($this->compareFns[$aOrder])) {
            return ($this->compareFns[$aOrder])($a, $z);
        }

        if ($a->root !== $z->root) {
            return strcmp((string) $a->root, (string) $z->root) < 0 ? -1 : 1;
        }

        $aValue = $a->value;
        $zValue = $z->value;

        // a functional variant without a value parses but produces no CSS
        if ($aValue === null) {
            return -1;
        }
        if ($zValue === null) {
            return 1;
        }

        // variants with arbitrary values come after named ones
        if ($aValue->kind === 'arbitrary' && $zValue->kind !== 'arbitrary') {
            return 1;
        }
        if ($aValue->kind !== 'arbitrary' && $zValue->kind === 'arbitrary') {
            return -1;
        }

        return strcmp($aValue->value, $zValue->value) < 0 ? -1 : 1;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_map('strval', array_keys($this->variants));
    }

    /** @return array<string,VariantInfo> */
    public function entries(): array
    {
        return $this->variants;
    }

    private function set(string $name, string $kind, callable $applyFn, int $compoundsWith, int $compounds, ?int $order): void
    {
        $existing = $this->variants[$name] ?? null;
        if ($existing !== null) {
            $existing->kind = $kind;
            $existing->applyFn = $applyFn;
            $existing->compounds = $compounds;
            return;
        }
        if ($order === null) {
            $this->lastOrder = $this->nextOrder();
            $order = $this->lastOrder;
        }
        $this->variants[$name] = new VariantInfo($kind, $order, $applyFn, $compoundsWith, $compounds);
    }

    private function nextOrder(): int
    {
        return $this->groupOrder ?? $this->lastOrder + 1;
    }

    /** @param list<string> $selectors */
    public static function compoundsForSelectors(array $selectors): int
    {
        $compounds = Compounds::NEVER;
        foreach ($selectors as $sel) {
            if ($sel !== '' && $sel[0] === '@') {
                // non-conditional at-rules are present: can't compound
                if (strncmp($sel, '@media', 6) !== 0 && strncmp($sel, '@supports', 9) !== 0 && strncmp($sel, '@container', 10) !== 0) {
                    return Compounds::NEVER;
                }
                $compounds |= Compounds::AT_RULES;
                continue;
            }
            // pseudo-elements are present: can't compound
            if (strpos($sel, '::') !== false) {
                return Compounds::NEVER;
            }
            $compounds |= Compounds::STYLE_RULES;
        }
        return $compounds;
    }
}
