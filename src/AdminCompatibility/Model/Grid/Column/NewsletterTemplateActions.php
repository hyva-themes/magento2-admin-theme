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
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Newsletter\Block\Adminhtml\Template\Grid\Renderer\Action;
use Magento\Newsletter\Controller\Adminhtml\Queue;
use Magento\Newsletter\Model\Template;

class NewsletterTemplateActions implements LegacyRowLinkRendererInterface
{
    public function __construct(protected readonly AuthorizationInterface $authorization)
    {
    }

    public function supports(Column $column): bool
    {
        return $this->supportsRenderer($column) && $column->getIndex() === 'template_id' && !$column->getFilter() && !$column->getSortable();
    }

    protected function supportsRenderer(Column $column): bool
    {
        return StockClass::is($column->getRenderer(), Action::class);
    }

    public function getCell(): string
    {
        return 'actions';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        if (!$item instanceof Template || (int) $item->getId() < 1) {
            return null;
        }

        $actions = [
            'edit' => ['href' => $column->getGrid()->getRowUrl($item), 'label' => __('Edit')],
        ];
        $id = (int) $item->getId();
        if ($item->isValidForSend() && $this->authorization->isAllowed(Queue::ADMIN_RESOURCE)) {
            $actions['queue'] = [
                'href' => $column->getUrl('newsletter/queue/edit', ['template_id' => $item->getId()]),
                'label' => __('Queue Newsletter'),
            ];
        }
        $actions['preview'] = [
            'href' => $column->getUrl('newsletter/template/preview', ['id' => $id]),
            'label' => __('Preview'),
            'target' => '_blank',
        ];

        return $actions;
    }
}
