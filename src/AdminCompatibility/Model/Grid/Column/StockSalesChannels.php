<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Framework\View\Element\UiComponentInterface;
use Magento\InventorySalesAdminUi\Ui\Component\Listing\Column\SalesChannels;

class StockSalesChannels implements TextAdapterInterface
{
    public function supports(UiComponentInterface $column): bool
    {
        $config = $column->getData('config');

        return $column instanceof SalesChannels
            && ($config['component'] ?? null) === 'Magento_InventorySalesAdminUi/js/stock/grid/cell/sales-channels'
            && !isset($config['bodyTmpl']);
    }

    public function normalise(mixed $value): ?string
    {
        if (!is_array($value)) {
            return $value === null ? '' : null;
        }
        $names = [];
        foreach ($value as $channels) {
            if (!is_array($channels)) {
                return null;
            }
            foreach ($channels as $channel) {
                if (!is_string($channel['name'] ?? null) || !is_string($channel['code'] ?? null)) {
                    return null;
                }
                $names[] = $channel['name'];
            }
        }

        return implode(', ', $names);
    }
}
