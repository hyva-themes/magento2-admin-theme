<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\AdminNotification\Block\Grid\Renderer\Severity;
use Magento\AdminNotification\Model\Inbox;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;
use Magento\Framework\Notification\MessageInterface;

class NotificationSeverity implements LegacyRendererInterface
{
    public function supports(Column $column): bool
    {
        return $column->getIndex() === 'severity'
            && in_array($column->getRenderer()::class, [Severity::class, Severity::class . '\\Interceptor'], true);
    }

    public function getCell(): string
    {
        return 'status';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        if (!$item instanceof Inbox) {
            return null;
        }

        $severity = (int) $item->getData($column->getIndex());
        return [
            'label' => (string) $item->getSeverities($severity),
            'tone' => match ($severity) {
                MessageInterface::SEVERITY_CRITICAL => 'danger',
                MessageInterface::SEVERITY_MAJOR, MessageInterface::SEVERITY_MINOR => 'warning',
                default => 'neutral',
            },
        ];
    }
}
