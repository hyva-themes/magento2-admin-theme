<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\AdminNotification\Block\Grid\Renderer\Notice;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;

class NotificationMessage implements LegacyRendererInterface
{
    public function supports(Column $column): bool
    {
        return $column->getIndex() === 'title'
            && in_array($column->getRenderer()::class, [Notice::class, Notice::class . '\\Interceptor'], true);
    }

    public function getCell(): string
    {
        return 'notification';
    }

    public function value(Column $column, DataObject $item): array
    {
        return [
            'label' => (string) $item->getTitle(),
            'description' => (string) $item->getDescription(),
            'unread' => !$item->getIsRead(),
        ];
    }
}
