<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Block\Adminhtml\Customer;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Directory\Model\CountryFactory;
use Psr\Log\LoggerInterface;

/**
 * Composite tab block for the customer edit "Addresses" tab.
 *
 * Renders the default billing / default shipping address summary cards
 * (legacy parity) above the Hyva ListGrid child that lists all customer
 * addresses. Customer context is resolved from the `id` URL parameter of
 * the customer edit page.
 *
 * This block is intentionally scoped to summary data + child composition.
 * The Add / Edit form itself is a separate concern — the next agent will
 * wire a modal (see `project/003b-feat-customer-address-form/state.md`)
 * that listens for `hyva:open-address-form` CustomEvents dispatched by the
 * Add button and the summary card Edit buttons in the accompanying template.
 */
class AddressTab extends Template
{
    private ?int $resolvedCustomerId = null;
    /** @var array<string, AddressInterface|null>|null */
    private ?array $defaultAddressesCache = null;

    public function __construct(
        Context $context,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AddressRepositoryInterface $addressRepository,
        private readonly CountryFactory $countryFactory,
        private readonly LoggerInterface $logger,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Resolve the customer id for the current request. Uses the standard
     * `id` URL parameter that `customer/index/edit` receives.
     */
    public function getCustomerId(): int
    {
        if ($this->resolvedCustomerId !== null) {
            return $this->resolvedCustomerId;
        }
        foreach (['id', 'customer_id', 'parent_id'] as $paramName) {
            $value = (int) $this->getRequest()->getParam($paramName);
            if ($value > 0) {
                $this->resolvedCustomerId = $value;
                return $value;
            }
        }
        $this->resolvedCustomerId = 0;
        return 0;
    }

    /**
     * Return `{ billing: AddressInterface|null, shipping: AddressInterface|null }`
     * for the current customer, cached per-request.
     *
     * @return array{billing: AddressInterface|null, shipping: AddressInterface|null}
     */
    private function getDefaultAddresses(): array
    {
        if ($this->defaultAddressesCache !== null) {
            return $this->defaultAddressesCache;
        }

        $result = ['billing' => null, 'shipping' => null];
        $customerId = $this->getCustomerId();
        if ($customerId <= 0) {
            $this->defaultAddressesCache = $result;
            return $result;
        }

        try {
            $customer = $this->customerRepository->getById($customerId);
            $result['billing'] = $this->loadAddressById((int) $customer->getDefaultBilling());
            $result['shipping'] = $this->loadAddressById((int) $customer->getDefaultShipping());
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva customer address tab: default addresses lookup failed: ' . $e->getMessage(),
                ['customer_id' => $customerId, 'exception' => $e]
            );
        }

        $this->defaultAddressesCache = $result;
        return $result;
    }

    private function loadAddressById(int $addressId): ?AddressInterface
    {
        if ($addressId <= 0) {
            return null;
        }
        try {
            return $this->addressRepository->getById($addressId);
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Hyva customer address tab: address lookup failed: ' . $e->getMessage(),
                ['address_id' => $addressId]
            );
            return null;
        }
    }

    /**
     * Billing summary for the default billing address, ready for the template.
     *
     * @return array{lines: list<string>, phone: string, exists: bool, id: int}
     */
    public function getDefaultBillingSummary(): array
    {
        return $this->buildSummary($this->getDefaultAddresses()['billing'] ?? null);
    }

    /**
     * Shipping summary for the default shipping address, ready for the template.
     *
     * @return array{lines: list<string>, phone: string, exists: bool, id: int}
     */
    public function getDefaultShippingSummary(): array
    {
        return $this->buildSummary($this->getDefaultAddresses()['shipping'] ?? null);
    }

    /**
     * Flatten an Address service object into display lines + phone.
     *
     * @return array{lines: list<string>, phone: string, exists: bool, id: int}
     */
    private function buildSummary(?AddressInterface $address): array
    {
        if ($address === null) {
            return ['lines' => [], 'phone' => '', 'exists' => false, 'id' => 0];
        }

        $name = trim(implode(' ', array_filter([
            (string) $address->getFirstname(),
            (string) $address->getLastname(),
        ])));

        $streetLines = [];
        $street = $address->getStreet();
        if (is_array($street)) {
            foreach ($street as $line) {
                $line = trim((string) $line);
                if ($line !== '') {
                    $streetLines[] = $line;
                }
            }
        } elseif (is_string($street) && $street !== '') {
            $streetLines[] = $street;
        }

        $cityLine = trim(implode(' ', array_filter([
            (string) $address->getCity(),
            (string) $address->getRegion()?->getRegion(),
            (string) $address->getPostcode(),
        ])));

        $countryName = '';
        $countryId = (string) $address->getCountryId();
        if ($countryId !== '') {
            try {
                $countryName = (string) $this->countryFactory->create()->loadByCode($countryId)->getName();
            } catch (\Throwable $e) {
                $countryName = $countryId;
            }
        }

        $lines = array_values(array_filter(array_merge(
            $name !== '' ? [$name] : [],
            $streetLines,
            $cityLine !== '' ? [$cityLine] : [],
            $countryName !== '' ? [$countryName] : []
        )));

        return [
            'lines'  => $lines,
            'phone'  => (string) $address->getTelephone(),
            'exists' => true,
            'id'     => (int) $address->getId(),
        ];
    }
}
