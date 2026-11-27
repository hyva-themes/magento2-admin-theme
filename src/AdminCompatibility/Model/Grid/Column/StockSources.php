<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns\Column;

class StockSources implements TextAdapterInterface
{
    public function supports(UiComponentInterface $column): bool
    {
        $config = $column->getData('config');

        return $column instanceof Column && $column->getName() === 'assigned_sources'
            && ($config['component'] ?? null) === 'Magento_InventoryAdminUi/js/stock/grid/cell/assigned-sources'
            && !isset($config['bodyTmpl']);
    }

    public function normalise(mixed $value): ?string
    {
        if (!is_array($value)) {
            return $value === null ? '' : null;
        }
        $names = [];
        foreach ($value as $source) {
            if (!is_string($source['name'] ?? null) || !is_string($source['sourceCode'] ?? null)) {
                return null;
            }
            $names[] = $source['name'];
        }

        return implode(', ', $names);
    }
}
