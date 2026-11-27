<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\AdvancedInventoryDraft;
use Hyva\AdminCompatibility\Model\Product\ScopedInventory;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\CatalogInventory\Observer\SaveInventoryDataObserver;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;

class ScopedInventorySave
{
    private ?Product $preserveFor = null;
    private ?Product $savingLegacyStockFor = null;

    public function __construct(
        private readonly Http $request,
        private readonly ScopedInventory $inventory,
        private readonly AdvancedInventoryDraft $draft
    ) {
    }

    public function aroundInitialize(Helper $helper, callable $proceed, Product $product): Product
    {
        if ($this->request->getFullActionName() !== 'catalog_product_save') {
            return $proceed($product);
        }
        $retry = $this->request->getPostValue(AdvancedInventoryDraft::RETRY);
        if ($retry !== null && ((int) $this->request->getParam('id') !== (int) $product->getId()
            || (int) $this->request->getParam('store') || !$this->draft->matches($product, $retry))
        ) {
            throw new LocalizedException(__('Inventory changed after this draft was opened. Review the current values before saving.'));
        }
        $token = $this->request->getPostValue(ScopedInventory::MARKER);
        if ($token === null) {
            return $proceed($product);
        }

        $multiSource = $this->inventory->isMultiSource();
        $store = (int) $product->getStoreId();
        $type = $product->getTypeId();
        $sku = $product->getSku();
        $fields = $this->request->getPostValue('product', []);
        if (!is_string($token) || !$product->getId() || $store <= 0 || !is_string($sku) || $sku === '' || $product->isReadonly()
            || (int) $this->request->getParam('id') !== (int) $product->getId()
            || (int) $this->request->getParam('store') !== $store || !in_array($store, $product->getStoreIds(), false)
            || $type !== $product->getOrigData('type_id')
            || (int) $product->getAttributeSetId() !== (int) $product->getOrigData('attribute_set_id')
            || !$this->inventory->matches($product, $multiSource, $token)
            || ($multiSource && (!$this->allowsPreservingInventory($fields) || array_key_exists('sources', $this->request->getParams())))
        ) {
            throw new LocalizedException(__('The product inventory editor changed. Reload the product before saving.'));
        }

        $initialized = $proceed($product);
        if (!$multiSource) {
            return $initialized;
        }

        $weight = (string) $initialized->getData('product_has_weight');
        if ($initialized !== $product || $initialized->getSku() !== $sku || $initialized->getTypeId() !== $type
            || (int) $initialized->getStoreId() !== $store || !$this->inventory->matches($initialized, true, $token)
            || ($type === Type::TYPE_SIMPLE && $weight !== '1') || ($type === Type::TYPE_VIRTUAL && $weight !== '0')
        ) {
            throw new LocalizedException(__('The product inventory editor changed. Reload the product before saving.'));
        }

        $initialized->setStockData(null);
        $this->preserveFor = $initialized;
        return $initialized;
    }

    public function aroundExecute(ObserverInterface $subject, callable $proceed, Observer $observer): void
    {
        if ($this->preserveFor === null || $this->preserveFor !== $observer->getEvent()->getProduct()) {
            $proceed($observer);
            return;
        }
        if (!$subject instanceof SaveInventoryDataObserver) {
            return;
        }

        // Keep Magento's catalog stock observers and their reindexing on the save path.
        $previous = $this->savingLegacyStockFor;
        $this->savingLegacyStockFor = $this->preserveFor;
        try {
            $proceed($observer);
        } finally {
            $this->savingLegacyStockFor = $previous;
        }
    }

    public function aroundUpdateStockItemBySku(
        StockRegistryInterface $registry,
        callable $proceed,
        $productSku,
        StockItemInterface $stockItem
    ) {
        if ($this->savingLegacyStockFor && $productSku === $this->savingLegacyStockFor->getSku()) {
            return $stockItem->getItemId();
        }
        return $proceed($productSku, $stockItem);
    }

    private function allowsPreservingInventory(mixed $fields): bool
    {
        return is_array($fields) && !array_intersect_key($fields, [
            'stock_data' => true, 'quantity_and_stock_status' => true, 'stock_item' => true, 'sku' => true, 'type_id' => true,
        ]);
    }
}
