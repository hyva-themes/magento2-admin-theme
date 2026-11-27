<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\ScopedTierPriceEdit;
use Hyva\AdminCompatibility\Model\Product\ScopedTierPrices;
use Hyva\AdminCompatibility\Model\Product\Translator\FixedProductTax;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Backend\TierPrice\UpdateHandler;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;

class ScopedTierPriceSave
{
    private ?Product $preparedFor = null;
    private array $prices = [];
    private array $originalPrices = [];
    private ?string $revision = null;

    public function __construct(
        private readonly Http $request,
        private readonly ScopedTierPrices $tiers,
        private readonly ScopedTierPriceEdit $edits
    ) {
    }

    public function aroundInitialize(Helper $subject, callable $proceed, Product $product): Product
    {
        $token = $this->request->getPostValue(ScopedTierPrices::TOKEN);
        $receipt = $this->request->getPostValue(ScopedTierPriceEdit::PROOF);
        if ($this->request->getFullActionName() !== 'catalog_product_save' || ($token === null && $receipt === null)) {
            return $proceed($product);
        }

        $name = ScopedTierPrices::ATTRIBUTE;
        $type = $product->getTypeId();
        $store = (int) $product->getStoreId();
        $fields = $this->request->getPostValue('product');
        $defaults = $this->request->getPostValue('use_default', []);
        $prices = is_string($token) ? $this->tiers->preservedRows($product, $token) : null;
        if ($prices === null || $product->isReadonly() || !(int) $product->getId() || $store <= 0
            || (int) $this->request->getParam('id') !== (int) $product->getId()
            || (int) $this->request->getParam('store') !== $store || !in_array($store, $product->getStoreIds(), false)
            || $type !== $product->getOrigData('type_id')
            || (int) $product->getAttributeSetId() !== (int) $product->getOrigData('attribute_set_id')
            || !is_array($fields) || array_key_exists('type_id', $fields)
            || ($receipt === null && array_key_exists($name, $fields))
            || !is_array($defaults) || array_key_exists($name, $defaults)
        ) {
            throw $this->changed();
        }

        $edit = null;
        if ($receipt !== null) {
            if ($this->request->getPostValue(FixedProductTax::END) !== '1'
                || ($edit = $this->edits->prepare($product, $receipt, $fields[$name] ?? [], $prices)) === null
                || isset($edit['stale'])
            ) {
                throw $this->changed();
            }
        }
        try {
            $this->request->setPostValue('product', array_diff_key($fields, [$name => true]));
            $initialized = $proceed($product);
        } finally {
            $this->request->setPostValue('product', $fields);
        }
        if ($initialized !== $product || $initialized->getTypeId() !== $type
            || (int) $initialized->getStoreId() !== $store || $this->tiers->preservedRows($initialized, $token) !== $prices
            || $initialized->getData($name) !== []
        ) {
            throw $this->changed();
        }

        // Stock initialization turns an omitted tier input into an empty replacement.
        $this->originalPrices = $prices;
        $this->prices = $edit['rows'] ?? $prices;
        $this->revision = $edit['revision'] ?? null;
        $initialized->setData($name, $this->prices);
        $this->preparedFor = $initialized;
        return $initialized;
    }

    public function aroundExecute(UpdateHandler $subject, callable $proceed, $entity, $arguments = []): mixed
    {
        if ($this->preparedFor === null || $this->preparedFor !== $entity) {
            return $proceed($entity, $arguments);
        }
        if ($entity->getData(ScopedTierPrices::ATTRIBUTE) !== $this->prices) {
            throw $this->changed();
        }

        if ($this->revision !== null) {
            if (!$this->edits->lockMatches($entity, $this->revision)) {
                throw $this->changed();
            }
            return $this->saveWebsite($entity, $proceed, $arguments);
        }

        return $entity;
    }

    private function saveWebsite(Product $product, callable $proceed, array $arguments): Product
    {
        $name = ScopedTierPrices::ATTRIBUTE;
        $original = $product->getOrigData($name);
        $website = (int) $product->getStore()->getWebsiteId();
        $local = static fn (array $row): bool => (int) $row['website_id'] === $website;
        $protected = $this->edits->protectedRevision($product);
        // Magento's later store-view reload projects global fallback prices onto the current website.
        $product->setOrigData($name, array_values(array_filter($this->originalPrices, $local)));
        $product->setData($name, array_values(array_filter($this->prices, $local)));
        try {
            $saved = $proceed($product, $arguments);
            if (!hash_equals($protected, $this->edits->protectedRevision($product))) {
                throw $this->changed();
            }
            return $saved;
        } finally {
            $product->setOrigData($name, $original);
            $product->setData($name, $this->prices);
        }
    }

    private function changed(): LocalizedException
    {
        return new LocalizedException(__('The scoped price editor changed. Reload the product before saving.'));
    }
}
