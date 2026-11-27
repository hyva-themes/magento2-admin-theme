<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;

class ConfigurableDraft
{
    public const ADDITIONS = 'hyva_admin_configurable_additions';

    public function __construct(
        private readonly RelationshipDraft $relationships,
        private readonly ConfigurableSourceQuantities $sourceQuantities,
        private readonly ConfigurableVariantValues $variantValues
    ) {
    }

    public function restore(Product $product, array $group, array $posted): ?array
    {
        $data = $group['data'] ?? [];
        $expected = $data['inputs'] ?? [];
        $associated = Configurations::ASSOCIATED;
        $matrixKey = Configurations::MATRIX;
        if (($group['template'] ?? null) !== 'Hyva_AdminCompatibility::product/widgets/configurations.phtml'
            || empty($data['configurable']) || !isset($expected[$associated]) || !is_string($posted[$associated] ?? null)
            || (array_key_exists($matrixKey, $posted) && !is_string($posted[$matrixKey]))
        ) {
            return null;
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
            || in_array((int) $product->getId(), $added, true) || (($removed || $added || $matrix) && empty($data['rowActions']))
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
        if (!$this->changesAlreadySaved($matrix, $requested, array_column($rows, null, 'id'), $proofs ?? [], $data['valueEditors'] ?? [])) {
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
            $expected = array_filter($expected, static fn (string $name): bool => !str_starts_with($name, 'attributes['), ARRAY_FILTER_USE_KEY);
        }
        $group['data']['removedIds'] = $removed;
        $group['data']['addedRows'] = $additions;
        $group['data']['draftRows'] = $rows;
        $group['data']['preserved'] = $expected;
        return $group;
    }

    private function restoreAdditions(Product $product, array $data, array $ids, array $removed, mixed $snapshot): ?array
    {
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
            'variationKey' => implode('-', $key), 'configurable_attribute' => json_encode($values, JSON_THROW_ON_ERROR),
        ];
    }

    private function changesAlreadySaved(array $matrix, array $ids, array $rows, array $proofs, array $editors): bool
    {
        $seen = $values = [];
        foreach ($matrix as $row) {
            $id = $row['id'] ?? null;
            if (!is_array($row) || !in_array($id, $ids, true) || isset($seen[$id])
                || ($row['newProduct'] ?? null) !== 0 || ($row['was_changed'] ?? null) !== true
                || (isset($row['status']) && (int) ($rows[$id]['status'] ?? 0) !== $row['status'])
            ) {
                return false;
            }
            $seen[$id] = true;
            if (!isset($proofs[$id])) {
                if (count($row) !== 4 || !in_array($row['status'] ?? null, [1, 2], true)) {
                    return false;
                }
                continue;
            }
            $editor = $editors[$id] ?? [];
            $fields = array_intersect(ConfigurableVariantValues::FIELDS, array_keys($editor));
            if (!$this->variantValues->isValueChange($row, $fields)) {
                return false;
            }
            foreach ($fields as $field) {
                if (isset($row[$field]) && (float) $row[$field] !== (float) $editor[$field]) {
                    return false;
                }
            }
            $values[$id] = true;
        }
        return !array_diff_key($proofs, $values);
    }
}
