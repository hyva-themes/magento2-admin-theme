<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;
use Magento\Sales\Block\Adminhtml\Order\Create\Search\Grid\Renderer\Price;
use Magento\Sales\Block\Adminhtml\Order\Create\Search\Grid\Renderer\Product;

class OrderProductText implements LegacyRendererInterface
{
    public function supports(Column $column): bool
    {
        $class = match ($column->getId()) {
            'name' => Product::class,
            'price' => Price::class,
            default => null,
        };

        return $class !== null && $column->getGrid()->getId() === 'sales_order_create_search_grid'
            && StockClass::is($column->getRenderer(), $class);
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function value(Column $column, DataObject $item): string
    {
        return (string) ($column->getId() === 'name' ? $item->getName() : $column->getRenderer()->render($item));
    }
}
