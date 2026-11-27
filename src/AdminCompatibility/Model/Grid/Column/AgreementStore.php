<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\CheckoutAgreements\Block\Adminhtml\Agreement\Grid;

class AgreementStore extends LegacyStore implements LegacyFilterCallbackInterface
{
    public function supports(Column $column): bool
    {
        $grid = $column->getGrid();

        return $grid instanceof Grid && in_array($grid::class, [Grid::class, Grid::class . '\\Interceptor'], true)
            && $column->getIndex() === 'stores'
            && $column->getFilterConditionCallback() === [$grid, '_filterStoreCondition']
            && parent::supports($column);
    }
}
