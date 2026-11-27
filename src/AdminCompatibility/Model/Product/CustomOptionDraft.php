<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Framework\Serialize\Serializer\Serialize;

class CustomOptionDraft
{
    public const PROOF = 'hyva_admin_custom_option_draft';

    private const IMPORT_METADATA = [
        'default_title', 'store_title', 'default_price', 'store_price', 'default_price_type', 'store_price_type', 'is_use_default',
    ];

    public function __construct(
        private readonly CollectionTranslator $collections,
        private readonly Serialize $serializer
    ) {
    }

    public function revision(array $group): ?string
    {
        $collection = $this->editableCollection($group);
        return empty($collection['rows']) ? null : hash('sha256', $this->serializer->serialize($collection['rows']));
    }

    public function restore(array $group, mixed $rows, bool $allowTypeChange = false): ?array
    {
        $collection = $this->editableCollection($group);
        if ($collection === null) {
            return $group;
        }
        $fields = array_column($collection['fields'], null, 'path');
        $choices = $fields['values'] ?? [];
        if (!$this->matchesRows($rows, $collection, 'option_id', $choices, $allowTypeChange)) {
            return null;
        }
        $collection['rows'] = $rows;
        $data = $group['data'];
        return $this->collections->section([$collection], $data['fields'], $data['markers'], $group['replaces']) + $group;
    }

    private function editableCollection(array $group): ?array
    {
        $data = $group['data'] ?? [];
        $collection = $data['collections'][0] ?? [];
        if (($group['template'] ?? null) !== 'Hyva_AdminCompatibility::product/collection.phtml'
            || ($collection['name'] ?? null) !== 'product[options]' || count($data['collections']) !== 1
            || !empty($collection['readonly']) || !empty($collection['disabledWhenChecked'])
            || !empty($collection['postFields']) || ($collection['post'] ?? true) === false
            || !$this->supportsRows($collection)
        ) {
            return null;
        }
        $fields = array_column($collection['fields'], null, 'path');
        $choices = $fields['values'] ?? [];
        if (($choices['type'] ?? null) !== 'collection' || ($choices['showWhen']['path'] ?? null) !== 'type'
            || !$this->supportsRows($choices['collection']) || empty($choices['showWhen']['values'])
        ) {
            return null;
        }
        return $collection;
    }

    private function supportsRows(array $collection): bool
    {
        return ($collection['delete'] ?? null) === 'is_delete' && ($collection['deleteValue'] ?? null) === '1'
            && ($collection['orderKey'] ?? null) === 'sort_order';
    }

    private function matchesRows(
        mixed $rows,
        array $collection,
        string $idKey,
        ?array $choices = null,
        bool $allowTypeChange = false
    ): bool {
        if (!is_array($rows) || !array_is_list($rows)) {
            return false;
        }

        $fields = array_column($collection['fields'], null, 'path');
        $originals = array_column($collection['rows'], null, $idKey);
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['title'] ?? null)) {
                return false;
            }

            $id = $row[$idKey] ?? '';
            if (!is_string($id)) {
                return false;
            }
            $original = $id === '' ? [] : ($originals[$id] ?? null);
            if ($original === null || !$this->matchesFields($row, $original, $fields, $idKey)) {
                return false;
            }

            if ($choices !== null && !$this->matchesChoices($row, $original, $choices, $allowTypeChange)) {
                return false;
            }
            unset($originals[$id]);
        }

        // Existing records are explicitly retained or marked for deletion by the prepared collection.
        return $originals === [];
    }

    private function matchesChoices(array $row, array $original, array $choices, bool $allowTypeChange): bool
    {
        $type = $row['type'] ?? null;
        if (!is_string($type) || (!$allowTypeChange && $original && ($original['type'] ?? null) !== $type)) {
            return false;
        }
        if (!in_array($type, $choices['showWhen']['values'], true)) {
            if (!array_key_exists('values', $row)) {
                return true;
            }
            if (($row['is_delete'] ?? null) !== '1') {
                return false;
            }
        }

        $collection = $choices['collection'];
        $collection['rows'] = $original['values'] ?? [];
        return $this->matchesRows($row['values'] ?? [], $collection, 'option_type_id');
    }

    private function matchesFields(array $row, array $original, array $fields, string $idKey): bool
    {
        foreach ($row as $name => $value) {
            if ($name === $idKey || ($name === 'values' && $idKey === 'option_id')) {
                continue;
            }
            if (!is_string($value)) {
                return false;
            }

            $supported = match ($name) {
                'is_delete' => $original !== [] && in_array($value, ['0', '1'], true),
                'sort_order' => (bool) preg_match('/\A[0-9]+\z/', $value),
                default => $this->matchesField($name, $value, $original, $fields),
            };
            if (!$supported) {
                return false;
            }
        }
        return true;
    }

    private function matchesField(string $name, string $value, array $original, array $fields): bool
    {
        $field = $fields[$name] ?? null;
        if ($field === null || !empty($field['disabled'])) {
            if (!array_key_exists($name, $original)) {
                return $original === [] && in_array($name, self::IMPORT_METADATA, true);
            }
            $baseline = $original[$name];
            return ($baseline === null || is_scalar($baseline))
                && $value === (is_bool($baseline) ? (string) (int) $baseline : (string) $baseline);
        }

        return match ($field['type']) {
            'input', 'textarea' => $value === '' || empty($field['numeric']) || (is_numeric($value) && is_finite((float) $value)),
            'checkbox' => in_array($value, array_map('strval', $field['values']), true),
            'select' => $this->matchesOption($value, $field, $original[$name] ?? null),
            default => false,
        };
    }

    private function matchesOption(string $value, array $field, mixed $original): bool
    {
        if ($value === '' && ($field['caption'] !== '' || $original === null)) {
            return true;
        }
        foreach ($this->collections->optionValues($field['options']) as $option) {
            if ($value === (string) $option) {
                return true;
            }
        }
        return false;
    }
}
