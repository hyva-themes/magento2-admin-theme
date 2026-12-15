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
use Magento\Framework\ObjectManagerInterface;
use Magento\InventoryApi\Api\Data\SourceInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;

/**
 * In-store pickup locations of an admin order draft.
 *
 * In-Store Pickup and the rest of MSI are often removed with a composer replace, and this class is built for every
 * order draft, so their classes are referenced by name and resolved only when the module is enabled.
 */
class OrderQuotePickup
{
    public const METHOD = 'instore_pickup';
    public const PARAM = 'pickup_location_source';
    private const SESSION_KEY = 'hyva_admin_order_pickup_location';
    private const MODULE = 'Magento_InventoryInStorePickupSalesAdminUi';
    private const STOCKS = \Magento\InventorySalesApi\Api\StockResolverInterface::class;
    private const PICKUP_SOURCES = \Magento\InventoryInStorePickupSalesAdminUi\Model\GetPickupSources::class;
    private const SOURCE_ADDRESS = \Magento\InventoryInStorePickupSalesAdminUi\Model\SourceToQuoteAddress::class;

    public function __construct(
        private readonly QuoteSession $session,
        private readonly Manager $modules,
        private readonly ObjectManagerInterface $objects
    ) {
    }

    /** @return array<string, SourceInterface> */
    public function locations(Quote $quote): array
    {
        if (!$this->modules->isEnabled(self::MODULE) || !class_exists(self::PICKUP_SOURCES)
            || !interface_exists(self::STOCKS)
        ) {
            return [];
        }

        $stock = $this->objects->get(self::STOCKS)
            ->execute(SalesChannelInterface::TYPE_WEBSITE, $quote->getStore()->getWebsite()->getCode());
        $locations = [];
        foreach ($this->objects->create(self::PICKUP_SOURCES)->execute((int) $stock->getStockId()) as $source) {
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
        // Only reached with a location from locations(), so the module is present.
        return $this->objects->create(self::SOURCE_ADDRESS)->convert($source, $quote->getShippingAddress());
    }

    private function scope(Quote $quote): array
    {
        return [(int) $quote->getId(), (int) $quote->getStoreId(), (int) $quote->getShippingAddress()->getId()];
    }
}
