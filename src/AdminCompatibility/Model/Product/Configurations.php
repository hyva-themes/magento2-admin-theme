<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Model\Routing\ProductFrame;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\ConfigurableProduct\Ui\DataProvider\Product\Form\Modifier\ConfigurablePanel;
use Magento\Framework\View\Element\UiComponentInterface;

class Configurations implements SectionTranslatorInterface
{
    public const ASSOCIATED = 'associated_product_ids_serialized';
    public const MATRIX = 'configurable-matrix-serialized';
    public const SAVE_LOCK_PREFIX = 'hyva_admin_configurable_values_';
    public const VARIANT_LIMIT = 100;
    // Above this many combinations the generator asks to check the selection before reviewing it.
    public const VARIANT_WARNING = 50;
    private const STOCK_MATRIX = 'Magento_ConfigurableProduct/js/components/dynamic-rows-configurable';
    private const SOURCE_MATRIX = 'Magento_InventoryConfigurableProductAdminUi/js/components/dynamic-rows-configurable';
    private const SOURCE_QUANTITY = 'Magento_InventoryConfigurableProductAdminUi/js/form/element/quantity-per-source';

    public function __construct(
        private readonly UrlInterface $url,
        private readonly ConfigurableVariantValues $variantValues,
        private readonly ConfigurableSourceQuantities $sourceQuantities,
        private readonly ConfigurableLinks $links,
        private readonly ConfigurableExtensions $extensions,
        private readonly ConfigurableSwatches $swatches
    ) {
    }

    public function translate(?UiComponentInterface $section, array $source, Product $product): ?array
    {
        if (!$section || !($section->getData('config/visible') ?? true) || $product->isReadonly()) {
            return null;
        }
        [$route, $params] = ProductFrame::getRoute($product);
        $isConfigurable = $product->getTypeId() === Configurable::TYPE_CODE;
        $variants = $isConfigurable && $product->getId() ? $this->variations($section, $source, $product) : [
            'rows' => [], 'inputs' => [],
        ];
        if ($variants === null) {
            return null;
        }
        // Another module changed the panel or the wizard: show the variations, and let Magento's editor change them.
        $extended = (bool) $this->extensions->find($section);
        if ($extended) {
            $variants = ['rowActions' => false, 'valueEditors' => [], 'sourceEditors' => []] + $variants;
        }
        $button = $section->getComponent('configurable_products_button_set')
            ?->getComponent('create_configurable_products_button');
        $existingSimple = $product->getId() && in_array($product->getTypeId(), [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL], true);
        $expansion = $isConfigurable && $product->getId() && !empty($variants['rows']);
        $generation = !$extended && ($existingSimple || ($isConfigurable && (!$product->getId() || $expansion)))
            && !$product->getStoreId()
            && $button?->getData('config/component') === 'Magento_Ui/js/form/components/button'
            && ($button->getData('config/visible') ?? true)
            && !$button->getData('config/disabled') && !$button->getData('config/componentDisabled')
            && array_column((array) $button->getData('config/actions'), 'actionName') === ['trigger', 'openModal'];

        if ($generation && !$product->getId()) {
            $matrix = $section->getComponent('configurable-matrix');
            $quantity = $matrix?->getComponent('record')?->getComponent('quantity_per_source_container');
            if ($matrix?->getData('config/component') === self::SOURCE_MATRIX
                && $quantity?->getData('config/component') === self::SOURCE_QUANTITY
                && $quantity->getData('config/dataScope') === 'quantity_per_source' && ($quantity->getData('config/visible') ?? true)
                && !$quantity->getData('config/componentDisabled')
            ) {
                $variants['sourceMatrix'] = true;
                $variants['sourceLabel'] = (string) ($quantity->getData('config/label') ?: __('Quantity per source'));
            }
        }

        return [
            'template' => 'Hyva_AdminCompatibility::product/widgets/configurations.phtml',
            'inputCount' => count($variants['inputs']) + (int) !empty($variants['valueEditors'])
                + (int) !empty($variants['sourceEditors']),
            'data' => [
                'new' => !$product->getId(),
                'generationSet' => $generation ? (int) $product->getAttributeSetId() : 0,
                'expandVariations' => $expansion && $generation,
                'conversionId' => $existingSimple ? (int) $product->getId() : 0,
                'generationUploadUrl' => $generation
                    ? $this->getGenerationUploadUrl($section) : null,
                'configurable' => $isConfigurable,
                'productName' => (string) $product->getName(),
                'extended' => $extended,
                'url' => $this->url->getUrl($route, $params + [
                    '_query' => [
                        SelectTheme::LEGACY_PARAM => 1,
                        ProductFrame::PARAM => 1,
                        'hyva_admin_configurations' => 1,
                    ],
                ]),
                'inputLimit' => (int) ini_get('max_input_vars'),
                'preserved' => $variants['inputs'],
            ] + $variants,
        ];
    }

    private function getGenerationUploadUrl(UiComponentInterface $section): ?string
    {
        $field = $section->getComponent('configurable-matrix')?->getComponent('record')
            ?->getComponent('thumbnail_image_container')?->getComponent('thumbnail_image_edit');
        $config = (array) $field?->getData('config');
        $url = $config['uploaderConfig']['url'] ?? null;
        return ($config['component'] ?? null) === 'Magento_ConfigurableProduct/js/components/file-uploader'
            && ($config['dataScope'] ?? null) === 'image' && ($config['fileInputName'] ?? null) === 'image'
            && empty($config['disabled']) && empty($config['isMultipleFiles'])
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Only the configured upload route path is relevant.
            && is_string($url) && str_contains((string) parse_url($url, PHP_URL_PATH), '/catalog/product_gallery/upload/')
            ? $url : null;
    }

    public function sourcePicker(UiComponentInterface $section, ?UiComponentInterface $modal): ?array
    {
        $grid = $modal?->getComponent('assign_sources_configurable_grid');
        if (!$this->sourceQuantities->canAssign() || !$grid
            || $grid->getData('config/ns') !== 'inventory_source_listing'
            || $grid->getData('config/externalProvider') !== 'inventory_source_listing.inventory_source_listing_data_source'
            || $grid->getData('config/selectionsProvider') !== 'inventory_source_listing.inventory_source_listing.inventory_source_listing_columns.ids'
        ) {
            return null;
        }
        return [
            'url' => $grid->getData('config/render_url') ?? $section->getContext()->getUrl('mui/index/render'),
            'namespace' => 'inventory_source_listing',
            'label' => (string) ($modal->getData('config/options/title') ?? __('Assign Sources')),
            'enabledOnly' => true,
        ];
    }

    public function manualPicker(
        UiComponentInterface $section,
        ?UiComponentInterface $modal,
        array $source,
        Product $product
    ): ?array {
        $list = $modal?->getComponent(ConfigurablePanel::ASSOCIATED_PRODUCT_LISTING);
        $button = $section->getComponent('configurable_products_button_set')?->getComponent('add_products_manually_button');
        $config = (array) $list?->getData('config');
        $type = $product->getTypeInstance();
        $codes = $source['attribute_codes'] ?? null;
        $url = $config['render_url'] ?? null;
        if ($product->getStoreId() || !$product->getId() || !$type instanceof Configurable
            || ($button?->getData('config/component') !== 'Magento_Ui/js/form/components/button')
            || !($button->getData('config/visible') ?? true) || $button->getData('config/disabled')
            || array_column((array) $button->getData('config/actions'), 'actionName') !== ['openModal', 'showGridAssignProduct']
            || ($config['component'] ?? null) !== 'Magento_ConfigurableProduct/js/components/associated-product-insert-listing'
            || ($config['ns'] ?? null) !== ConfigurablePanel::ASSOCIATED_PRODUCT_LISTING
            || (int) ($config['currentProductId'] ?? 0) !== (int) $product->getId()
            || !is_string($url) || !is_array($codes) || !$codes
        ) {
            return null;
        }

        $attributes = [];
        foreach ($type->getUsedProductAttributes($product) as $attribute) {
            $code = $attribute->getAttributeCode();
            if (!is_string($code) || !preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', $code) || !$attribute->usesSource()) {
                return null;
            }
            $options = [];
            foreach ($attribute->getSource()->getAllOptions() as $option) {
                if (is_scalar($option['value'] ?? null) && ctype_digit((string) $option['value'])
                    && (int) $option['value'] > 0
                ) {
                    $options[$option['value']] = (string) $option['label'];
                }
            }
            $attributes[$code] = ['id' => (int) $attribute->getId(), 'label' => $attribute->getStoreLabel(), 'options' => $options];
        }
        if (array_diff($codes, array_keys($attributes)) || count($codes) !== count($attributes)) {
            return null;
        }
        foreach ($source['configurable-matrix'] ?? [] as $row) {
            $current = $row['configurable_attribute'] ?? null;
            $current = is_string($current) ? json_decode($current, true) : null;
            if (!is_array($current) || array_diff($codes, array_keys($current))) {
                return null;
            }
        }

        return [
            'attributes' => $attributes,
            'label' => (string) $button->getData('config/title'),
            'title' => (string) $modal->getData('config/options/title'),
            'namespace' => $config['ns'],
            'productId' => (int) $product->getId(),
            'url' => $url,
            'replace' => ($config['changeProductProvider'] ?? null) === 'change_product'
                && $section->getComponent('configurable-matrix')?->getData('config/dataProviderChangeFromGrid') === 'change_product',
        ];
    }

    private function variations(UiComponentInterface $section, array $source, Product $product): ?array
    {
        $matrix = $section->getComponent('configurable-matrix');
        $type = $product->getTypeInstance();
        $rows = $source['configurable-matrix'] ?? null;
        $attributes = $source['attributes'] ?? null;
        $options = $source['product']['configurable_attributes_data'] ?? null;
        if (!$type instanceof Configurable || !$matrix
            || !in_array($matrix->getData('config/component'), [self::STOCK_MATRIX, self::SOURCE_MATRIX], true)
            || !is_array($rows) || !$rows || !is_array($attributes) || !$attributes || !is_array($options)
        ) {
            return null;
        }

        $record = $matrix->getComponent('record');
        $quantityContainer = $record?->getComponent('quantity_container');
        $sourceQuantity = $record?->getComponent('quantity_per_source_container');
        $usesSourceMatrix = $matrix->getData('config/component') === self::SOURCE_MATRIX;
        if ($usesSourceMatrix && ($quantityContainer !== null || $sourceQuantity?->getData('config/dataScope') !== 'quantity_per_source'
            || $sourceQuantity->getData('config/component') !== self::SOURCE_QUANTITY)
        ) {
            return null;
        }
        $ids = [];
        foreach ($rows as &$row) {
            if (!is_array($row) || !ctype_digit((string) ($row['id'] ?? '')) || (int) $row['id'] <= 0
                || !empty($row['newProduct']) || !is_string($row['name'] ?? null) || !is_string($row['sku'] ?? null)
            ) {
                return null;
            }
            $ids[] = (int) $row['id'];
            $row['url'] = $this->url->getUrl('catalog/product/edit', ['id' => (int) $row['id']]);
        }
        unset($row);

        $storedIds = array_merge(...array_values($type->getChildrenIds((int) $product->getId(), false)));
        $storedOptions = $type->getConfigurableAttributesAsArray($product);
        $optionIds = array_map('intval', $attributes);
        if (count($ids) !== count($storedIds) || array_diff($storedIds, $ids)
            || count($optionIds) !== count($storedOptions) || array_diff(array_keys($storedOptions), $optionIds)
        ) {
            return null;
        }
        $variantLabels = $this->variantLabels($storedOptions);
        foreach ($rows as &$row) {
            $row['variant'] = $this->variantLabel($row, $variantLabels);
        }
        unset($row);

        $inputs = [
            'affect_configurable_product_attributes' => '1',
            self::ASSOCIATED => json_encode($ids, JSON_THROW_ON_ERROR),
        ];
        if (($proof = $this->links->issue($product, $ids)) !== null) {
            $inputs[ConfigurableLinks::PROOF] = $proof;
        }
        foreach (array_values($optionIds) as $index => $id) {
            $option = $options[$id] ?? [];
            $stored = $storedOptions[$id];
            if ((int) ($option['attribute_id'] ?? 0) !== $id
                || ($option['code'] ?? '') !== $stored['attribute_code'] || !is_array($option['values'] ?? null)
            ) {
                return null;
            }
            $inputs["attributes[$index]"] = $id;
            $prefix = "product[configurable_attributes_data][$id]";
            foreach (array_intersect_key($stored, array_flip(['attribute_id', 'id', 'label', 'position', 'use_default'])) as $key => $value) {
                $inputs[$prefix . '[' . $key . ']'] = (string) $value;
            }
            foreach (array_values($option['values']) as $valueIndex => $entry) {
                if (!is_array($entry) || !ctype_digit((string) ($entry['value_index'] ?? ''))) {
                    return null;
                }
                $inputs[$prefix . '[values][' . $valueIndex . '][value_index]'] = $entry['value_index'];
            }
        }

        $actions = $record?->getComponent('actionsList');
        $price = $record?->getComponent('price_container')?->getComponent('price_edit');
        $quantity = $quantityContainer?->getComponent('quantity_edit');
        $valueLabels = [];
        if ($this->isPreparedValueEditor($price, 'price')) {
            if ($this->isPreparedValueEditor($quantity, 'qty')) {
                $valueLabels = ['price' => $price->getData('config/label'), 'qty' => $quantity->getData('config/label')];
            } elseif ($usesSourceMatrix) {
                $valueLabels = ['price' => $price->getData('config/label')];
            }
        }
        $sourceLabel = $usesSourceMatrix && ($sourceQuantity->getData('config/visible') ?? true)
            && !$sourceQuantity->getData('config/componentDisabled')
            ? (string) ($sourceQuantity->getData('config/label') ?: __('Quantity per source')) : '';
        $usedValues = [];
        foreach ($rows as $row) {
            $values = json_decode((string) ($row['configurable_attribute'] ?? ''), true);
            foreach (is_array($values) ? $values : [] as $value) {
                $usedValues[] = (int) $value;
            }
        }
        return [
            'rows' => $rows,
            'variantLabels' => $variantLabels,
            'optionColumns' => $this->optionColumns($storedOptions),
            'swatches' => $this->swatches->forOptions($usedValues, (int) $product->getStoreId()),
            'inputs' => $inputs,
            'sourceMatrix' => $usesSourceMatrix,
            'sourceLabel' => $sourceLabel,
            'sourceEditors' => $sourceLabel !== '' ? $this->sourceQuantities->prepare($product, $rows) : [],
            'valueEditors' => $valueLabels ? $this->variantValues->prepare($product, $rows, array_keys($valueLabels)) : [],
            'valueLabels' => $valueLabels,
            'rowActions' => $actions?->getData('config/template') === 'Magento_ConfigurableProduct/components/actions-list'
                && $actions->getData('config/dataScope') === 'status'
                && ($actions->getData('config/visible') ?? true) && !$actions->getData('config/disabled'),
        ];
    }

    /**
     * @return array<string, array<string, string>> option labels by attribute code and value, in Magento's attribute order
     */
    private function variantLabels(array $storedOptions): array
    {
        $labels = [];
        foreach ($storedOptions as $option) {
            $code = $option['attribute_code'] ?? null;
            if (!is_string($code)) {
                continue;
            }
            foreach ((array) ($option['options'] ?? []) as $choice) {
                if (is_scalar($choice['value'] ?? null) && (string) $choice['value'] !== '' && isset($choice['label'])) {
                    $labels[$code][(string) $choice['value']] = (string) $choice['label'];
                }
            }
        }
        return $labels;
    }

    /**
     * @return array<string, string> the option (attribute) labels by attribute code, in Magento's attribute order
     */
    public function optionColumns(array $storedOptions): array
    {
        $columns = [];
        foreach ($storedOptions as $option) {
            $code = $option['attribute_code'] ?? null;
            $label = $option['store_label'] ?? $option['label'] ?? $option['frontend_label'] ?? null;
            if (is_string($code) && $code !== '') {
                $columns[$code] = is_scalar($label) && (string) $label !== '' ? (string) $label : $code;
            }
        }
        return $columns;
    }

    /**
     * The values that tell variations apart, such as "Navy · M". Falls back to Magento's "Color: Navy, Size: M".
     */
    public function variantLabel(array $row, array $labels): string
    {
        $values = is_string($row['configurable_attribute'] ?? null) ? json_decode($row['configurable_attribute'], true) : null;
        $parts = [];
        foreach (is_array($values) ? $labels : [] as $code => $options) {
            $value = $values[$code] ?? null;
            if (!is_scalar($value) || !isset($options[(string) $value])) {
                $parts = [];
                break;
            }
            $parts[] = $options[(string) $value];
        }
        return $parts ? implode(' · ', $parts) : (string) ($row['attributes'] ?? '');
    }

    private function isPreparedValueEditor(?UiComponentInterface $field, string $scope): bool
    {
        return $field?->getData('config/formElement') === 'input' && $field->getData('config/dataType') === 'number'
            && $field->getData('config/dataScope') === $scope && $field->getData('config/visibleIfCanEdit')
            && empty($field->getData('config/disabled')) && empty($field->getData('config/componentDisabled'));
    }
}
