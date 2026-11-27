<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * What the product page header shows besides the form: the product's thumbnail and its storefront page.
 */
class ProductHeader implements ArgumentInterface
{
    public function __construct(
        private readonly Registry $registry,
        private readonly Image $images,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function getThumbnailUrl(): ?string
    {
        $product = $this->product();
        $file = $product?->getData('thumbnail') ?: $product?->getData('small_image') ?: $product?->getData('image');
        if (!$product || !$file || $file === 'no_selection') {
            return null;
        }

        return $this->images->init($product, 'product_listing_thumbnail')->setImageFile($file)->getUrl();
    }

    /**
     * The product page in the first store view it is sold in, when shoppers can open it at all.
     */
    public function getStorefrontUrl(): ?string
    {
        $product = $this->product();
        if (!$product || (int) $product->getStatus() !== Status::STATUS_ENABLED
            || !in_array((int) $product->getVisibility(), [Visibility::VISIBILITY_IN_CATALOG, Visibility::VISIBILITY_BOTH,
                Visibility::VISIBILITY_IN_SEARCH], true)) {
            return null;
        }
        foreach ($this->stores->getStores() as $store) {
            if (!$store->isActive() || !in_array((int) $store->getWebsiteId(), array_map('intval', $product->getWebsiteIds()), true)) {
                continue;
            }
            try {
                $copy = clone $product;
                $copy->setStoreId((int) $store->getId());
                $copy->unsetData('url');
                $copy->unsetData('request_path');

                return $copy->getUrlModel()->getUrl($copy, ['_scope' => (int) $store->getId(), '_nosid' => true]);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function product(): ?Product
    {
        $product = $this->registry->registry('current_product') ?? $this->registry->registry('product');

        return $product instanceof Product && $product->getId() ? $product : null;
    }
}
