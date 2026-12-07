<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\Util\V8Sort;
use Hyva\TwPhp\V4\Utils\Compare;

/**
 * Port of intellisense.ts (`getClassList`, `getVariants`; `canonicalizeCandidates` lives in {@see CanonicalizeCandidates}).
 */
final class Intellisense
{
    /**
     * Class list entries are `[name, ['modifiers' => list<string>]]`.
     *
     * @return list<array{0:string,1:array{modifiers:list<string>}}>
     */
    public static function getClassList(DesignSystem $design): array
    {
        /** @var array<string,array{name:string,utility:string,fraction:bool,modifiers:list<string>}> $items insertion ordered (JS Map) */
        $items = [];
        $get = static function (string $utility) use (&$items): array {
            if (!isset($items[$utility])) {
                $items[$utility] = ['name' => $utility, 'utility' => $utility, 'fraction' => false, 'modifiers' => []];
            }
            return $items[$utility];
        };

        // Static utilities only work as-is
        foreach ($design->utilities->keys('static') as $utility) {
            $completions = $design->utilities->getCompletions($utility);
            if (count($completions) === 0) {
                continue;
            }

            $item = $get($utility);
            $item['fraction'] = false;
            $item['modifiers'] = [];
            $items[$utility] = $item;
        }

        // Functional utilities have their own list of completions
        foreach ($design->utilities->keys('functional') as $utility) {
            $completions = $design->utilities->getCompletions($utility);

            foreach ($completions as $group) {
                foreach ($group['values'] as $value) {
                    $fraction = $value !== null && preg_match('/^\d+\/\d+$/D', (string) $value) === 1;

                    $name = $value === null ? $utility : "{$utility}-{$value}";

                    $item = $get($name);
                    $item['utility'] = $utility;
                    $item['fraction'] = $item['fraction'] || $fraction;
                    foreach ($group['modifiers'] as $m) {
                        $item['modifiers'][] = $m;
                    }
                    $items[$name] = $item;

                    if (!empty($group['supportsNegative'])) {
                        $neg = $get("-{$name}");
                        $neg['utility'] = "-{$utility}";
                        $neg['fraction'] = $neg['fraction'] || $fraction;
                        foreach ($group['modifiers'] as $m) {
                            $neg['modifiers'][] = $m;
                        }
                        $items["-{$name}"] = $neg;
                    }

                    // Deduplicate modifiers (of the positive item only: the TS code shadows `item` inside the `if`)
                    $items[$name]['modifiers'] = array_values(array_unique($items[$name]['modifiers']));
                }
            }
        }

        if (count($items) === 0) {
            return [];
        }

        // Sort utilities by their class name
        $list = array_values($items);
        $list = V8Sort::sort($list, static function (array $a, array $b): int {
            $c = Compare::compare($a['name'], $b['name']);
            return $c < 0 ? -1 : ($c > 0 ? 1 : 0);
        });

        return self::sortFractionsLast($list);
    }

    /**
     * @param list<array{name:string,utility:string,fraction:bool,modifiers:list<string>}> $list
     * @return list<array{0:string,1:array{modifiers:list<string>}}>
     */
    private static function sortFractionsLast(array $list): array
    {
        // 1. Create "buckets" for each utility group
        /** @var list<array{utility:string,items:list<array>}> $buckets */
        $buckets = [];
        $current = null; // index in $allBuckets of the current bucket
        /** @var list<array{utility:string,items:list<array>}> $all every bucket created (buckets are objects in the TS) */
        $all = [];

        // 2. Determine the last bucket for each utility group (index into $all)
        $lastUtilityBucket = [];

        // 3. Collect all fractions in a given utility group
        $fractions = [];

        foreach ($list as $item) {
            $utility = $item['utility'];
            $fraction = $item['fraction'];

            if ($current === null) {
                $all[] = ['utility' => $utility, 'items' => []];
                $current = count($all) - 1;
                $lastUtilityBucket[$utility] = $current;
            }

            if ($utility !== $all[$current]['utility']) {
                $buckets[] = $current;

                $all[] = ['utility' => $utility, 'items' => []];
                $current = count($all) - 1;
                $lastUtilityBucket[$utility] = $current;
            }

            if ($fraction) {
                $fractions[$utility][] = $item;
            } else {
                $all[$current]['items'][] = $item;
            }
        }

        if ($current !== null && (count($buckets) === 0 || $buckets[count($buckets) - 1] !== $current)) {
            $buckets[] = $current;
        }

        // 4. Add fractions to their respective last utility buckets
        foreach ($fractions as $utility => $items) {
            $bucket = $lastUtilityBucket[$utility] ?? null;
            if ($bucket === null) {
                continue;
            }
            foreach ($items as $it) {
                $all[$bucket]['items'][] = $it;
            }
        }

        // 5. Flatten the buckets into a single list
        $entries = [];
        foreach ($buckets as $b) {
            foreach ($all[$b]['items'] as $entry) {
                $entries[] = [$entry['name'], ['modifiers' => $entry['modifiers']]];
            }
        }

        return $entries;
    }

    /**
     * Variant entries: `['name', 'isArbitrary', 'values', 'hasDash', 'selectors' => callable(array{modifier?:string,value?:string}):list<string>]`.
     *
     * @return list<array<string,mixed>>
     */
    public static function getVariants(DesignSystem $design): array
    {
        $list = [];

        foreach ($design->variants->entries() as $root => $variant) {
            $root = (string) $root;
            if ($variant->kind === 'arbitrary') {
                continue;
            }

            $hasDash = $root !== '@';
            $values = $design->variants->getCompletions($root);

            $selectors = static function (array $options = []) use ($design, $root, $hasDash): array {
                return self::variantSelectors($design, $root, $hasDash, $options);
            };

            switch ($variant->kind) {
                case 'static':
                    $list[] = [
                        'name' => $root,
                        'values' => $values,
                        'isArbitrary' => false,
                        'hasDash' => $hasDash,
                        'selectors' => $selectors,
                    ];
                    break;
                case 'functional':
                case 'compound':
                    $list[] = [
                        'name' => $root,
                        'values' => $values,
                        'isArbitrary' => true,
                        'hasDash' => $hasDash,
                        'selectors' => $selectors,
                    ];
                    break;
            }
        }

        return $list;
    }

    /**
     * The `selectors({ value, modifier })` function of a variant entry.
     *
     * @param array{modifier?:string|null,value?:string|null} $options
     * @return list<string>
     */
    public static function variantSelectors(DesignSystem $design, string $root, bool $hasDash, array $options = []): array
    {
        $value = $options['value'] ?? null;
        $modifier = $options['modifier'] ?? null;

        $name = $root;
        if ($value !== null && $value !== '') {
            $name .= $hasDash ? "-{$value}" : $value;
        }
        if ($modifier !== null && $modifier !== '') {
            $name .= "/{$modifier}";
        }

        $variant = $design->parseVariant($name);

        if ($variant === null) {
            return [];
        }

        // Apply the variant to a placeholder rule
        $node = AstUtil::styleRule('.__placeholder__', []);

        // If the rule produces no nodes it means the variant does not apply
        if (Compile::applyVariant($node, $variant, $design->variants) === false) {
            return [];
        }

        // Now look at the selector(s) inside the rule
        $selectors = [];

        // Produce v3-style selector strings in the face of nested rules
        // this is more visible for things like group-*, not-*, etc…
        Walk::walk($node->nodes, [
            'exit' => static function ($node, $ctx) use (&$selectors) {
                if ($node->kind() !== 'rule' && $node->kind() !== 'at-rule') {
                    return null;
                }
                if (count($node->nodes) > 0) {
                    return null;
                }

                $path = $ctx->path();
                $path[] = $node;

                // Sort at-rules before style rules
                $path = V8Sort::sort($path, static function ($a, $b): int {
                    $aIsAtRule = $a->kind() === 'at-rule';
                    $bIsAtRule = $b->kind() === 'at-rule';

                    if ($aIsAtRule && !$bIsAtRule) {
                        return -1;
                    }
                    if (!$aIsAtRule && $bIsAtRule) {
                        return 1;
                    }

                    return 0;
                });

                // A list of the selectors / at rules encountered to get to this point
                $group = [];
                foreach ($path as $p) {
                    if ($p->kind() === 'rule') {
                        if ($p->selector !== '&') {
                            $group[] = $p->selector;
                        }
                    } elseif ($p->kind() === 'at-rule') {
                        $group[] = "{$p->name} {$p->params}";
                    }
                }

                // Build a v3-style nested selector
                $selector = '';

                for ($i = count($group) - 1; $i >= 0; $i--) {
                    $selector = $selector === '' ? $group[$i] : "{$group[$i]} { {$selector} }";
                }

                $selectors[] = $selector;

                return null;
            },
        ]);

        return $selectors;
    }
}
