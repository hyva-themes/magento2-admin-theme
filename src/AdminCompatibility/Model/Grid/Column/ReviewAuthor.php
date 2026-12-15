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
use Magento\Backend\Block\Widget\Grid\Column\Filter\AbstractFilter;
use Magento\Framework\DataObject;
use Magento\Review\Block\Adminhtml\Grid\Filter\Type as TypeFilter;
use Magento\Review\Block\Adminhtml\Grid\Renderer\Type as TypeRenderer;

class ReviewAuthor implements LegacySelectFilterInterface
{
    public function supports(Column $column): bool
    {
        return $column->getIndex() === 'type'
            && StockClass::is($column->getRenderer(), TypeRenderer::class);
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function filterOptions(AbstractFilter $filter): ?array
    {
        if (!StockClass::is($filter, TypeFilter::class)) {
            return null;
        }

        return [
            ['value' => '1', 'label' => (string) __('Administrator')],
            ['value' => '2', 'label' => (string) __('Customer')],
            ['value' => '3', 'label' => (string) __('Guest')],
        ];
    }

    public function value(Column $column, DataObject $item): string
    {
        return (string) $column->getRenderer()->render($item);
    }
}
