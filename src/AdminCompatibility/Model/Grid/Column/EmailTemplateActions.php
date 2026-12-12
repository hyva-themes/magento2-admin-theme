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
use Magento\Email\Block\Adminhtml\Template\Grid\Renderer\Action;
use Magento\Email\Model\Template;
use Magento\Framework\DataObject;

class EmailTemplateActions implements LegacyRowLinkRendererInterface
{
    public function supports(Column $column): bool
    {
        return $this->supportsRenderer($column) && $column->getIndex() === 'template_id' && !$column->getFilter() && !$column->getSortable()
            && $column->getGrid()->getColumnSet()->getData('rowUrl') === [
                'path' => 'adminhtml/*/edit',
                'extraParamsTemplate' => ['id' => 'getId'],
            ];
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
        $id = (int) $item->getId();
        if (!$item instanceof Template || $id < 1) {
            return null;
        }

        $actions = [
            'edit' => [
                'href' => $column->getGrid()->getColumnSet()->getRowUrl($item),
                'label' => __('Edit'),
            ],
        ];
        $actions['preview'] = [
            'href' => $column->getUrl('adminhtml/email_template/preview', ['id' => $id]),
            'label' => __('Preview'),
            'target' => '_blank',
        ];

        return $actions;
    }
}
