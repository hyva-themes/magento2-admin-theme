<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * What a category's "Use Config Settings" fields fall back to on the storefront, so the form can show the inherited
 * value instead of an empty control: every sort option (Magento offers them all when the category lists none), the
 * configured default sort and the price step of the layered navigation. Display only; nothing here is posted.
 */
class InheritedSettings
{
    private const PRICE_STEP = 'catalog/layered_navigation/price_range_step';

    /**
     * Wire the catalog configuration that holds the inherited sort and price step settings.
     *
     * @param CatalogConfig $catalogConfig
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly CatalogConfig $catalogConfig,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * The sort options a category without its own offers, and the configured default sort.
     *
     * @param int $storeId
     * @return array{on: list<string>, default: string}
     */
    public function sortBy(int $storeId): array
    {
        $options = array_map('strval', array_keys($this->catalogConfig->getAttributeUsedForSortByArray()));
        $default = (string) $this->catalogConfig->getProductListDefaultSortBy($storeId ?: null);

        return ['on' => $options, 'default' => in_array($default, $options, true) ? $default : ($options[0] ?? '')];
    }

    /**
     * The configured layered navigation price step for the store, or the default scope's for store 0.
     *
     * @param int $storeId
     * @return string
     */
    public function priceStep(int $storeId): string
    {
        $value = $storeId
            ? $this->scopeConfig->getValue(self::PRICE_STEP, ScopeInterface::SCOPE_STORE, $storeId)
            : $this->scopeConfig->getValue(self::PRICE_STEP);

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
