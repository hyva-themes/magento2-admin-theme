<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class WidgetBrowser implements ArgumentInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Manager $modules
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->modules->isEnabled('Magento_Widget')
            && $this->authorization->isAllowed('Magento_Widget::widget_instance');
    }
}
