<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Customer\Block\Adminhtml\Edit\Tab\Wishlist\Grid\Renderer\Description;
use Magento\Framework\DataObject;

class CustomerWishlistDescription implements LegacyRendererInterface
{
    public function supports(Column $column): bool
    {
        return in_array($column->getRenderer()::class, [Description::class, Description::class . '\\Interceptor'], true)
            && $column->getIndex() === 'description';
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function value(Column $column, DataObject $item): string
    {
        return (string) $item->getData($column->getIndex());
    }
}
