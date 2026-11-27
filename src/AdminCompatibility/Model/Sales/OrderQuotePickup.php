<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Framework\Module\Manager;
use Magento\InventoryApi\Api\Data\SourceInterface;
use Magento\InventoryInStorePickupSalesAdminUi\Model\GetPickupSourcesFactory;
use Magento\InventoryInStorePickupSalesAdminUi\Model\SourceToQuoteAddressFactory;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;

class OrderQuotePickup
{
    public const METHOD = 'instore_pickup';
    public const PARAM = 'pickup_location_source';
    private const SESSION_KEY = 'hyva_admin_order_pickup_location';

    public function __construct(
        private readonly QuoteSession $session,
        private readonly Manager $modules,
        private readonly StockResolverInterface $stocks,
        private readonly GetPickupSourcesFactory $pickupSources,
        private readonly SourceToQuoteAddressFactory $sourceAddress
    ) {
    }

    /** @return array<string, SourceInterface> */
    public function locations(Quote $quote): array
    {
        if (!$this->modules->isEnabled('Magento_InventoryInStorePickupSalesAdminUi')) {
            return [];
        }

        $stock = $this->stocks->execute(SalesChannelInterface::TYPE_WEBSITE, $quote->getStore()->getWebsite()->getCode());
        $locations = [];
        foreach ($this->pickupSources->create()->execute((int) $stock->getStockId()) as $source) {
            if ($source->isEnabled()) {
                $locations[$source->getSourceCode()] = $source;
            }
        }

        return $locations;
    }

    public function remember(Quote $quote, ?string $code): void
    {
        if ($code === null) {
            $this->session->unsetData(self::SESSION_KEY);
            return;
        }
        $this->session->setData(self::SESSION_KEY, [$this->scope($quote), $code]);
    }

    public function selected(Quote $quote, ?array $locations = null): ?SourceInterface
    {
        if ($quote->isVirtual() || $quote->getShippingAddress()->getShippingMethod() !== self::METHOD) {
            return null;
        }
        [$scope, $code] = $this->session->getData(self::SESSION_KEY) ?? [null, null];
        return $scope === $this->scope($quote) && is_string($code)
            ? ($locations ?? $this->locations($quote))[$code] ?? null : null;
    }

    public function address(Quote $quote, SourceInterface $source): Address
    {
        return $this->sourceAddress->create()->convert($source, $quote->getShippingAddress());
    }

    private function scope(Quote $quote): array
    {
        return [(int) $quote->getId(), (int) $quote->getStoreId(), (int) $quote->getShippingAddress()->getId()];
    }
}
