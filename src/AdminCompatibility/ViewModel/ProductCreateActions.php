<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Product\TypeFactory;
use Magento\Catalog\Model\ProductFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class ProductCreateActions implements ArgumentInterface
{
    public function __construct(
        private readonly TypeFactory $types,
        private readonly ProductFactory $products,
        private readonly UrlInterface $urls
    ) {
    }

    public function getActions(): array
    {
        $set = $this->products->create()->getDefaultAttributeSetId();
        $types = $this->types->create()->getTypes();
        uasort($types, static fn (array $left, array $right): int =>
            ($left['sort_order'] ?? 0) <=> ($right['sort_order'] ?? 0));
        $actions = [];
        foreach ($types as $id => $type) {
            $actions[$id] = [
                'label' => __($type['label']),
                'url' => $this->urls->getUrl('catalog/product/new', ['set' => $set, 'type' => $id]),
            ];
        }
        return $actions;
    }
}
