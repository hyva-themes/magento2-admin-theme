<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Engine;

use Hyva\TwPhp\Css\Node;

final class GenRule
{
    public int $layer;
    public int $parentLayer;
    /**
     * @var list<float>
     */
    public array $variantKey;
    public int $order;
    public string $candidate;
    /**
     * @var list<Node>
     */
    public array $nodes;
    /**
     * @var list<string>
     */
    public array $groups = [];
    public ?string $property = null;
    /** Identifies the registered rule this was generated from when its selector list is untouched (Tailwind emits such a rule once). */
    public ?string $sourceId = null;
    /** Index of the alternative produced by a variant function returning several formats (ties are broken by it). */
    public int $parallelIndex = 0;
    /** @var list<array{id:string,order:float,value:mixed,modifier:?string,sort:\Closure}> sort functions of the variants used, leftmost first */
    public array $sortOptions = [];
    /**
     * @param list<float> $variantKey variant orders, sorted descending
     * @param list<Node> $nodes
     * @param list<string> $groups default-variable groups this rule needs
     */
    public function __construct(int $layer, int $parentLayer, array $variantKey, int $order, string $candidate, array $nodes, array $groups = [], ?string $property = null)
    {
        $this->layer = $layer;
        $this->parentLayer = $parentLayer;
        $this->variantKey = $variantKey;
        $this->order = $order;
        $this->candidate = $candidate;
        $this->nodes = $nodes;
        $this->groups = $groups;
        $this->property = $property;
    }

    /** Sort offsets only (stable for ties): what Tailwind uses to order the rules of an `@apply`. */
    /** Port of the "sort based on the sorting function" step of Tailwind's Offsets::compare. */
    private static function compareSortOptions(self $a, self $b): int
    {
        foreach ($a->sortOptions as $ao) {
            foreach ($b->sortOptions as $bo) {
                if ($ao['id'] !== $bo['id']) {
                    continue;
                }
                $max = max($ao['order'], $bo['order']);
                // the variants registered after this one must be the same in both rules
                $afterA = array_values(array_filter($a->variantKey, static fn($k) => $k > $max));
                $afterB = array_values(array_filter($b->variantKey, static fn($k) => $k > $max));
                if ($afterA !== $afterB) {
                    continue;
                }
                $r = (int)($ao['sort'])(['value' => $ao['value'], 'modifier' => $ao['modifier']], ['value' => $bo['value'], 'modifier' => $bo['modifier']]);
                if ($r !== 0) {
                    return $r;
                }
            }
        }
        return 0;
    }

    public static function compare(self $a, self $b): int
    {
        return $a->layer <=> $b->layer
            ?: $a->parentLayer <=> $b->parentLayer
            ?: self::compareSortOptions($a, $b)
            ?: Variant::compare($a->variantKey, $b->variantKey)
            ?: $a->parallelIndex <=> $b->parallelIndex
            ?: $a->order <=> $b->order
            ?: strcmp($a->property ?? '', $b->property ?? '')
            ?: strcmp($a->candidate, $b->candidate);
    }

    /**
     * Sorts rules like usort(..., compare) but with precomputed string keys (several times faster on big builds).
     *
     * @param list<GenRule> $rules
     */
    public static function sortAll(array &$rules): void
    {
        if (count($rules) < 2) {
            return;
        }
        $keys = [];
        foreach ($rules as $r) {
            if ($r->sortOptions !== []) {
                usort($rules, [self::class, 'compare']); // pairwise comparators (JavaScript variant sorts)
                return;
            }
            $k = chr(65 + $r->layer) . chr(65 + $r->parentLayer);
            foreach ($r->variantKey as $vk) {
                $k .= sprintf('%016.7f', $vk);
            }
            $keys[] = $k . "\0" . sprintf('%02d%011d', $r->parallelIndex, $r->order) . ($r->property ?? '') . "\0" . $r->candidate;
        }
        array_multisort($keys, SORT_STRING, $rules);
    }
}
