<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\AddressMetadataInterface;
use Magento\Customer\Model\Metadata\Form;
use Magento\Customer\Model\Metadata\FormFactory;
use Magento\Directory\Helper\Data as Directory;
use Magento\Directory\Model\AllowedCountries;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

class OrderQuoteAddresses
{
    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly FormFactory $forms,
        private readonly AddressRepositoryInterface $addresses,
        private readonly AllowedCountries $countries,
        private readonly Directory $directory,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        if (!$raw || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'order', 'shipping_as_billing'])
            || !($quote = $this->context->getQuote()) || !$quote->getAllVisibleItems()
            || !is_array($raw['order'] ?? null)
        ) {
            return null;
        }

        $same = $raw['shipping_as_billing'] ?? null;
        $posted = $raw['order'];
        $scope = ['billing_address'];
        if (!$quote->isVirtual() && $same === '0') {
            $scope[] = 'shipping_address';
        }
        if (array_diff(array_keys($posted), $scope) || ($quote->isVirtual() ? $same !== null : !in_array($same, ['0', '1'], true))) {
            return null;
        }

        $originalStore = $this->stores->getStore()->getId();
        $this->stores->setCurrentStore($quote->getStoreId());
        try {
            $order = [];
            foreach ($scope as $section) {
                if (!is_array($posted[$section] ?? null)) {
                    return null;
                }
                $order[$section] = $this->validate($posted[$section], $quote, $section);
            }
        } finally {
            $this->stores->setCurrentStore($originalStore);
        }

        return ['form_key' => $raw['form_key'], 'order' => $order, 'reset_shipping' => '1']
            + ($same === null ? [] : ['shipping_as_billing' => $same]);
    }

    private function validate(array $values, Quote $quote, string $section): array
    {
        $form = $this->forms->create(
            AddressMetadataInterface::ENTITY_TYPE_ADDRESS,
            'adminhtml_customer_address',
            $values,
            false,
            Form::DONT_IGNORE_INVISIBLE,
            []
        );
        $attributes = array_fill_keys(array_map(
            static fn ($attribute): string => $attribute->getAttributeCode(),
            $form->getAttributes()
        ), true);
        if (array_diff_key($values, $attributes + ['customer_address_id' => true, 'save_in_address_book' => true])) {
            throw new InputException(__('The available address fields changed. Reload the order.'));
        }
        foreach ($values as $name => $value) {
            if ($name === 'street' && is_array($value) && array_is_list($value)
                && count($value) === count(array_filter($value, 'is_string'))
            ) {
                continue;
            }
            if (!is_string($value)) {
                throw new InputException(__('An address field is invalid.'));
            }
        }

        $country = $values['country_id'] ?? '';
        if (!in_array($country, $this->countries->getAllowedCountries(ScopeInterface::SCOPE_STORE, $quote->getStoreId()), true)) {
            throw new InputException(__('Select a country available for this store.'));
        }
        $region = $values['region_id'] ?? '';
        $directory = $this->directory->getRegionData();
        $regions = $directory[$country] ?? [];
        if ($region !== '') {
            if (!isset($regions[$region])) {
                throw new InputException(__('Select a region in the chosen country.'));
            }
            $values['region'] = (string) $regions[$region]['name'];
        } elseif ($regions && in_array($country, $directory['config']['regions_required'], true)) {
            throw new InputException(__('Select a region in the chosen country.'));
        }
        $addressId = $values['customer_address_id'] ?? '';
        if ($addressId !== '') {
            if (!ctype_digit($addressId) || !$quote->getCustomerId()) {
                throw new InputException(__('Select an address belonging to this customer.'));
            }
            try {
                $address = $this->addresses->getById((int) $addressId);
            } catch (NoSuchEntityException) {
                throw new InputException(__('The selected customer address is unavailable.'));
            }
            if ((int) $address->getCustomerId() !== (int) $quote->getCustomerId()) {
                throw new InputException(__('Select an address belonging to this customer.'));
            }
        }
        $values['save_in_address_book'] = ($values['save_in_address_book'] ?? '') === '1' ? '1' : '0';

        $request = $form->prepareRequest(['order' => [$section => $values]]);
        $data = $form->extractData($request, 'order/' . $section);
        $errors = $form->validateData($data);
        if ($errors !== true) {
            $label = $section === 'billing_address' ? __('Billing address') : __('Shipping address');
            throw new InputException(__('%1. %2', $label, implode(' ', $errors)));
        }
        return $values;
    }
}
