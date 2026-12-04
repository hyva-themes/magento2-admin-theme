<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block\Appearance;

use Magento\Framework\View\Element\AbstractBlock;

/**
 * Appearance tabs, sections and settings are layout children ordered by their `sort_order` argument; children
 * without one keep their layout order after the sorted ones.
 */
trait SortedChildren
{
    /**
     * @return AbstractBlock[]
     */
    public function getSortedChildren(?string $type = null): array
    {
        $children = [];
        foreach ($this->getChildNames() as $position => $name) {
            $child = $this->getLayout()->getBlock($name);
            if ($child instanceof AbstractBlock && ($type === null || $child instanceof $type)) {
                $children[] = [$child, $position];
            }
        }
        usort($children, static function (array $first, array $second): int {
            $order = static fn (AbstractBlock $block): float => is_numeric($block->getData('sort_order'))
                ? (float) $block->getData('sort_order') : PHP_FLOAT_MAX;

            return [$order($first[0]), $first[1]] <=> [$order($second[0]), $second[1]];
        });

        return array_column($children, 0);
    }

    public function getSortedChildrenHtml(): string
    {
        return implode('', array_map(static fn (AbstractBlock $child): string => $child->toHtml(), $this->getSortedChildren()));
    }
}
