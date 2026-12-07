<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Hyva\AdminCompatibility\Model\Form\SingleCheckboxValue;
use Magento\Customer\Api\CustomerMetadataInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Customer\Mapper;

/**
 * The account fields a customer save posts when a tab saves something else (newsletter, a module's tab): the stored
 * record, so Magento's save keeps it unchanged.
 */
class CurrentAccount
{
    public function __construct(
        private readonly CustomerMetadataInterface $metadata,
        private readonly Mapper $mapper
    ) {
    }

    public function post(CustomerInterface $customer): array
    {
        $snapshot = $this->mapper->toFlatArray($customer);
        $data = [
            'entity_id' => (string) $customer->getId(),
            'website_id' => (string) $customer->getWebsiteId(),
        ];
        if ($customer->getStoreId() !== null) {
            $data['store_id'] = (string) $customer->getStoreId();
        }
        // Magento compacts omitted boolean fields to false, so each one posts its stored meaning.
        foreach ($this->metadata->getAttributes('adminhtml_customer') as $attribute) {
            if ($attribute->getFrontendInput() === 'boolean') {
                $code = $attribute->getAttributeCode();
                $data[$code] = SingleCheckboxValue::isFalse($snapshot[$code] ?? null)
                    || in_array(strtolower((string) $snapshot[$code]), ['false', 'off', 'no'], true) ? '0' : '1';
            }
        }

        return $data;
    }
}
