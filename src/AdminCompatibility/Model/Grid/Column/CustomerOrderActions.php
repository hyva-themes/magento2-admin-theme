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
use Magento\Customer\Block\Adminhtml\Edit\Tab\Orders;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Sales\Block\Adminhtml\Reorder\Renderer\Action;
use Magento\Sales\Helper\Reorder;

class CustomerOrderActions implements LegacyRowLinkRendererInterface
{
    public function __construct(private readonly Reorder $reorder, private readonly AuthorizationInterface $authorization)
    {
    }

    public function supports(Column $column): bool
    {
        return $column->getGrid() instanceof Orders
            && StockClass::is($column->getRenderer(), Action::class)
            && !$column->getIndex() && !$column->getFilter() && !$column->getSortable();
    }

    public function getCell(): string
    {
        return 'actions';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        if ((int) $item->getId() <= 0) {
            return null;
        }
        $actions = ['view' => ['href' => $column->getGrid()->getRowUrl($item), 'label' => __('View')]];
        if ($this->authorization->isAllowed('Magento_Sales::reorder') && $this->reorder->canReorder($item->getId())) {
            $actions['reorder'] = [
                'href' => $column->getUrl('sales/order_create/reorder', ['order_id' => $item->getId()]),
                'label' => __('Reorder'),
            ];
        }

        return $actions;
    }
}
