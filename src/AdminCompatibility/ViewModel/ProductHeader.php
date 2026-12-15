<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Catalog\Helper\Image;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * What the product page header shows besides the form: the product's thumbnail and storefront page, and the words
 * for its facts (price, dates, the store views a website sells in).
 */
class ProductHeader implements ArgumentInterface
{
    public function __construct(
        private readonly Registry $registry,
        private readonly Image $images,
        private readonly StoreManagerInterface $stores,
        private readonly PriceCurrencyInterface $prices,
        private readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * An amount in the scope's currency, without decimals when it is a whole amount (€ 549, € 8,50).
     */
    public function formatPrice(mixed $amount, int $storeId = 0): string
    {
        if (!is_numeric($amount)) {
            return '';
        }
        $amount = (float) $amount;
        $precision = abs($amount - round($amount)) < 0.005 ? 0 : 2;
        try {
            return (string) $this->prices->format($amount, false, $precision, $storeId ?: null);
        } catch (\Throwable) {
            return (string) round($amount, $precision);
        }
    }

    /**
     * A date as a short day and month (31 Dec), with the year when it is not this year.
     */
    public function formatShortDate(mixed $date): string
    {
        if (!is_string($date) || !preg_match('/\A\d{4}-\d{2}-\d{2}/', $date)) {
            return '';
        }
        try {
            $value = new \DateTimeImmutable(substr($date, 0, 10));
            $pattern = $value->format('Y') === date('Y') ? 'd MMM' : 'd MMM y';

            return (string) $this->timezone->formatDateTime($value, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE, null, 'UTC', $pattern);
        } catch (\Throwable) {
            return substr($date, 0, 10);
        }
    }

    /**
     * The names of the active store views a website sells in, of those the admin may see (the store manager's list,
     * which Adobe Commerce's website permissions narrow for a limited role).
     *
     * @return string[]
     */
    public function getStoreViewNames(int $websiteId): array
    {
        try {
            $this->stores->getWebsite($websiteId);
        } catch (\Throwable) {
            return [];
        }
        $names = [];
        foreach ($this->stores->getStores() as $store) {
            if ((int) $store->getWebsiteId() === $websiteId && $store->isActive()) {
                $names[] = (string) $store->getName();
            }
        }

        return $names;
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
