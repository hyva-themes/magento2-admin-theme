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
use Magento\Framework\DataObject;
use Magento\Review\Block\Adminhtml\Grid\Filter\Type as TypeFilter;
use Magento\Review\Block\Adminhtml\Grid\Renderer\Type as TypeRenderer;

class ReviewAuthor implements LegacySelectFilterInterface
{
    public function supports(Column $column): bool
    {
        return $column->getIndex() === 'type'
            && in_array($column->getRenderer()::class, [TypeRenderer::class, TypeRenderer::class . '\\Interceptor'], true);
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function filterOptions(AbstractFilter $filter): ?array
    {
        if (!in_array($filter::class, [TypeFilter::class, TypeFilter::class . '\\Interceptor'], true)) {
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
