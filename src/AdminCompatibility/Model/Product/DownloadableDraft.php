<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;

class DownloadableDraft
{
    private const COLLECTIONS = ['downloadable[link]' => 'link', 'downloadable[sample]' => 'sample'];
    private const PRODUCT_FIELDS = [
        'product[links_title]' => 'links_title',
        'product[samples_title]' => 'samples_title',
        'product[links_purchased_separately]' => 'links_purchased_separately',
    ];

    public function __construct(
        private readonly CollectionTranslator $collections,
        private readonly DownloadableFileStage $files
    ) {
    }

    public function restore(
        Product $subject,
        array $group,
        array $product,
        mixed &$downloadable,
        mixed $enabled,
        mixed $reference
    ): ?array {
        $data = $group['data'] ?? [];
        if (($group['template'] ?? null) !== 'Hyva_AdminCompatibility::product/collection.phtml'
            || !empty($data['downloadable']['hasWeight']) || $enabled !== '1'
            || ($data['downloadable']['control']['name'] ?? null) !== 'is_downloadable'
            || (string) $data['downloadable']['control']['value'] !== '1'
            || !is_array($downloadable) || array_diff(array_keys($downloadable), self::COLLECTIONS)
            || count($data['collections'] ?? []) !== count(self::COLLECTIONS)
            || array_diff_key(self::COLLECTIONS, array_column($data['collections'], null, 'name'))
        ) {
            return null;
        }

        if ($reference !== null && (empty($data['downloadable']['fileDraft'])
            || !$this->files->supports($reference, (int) $subject->getId(), (int) $subject->getAttributeSetId()))
        ) {
            return null;
        }
        $used = [];
        foreach ($data['collections'] as &$collection) {
            $kind = self::COLLECTIONS[$collection['name']] ?? null;
            if ($kind === null || !empty($collection['readonly']) || !empty($collection['postFields'])
                || ($collection['delete'] ?? null) !== 'is_delete' || ($collection['deleteValue'] ?? null) !== '1'
                || ($collection['orderKey'] ?? null) !== 'sort_order'
                || !$this->restoreRows($collection, $downloadable, $kind, $reference, $used)
            ) {
                return null;
            }
            $collection['rows'] = $downloadable[$kind] ?? [];
        }
        unset($collection);

        foreach ($data['fields'] as &$field) {
            $code = self::PRODUCT_FIELDS[$field['name']] ?? null;
            if ($code === null || !$this->accepts($field, $product[$code] ?? null, $field['value'])) {
                return null;
            }
            $field['value'] = $product[$code];
        }
        unset($field);

        if ($reference !== null) {
            $data['downloadable']['fileDraft']['reference'] = $reference;
            $data['markers'][DownloadableFileStage::FIELD] = $reference;
        }
        $restored = $this->collections->section($data['collections'], $data['fields'], $data['markers'], $group['replaces']);
        $restored['data']['downloadable'] = $data['downloadable'];
        $restored['data']['preserved']['is_downloadable'] = '1';
        ++$restored['inputCount'];
        return $restored + $group;
    }

    private function restoreRows(
        array &$collection,
        array &$downloadable,
        string $kind,
        ?string $reference,
        array &$used
    ): bool {
        $idKey = $kind . '_id';
        $rows = $downloadable[$kind] ?? [];
        if (!is_array($rows) || !array_is_list($rows)) {
            return false;
        }
        $fields = array_column($collection['fields'], null, 'path');
        $structure = array_fill_keys([$idKey, 'is_delete', 'sort_order'], true);
        $saved = array_column($collection['rows'], null, $idKey);
        foreach ($rows as $index => &$row) {
            if (!is_array($row) || !is_string($row['title'] ?? null)
                || !is_string($row['sort_order'] ?? null) || !preg_match('/\A[0-9]+\z/', $row['sort_order'])
            ) {
                return false;
            }
            $id = $row[$idKey] ?? '';
            $original = is_string($id) ? ($id === '' ? [] : ($saved[$id] ?? null)) : null;
            if ($original === null || (isset($row['is_delete']) && (!$original || !in_array($row['is_delete'], ['0', '1'], true)))) {
                return false;
            }
            if (($row['is_delete'] ?? '') !== '1' && !$this->hasSource($row, $idKey)) {
                return false;
            }
            $parts = array_diff_key($row, $structure);
            $missing = [];
            if (!$this->restoreFields($parts, $original, $fields, $kind, $reference, $used, $missing)) {
                return false;
            }
            if ($missing && ($row['is_delete'] ?? null) !== '1') {
                $collection['missingFiles'][$index] = $missing;
            }
            $row = array_intersect_key($row, $structure) + $parts;
            unset($saved[$id]);
        }

        unset($row);
        if (isset($downloadable[$kind])) {
            $downloadable[$kind] = $rows;
        }
        return $saved === [];
    }

    private function hasSource(array $row, string $idKey): bool
    {
        $url = $idKey === 'link_id' ? 'link_url' : 'sample_url';
        return match ($row['type'] ?? null) {
            'file' => !empty($row['file']),
            'url' => !empty($row[$url]),
            default => false,
        };
    }

    private function restoreFields(
        array &$row,
        array $original,
        array $fields,
        string $kind,
        ?string $reference,
        array &$used,
        array &$missing,
        string $prefix = ''
    ): bool {
        foreach ($row as $key => &$value) {
            if (!is_string($key) || !preg_match('/\A[a-z0-9_]+\z/', $key)) {
                return false;
            }
            $path = $prefix . $key;
            $baseline = $original[$key] ?? null;
            if ($path === 'sample' && isset($fields['sample.type'])) {
                if (!is_array($value) || !$this->restoreFields(
                    $value,
                    (array) $baseline,
                    $fields,
                    'link_samples',
                    $reference,
                    $used,
                    $missing,
                    'sample.'
                )) {
                    return false;
                }
            } elseif (($fields[$path]['type'] ?? null) === 'fileUploader') {
                if (!is_array($value)) {
                    return false;
                }
                if (($baseline[0]['status'] ?? null) !== 'old' || $this->normalize($value) !== $this->normalize($baseline)) {
                    $uploadKind = $kind === 'link_samples' ? $kind : $kind . 's';
                    $file = $reference === null ? null : $this->files->resolve($reference, $uploadKind, $value);
                    if ($file === null || isset($used[$file['key']])) {
                        return false;
                    }
                    $used[$file['key']] = true;
                    if ($file['value'] === null) {
                        $missing[$path] = $file['name'];
                        unset($row[$key]);
                    } else {
                        $value = $file['value'];
                    }
                }
            } elseif (!isset($fields[$path]) || !empty($fields[$path]['disabled'])) {
                if (!array_key_exists($key, $original) || !is_string($value) || $value !== $this->normalize($baseline)) {
                    return false;
                }
            } elseif (!$this->accepts($fields[$path], $value, $baseline)) {
                return false;
            }
        }
        unset($value);
        return true;
    }

    private function accepts(array $field, mixed $value, mixed $original): bool
    {
        if (!is_string($value) || !empty($field['disabled'])) {
            return false;
        }
        if ($value === $this->normalize($original)) {
            return true;
        }
        if (!empty($field['isUrl'])) {
            if (!$field['required'] && $value === '') {
                return true;
            }
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Match stock scheme and host parsing.
            $url = parse_url($value);
            return in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true) && !empty($url['host']);
        }
        return match ($field['type']) {
            'checkbox' => in_array($value, array_map('strval', $field['values']), true),
            'select' => in_array($value, array_map('strval', iterator_to_array(
                $this->collections->optionValues($field['options']), false
            )), true),
            'input' => empty($field['numeric'])
                || ($value === '' && empty($field['required']))
                || (is_numeric($value) && is_finite((float) $value)),
            default => false,
        };
    }

    private function normalize(mixed $value): string|array
    {
        if (!is_array($value)) {
            return is_bool($value) ? (string) (int) $value : (string) $value;
        }
        ksort($value);
        return array_map($this->normalize(...), $value);
    }
}
