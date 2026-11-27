<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Block\Widget\Grid;
use Magento\Integration\Block\Adminhtml\Integration;
use Magento\Integration\Block\Adminhtml\Widget\Grid\Column\Renderer\Button\Delete;
use Magento\Integration\Block\Adminhtml\Widget\Grid\Column\Renderer\Link\Activate;

class IntegrationGrid extends LegacyListing
{
    protected function supportsLayout(LegacyLayout $layout, Grid $grid): bool
    {
        $container = $layout->getParentName($grid->getNameInLayout());
        $block = $container ? $layout->getBlock($container) : false;
        $popup = $layout->getBlock('integration.popup.container');
        if (!$block instanceof Integration || !$popup
            || $popup->getTemplate() !== 'Magento_Integration::integration/popup_container.phtml'
            || $layout->getChildNames($popup->getNameInLayout())
            || array_diff($layout->getChildNames('content'), [$container, $popup->getNameInLayout()])
            || !parent::supportsLayout($layout, $grid) || !$grid->getColumnSet() || !($edit = $grid->getColumn('edit'))
        ) {
            return false;
        }
        foreach (['activate' => Activate::class, 'delete' => Delete::class] as $key => $renderer) {
            $column = $grid->getColumn($key);
            if (!$column || $column->getIndex() !== $key || $column->getSortable() || $column->getFilter()
                || $column->getData('renderer') !== $renderer
            ) {
                return false;
            }
            $layout->unsetElement($column->getNameInLayout());
        }
        $edit->setHeader(__('Actions'));

        return true;
    }
}
