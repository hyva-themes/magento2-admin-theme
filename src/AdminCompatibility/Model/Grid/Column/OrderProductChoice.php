<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Hyva\AdminCompatibility\Model\Sales\OrderProductConfiguration;
use Hyva\AdminCompatibility\Model\Sales\OrderQuoteProducts;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Filter\AbstractFilter;
use Magento\Backend\Block\Widget\Grid\Column\Filter\Checkbox as CheckboxFilter;
use Magento\Backend\Block\Widget\Grid\Column\Renderer\Checkboxes\Extended;
use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject;
use Magento\Sales\Block\Adminhtml\Order\Create\Search\Grid\Renderer\Qty;

class OrderProductChoice implements LegacySelectFilterInterface
{
    public function __construct(private readonly OrderProductConfiguration $configuration)
    {
    }

    public function supports(Column $column): bool
    {
        $class = match ($column->getId()) {
            'in_products' => Extended::class,
            'qty' => Qty::class,
            default => null,
        };

        return $class !== null && $column->getGrid()->getId() === 'sales_order_create_search_grid'
            && in_array($column->getRenderer()::class, [$class, $class . '\\Interceptor'], true);
    }

    public function filterOptions(AbstractFilter $filter): ?array
    {
        return in_array($filter::class, [CheckboxFilter::class, CheckboxFilter::class . '\\Interceptor'], true) ? [
            ['value' => '1', 'label' => (string) __('Yes')],
            ['value' => '0', 'label' => (string) __('No')],
        ] : null;
    }

    public function getCell(): string
    {
        return 'order_product';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        if ($column->getId() === 'in_products') {
            return [];
        }

        return $item instanceof Product && $item->getId() ? [
            'id' => (int) $item->getId(), 'name' => (string) $item->getName(),
            'native' => OrderQuoteProducts::acceptsProduct($item),
            'configure' => $this->configuration->candidate($item),
        ] : null;
    }
}
