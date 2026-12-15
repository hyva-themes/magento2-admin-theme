<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Hyva\AdminCompatibility\Model\Form\IntegrationExchange;
use Hyva\AdminFoundation\Model\StockClass;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;
use Magento\Integration\Block\Adminhtml\Widget\Grid\Column\Renderer\Button\Edit;
use Magento\Integration\Model\Integration;

class IntegrationActions implements LegacyRowLinkRendererInterface
{
    public function supports(Column $column): bool
    {
        return $column->getIndex() === 'edit' && !$column->getFilter() && !$column->getSortable()
            && StockClass::is($column->getRenderer(), Edit::class);
    }

    public function getCell(): string
    {
        return 'actions';
    }

    public function value(Column $column, DataObject $item): ?array
    {
        if (!$item instanceof Integration || (int) $item->getId() < 1) {
            return null;
        }

        $params = ['id' => (int) $item->getId()];
        $configured = (int) $item->getSetupType() === Integration::TYPE_CONFIG;
        $actions = ['edit' => [
            'href' => $column->getUrl('adminhtml/integration/edit', $params),
            'label' => $configured ? __('View') : __('Edit'),
        ]];
        if ($item->getEndpoint() && $item->getIdentityLinkUrl() && !IntegrationExchange::supports($item->getData())) {
            $actions['authorize'] = [
                // Magento's Integrations grid in the compatibility shell runs its own authorization popup.
                'href' => $column->getUrl(
                    'adminhtml/integration/index',
                    ['_query' => [SelectTheme::COMPATIBILITY_PARAM => 1]]
                ),
                'label' => __('Manage authorization in Magento'),
            ];
        } else {
            $actions['authorize'] = [
                'href' => $column->getUrl('adminhtml/integration/edit', $params + [
                    '_query' => ['hyva_admin_integration_review' => 1],
                ]),
                'label' => (int) $item->getStatus() === Integration::STATUS_ACTIVE ? __('Reauthorize') : __('Activate'),
            ];
        }
        if (!$configured) {
            $actions['delete'] = [
                'href' => $column->getUrl('adminhtml/integration/delete', $params),
                'label' => __('Delete'),
                'post' => true,
                'confirm' => [
                    'title' => __('Delete Integration'),
                    'message' => __('Delete this integration and revoke its credentials?'),
                ],
            ];
        }

        return $actions;
    }
}
