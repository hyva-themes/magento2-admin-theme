<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Backend\Model\UrlInterface;
use Magento\Config\ViewModel\CountryFilter;
use Magento\Customer\Block\Adminhtml\System\Config\Validatevat as VatBlock;
use Magento\Customer\Controller\Adminhtml\System\Config\Validatevat as VatAction;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;

class ValidateVat implements FieldRendererInterface
{
    public function __construct(
        private readonly CountryFilter $countryFilter,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $backendUrl
    ) {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        if (!$renderer instanceof VatBlock) {
            return null;
        }

        $data = $element->getOriginalData();
        $label = !empty($data['button_label']) ? $data['button_label'] : $renderer->getVatButtonLabel();
        $allowed = $this->authorization->isAllowed(VatAction::ADMIN_RESOURCE);

        return array_replace($field, [
            'type' => 'action',
            'controlBlock' => 'vat',
            'label' => (string) __($label),
            'name' => '',
            'value' => '',
            'canInherit' => false,
            'widget' => [
                'kind' => 'vat',
                'url' => $allowed ? $this->backendUrl->getUrl('customer/system_config_validatevat/validate') : '',
                'countryId' => $renderer->getMerchantCountryField(),
                'valueId' => $renderer->getMerchantVatNumberField(),
                'countries' => array_values($this->countryFilter->getEuCountryList()),
                'error' => (string) __('Error during VAT Number verification.'),
                'allowed' => $allowed,
            ],
        ]);
    }
}
