<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Bundle\Model\Product\Type as BundleType;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Attribute\ScopeOverriddenValue;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\CustomOptions;
use Magento\CatalogInventory\Model\Stock\Item as StockItem;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Store\Model\Store;

class PreservedData
{
    /**
     * Product data the editor always submits from Magento's prepared record rather than through a field.
     */
    public const FIELDS = [
        'attribute_set_id', 'product_has_weight', 'category_ids', 'website_ids', 'stock_data',
        'quantity_and_stock_status', 'tier_price',
    ];

    private const EMPTY_DATES = [
        'last_translation_date', 'news_from_date', 'news_to_date', 'custom_design_from', 'custom_design_to',
    ];

    public function __construct(private readonly ScopeOverriddenValue $overridden)
    {
    }

    public function get(
        Product $product,
        array $source,
        bool $omitInventory = false,
        bool $scopedOptionTitles = false,
        array $rendered = []
    ): ?array {
        $record = $source['product'];
        $scoped = (int) $product->getStoreId() !== Store::DEFAULT_STORE_ID;
        $options = $this->getCustomOptions($product, $record);
        if ($options === null || ($scoped && $options && !$scopedOptionTitles)) {
            return null;
        }
        $stock = $record['stock_data'] ?? [];
        $quantityAndStockStatus = $record['quantity_and_stock_status'] ?? [];
        $stockItem = $product->getExtensionAttributes()?->getStockItem();
        $hasStock = $stockItem instanceof StockItem && $stockItem->getItemId()
            && (int) $stockItem->getProductId() === (int) $product->getId();
        if ($scoped && !$omitInventory) {
            if (!$hasStock) {
                return null;
            }
            $stock = $stockItem->getData();
            $quantityAndStockStatus = array_intersect_key($stock, ['qty' => true, 'is_in_stock' => true]);
        } elseif ($hasStock) {
            $stock = array_replace($stock, array_intersect_key($stockItem->getData(), $stock));
        }
        $websiteIds = [];
        foreach ($product->getWebsiteIds() as $websiteId) {
            $websiteIds[$websiteId] = $websiteId;
        }
        $data = [
            'product' => [
                'attribute_set_id' => $product->getAttributeSetId(),
                'product_has_weight' => $record['product_has_weight'] ?? (int) $product->getTypeInstance()->hasWeight(),
                'category_ids' => $record['category_ids'] ?? $product->getCategoryIds(),
                'website_ids' => $websiteIds,
                'stock_data' => $stock,
                'quantity_and_stock_status' => $quantityAndStockStatus,
                'tier_price' => $record['tier_price'] ?? [],
            ],
            'links' => array_intersect_key((array) ($source['links'] ?? []), array_flip(['related', 'upsell', 'crosssell'])),
        ];
        if ($omitInventory) {
            unset($data['product']['stock_data'], $data['product']['quantity_and_stock_status']);
        }
        if ($scoped) {
            unset($data['product']['tier_price']);
        }
        $attributes = $product->getAttributes();
        if (!$scoped) {
            foreach (self::EMPTY_DATES as $date) {
                if (isset($attributes[$date]) && !isset($record[$date])) {
                    $data['product'][$date] = '';
                }
            }
        }
        $inputs = [];
        foreach ($data as $name => $value) {
            $this->addInputs($inputs, $name, $value);
        }
        if ($product->getId() && $product->getTypeId() === BundleType::TYPE_CODE) {
            $inputs['product[price_type]'] = (string) $product->getPriceType();
        }
        if ($options && !$scoped) {
            $inputs['product[' . CustomOptions::FIELD_ENABLE . ']'] = '1';
            $this->addInputs($inputs, 'product[' . CustomOptions::GRID_OPTIONS_NAME . ']', $options, true);
        }

        if ($scoped) {
            $inherited = $this->inheritedAttributes($product, array_diff_key($attributes, array_flip($rendered)));
            if ($inherited === null) {
                return null;
            }
            $inputs += $inherited;
        }

        return $inputs;
    }

    public function usesDefinitionDefault(AbstractAttribute $attribute): bool
    {
        return !(bool) $attribute->getIsUserDefined() && (bool) $attribute->getDefaultValue()
            && in_array($attribute->getBackendType(), ['varchar', 'text', 'datetime'], true);
    }

    private function inheritedAttributes(Product $product, array $attributes): ?array
    {
        $store = (int) $product->getStoreId();
        $inputs = [];
        foreach ($attributes as $name => $attribute) {
            $value = $product->getData($name);
            if ($attribute->isScopeGlobal() || $attribute->isStatic() || !is_scalar($value)
                || $this->overridden->containsValue(ProductInterface::class, $product, $name, $store)
            ) {
                continue;
            }

            $hasDefinitionDefault = $this->usesDefinitionDefault($attribute);
            if ($hasDefinitionDefault && (string) $value !== (string) $attribute->getDefaultValue()) {
                return null;
            }
            // The stock save helper requires the field along with its inheritance flag.
            $inputs['use_default[' . $name . ']'] = '1';
            $inputs['product[' . $name . ']'] = $hasDefinitionDefault ? (string) $value : '';
        }

        return $inputs;
    }

    private function getCustomOptions(Product $product, array $record): ?array
    {
        $saved = $product->getOptions() ?? [];
        $prepared = $record[CustomOptions::GRID_OPTIONS_NAME] ?? [];
        if (!is_array($prepared) || count($saved) !== count($prepared)
            || ($prepared && ($product->getOptionsReadonly()
                || (string) ($record[CustomOptions::FIELD_ENABLE] ?? '') !== '1'))
        ) {
            return null;
        }

        $expected = [];
        foreach ($saved as $option) {
            $expected[(int) $option->getOptionId()] = [
                'type' => $option->getType(),
                'values' => array_map(static fn ($value): int => (int) $value->getOptionTypeId(), $option->getValues() ?? []),
            ];
        }

        foreach ($prepared as $index => $option) {
            if (!is_int($index) || !is_array($option)) {
                return null;
            }
            $id = (int) ($option[CustomOptions::FIELD_OPTION_ID] ?? 0);
            $values = $option[CustomOptions::GRID_TYPE_SELECT_NAME] ?? [];
            if ($id <= 0 || !isset($expected[$id])
                || ($option[CustomOptions::FIELD_TYPE_NAME] ?? '') !== $expected[$id]['type']
                || !$this->isOptionRow($option, CustomOptions::GRID_TYPE_SELECT_NAME)
                || !is_array($values)
            ) {
                return null;
            }
            $ids = [];
            foreach ($values as $valueIndex => $value) {
                if (!is_int($valueIndex) || !is_array($value) || !$this->isOptionRow($value)
                    || (int) ($value[CustomOptions::FIELD_OPTION_ID] ?? 0) !== $id
                ) {
                    return null;
                }
                $ids[] = (int) ($value['option_type_id'] ?? 0);
            }
            if ($ids !== array_values($expected[$id]['values'])) {
                return null;
            }
            unset($expected[$id]);
        }

        return $prepared;
    }

    private function isOptionRow(array $row, ?string $nested = null): bool
    {
        if (!empty($row[CustomOptions::FIELD_IS_DELETE]) || !isset($row[CustomOptions::FIELD_TITLE_NAME])) {
            return false;
        }
        foreach ($row as $key => $value) {
            if (!preg_match('/\A[a-zA-Z0-9_]+\z/', (string) $key)
                || ($key !== $nested && $value !== null && !is_scalar($value))
            ) {
                return false;
            }
        }

        return true;
    }

    private function addInputs(array &$inputs, string $name, mixed $value, bool $includeNull = false): void
    {
        if (is_array($value)) {
            foreach ($value as $key => $child) {
                $this->addInputs($inputs, $name . '[' . $key . ']', $child, $includeNull);
            }
        } elseif (is_scalar($value) || ($includeNull && $value === null)) {
            $inputs[$name] = is_bool($value) ? (string) (int) $value : (string) $value;
        }
    }
}
