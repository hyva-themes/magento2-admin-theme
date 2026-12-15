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
use Magento\Customer\Block\Adminhtml\Edit\Tab\Newsletter\Grid\Renderer\Action;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Newsletter\Controller\Adminhtml\Template;

class CustomerNewsletterActions implements LegacyRowLinkRendererInterface
{
    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function supports(Column $column): bool
    {
        return StockClass::is($column->getRenderer(), Action::class)
            && !$column->getIndex() && !$column->getFilter() && !$column->getSortable();
    }

    public function getCell(): string
    {
        return 'actions';
    }

    public function value(Column $column, DataObject $item): array
    {
        if (!$this->authorization->isAllowed(Template::ADMIN_RESOURCE) || !$item->getTemplateId() || !$item->getSubscriberId()) {
            return [];
        }

        return ['preview' => [
            'href' => $column->getUrl('newsletter/template/preview', [
                'id' => $item->getTemplateId(), 'subscriber' => $item->getSubscriberId(),
            ]),
            'label' => __('View'),
            'target' => '_blank',
        ]];
    }
}
