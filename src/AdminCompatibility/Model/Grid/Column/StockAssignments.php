<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Framework\Interception\PluginListInterface;
use Magento\Framework\ObjectManager\ConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\InventoryCatalog\Model\Cache\ProductTypesBySkusStorage;
use Magento\InventoryCatalog\Model\ResourceModel\GetProductTypesBySkus;
use Magento\InventoryCatalog\Model\ResourceModel\GetProductTypesBySkusCache;
use Magento\InventoryCatalogApi\Model\GetProductTypesBySkusInterface;
use Magento\InventoryConfiguration\Model\GetLegacyStockItemsCache;
use Magento\InventoryConfiguration\Model\GetLegacyStockItemsInterface;
use Magento\InventorySalesAdminUi\Model\ResourceModel\GetStockIdsBySourceCodes;
use Magento\InventorySalesAdminUi\Model\ResourceModel\GetStockNamesByIds;
use Magento\InventorySalesAdminUi\Ui\Component\Listing\Column\SalableQuantity;

class StockAssignments implements BatchDataSourceInterface
{
    private ?array $assignments = null;

    public function __construct(
        private readonly Serialize $serializer,
        private readonly ObjectManagerInterface $objects,
        private readonly ConfigInterface $objectConfig,
        private readonly PluginListInterface $plugins,
        private readonly StockReservations $reservations
    ) {
    }

    public function supportsBatch(UiComponentInterface $column): bool
    {
        return $column::class === SalableQuantity::class;
    }

    public function prepareDataSource(UiComponentInterface $column, array $dataSource): array
    {
        $previous = $this->assignments;
        $this->assignments = [];
        try {
            if ($column->getContext()->getNamespace() !== 'product_listing') {
                return $column->prepareDataSource($dataSource);
            }
            $skus = $this->pageSkus($dataSource['data']['items'] ?? []);
            $this->warmProductTypes($skus);
            $this->warmLegacyStockItems($skus);
            return $this->reservations->collect($skus, static fn (): array => $column->prepareDataSource($dataSource));
        } finally {
            $this->assignments = $previous;
        }
    }

    private function pageSkus(array $items): array
    {
        return array_values(array_unique(array_map(
            static fn (string $sku): string => htmlspecialchars_decode($sku, ENT_QUOTES | ENT_SUBSTITUTE),
            array_filter(array_column($items, 'sku'), 'is_string')
        )));
    }

    private function warmProductTypes(array $skus): void
    {
        $typeCache = GetProductTypesBySkusCache::class;
        if (count($skus) < 2 || $this->objectConfig->getPreference(GetProductTypesBySkusInterface::class) !== $typeCache
            || !class_exists($typeCache)
        ) {
            return;
        }

        $arguments = $this->objectConfig->getArguments($typeCache) ?? [];
        foreach ([
            'getProductTypesBySkus' => [GetProductTypesBySkus::class, ['execute']],
            'cache' => [ProductTypesBySkusStorage::class, ['get', 'set']],
        ] as $key => [$service, $methods]) {
            $argument = $arguments[$key] ?? [];
            if (($argument['_i_'] ?? $argument['instance'] ?? $service) !== $service
                || $this->objectConfig->getPreference($service) !== $service
            ) {
                return;
            }
            foreach ($methods as $method) {
                if ($this->plugins->getNext($service, $method)) {
                    return;
                }
            }
        }

        $productTypes = $this->objects->get(GetProductTypesBySkusInterface::class);
        if ($productTypes::class === $typeCache) {
            $productTypes->execute($skus);
        }
    }

    private function warmLegacyStockItems(array $skus): void
    {
        $stockItemsCache = GetLegacyStockItemsCache::class;
        if (count($skus) > 1 && interface_exists(GetLegacyStockItemsInterface::class) && class_exists($stockItemsCache)
            && $this->objectConfig->getPreference(GetLegacyStockItemsInterface::class) === $stockItemsCache
        ) {
            $this->objects->get(GetLegacyStockItemsInterface::class)->execute($skus);
        }
    }

    public function aroundExecute(
        GetStockIdsBySourceCodes|GetStockNamesByIds $subject,
        callable $proceed,
        array $criteria
    ): array {
        if ($this->assignments === null) {
            return $proceed($criteria);
        }
        $key = $this->serializer->serialize($criteria);
        return $this->assignments[$subject::class][$key] ??= $proceed($criteria);
    }
}
