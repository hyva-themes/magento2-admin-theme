<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject;
use Magento\Framework\View\LayoutInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;

interface OrderCompositeConfigurationInterface
{
    public function prepare(Product $product, Quote $quote, LayoutInterface $layout, ?DataObject $saved = null): ?array;

    public function fields(): array;

    public function payload(array $configuration, array $submitted): array;

    public function acceptsItem(Item $item): bool;
}
