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
use Magento\Framework\Phrase;
use Magento\Newsletter\Block\Adminhtml\Queue\Grid\Renderer\Action;
use Magento\Newsletter\Model\Queue;

class NewsletterQueueActions implements LegacyRowLinkRendererInterface
{
    public function supports(Column $column): bool
    {
        return StockClass::is($column->getRenderer(), Action::class)
            && !$column->getIndex() && !$column->getFilter() && !$column->getSortable();
    }

    public function getCell(): string
    {
        return 'actions';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        if (!$item instanceof Queue || (int) $item->getId() < 1) {
            return null;
        }
        $params = ['id' => $item->getId()];
        $actions = [
            'edit' => [
                'href' => $column->getGrid()->getColumnSet()->getRowUrl($item),
                'label' => __('Edit'),
            ],
            'preview' => [
                'href' => $column->getUrl('newsletter/queue/preview', $params),
                'label' => __('Preview'),
                'target' => '_blank',
            ],
        ];
        $status = (int) $item->getQueueStatus();
        $commands = match ($status) {
            Queue::STATUS_NEVER => !$item->getQueueStartAt() && $item->getSubscribersTotal()
                ? ['start' => [__('Start'), __('Start sending this newsletter?')]]
                : [],
            Queue::STATUS_SENDING => [
                'pause' => [__('Pause'), __('Pause this newsletter queue?')],
                'cancel' => [__('Cancel Queue'), __('Do you really want to cancel the queue?')],
            ],
            Queue::STATUS_PAUSE => ['resume' => [__('Resume'), __('Resume sending this newsletter?')]],
            default => [],
        };
        foreach ($commands as $name => [$label, $message]) {
            $actions[$name] = $this->command($column, $name, $params, $label, $message);
        }

        return $actions;
    }

    private function command(Column $column, string $name, array $params, Phrase $label, Phrase $message): array
    {
        return [
            'href' => $column->getUrl('newsletter/queue/' . $name, $params),
            'label' => $label,
            'post' => true,
            'confirm' => ['title' => $label, 'message' => $message],
        ];
    }
}
