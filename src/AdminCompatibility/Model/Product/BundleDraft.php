<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;

class BundleDraft
{
    private const OPTION_FIELDS = ['title', 'type', 'required'];
    private const SELECTION_FIELDS = [
        'is_default', 'selection_price_value', 'selection_price_type', 'selection_qty', 'selection_can_change_qty',
    ];

    public function __construct(
        private readonly RelationshipDraft $relationships,
        private readonly CollectionTranslator $translator
    ) {
    }

    public function restore(Product $product, array $group, mixed $draft, mixed $shipping): ?array
    {
        $data = $group['data'] ?? [];
        $options = $data['collections'][0] ?? [];
        $shipment = $data['fields'][0] ?? [];
        $optionFields = array_column($options['fields'] ?? [], null, 'path');
        $selections = $optionFields['bundle_selections']['collection'] ?? [];
        unset($optionFields['bundle_selections']);
        $selectionFields = array_column($selections['fields'] ?? [], null, 'path');
        if (($group['template'] ?? null) !== 'Hyva_AdminCompatibility::product/collection.phtml'
            || ($options['name'] ?? null) !== 'bundle_options[bundle_options]'
            || !empty($options['readonly']) || !empty($selections['readonly'])
            || count($data['collections']) !== 1 || count($data['fields']) !== 1
            || ($shipment['name'] ?? null) !== 'product[shipment_type]' || !empty($shipment['disabled'])
            || !$this->accepts($shipment, $shipping)
            || !$this->matchingFields($optionFields, self::OPTION_FIELDS)
            || !$this->matchingFields($selectionFields, self::SELECTION_FIELDS)
            || !is_array($draft) || ($draft && array_keys($draft) !== ['bundle_options'])
        ) {
            return null;
        }

        $rows = $draft['bundle_options'] ?? [];
        if (!is_array($rows) || !array_is_list($rows)) {
            return null;
        }
        $ids = [];
        $retained = [];
        $savedOptions = array_column($options['rows'], null, 'option_id');
        foreach ($rows as $position => $option) {
            $optionId = $option['option_id'] ?? null;
            if ($optionId !== null && (!is_string($optionId) || !isset($savedOptions[$optionId]))) {
                return null;
            }
            $saved = $optionId === null ? [] : $savedOptions[$optionId];
            $optionKeys = $saved ? ['bundle_selections', 'option_id', 'default_title'] : ['bundle_selections'];
            if (!$this->acceptsRow($option, $optionFields, $position, $optionKeys, $saved)
                || !is_array($option['bundle_selections']) || !$option['bundle_selections']
                || !array_is_list($option['bundle_selections'])
                || ($saved && $option['default_title'] !== (string) ($saved['default_title'] ?? ''))
            ) {
                return null;
            }

            unset($savedOptions[$optionId]);
            $savedSelections = array_column($saved['bundle_selections'] ?? [], null, 'selection_id');
            $selected = [];
            foreach ($option['bundle_selections'] as $index => $selection) {
                $selectionId = $selection['selection_id'] ?? null;
                if ($selectionId !== null && (!is_string($selectionId) || !isset($savedSelections[$selectionId]))) {
                    return null;
                }
                $original = $selectionId === null ? [] : $savedSelections[$selectionId];
                $keys = $original ? ['product_id', 'sku', 'selection_id', 'option_id'] : ['product_id', 'sku'];
                if (!$this->acceptsRow($selection, $selectionFields, $index, $keys, $original)) {
                    return null;
                }

                $id = $selection['product_id'];
                if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $id)
                    || !is_string($selection['sku']) || $selection['sku'] === '' || isset($selected[$id])
                    || ($original && ($selection['option_id'] !== $optionId || $id !== (string) $original['product_id']))
                ) {
                    return null;
                }
                $selected[$id] = true;
                if ($original) {
                    unset($savedSelections[$selectionId]);
                    $retained[$position][$index] = $original;
                } else {
                    $ids[$id] = true;
                }
            }
        }

        $products = $ids ? $this->relationships->bundleRows($product, $selections['picker'] ?? [], array_keys($ids)) : [];
        if ($products === null) {
            return null;
        }
        foreach ($rows as $position => &$option) {
            foreach ($option['bundle_selections'] as $index => &$selection) {
                $item = $retained[$position][$index] ?? $products[$selection['product_id']];
                $qty = (float) $selection['selection_qty'];
                if ($selection['sku'] !== $item['sku'] || $qty <= 0
                    || (!array_key_exists('selection_qty_is_integer', $item)
                        || (!in_array($item['selection_qty_is_integer'], [false, 0, '0'], true) && floor($qty) !== $qty))
                    || (isset($selections['quantityPerSource']) && !isset($item['quantity_per_source']))
                ) {
                    return null;
                }
                $selection += $item;
            }
            unset($selection);
        }
        unset($option);

        $options['rows'] = $rows;
        $shipment['value'] = $shipping;
        return $this->translator->section([$options], [$shipment], $data['markers'], $group['replaces']) + $group;
    }

    private function matchingFields(array $fields, array $expected): bool
    {
        return count($fields) === count($expected) && !array_diff($expected, array_keys($fields));
    }

    private function acceptsRow(
        mixed $row,
        array $fields,
        int $position,
        array $extra,
        array $original
    ): bool {
        $allowedPositions = $original ? [(string) $position, (string) $original['position']] : [(string) $position];
        if (!is_array($row) || !in_array($row['position'] ?? null, $allowedPositions, true)
            || !$this->matchingFields($row, ['position', ...array_keys($fields), ...$extra])
        ) {
            return false;
        }
        foreach ($fields as $name => $field) {
            $unchangedPrice = isset($field['showWhenUnchecked']) && array_key_exists($name, $original)
                && $row[$name] === (string) $original[$name];
            if (!$unchangedPrice && !$this->accepts($field, $row[$name])) {
                return false;
            }
        }
        return true;
    }

    private function accepts(array $field, mixed $value): bool
    {
        if (!is_string($value) || !empty($field['disabled'])) {
            return false;
        }
        return match ($field['type']) {
            'checkbox' => in_array($value, array_map('strval', $field['values']), true),
            'select' => in_array($value, array_map('strval', iterator_to_array(
                $this->translator->optionValues($field['options']), false
            )), true),
            'input' => empty($field['numeric'])
                || ($value === '' && empty($field['required']))
                || (preg_match('/\A-?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?\z/', $value)
                    && is_finite((float) $value)),
            default => false,
        };
    }
}
