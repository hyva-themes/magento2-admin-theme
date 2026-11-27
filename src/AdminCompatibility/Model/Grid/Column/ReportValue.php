<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;
use Magento\Reports\Block\Adminhtml\Grid\Column\Renderer\Currency;
use Magento\Reports\Block\Adminhtml\Product\Downloads\Renderer\Purchases;

class ReportValue implements LegacyRendererInterface
{
    public function supports(Column $column): bool
    {
        return in_array(
            $column->getRenderer()::class,
            [Currency::class, Currency::class . '\\Interceptor', Purchases::class, Purchases::class . '\\Interceptor'],
            true
        );
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function value(Column $column, DataObject $item): string
    {
        return (string) $column->getRenderer()->render($item);
    }
}
