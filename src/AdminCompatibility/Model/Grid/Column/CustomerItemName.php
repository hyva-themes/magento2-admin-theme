<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Filter\AbstractFilter;
use Magento\Customer\Block\Adminhtml\Edit\Tab\View\Grid\Renderer\Item;
use Magento\Framework\DataObject;
use Magento\Wishlist\Block\Adminhtml\Widget\Grid\Column\Filter\Text;

class CustomerItemName implements LegacyTextFilterInterface
{
    public function supports(Column $column): bool
    {
        return in_array($column->getRenderer()::class, [Item::class, Item::class . '\\Interceptor'], true)
            && in_array($column->getIndex(), ['name', 'product_name'], true);
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function value(Column $column, DataObject $item): string
    {
        $value = (string) $column->getRenderer()->render($item);
        if (str_contains($value, '<dl class="item-options">')) {
            $value = strtr($value, ['</div>' => ' — ', '</dt>' => ': ', '</dd>' => '; ']);
            $value = rtrim(strip_tags($value));
            $value = str_ends_with($value, ';') ? substr($value, 0, -1) : $value;
        }

        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public function supportsTextFilter(AbstractFilter $filter): bool
    {
        return in_array($filter::class, [Text::class, Text::class . '\\Interceptor'], true);
    }
}
