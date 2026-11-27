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
use Magento\Variable\Controller\Adminhtml\System\Variable;
use Magento\Variable\Model\Variable\Config;

class VariablePicker implements ArgumentInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Manager $modules,
        private readonly Config $config
    ) {
    }

    public function getUrl(): string
    {
        return $this->modules->isEnabled('Magento_Variable') && $this->authorization->isAllowed(Variable::ADMIN_RESOURCE)
            ? $this->config->getVariablesWysiwygActionUrl()
            : '';
    }
}
