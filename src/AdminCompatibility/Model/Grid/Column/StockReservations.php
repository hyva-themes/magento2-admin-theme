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
use Magento\InventoryReservations\Model\ResourceModel\GetReservationsQuantity;
use Magento\InventoryReservations\Model\ResourceModel\GetReservationsQuantityBySkuList;
use Magento\InventoryReservationsApi\Model\GetReservationsQuantityBySkuListInterface;

class StockReservations
{
    private ?array $skus = null;

    private array $quantities = [];

    public function __construct(
        private readonly ObjectManagerInterface $objects,
        private readonly ConfigInterface $objectConfig,
        private readonly PluginListInterface $plugins
    ) {
    }

    /**
     * @param string[] $skus
     */
    public function collect(array $skus, callable $callback): mixed
    {
        [$previousSkus, $previousQuantities] = [$this->skus, $this->quantities];
        $skus = array_flip(array_map('strval', $skus));
        $this->skus = count($skus) > 1 && $this->canBatch() ? $skus : null;
        $this->quantities = [];
        try {
            return $callback();
        } finally {
            [$this->skus, $this->quantities] = [$previousSkus, $previousQuantities];
        }
    }

    public function aroundExecute(GetReservationsQuantity $subject, callable $proceed, string $sku, int $stockId): float
    {
        if ($this->skus === null || !isset($this->skus[$sku])
            || !in_array(GetReservationsQuantity::class, [$subject::class, get_parent_class($subject)], true)
        ) {
            return $proceed($sku, $stockId);
        }
        $this->quantities[$stockId] ??= $this->load($stockId);
        return $this->quantities[$stockId][$sku] ?? $proceed($sku, $stockId);
    }

    private function canBatch(): bool
    {
        $service = GetReservationsQuantityBySkuList::class;
        return interface_exists(GetReservationsQuantityBySkuListInterface::class) && class_exists($service)
            && $this->objectConfig->getPreference(GetReservationsQuantityBySkuListInterface::class) === $service
            && !$this->plugins->getNext($service, 'execute');
    }

    private function load(int $stockId): array
    {
        $quantities = $this->objects->get(GetReservationsQuantityBySkuListInterface::class)
            ->execute(array_map('strval', array_keys($this->skus)), $stockId);

        // Reservation rows whose SKU differs from the grid SKU only in collation-equal ways come back under their
        // own key; the single-SKU query would count them, so leave those stocks to it.
        return array_diff_key($quantities, $this->skus) ? [] : $quantities;
    }
}
