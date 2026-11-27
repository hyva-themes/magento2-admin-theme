<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Form\OrderAddressFields;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Quote\Model\Quote;
use Magento\Sales\Block\Adminhtml\Order\Create\Billing\Address as Billing;
use Magento\Sales\Block\Adminhtml\Order\Create\Form\Address;
use Magento\Sales\Block\Adminhtml\Order\Create\Shipping\Address as Shipping;
use Magento\Sales\ViewModel\Customer\Address\AddressAttributeFilter;
use Magento\Sales\ViewModel\Customer\AddressFormatter;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class OrderAddressesPage
{
    public const HANDLE = 'hyva_admin_order_addresses';
    public const PARAM = 'hyva_order_step';

    public function __construct(
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly OrderQuoteProducts $products,
        private readonly OrderAddressFields $fields,
        private readonly OrderDraftVat $vat,
        private readonly StoreManagerInterface $stores,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepare(ThemeInterface $theme): ?array
    {
        $previousStore = $this->stores->getStore()->getId();
        try {
            $quote = $this->products->getQuote();
            if (!$quote || !$quote->getAllVisibleItems()) {
                return null;
            }
            $this->stores->setCurrentStore($quote->getStoreId());
            $virtual = $quote->isVirtual();
            $handles = ['admin-1column', 'default', 'sales_order_create_load_block_billing_address'];
            if (!$virtual) {
                $handles[] = 'sales_order_create_load_block_shipping_address';
            }
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => self::HANDLE]);
            $update->load($handles);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $billing = $layout->getBlock('billing_address');
            $shipping = $layout->getBlock('shipping_address');
            if (!$this->matches($billing, Billing::class) || (!$virtual && !$this->matches($shipping, Shipping::class))) {
                return null;
            }

            $forms = [$this->prepareAddress($billing, $quote, 'billing_address')];
            if (!$virtual) {
                $forms[] = $this->prepareAddress($shipping, $quote, 'shipping_address');
            }
            if (in_array(null, $forms, true)) {
                return null;
            }
            $hasVat = array_filter($forms, static fn (array $form): bool => $form['vatId'] !== '');

            return $this->products->requestContext($quote) + [
                'stage' => 'addresses', 'forms' => $forms, 'virtual' => $virtual,
                'vat' => $hasVat ? $this->vat->describe($quote, $theme) : null,
                'same' => !$virtual && (bool) $shipping->getIsAsBilling(),
                'back' => $this->products->url(),
                'next' => $this->products->url('index', [self::PARAM => $virtual ? 'payment' : 'shipping']),
            ];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento order draft addresses.', ['exception' => $error]);
            return null;
        } finally {
            $this->stores->setCurrentStore($previousStore);
        }
    }

    private function matches(mixed $block, string $class): bool
    {
        return $block instanceof $class && in_array($block::class, [$class, $class . '\\Interceptor'], true)
            && $block->getTemplate() === 'Magento_Sales::order/create/form/address.phtml';
    }

    private function prepareAddress(Address $block, Quote $quote, string $key): ?array
    {
        $form = $block->getForm();
        $translated = $this->fields->translate($form);
        $formatter = $block->getData('customerAddressFormatter');
        $filter = $block->getData('customerAddressCollectionAttributeFilter');
        if ($translated === null || !$formatter instanceof AddressFormatter || !$filter instanceof AddressAttributeFilter) {
            return null;
        }

        $saved = [];
        if ($quote->getCustomerId()) {
            $collection = $filter->setScopeFilter($block->getData('customerAddressCollection'), $quote->getStoreId());
            $rows = $collection->setCustomerFilter([$quote->getCustomerId()])->toArray();
            $values = json_decode($block->getAddressCollectionJson(), true, flags: JSON_THROW_ON_ERROR);
            foreach ($rows as $id => $address) {
                if (isset($values[$id])) {
                    $saved[] = [
                        'id' => (string) $id, 'label' => (string) $formatter->getAddressAsString($address),
                        'values' => $values[$id],
                    ];
                }
            }
        }

        $fields = array_column($translated['groups'][0]['fields'], null, 'name');
        $name = $form->getHtmlNamePrefix();
        foreach ($fields as &$field) {
            $field['id'] = $form->getHtmlIdPrefix() . $field['id'];
        }
        unset($field);

        $countryId = $fields[$name . '[country_id]']['id'];
        $region = &$fields[$name . '[region]']['region'];
        $region['countryId'] = $countryId;
        $region['selectId'] = $form->getHtmlIdPrefix() . $region['selectId'];
        $country = $form->getElement('country_id');
        $options = array_column($country->getValues(), null, 'value');
        $optional = array_keys(array_filter($options, static fn (array $option): bool => !empty($option['is_zipcode_optional'])));
        $hidden = array_keys(array_filter($options, static fn (array $option): bool => ($option['is_region_visible'] ?? true) === false));
        $postcode = $name . '[postcode]';
        $fields[$postcode]['required'] = !in_array($country->getValue(), $optional, true);
        $region += [
            'postcodeId' => $fields[$postcode]['id'], 'optionalPostcodes' => $optional,
            'hiddenCountries' => $hidden, 'visibleHere' => !in_array($country->getValue(), $hidden, true),
        ];
        unset($region);
        $vat = $fields[$name . '[vat_id]'] ?? [];

        return [
            'key' => $key, 'title' => (string) $block->getHeaderText(),
            'fields' => array_values($fields),
            'saved' => $saved, 'selected' => (string) $block->getAddressId(),
            'saveInAddressBook' => (bool) $block->getAddress()->getSaveInAddressBook(),
            'countryId' => $countryId,
            'vatId' => !empty($vat['validateVat']) ? $vat['id'] : '',
        ];
    }
}
