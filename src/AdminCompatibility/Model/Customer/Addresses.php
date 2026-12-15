<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Hyva\AdminCompatibility\Model\Grid\UiListing;
use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\Request\Http;

class Addresses
{
    public const ROUTE = 'customer/index/edit';
    public const ID = 'address_id';
    public const MARKER = 'hyva_customer_address_action';
    public const LISTING_NAMESPACE = 'customer_address_listing';
    public const VIEW = 'addresses';

    public function __construct(
        private readonly UiListing $listing,
        private readonly AddressForm $form,
        private readonly AddressRepositoryInterface $addresses,
        private readonly CustomerRepositoryInterface $customers,
        private readonly UrlInterface $urls,
        private readonly AddressDraft $drafts
    ) {
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared route parameter helper.
    public static function params(int $customer): array
    {
        return ['id' => $customer, Activity::VIEW => self::VIEW];
    }

    public function prepare(Http $request, int $id): ?array
    {
        $address = $request->getParam(self::ID);
        if (!$id || ($address !== null && ((!is_string($address) && !is_int($address))
            || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', (string) $address)))
        ) {
            return null;
        }
        $params = self::params($id);
        $listingUrl = $this->urls->getUrl(self::ROUTE, $params);
        $previous = $request->getUserParams();
        $request->setParam('parent_id', $id);
        try {
            if ($address === null) {
                return $this->listing->prepare($request) ? [
                    'grid' => $this->listing->getGrid() + [
                        'routeParams' => $params, 'primaryColumn' => 'street', 'compactColumns' => ['city', 'country_id'],
                    ],
                    'addAddressUrl' => $this->urls->getUrl(self::ROUTE, $params + [self::ID => 0]),
                ] : null;
            }

            $address = (int) $address;
            if ($address && (int) $this->addresses->getById($address)->getCustomerId() !== $id) {
                return null;
            }
            $request->setParam('entity_id', $address ?: null);
            if (!$address && $request->getParam('entity_id') !== null) {
                return null;
            }
            $draft = $this->drafts->prepare($request, $id, $address);
            $form = $this->form->prepare($this->customers->getById($id), $address, $draft);

            return $form === null ? null : ['addressForm' => $form + ['backUrl' => $listingUrl]];
        } finally {
            $request->clearParams()->setParams($previous);
        }
    }
}
