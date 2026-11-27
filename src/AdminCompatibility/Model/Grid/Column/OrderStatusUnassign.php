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
use Magento\Sales\Block\Status\Grid\Column\Unassign;

class OrderStatusUnassign implements LegacyFrameRendererInterface
{
    public function supports(Column $column): bool
    {
        return in_array($column::class, [Unassign::class, Unassign::class . '\\Interceptor'], true)
            && $column->getIndex() === 'unassign'
            && $column->getFrameCallback() === [$column, 'decorateAction'];
    }

    public function getCell(): string
    {
        return 'actions';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        $state = $item->getData('state');
        if ($state === null || $state === '') {
            return [];
        }
        $status = $item->getData('status');
        if (!is_string($status) || $status === '' || !is_string($state)) {
            return null;
        }

        return ['unassign' => [
            'href' => $column->getUrl('sales/order_status/unassign'),
            'label' => __('Unassign'),
            'post' => true,
            'data' => ['status' => $status, 'state' => $state],
            'confirm' => [
                'title' => __('Unassign order status'),
                'message' => __('Remove the %1 status from the %2 state?', $status, $state),
            ],
        ]];
    }
}
