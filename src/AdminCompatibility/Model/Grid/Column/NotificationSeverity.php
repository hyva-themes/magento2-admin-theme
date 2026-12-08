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
        // Magento's own labels are lowercase ("major"); the badge reads as a capitalised label like every other status.
        $label = match ($severity) {
            MessageInterface::SEVERITY_CRITICAL => __('Critical'),
            MessageInterface::SEVERITY_MAJOR => __('Major'),
            MessageInterface::SEVERITY_MINOR => __('Minor'),
            MessageInterface::SEVERITY_NOTICE => __('Notice'),
            default => $item->getSeverities($severity),
        };
        return [
            'label' => (string) $label,
            'tone' => match ($severity) {
                MessageInterface::SEVERITY_CRITICAL => 'danger',
                MessageInterface::SEVERITY_MAJOR, MessageInterface::SEVERITY_MINOR => 'warning',
                default => 'neutral',
            },
        ];
    }
}
