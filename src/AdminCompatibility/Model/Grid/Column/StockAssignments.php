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
        private readonly PluginListInterface $plugins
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
            if ($column->getContext()->getNamespace() === 'product_listing') {
                $this->warmProductTypes($dataSource['data']['items'] ?? []);
            }
            return $column->prepareDataSource($dataSource);
        } finally {
            $this->assignments = $previous;
        }
    }

    private function warmProductTypes(array $items): void
    {
        $typeCache = GetProductTypesBySkusCache::class;
        if (count($items) < 2 || $this->objectConfig->getPreference(GetProductTypesBySkusInterface::class) !== $typeCache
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

        $skus = array_unique(array_map(
            static fn (string $sku): string => htmlspecialchars_decode($sku, ENT_QUOTES | ENT_SUBSTITUTE),
            array_filter(array_column($items, 'sku'), 'is_string')
        ));
        if (count($skus) > 1) {
            $productTypes = $this->objects->get(GetProductTypesBySkusInterface::class);
            if ($productTypes::class === $typeCache) {
                $productTypes->execute($skus);
            }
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
