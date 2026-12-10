<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Model\Product\Translator\AdvancedPricing;
use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Backend\Tierprice;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\UiComponentInterface;

class ScopedTierPrices
{
    public const TOKEN = 'hyva_admin_scoped_tier_prices';
    public const ATTRIBUTE = ProductAttributeInterface::CODE_TIER_PRICE;

    public function __construct(
        private readonly ScopedSaveToken $tokens,
        private readonly AdvancedPricing $pricing,
        private readonly ScopedTierPriceEdit $edits
    ) {
    }

    public function prepare(Product $product, UiComponentInterface $form, array $source): ?array
    {
        $attribute = $product->getResource()->getAttribute(self::ATTRIBUTE);
        $applyTo = $attribute ? (array) $attribute->getApplyTo() : [];
        if ($applyTo && !in_array($product->getTypeId(), $applyTo, true) && $product->getOrigData(self::ATTRIBUTE) === null
            && !array_key_exists(self::ATTRIBUTE, (array) ($source['product'] ?? []))
        ) {
            // Magento neither loads nor saves tier prices for this product type, so there is nothing to keep.
            return ['marker' => null, 'editProof' => null, 'group' => []];
        }
        $loaded = $this->loaded($product);
        $prepared = $source['product'][self::ATTRIBUTE] ?? [];
        if ($loaded === null || !is_array($prepared) || !$this->matchesPrepared($loaded['rows'], $prepared)) {
            return null;
        }
        $section = $form->getComponent(AdvancedPricing::SECTION);
        $website = $loaded['website'];
        $group = $prepared || $website ? $this->pricing->translate($section, $source, $product, $website) : [];
        if ($prepared && empty($group['pricingRows']) && empty($group['websiteEditor'])) {
            return null;
        }
        $group ??= [];
        $edit = isset($group['websiteEditor'])
            ? $this->edits->issue($product, $group['websiteEditor']['data']['collections'][0], $loaded['rows']) : null;
        if (isset($group['websiteEditor']) && $edit === null) {
            return null;
        }
        if (empty($group['pricingRows']) && $edit === null) {
            $group = [];
        }

        return [
            'marker' => $this->tokens->issue($product, $loaded['purpose']),
            'editProof' => $edit,
            'group' => $group ? $group + [
                'id' => AdvancedPricing::SECTION,
                'sortOrder' => (int) $section->getData('config/sortOrder'),
                'fields' => [],
            ] : [],
        ];
    }

    public function preservedRows(Product $product, string $token): ?array
    {
        $loaded = $this->loaded($product);
        return $loaded !== null && $this->tokens->matches($product, $loaded['purpose'], $token) ? $loaded['rows'] : null;
    }

    private function matchesPrepared(array $loaded, array $prepared): bool
    {
        $indexed = array_column($prepared, null, 'price_id');
        if (count($loaded) !== count($prepared) || count($prepared) !== count($indexed)) {
            return false;
        }
        foreach ($loaded as $row) {
            $original = $row;
            // Magento's General modifier formats these two values for the UI.
            $row['price'] = isset($row['price'])
                ? number_format((float) $row['price'], PriceCurrencyInterface::DEFAULT_PRECISION, '.', '')
                : '';
            $row['price_qty'] = (float) $row['price_qty'];
            $candidate = $indexed[$row['price_id']] ?? null;
            if ($candidate !== $row && $candidate !== $original) {
                return false;
            }
        }
        return true;
    }

    private function loaded(Product $product): ?array
    {
        $attribute = $product->getResource()->getAttribute(self::ATTRIBUTE);
        $backend = $attribute ? $attribute->getBackend() : null;
        $rows = $product->getOrigData(self::ATTRIBUTE);
        if (!$product->getId() || !(int) $product->getStoreId() || !$backend
            || !in_array($backend::class, [Tierprice::class, Tierprice::class . '\\Interceptor'], true)
            || !is_array($rows) || !array_is_list($rows)
        ) {
            return null;
        }
        $website = $attribute->isScopeGlobal() ? 0 : (int) $product->getStore()->getWebsiteId();
        $identities = [];
        foreach ($rows as $row) {
            $percentage = $row['percentage_value'] ?? null;
            if (!is_array($row)
                || !$this->isId($row['price_id'] ?? null) || (int) $row['price_id'] < 1
                || !$this->isId($row['website_id'] ?? null) || !in_array((int) $row['website_id'], [0, $website], true)
                || !$this->isId($row['cust_group'] ?? null)
                || !is_numeric($row['price_qty'] ?? null) || (float) $row['price_qty'] <= 0
                || ($percentage !== null && (!is_numeric($percentage) || (float) $percentage < 0 || (float) $percentage > 100))
                || (!(float) $percentage && (!is_numeric($row['price'] ?? null) || (float) $row['price'] < 0))
                || isset($identities[(int) $row['price_id']])
            ) {
                return null;
            }
            $identities[(int) $row['price_id']] = true;
        }

        return ['rows' => $rows, 'website' => $website, 'purpose' => self::TOKEN . ':' . $product->getTypeId() . ':' . $website];
    }

    private function isId(mixed $value): bool
    {
        return (is_int($value) || is_string($value)) && ctype_digit((string) $value);
    }
}
