<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\AdminNotification\Block\Grid\Renderer\Actions;
use Magento\AdminNotification\Controller\Adminhtml\Notification\MarkAsRead;
use Magento\AdminNotification\Controller\Adminhtml\Notification\Remove;
use Magento\AdminNotification\Model\Inbox;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;

class NotificationActions implements LegacyRowLinkRendererInterface
{
    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function supports(Column $column): bool
    {
        return !$column->getIndex() && !$column->getSortable() && !$column->getGrid()->getColumnSet()->isFilterVisible()
            && StockClass::is($column->getRenderer(), Actions::class);
    }

    public function getCell(): string
    {
        return 'actions';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        if (!$item instanceof Inbox || (int) $item->getId() < 1) {
            return null;
        }

        $actions = [];
        $params = ['id' => (int) $item->getId()];
        if ($item->getUrl()) {
            $actions['details'] = ['href' => $item->getUrl(), 'label' => __('Read Details'), 'target' => '_blank'];
        }
        if (!$item->getIsRead() && $this->authorization->isAllowed(MarkAsRead::ADMIN_RESOURCE)) {
            $actions['mark_as_read'] = [
                'href' => $column->getUrl('adminhtml/notification/markAsRead', $params),
                'label' => __('Mark as Read'),
            ];
        }
        if ($this->authorization->isAllowed(Remove::ADMIN_RESOURCE)) {
            $actions['remove'] = [
                'href' => $column->getUrl('adminhtml/notification/remove', $params),
                'label' => __('Remove'),
                'confirm' => ['title' => __('Remove Notification'), 'message' => __('Remove this notification from the inbox?')],
            ];
        }

        return $actions;
    }
}
