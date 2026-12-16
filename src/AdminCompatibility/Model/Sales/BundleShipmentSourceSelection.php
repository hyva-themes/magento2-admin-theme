<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Inventory\InventorySources;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\InventoryApi\Api\GetSourcesAssignedToStockOrderedByPriorityInterface;
use Magento\InventoryConfigurationApi\Api\GetStockItemConfigurationInterface;
use Magento\InventorySalesApi\Model\GetSkuFromOrderItemInterface;
use Magento\InventorySalesApi\Model\StockByWebsiteIdResolverInterface;
use Magento\InventoryShipping\Model\GetItemsToDeductFromShipment;
use Magento\InventorySourceSelectionApi\Model\GetInStockSourceItemsBySkusAndSortedSource;
use Magento\InventorySourceSelectionApi\Model\GetSourceItemQtyAvailableInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item;
use Magento\Sales\Model\Order\Shipment;
use Magento\Sales\Model\Order\ShipmentFactory;

class BundleShipmentSourceSelection
{
    public function __construct(
        private readonly InventorySources $inventory,
        private readonly Json $serializer,
        private readonly ShipmentFactory $shipments
    ) {
    }

    public function hasTogetherBundles(Order $order): bool
    {
        foreach ($order->getAllVisibleItems() as $item) {
            if ($this->isTogetherBundle($item)) {
                return true;
            }
        }

        return false;
    }

    public function project(Order $order, array $data): ?array
    {
        if (!$this->hasTogetherBundles($order)) {
            return $data;
        }

        $stockId = $this->stockId($order);
        $sources = $this->enabledSources($stockId);
        $sourceCodes = array_column($data['sourceCodes'] ?? [], null, 'value');
        $seen = $items = [];
        foreach ($data['items'] ?? [] as $row) {
            $item = $order->getItemById((int) ($row['orderItemId'] ?? 0));
            if (!$item instanceof Item || !$this->isTogetherBundle($item)) {
                $items[] = $row;
                continue;
            }

            $id = (int) $item->getId();
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $remaining = $this->remaining($item);
            if ($item->getLockedDoShip() || $remaining <= 0) {
                continue;
            }
            $components = $this->components($item, $stockId);
            if ($components === null) {
                return null;
            }
            $rows = $this->capacities($item, $remaining, $components, $sources);
            foreach ($rows as $source) {
                $code = $source['sourceCode'];
                $sourceCodes[$code] ??= ['value' => $code, 'label' => $source['sourceName']];
            }
            $items[] = [
                'orderItemId' => $id,
                'sku' => (string) $item->getSku(),
                'qtyToShip' => $remaining,
                'sources' => $rows,
                'isManageStock' => (bool) $components,
                'components' => array_values($components),
            ] + $row;
        }

        return ['items' => $items, 'sourceCodes' => array_values($sourceCodes)] + $data;
    }

    public function permits(Order $order, string $sourceCode, array $quantities): bool
    {
        if (!$order->canShip() || !$this->hasTogetherBundles($order)
            || !$this->inventory->has(GetItemsToDeductFromShipment::class)
        ) {
            return false;
        }

        $requested = [];
        foreach ($quantities as $id => $quantity) {
            $item = preg_match('/\A[1-9][0-9]*\z/', (string) $id) ? $order->getItemById((int) $id) : null;
            if (!$item instanceof Item || $item->getIsVirtual() || $item->getLockedDoShip() || $item->isDummy(true)
                || !is_numeric($quantity) || !is_finite((float) $quantity) || $quantity < 0
                || $quantity > $this->remaining($item)
                || (!$item->getIsQtyDecimal() && floor((float) $quantity) !== (float) $quantity)
            ) {
                return false;
            }
            if ($quantity > 0) {
                $requested[(int) $id] = (float) $quantity;
            }
        }
        if (!$requested) {
            return false;
        }

        try {
            $stockId = $this->stockId($order);
            if (!isset($this->enabledSources($stockId)[$sourceCode])) {
                return false;
            }
            $shipment = $this->shipments->create($order, $requested);
            if (!$shipment instanceof Shipment) {
                return false;
            }
            $prepared = [];
            foreach ($shipment->getAllItems() as $item) {
                $prepared[(int) $item->getOrderItemId()] = (float) $item->getQty();
            }
            foreach ($requested as $id => $quantity) {
                if (($prepared[$id] ?? null) !== $quantity) {
                    return false;
                }
            }

            $demand = [];
            $configuration = $this->inventory->get(GetStockItemConfigurationInterface::class);
            foreach ($this->inventory->get(GetItemsToDeductFromShipment::class)->execute($shipment) as $item) {
                $sku = $item->getSku();
                if ($configuration->execute($sku, $stockId)->isManageStock()) {
                    $key = $this->normalizeSku($sku);
                    $demand[$key] ??= ['sku' => $sku, 'qty' => 0.0];
                    $demand[$key]['qty'] += $item->getQty();
                }
            }
            $stock = $this->availability($demand, [$sourceCode]);
            foreach ($demand as $key => ['qty' => $quantity]) {
                if ($quantity > ($stock[$sourceCode][$key] ?? 0.0)) {
                    return false;
                }
            }

            return true;
        } catch (LocalizedException | \InvalidArgumentException) {
            return false;
        }
    }

    private function isTogetherBundle(Item $item): bool
    {
        return $item->getProductType() === 'bundle' && !$item->getParentItemId() && !$item->isShipSeparately() && !$item->getIsVirtual();
    }

    private function remaining(Item $item): float
    {
        $quantity = (float) $item->getQtyToShip();

        return $item->getIsQtyDecimal() ? $quantity : floor($quantity);
    }

    private function stockId(Order $order): int
    {
        $resolver = $this->inventory->get(StockByWebsiteIdResolverInterface::class);
        return (int) $resolver->execute((int) $order->getStore()->getWebsiteId())->getStockId();
    }

    private function enabledSources(int $stockId): array
    {
        $sources = [];
        $assigned = $this->inventory->get(GetSourcesAssignedToStockOrderedByPriorityInterface::class);
        foreach ($assigned->execute($stockId) as $source) {
            if ($source->isEnabled()) {
                $sources[$source->getSourceCode()] = $source;
            }
        }

        return $sources;
    }

    private function components(Item $parent, int $stockId): ?array
    {
        $managed = [];
        $skus = $this->inventory->get(GetSkuFromOrderItemInterface::class);
        $configuration = $this->inventory->get(GetStockItemConfigurationInterface::class);
        $physical = false;
        foreach ($parent->getChildrenItems() as $child) {
            if ($child->getIsVirtual() || $child->getLockedDoShip()) {
                continue;
            }
            $physical = true;
            $encoded = $child->getProductOptionByCode('bundle_selection_attributes');
            if (!is_string($encoded) || !$child->getProduct() || !$child->getId()
                || (int) $child->getParentItemId() !== (int) $parent->getId()
            ) {
                return null;
            }
            $attribute = $this->serializer->unserialize($encoded);
            $qty = $attribute['qty'] ?? null;
            if (!is_numeric($qty) || !is_finite((float) $qty) || $qty <= 0
                || (!$child->getIsQtyDecimal() && floor((float) $qty) !== (float) $qty)
            ) {
                return null;
            }
            $sku = $skus->execute($child);
            if (!$configuration->execute($sku, $stockId)->isManageStock()) {
                continue;
            }
            $key = $this->normalizeSku($sku);
            $managed[$key] ??= ['orderItemId' => (int) $child->getId(), 'sku' => $sku, 'perBundle' => 0.0];
            $managed[$key]['perBundle'] += (float) $qty;
        }

        return $physical ? $managed : null;
    }

    private function capacities(Item $item, float $remaining, array $components, array $sources): array
    {
        $stock = $this->availability($components, array_keys($sources));
        $result = [];
        $unallocated = $remaining;
        foreach ($sources as $code => $source) {
            $available = $components ? INF : $remaining;
            foreach ($components as $key => $component) {
                $available = min($available, ($stock[$code][$key] ?? 0.0) / $component['perBundle']);
            }
            $available = $item->getIsQtyDecimal() ? floor($available * 10000) / 10000 : floor($available);
            if ($available <= 0) {
                continue;
            }
            $deduct = min($available, $unallocated);
            $unallocated -= $deduct;
            $result[] = [
                'sourceCode' => $code,
                'sourceName' => $source->getName(),
                'qtyAvailable' => $available,
                'qtyToDeduct' => $deduct,
            ];
        }

        return $result;
    }

    private function availability(array $components, array $sources): array
    {
        $stock = [];
        if ($components && $sources) {
            $sourceItems = $this->inventory->get(GetInStockSourceItemsBySkusAndSortedSource::class);
            $availableQuantity = $this->inventory->get(GetSourceItemQtyAvailableInterface::class);
            foreach ($sourceItems->execute(array_column($components, 'sku'), $sources) as $item) {
                $stock[$item->getSourceCode()][$this->normalizeSku($item->getSku())] = max(
                    0.0,
                    min($item->getQuantity(), $availableQuantity->execute($item))
                );
            }
        }

        return $stock;
    }

    private function normalizeSku(string $sku): string
    {
        return mb_convert_case(trim($sku), MB_CASE_LOWER, 'UTF-8');
    }
}
