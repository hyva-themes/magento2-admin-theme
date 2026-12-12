<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Review;

use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminFoundation\Model\StockClass;
use Magento\Framework\App\Request\Http;
use Magento\Review\Block\Adminhtml\Product\Grid;

class ProductPicker
{
    public function __construct(private readonly LegacyGrid $translator)
    {
    }

    public function prepare(Grid $grid, Http $request, array $context): ?array
    {
        if (!StockClass::is($grid, Grid::class)
            || $grid->getRowClickCallback() !== 'review.gridRowClick' || !$grid->getUseAjax()
        ) {
            return null;
        }
        $grid->setUseAjax(false)->setRowClickCallback('openGridRow')->setData('row_link_label', __('Select'));
        $result = $this->translator->prepare($grid, $request);
        if ($result === null || !empty($result['bulk']) || !empty($result['exports'])) {
            return null;
        }
        foreach ($result['items'] as &$item) {
            $id = (int) ($item['entity_id'] ?? 0);
            if (!$id || !isset($item['native_actions']['edit']['href'])) {
                return null;
            }
            $item['native_actions']['edit']['href'] = $grid->getUrl('review/product/new', ['product_id' => $id] + $context);
        }
        unset($item);

        return $result + ['routeParams' => $context];
    }
}
