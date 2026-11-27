<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PaymentSection;
use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Backend\Model\UrlInterface;
use Magento\Directory\Helper\Data as Directory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;

class MerchantCountry implements FieldRendererInterface
{
    public function __construct(
        private readonly UrlInterface $urls,
        private readonly ScopeConfigInterface $config,
        private readonly Directory $directory
    ) {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if ($field['type'] !== 'select' || $field['configPath'] !== 'paypal/general/merchant_country'
            || $form->getSectionCode() !== 'payment'
        ) {
            return null;
        }

        $params = ['section' => 'payment'];
        if ($form->getWebsiteCode()) {
            $params['website'] = $form->getWebsiteCode();
        }
        $preview = PaymentSection::getCountryParameters($form->getRequest());
        $country = $preview[PaymentSection::COUNTRY] ?? null;
        $parent = $field['canInherit'] ? (string) ($this->config->getValue($field['configPath'])
            ?: $this->directory->getDefaultCountry()) : '';

        if ($country !== null && !$field['readonly']) {
            $field['value'] = $country;
            if ($field['canInherit']) {
                $field['inherit'] = strcasecmp($country, $parent) === 0 && isset($preview[PaymentSection::INHERIT]);
            }
        }

        $edit = 'adminhtml/system_config/edit';
        $field['widget'] = [
            'kind' => 'merchantCountry',
            'preview' => $this->urls->getUrl($edit, $params + [PaymentSection::COUNTRY => '__country__']),
            'reset' => $this->urls->getUrl($edit, $params),
            'inherit' => preg_match('/\A[A-Z]{2}\z/i', $parent) ? $this->urls->getUrl($edit, $params + [
                PaymentSection::COUNTRY => strtoupper($parent), PaymentSection::INHERIT => '1',
            ]) : '',
            'confirm' => (string) __('You have unsaved changes. Change the merchant country and discard them?'),
        ];

        return $field;
    }
}
