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
use Magento\Framework\DataObject;
use Magento\Sales\Block\Status\Grid\Column\State;

class OrderStatusState implements LegacyFrameRendererInterface
{
    public function supports(Column $column): bool
    {
        return StockClass::is($column, State::class)
            && $column->getIndex() === 'state'
            && $column->getFrameCallback() === [$column, 'decorateState'];
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function value(Column $column, DataObject $item): ?string
    {
        $state = $item->getData('state') ?? '';

        return $column instanceof State && is_string($state)
            ? (string) $column->decorateState($state, $item, $column, false) : null;
    }
}
