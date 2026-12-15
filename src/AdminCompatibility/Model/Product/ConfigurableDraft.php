<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\AttributeSet\Options as AttributeSets;

class ConfigurableDraft
{
    public const ADDITIONS = 'hyva_admin_configurable_additions';
    // Only Edit configurations (native or Magento's wizard) posts the attribute set of new variations.
    private const WIZARD_SET = 'new-variations-attribute-set-id';
    private const WIZARD_DATA = 'product[configurable_attributes_data]';

    /**
     * Configurable product draft, restored from a rejected save.
     *
     * @param RelationshipDraft $relationships
     * @param ConfigurableSourceQuantities $sourceQuantities
     * @param ConfigurableVariantValues $variantValues
     * @param AttributeSets $attributeSets
     */
    public function __construct(
        private readonly RelationshipDraft $relationships,
        private readonly ConfigurableSourceQuantities $sourceQuantities,
        private readonly ConfigurableVariantValues $variantValues,
        private readonly AttributeSets $attributeSets
    ) {
    }

    /**
     * The Configurations group with the variant changes of a rejected save staged again, or null when they cannot be.
     *
     * @param Product $product
     * @param array $group
     * @param array<string,mixed> $posted
     * @return array|null
     */
    public function restore(Product $product, array $group, array $posted): ?array
    {
        $data = $group['data'] ?? [];
        $expected = $data['inputs'] ?? [];
        $associated = Configurations::ASSOCIATED;
        $matrixKey = Configurations::MATRIX;
        if (($group['template'] ?? null) !== 'Hyva_AdminCompatibility::product/widgets/configurations.phtml'
            || empty($data['configurable']) || !isset($expected[$associated])
            || !is_string($posted[$associated] ?? null)
            || (array_key_exists($matrixKey, $posted) && !is_string($posted[$matrixKey]))
        ) {
            return null;
        }

        if (isset($posted[self::WIZARD_SET])) {
            return $this->restoreWizard($product, $group, $posted);
        }

        $saved = json_decode($expected[$associated], true);
        $requested = json_decode($posted[$associated], true);
        $matrix = json_decode($posted[$matrixKey] ?? '[]', true);
        if (!is_array($saved) || !is_array($requested) || !array_is_list($requested)
            || array_filter($requested, static fn ($id): bool => !is_int($id) || $id < 1)
            || count(array_unique($requested)) !== count($requested) || !is_array($matrix) || !array_is_list($matrix)
        ) {
            return null;
        }

        $removed = array_values(array_diff($saved, $requested));
        $added = array_values(array_diff($requested, $saved));
        if ((int) $product->getStoreId() !== 0
            || in_array((int) $product->getId(), $added, true)
            || (($removed || $added || $matrix) && empty($data['rowActions']))
        ) {
            return null;
        }

        $additions = $this->restoreAdditions($product, $data, $added, $removed, $posted[self::ADDITIONS] ?? null);
        $proof = $posted[ConfigurableVariantValues::PROOF] ?? null;
        $proofs = $this->variantValues->decodeProofs($proof);
        if ($additions === null || ($proof !== null && $proofs === null)) {
            return null;
        }

        $rows = $this->draftRows($data['rows'], $additions);
        $staged = $this->stagedChanges(
            $matrix,
            $requested,
            array_column($rows, null, 'id'),
            $proofs ?? [],
            $data['valueEditors'] ?? []
        );
        if ($staged === null) {
            return null;
        }
        $visible = array_values(array_diff(array_map('intval', array_column($rows, 'id')), $removed));
        if ($visible !== $requested) {
            return null;
        }
        $sourceDraft = $posted[ConfigurableSourceQuantities::FIELD] ?? null;
        if ($sourceDraft !== null) {
            $changes = $this->sourceQuantities->restore(
                $sourceDraft,
                $data['sourceEditors'] ?? [],
                !empty($data['sourcePicker'])
            );
            if ($removed || $added || $changes === null) {
                return null;
            }
            $expected[ConfigurableSourceQuantities::FIELD] = $sourceDraft;
            $group['data']['sourceDraft'] = $changes['draft'];
            $group['data']['sourceDraftAdditions'] = $changes['additions'];
        }
        $expected[$associated] = $posted[$associated];
        if (isset($posted[$matrixKey])) {
            $expected[$matrixKey] = $posted[$matrixKey];
        }
        if ($proofs) {
            $expected[ConfigurableVariantValues::PROOF] = $proof;
        }
        if ($added) {
            $expected[self::ADDITIONS] = $posted[self::ADDITIONS];
        }
        if (!$requested) {
            $expected = array_filter(
                $expected,
                static fn (string $name): bool => !str_starts_with($name, 'attributes['),
                ARRAY_FILTER_USE_KEY
            );
        }
        $group['data']['removedIds'] = $removed;
        $group['data']['addedRows'] = $additions;
        $group['data']['draftRows'] = $rows;
        if ($staged['statuses'] || $staged['values']) {
            $group['data']['variantDraft'] = $staged;
        }
        $group['data']['preserved'] = $expected;
        return $group;
    }

    /**
     * A configurations change from Edit configurations: the page shows it staged again, as after Apply.
     *
     * It posts the same fields. Variants it keeps must be linked now and listed first; new ones are not saved yet.
     *
     * @param Product $product
     * @param array $group
     * @param array<string,mixed> $posted
     * @return array|null
     */
    private function restoreWizard(Product $product, array $group, array $posted): ?array
    {
        $fields = [];
        foreach ($posted as $name => $value) {
            $name = (string) $name;
            if (in_array($name, [
                'affect_configurable_product_attributes', self::WIZARD_SET, Configurations::ASSOCIATED,
                Configurations::MATRIX
            ], true)
                || str_starts_with($name, 'attributes[') || str_starts_with($name, self::WIZARD_DATA . '[')
            ) {
                if (!is_string($value)) {
                    return null;
                }
                $fields[$name] = $value;
            }
        }
        if ((int) $product->getStoreId() !== 0 || ($fields['affect_configurable_product_attributes'] ?? null) !== '1'
            || !$this->isWizardSet($fields[self::WIZARD_SET], $product)
            || isset($posted[self::ADDITIONS]) || isset($posted[ConfigurableVariantValues::PROOF])
            || isset($posted[ConfigurableSourceQuantities::FIELD]) || isset($posted[VariationMediaStage::FIELD])
            || isset($posted[GeneratedVariationSources::PROOF])
        ) {
            return null;
        }

        $options = [];
        foreach ($fields as $name => $value) {
            if (preg_match('/^attributes\[(\d+)]$/', $name, $match)) {
                $options[(int) $match[1]] = $value;
            }
        }
        ksort($options);
        if (!$options || array_keys($options) !== range(0, count($options) - 1)
            || array_filter($options, static fn (string $id): bool => !ctype_digit($id))
            || count(array_unique($options)) !== count($options)
        ) {
            return null;
        }
        $described = [];
        foreach ($fields as $name => $value) {
            if (!str_starts_with($name, self::WIZARD_DATA . '[')) {
                continue;
            }
            if (!preg_match('/^product\[configurable_attributes_data]\[(\d+)]\[(?:attribute_id|code|label|position|values]\[\d+]\[(?:include|value_index))]$/', $name, $match)
                || !in_array($match[1], $options, true)
            ) {
                return null;
            }
            $described[$match[1]] = true;
        }
        if (count($described) !== count($options)) {
            return null;
        }

        $linked = array_map('intval', array_column($group['data']['rows'] ?? [], 'id'));
        $kept = json_decode($fields[Configurations::ASSOCIATED] ?? '', true);
        $matrix = json_decode($fields[Configurations::MATRIX] ?? '', true);
        if (!is_array($kept) || !array_is_list($kept) || !is_array($matrix) || !array_is_list($matrix) || !$matrix
            || count(array_unique($kept)) !== count($kept) || count($kept) > count($matrix)
        ) {
            return null;
        }
        foreach ($matrix as $index => $row) {
            if (!is_array($row) || !is_string($row['configurable_attribute'] ?? null)) {
                return null;
            }
            $id = $kept[$index] ?? null;
            $valid = $id !== null
                // A variant kept: linked now, listed in the order of the associated IDs.
                ? (is_int($id) || (is_string($id) && ctype_digit($id))) && in_array((int) $id, $linked, true)
                    && (string) ($row['id'] ?? '') === (string) $id && ($row['newProduct'] ?? null) === 0
                // A new variant: Magento's save creates it.
                : ($row['id'] ?? null) === null && ($row['newProduct'] ?? null) === 1
                    && is_string($row['sku'] ?? null) && $row['sku'] !== '' && is_string($row['name'] ?? null);
            if (!$valid) {
                return null;
            }
        }

        $preserved = $fields;
        if (isset($group['data']['inputs'][ConfigurableLinks::PROOF])) {
            $preserved[ConfigurableLinks::PROOF] = $group['data']['inputs'][ConfigurableLinks::PROOF];
        }
        $group['data']['wizardDraft'] = [
            'fields' => array_map(null, array_keys($fields), array_values($fields)),
            'count' => count($matrix),
        ];
        $group['data']['preserved'] = $preserved;
        return $group;
    }

    /**
     * Whether the set is one the change may put the product in.
     *
     * That is its own, or another product attribute set when an option outside its set was chosen (Magento's
     * "Choose Affected Attribute Set").
     *
     * @param string $set
     * @param Product $product
     * @return bool
     */
    private function isWizardSet(string $set, Product $product): bool
    {
        if ($set === (string) $product->getAttributeSetId()) {
            return true;
        }
        return ctype_digit($set)
            && in_array($set, array_map('strval', array_column($this->attributeSets->toOptionArray(), 'value')), true);
    }

    /**
     * Rows for variants linked in the rejected save, checked against the posted snapshot of their option values.
     *
     * @param Product $product
     * @param array $data
     * @param int[] $ids
     * @param int[] $removed
     * @param mixed $snapshot
     * @return array<int, array<string, mixed>>|null
     */
    private function restoreAdditions(
        Product $product,
        array $data,
        array $ids,
        array $removed,
        mixed $snapshot
    ): ?array {
        if (!$ids) {
            return $snapshot === null ? [] : null;
        }
        $picker = $data['manualPicker'] ?? [];
        $attributes = $picker['attributes'] ?? [];
        $posted = is_string($snapshot) ? json_decode($snapshot, true, 5) : null;
        if (!$attributes || !is_array($posted) || !array_is_list($posted) || array_column($posted, 0) !== $ids) {
            return null;
        }
        $items = $this->relationships->configurableItems($product, $picker, $ids);
        if ($items === null) {
            return null;
        }

        $occupied = [];
        $replaced = [];
        foreach ($data['rows'] as $row) {
            $values = $this->optionValues(json_decode($row['configurable_attribute'], true), $attributes);
            if ($values === null) {
                return null;
            }
            if (in_array((int) $row['id'], $removed, true)) {
                $replaced[(int) $row['id']] = $values;
            } else {
                $occupied[json_encode($values, JSON_THROW_ON_ERROR)] = true;
            }
        }

        $rows = [];
        foreach ($posted as $entry) {
            if (!is_array($entry) || !array_is_list($entry) || !in_array(count($entry), [2, 3], true)) {
                return null;
            }
            [$id, $expected] = $entry;
            $item = $items[$id];
            $values = $this->optionValues(array_intersect_key($item, $attributes), $attributes);
            if (!empty($item['required_options']) || $values === null
                || $values !== $this->optionValues($expected, $attributes)
                || !in_array((int) ($item['status'] ?? 0), [1, 2], true)
            ) {
                return null;
            }
            $key = json_encode($values, JSON_THROW_ON_ERROR);
            if (isset($occupied[$key])) {
                return null;
            }
            $occupied[$key] = true;
            $row = $this->row($id, $item, $values, $attributes);
            if (count($entry) === 3) {
                $previous = $entry[2];
                if (empty($picker['replace']) || !is_int($previous) || ($replaced[$previous] ?? null) !== $values) {
                    return null;
                }
                $row['replaces'] = $previous;
                unset($replaced[$previous]);
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Saved variant rows with each replacement after the row it replaces and other additions at the end.
     *
     * @param array $saved
     * @param array $added
     * @return array<int, array<string, mixed>>
     */
    private function draftRows(array $saved, array $added): array
    {
        $replacements = $appended = [];
        foreach ($added as $row) {
            if (isset($row['replaces'])) {
                $replacements[$row['replaces']] = $row;
            } else {
                $appended[] = $row;
            }
        }
        $rows = [];
        foreach ($saved as $row) {
            $rows[] = $row;
            if (isset($replacements[$row['id']])) {
                $rows[] = $replacements[$row['id']];
            }
        }
        return [...$rows, ...$appended];
    }

    /**
     * Option values by attribute code, sorted, or null when one is missing or not an option of its attribute.
     *
     * @param mixed $values
     * @param array $attributes
     * @return array<string, string>|null
     */
    private function optionValues(mixed $values, array $attributes): ?array
    {
        if (!is_array($values) || count($values) !== count($attributes)) {
            return null;
        }
        $result = [];
        foreach ($attributes as $code => $attribute) {
            $value = $values[$code] ?? null;
            if ((!is_int($value) && !is_string($value)) || !array_key_exists($value, $attribute['options'])) {
                return null;
            }
            $result[$code] = (string) $value;
        }
        ksort($result, SORT_STRING);
        return $result;
    }

    /**
     * A variant row as the Configurations table shows it.
     *
     * @param int $id
     * @param array $item
     * @param array<string,string> $values
     * @param array $attributes
     * @return array<string, mixed>
     */
    private function row(int $id, array $item, array $values, array $attributes): array
    {
        $labels = [];
        foreach ($values as $code => $value) {
            $labels[] = $attributes[$code]['label'] . ': ' . $attributes[$code]['options'][$value];
        }
        $key = array_values($values);
        sort($key, SORT_STRING);
        return [
            'id' => $id, 'name' => (string) $item['name'], 'sku' => (string) $item['sku'],
            'status' => (int) $item['status'], 'price' => $item['price_number'] ?? '',
            'price_string' => $item['price'] ?? '', 'price_currency' => $item['price_currency'] ?? '',
            'qty' => $item['qty'] ?? '', 'weight' => $item['weight'] ?? '',
            'thumbnail_image' => $item['thumbnail_src'] ?? '', 'url' => $item['thumbnail_link'] ?? '',
            'attributes' => implode(', ', $labels), 'canEdit' => 0, 'newProduct' => 0,
            'variationKey' => implode('-', $key),
            'configurable_attribute' => json_encode($values, JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * The status, price and quantity changes of existing variations in a rejected save.
     *
     * Hyvä Admin's save keeps them only with their product (SaveGeneratedVariationsTogether), so they come back
     * staged: what differs from the saved variation, by ID. A change Magento saved anyway (a save without that guard)
     * matches the saved values and is not staged again. Null when the matrix is not one the page posts.
     *
     * @param array $matrix
     * @param int[] $ids
     * @param array<int,array> $rows
     * @param array $proofs
     * @param array $editors
     * @return array{statuses: array<int, int>, values: array<int, array<string, string>>}|null
     */
    private function stagedChanges(array $matrix, array $ids, array $rows, array $proofs, array $editors): ?array
    {
        $seen = $values = [];
        $staged = ['statuses' => [], 'values' => []];
        foreach ($matrix as $row) {
            $id = $row['id'] ?? null;
            if (!is_array($row) || !in_array($id, $ids, true) || isset($seen[$id]) || !isset($rows[$id])
                || ($row['newProduct'] ?? null) !== 0 || ($row['was_changed'] ?? null) !== true
                || (isset($row['status']) && !in_array($row['status'], [1, 2], true))
            ) {
                return null;
            }
            $seen[$id] = true;
            if (isset($row['status']) && (int) ($rows[$id]['status'] ?? 0) !== $row['status']) {
                $staged['statuses'][$id] = $row['status'];
            }
            if (!isset($proofs[$id])) {
                if (count($row) !== 4 || !isset($row['status'])) {
                    return null;
                }
                continue;
            }
            $editor = $editors[$id] ?? [];
            $fields = array_intersect(ConfigurableVariantValues::FIELDS, array_keys($editor));
            if (!$this->variantValues->isValueChange($row, $fields)) {
                return null;
            }
            foreach ($fields as $field) {
                if (isset($row[$field]) && (float) $row[$field] !== (float) $editor[$field]) {
                    $staged['values'][$id][$field] = (string) $row[$field];
                }
            }
            $values[$id] = true;
        }
        return array_diff_key($proofs, $values) ? null : $staged;
    }
}
