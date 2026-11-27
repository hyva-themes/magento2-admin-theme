<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Backend\Sku;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\InventoryApi\Api\SourceRepositoryInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;

class GeneratedVariationSources
{
    public const PROOF = 'hyva_admin_generated_variation_sources';
    private const ROW_FIELDS = [
        'id', 'newProduct', 'status', 'was_changed', 'record_id', 'variationKey', 'name', 'sku',
        'price', 'weight', 'configurable_attribute', 'attributes', 'quantity_per_source',
    ];

    public function __construct(
        private readonly ScopedSaveToken $tokens,
        private readonly ConfigurableGenerationChoices $choices,
        private readonly AuthorizationInterface $authorization,
        private readonly IsSingleSourceModeInterface $inventoryMode,
        private readonly SourceRepositoryInterface $sources,
        private readonly ConfigurableExpansion $expansion
    ) {
    }

    public function prepare(Product $product, array $choices): ?array
    {
        if (!$choices || !$this->canGenerate($product)) {
            return null;
        }
        $expansion = $product->getId() ? $this->expansion->prepare($product, $choices) : [];
        if ($expansion === null) {
            return null;
        }
        return ['proof' => $this->tokens->issue($product, $this->purpose($choices, $expansion)), 'expansion' => $expansion];
    }

    public function matches(Product $product, string $proof, array $post): bool
    {
        $set = (string) $product->getAttributeSetId();
        $data = $post['product'] ?? null;
        $matrix = $post[Configurations::MATRIX] ?? null;
        $rows = is_string($matrix) ? json_decode($matrix, true, 8) : null;
        if (!$this->canGenerate($product) || !is_array($data) || isset($data['entity_id'])
            || ($data['attribute_set_id'] ?? null) !== $set || ($post['new-variations-attribute-set-id'] ?? null) !== $set
            || !empty($post['configurations']) || isset($post[ConfigurableConversion::PROOF])
            || isset($post[VariationMediaStage::FIELD]) || isset($post[ConfigurableDraft::ADDITIONS])
            || isset($post[ConfigurableVariantValues::PROOF]) || isset($post[ConfigurableSourceQuantities::FIELD])
            || ($post['affect_configurable_product_attributes'] ?? null) !== '1'
            || !is_array($rows) || !array_is_list($rows) || !$rows || count($rows) > Configurations::VARIANT_LIMIT
        ) {
            return false;
        }

        $choices = $this->choices->forAttributeSet((int) $set);
        $expansion = $product->getId() ? $this->expansion->prepare($product, $choices) : [];
        if ($expansion === null || !$this->tokens->matches($product, $this->purpose($choices, $expansion), $proof)) {
            return false;
        }
        $retained = $expansion['retained'] ?? [];
        $ids = array_column($retained, 'id');
        if (($post[Configurations::ASSOCIATED] ?? null) !== json_encode($ids, JSON_THROW_ON_ERROR)) {
            return false;
        }
        $fields = $expansion['fields'] ?? [];
        $attributes = $post['attributes'] ?? null;
        if ($fields && array_map('strval', array_keys($fields)) !== $attributes) {
            return false;
        }
        $dimensions = $this->getDimensions(
            $expansion['attributes'] ?? $choices,
            $attributes,
            $data['configurable_attributes_data'] ?? null,
            $fields
        );
        if (!$dimensions || array_product(array_map('count', $dimensions)) !== count($rows) || !is_string($data['sku'] ?? null)
            || count($rows) <= count($ids)
        ) {
            return false;
        }
        foreach ($ids as $index => $id) {
            if ($rows[$index] !== ['id' => $id, 'newProduct' => 0, 'was_changed' => false]) {
                return false;
            }
        }
        $rows = array_slice($rows, count($ids));
        $skus = array_fill_keys(array_map('mb_strtolower', [$data['sku'], ...array_column($retained, 'sku')]), true);
        $keys = array_fill_keys(array_column($retained, 'key'), true);
        $sourceNames = $newSkus = [];
        foreach ($rows as $index => $row) {
            $sku = $row['sku'] ?? null;
            $attributeValues = $row['configurable_attribute'] ?? null;
            $key = is_string($attributeValues) ? $this->variationKey(json_decode($attributeValues, true, 3), $dimensions) : null;
            if (!is_array($row) || array_diff(array_keys($row), self::ROW_FIELDS)
                || isset($row['id']) || ($row['newProduct'] ?? null) !== 1 || ($row['status'] ?? null) !== 1
                || ($row['was_changed'] ?? null) !== true || ($row['record_id'] ?? null) !== $index
                || !is_string($row['name'] ?? null) || $key === null || ($row['variationKey'] ?? null) !== $key || isset($keys[$key])
                || !$this->isAmount($row['price'] ?? null) || !$this->isAmount($row['weight'] ?? null)
                || !is_string($sku) || $sku === '' || $sku !== trim($sku) || mb_strlen($sku) > Sku::SKU_MAX_LENGTH
                || isset($skus[mb_strtolower($sku)])
                || !$this->checkSources($row, $sourceNames)
            ) {
                return false;
            }
            $skus[mb_strtolower($sku)] = $keys[$key] = true;
            $newSkus[] = $sku;
        }
        return !$retained || $this->expansion->skusAvailable($newSkus);
    }

    private function getDimensions(array $choices, mixed $attributes, mixed $posted, array $fields): ?array
    {
        if (!is_array($attributes) || !array_is_list($attributes) || !is_array($posted) || count($posted) !== count($attributes)) {
            return null;
        }
        $byId = array_column($choices, null, 'id');
        $dimensions = [];
        foreach ($attributes as $index => $id) {
            if (!is_string($id) || !ctype_digit($id) || !isset($byId[$id])) {
                return null;
            }
            $choice = $byId[$id];
            $code = $choice['code'];
            $field = $posted[$id] ?? null;
            $locked = $fields[$id] ?? [];
            if (!is_array($field) || count($field) !== 5 + count($locked) || isset($dimensions[$code])
                || array_diff_assoc($locked, array_filter($field, 'is_string'))
                || ($field['attribute_id'] ?? null) !== $id || ($field['code'] ?? null) !== $code
                || ($field['label'] ?? null) !== $choice['label'] || ($field['position'] ?? null) !== (string) $index
                || !is_array($field['values'] ?? null) || !$field['values']
            ) {
                return null;
            }
            $options = array_column($choice['options'], null, 'value');
            $values = [];
            foreach ($field['values'] as $value => $selection) {
                if (!isset($options[$value]) || !is_array($selection) || count($selection) !== 2
                    || ($selection['include'] ?? null) !== '1' || ($selection['value_index'] ?? null) !== (string) $value
                ) {
                    return null;
                }
                $values[$value] = true;
            }
            foreach (array_diff_key($options, $values) as $omitted) {
                if (!empty($omitted['locked'])) {
                    return null;
                }
            }
            $dimensions[$code] = $values;
        }
        return $dimensions;
    }

    private function variationKey(mixed $values, array $dimensions): ?string
    {
        if (!is_array($values) || count($dimensions) !== count($values)) {
            return null;
        }
        foreach ($dimensions as $code => $options) {
            $value = $values[$code] ?? null;
            if (!is_string($value) || !isset($options[$value])) {
                return null;
            }
        }
        sort($values, SORT_STRING);
        return implode('-', $values);
    }

    private function checkSources(array $row, array &$sourceNames): bool
    {
        $sources = $row['quantity_per_source'] ?? null;
        if ($sources === '') {
            return true;
        }
        if (!is_array($sources) || !array_is_list($sources) || !$sources) {
            return false;
        }
        $seen = [];
        foreach ($sources as $source) {
            $code = $source['source_code'] ?? null;
            $qty = $source['quantity_per_source'] ?? null;
            if (!is_array($source) || count($source) !== 3 || !is_string($code) || $code === '' || isset($seen[$code])
                || !is_string($qty) || !preg_match('/\A(?:0|[1-9][0-9]{0,7})\z/', $qty)
                || (int) $qty > ConfigurableSourceQuantities::MAX_QUANTITY
            ) {
                return false;
            }
            if (!isset($sourceNames[$code])) {
                try {
                    $item = $this->sources->get($code);
                } catch (NoSuchEntityException) {
                    return false;
                }
                if (!$item->isEnabled() || $item->getSourceCode() !== $code) {
                    return false;
                }
                $sourceNames[$code] = $item->getName();
            }
            if (($source['source'] ?? null) !== $sourceNames[$code]) {
                return false;
            }
            $seen[$code] = true;
        }
        return true;
    }

    private function isAmount(mixed $value): bool
    {
        return is_string($value) && ($value === '' || (is_numeric($value) && is_finite((float) $value) && (float) $value >= 0));
    }

    private function canGenerate(Product $product): bool
    {
        return $product->getTypeId() === Configurable::TYPE_CODE && !(int) $product->getStoreId()
            && !$product->isReadonly() && !$this->inventoryMode->execute()
            && $this->authorization->isAllowed('Magento_Catalog::products')
            && $this->authorization->isAllowed('Magento_InventoryApi::source');
    }

    private function purpose(array $choices, array $expansion): string
    {
        return self::PROOF . ':' . hash('sha256', json_encode([$choices, $expansion], JSON_THROW_ON_ERROR));
    }
}
