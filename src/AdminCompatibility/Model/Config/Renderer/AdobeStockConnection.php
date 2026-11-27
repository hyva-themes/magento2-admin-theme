<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\AdminAdobeIms\Service\ImsConfig;
use Magento\AdobeStockAdminUi\Block\Adminhtml\System\Config\TestConnection;
use Magento\AdobeStockAdminUi\Controller\Adminhtml\System\Config\TestConnection as TestConnectionAction;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;

class AdobeStockConnection implements FieldRendererInterface
{
    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly FormAction $action
    ) {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if (!$element->getRenderer() instanceof TestConnection) {
            return null;
        }
        if ($this->config->isSetFlag(ImsConfig::XML_PATH_ENABLED)) {
            return $field + ['visible' => false];
        }

        $key = 'system_adobe_stock_integration_api_key';
        $label = $element->getOriginalData()['button_label'] ?? null;
        if (!is_string($label) || !$form->getForm()->getElement($key)) {
            return null;
        }

        return $this->action->prepare(
            $field,
            'adobe_stock/system_config/testconnection',
            TestConnectionAction::ADMIN_RESOURCE,
            __($label),
            ['api_key' => $key],
            requiredFields: ['api_key' => __('Please enter an API key.')]
        );
    }
}
