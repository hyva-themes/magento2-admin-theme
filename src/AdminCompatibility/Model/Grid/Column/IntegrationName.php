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
use Magento\Integration\Block\Adminhtml\Widget\Grid\Column\Renderer\Name;
use Magento\Integration\Model\Integration;

class IntegrationName implements LegacyRendererInterface
{
    public function supports(Column $column): bool
    {
        return $column->getIndex() === 'name'
            && StockClass::is($column->getRenderer(), Name::class);
    }

    public function getCell(): string
    {
        return 'integration_name';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        if (!$item instanceof Integration) {
            return null;
        }

        return [
            'label' => (string) $item->getName(),
            'insecure' => str_starts_with((string) $item->getEndpoint(), 'http:')
                || str_starts_with((string) $item->getIdentityLinkUrl(), 'http:'),
        ];
    }
}
