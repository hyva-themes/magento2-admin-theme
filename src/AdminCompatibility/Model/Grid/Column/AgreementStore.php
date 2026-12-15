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
use Magento\CheckoutAgreements\Block\Adminhtml\Agreement\Grid;

class AgreementStore extends LegacyStore implements LegacyFilterCallbackInterface
{
    public function supports(Column $column): bool
    {
        $grid = $column->getGrid();

        return StockClass::is($grid, Grid::class)
            && $column->getIndex() === 'stores'
            && $column->getFilterConditionCallback() === [$grid, '_filterStoreCondition']
            && parent::supports($column);
    }
}
