<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Email\Block\Adminhtml\Template;

class EmailTemplates extends LegacyListing
{
    protected function supportsLayout(LegacyLayout $layout, Grid $grid): bool
    {
        $name = 'adminhtml.system.email.template.container';
        $container = $layout->getBlock($name);
        $toolbar = $layout->getBlock('page.actions.toolbar');
        $button = $toolbar ? $toolbar->getChildBlock('add_button') : false;

        return $container instanceof Template
            && in_array($container::class, [Template::class, Template::class . '\\Interceptor'], true)
            && $container->getTemplate() === 'Magento_Email::template/list.phtml'
            && $layout->getChildNames('content') === [$name]
            && $button instanceof ToolbarButton && $button->getContext() === $container
            && $button->getButtonItem()?->getOnclick() === "window.location='" . $container->getCreateUrl() . "'"
            && parent::supportsLayout($layout, $grid);
    }
}
