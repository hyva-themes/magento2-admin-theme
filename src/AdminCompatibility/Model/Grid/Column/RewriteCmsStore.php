<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\UrlRewrite\Block\Cms\Page\Grid;

class RewriteCmsStore extends LegacyStore implements LegacyFilterCallbackInterface
{
    public function supports(Column $column): bool
    {
        $grid = $column->getGrid();

        return $grid instanceof Grid && in_array($grid::class, [Grid::class, Grid::class . '\\Interceptor'], true)
            && $column->getIndex() === 'store_id'
            && $column->getFilterConditionCallback() === [$grid, '_filterStoreCondition']
            && parent::supports($column);
    }
}
