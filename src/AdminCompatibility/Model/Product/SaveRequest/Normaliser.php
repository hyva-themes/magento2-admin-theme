<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product\SaveRequest;

/**
 * Rebuild the native product editor's request in the shape Magento's product form posts, so Magento's save controller
 * and every plugin and observer of other modules read what they read under Magento's own form.
 *
 * The native editor posts what it shows and what was edited. Magento's form posts, besides, what its scripts add to
 * every save: untouched gallery rows and image roles, the bookkeeping columns of its dynamic rows, the configurable
 * panel's serialised fields, and empty values. Those come from Magento's form data for the stored product
 * (Form::magentoSubmission). Only what the editor left out is added, and a row only where the editor posted it
 * unchanged, so an edit is never replaced by a stored value. The editor's own fields (hyva_admin_*) are removed: the
 * theme reads them from the editor's request (NativeSave).
 *
 * Not rebuilt: the related products, bundle options, downloadable links and configurable variations of a store-view
 * save. The editor keeps those relations as stored (ScopedComposite, ScopedDownloadable); Magento's form posts
 * them and its save then writes store-view and website copies of their titles and prices.
 */
class Normaliser
{
    public const OWN_FIELDS = 'hyva_admin_';

    private const IMAGE_ROLES = ['image', 'small_image', 'thumbnail', 'swatch_image'];

    /**
     * The editor's request as Magento's product form posts it.
     *
     * @param array $native The editor's request.
     * @param array|null $magento Magento's form data for the stored product: record and useDefault.
     * @param bool $scoped Whether the save is for a store view.
     * @param string $type The product type.
     * @return array The request as Magento's form posts it.
     */
    public function normalise(array $native, ?array $magento, bool $scoped, string $type): array
    {
        $post = array_filter(
            $native,
            static fn ($key) => !str_starts_with((string) $key, self::OWN_FIELDS),
            ARRAY_FILTER_USE_KEY
        );
        $record = $magento['record'] ?? null;
        if (!is_array($record) || !is_array($record['product'] ?? null) || !is_array($post['product'] ?? null)) {
            return $post;
        }
        $this->product($post, $record['product'], $type);
        $this->gallery($post, $record['product']);
        $this->configurablePanel($post, $record, $scoped, $type);
        if (!$scoped) {
            $this->bundle($post, $record);
            $this->downloadable($post, $record);
            $this->grouped($post, $record);
        }
        return $post;
    }

    /**
     * Empty product values Magento's form posts and the browser leaves out (an empty multiselect), and fields its
     * form does not have. A null value has no field (a field's starting value is never null: UiFormSubmission), and
     * Magento's form leaves it out of the request, as ProviderRemainder does.
     *
     * @param array $post
     * @param array $stored
     * @param string $type
     * @return void
     */
    private function product(array &$post, array $stored, string $type): void
    {
        foreach ($stored as $key => $value) {
            if ($value === '' && !array_key_exists($key, $post['product'])
                && !in_array($key, ['media_gallery', ...self::IMAGE_ROLES], true)
            ) {
                $post['product'][$key] = '';
            }
        }
        if (!array_key_exists('product_has_weight', $stored)) {
            unset($post['product']['product_has_weight']);
        }
        // The configurable panel empties the quantity of a product with variations.
        if ($type === 'configurable' && !empty($stored['configurable_attributes_data'])
            && isset($post['product']['quantity_and_stock_status']['qty'])
            && $this->same(
                $post['product']['quantity_and_stock_status']['qty'],
                $stored['quantity_and_stock_status']['qty'] ?? null
            )
        ) {
            $post['product']['quantity_and_stock_status']['qty'] = '';
        }
    }

    /**
     * An untouched gallery (the editor posts the gallery when it was changed): its stored rows, keyed by image, and
     * the image roles the editor did not post.
     *
     * @param array $post
     * @param array $stored
     * @return void
     */
    private function gallery(array &$post, array $stored): void
    {
        $images = $stored['media_gallery']['images'] ?? null;
        if (array_key_exists('media_gallery', $post['product']) || !is_array($images)) {
            return;
        }
        $rows = [];
        foreach ($images as $image) {
            if (!is_array($image) || !isset($image['value_id'])) {
                return;
            }
            $rows[$image['value_id']] = $this->posted(array_filter($image, static fn ($value) => $value !== null));
        }
        if ($rows) {
            $post['product']['media_gallery'] = ['images' => $rows];
        }
        foreach (self::IMAGE_ROLES as $role) {
            if (isset($stored[$role]) && !array_key_exists($role, $post['product'])) {
                $post['product'][$role] = $this->posted($stored[$role]);
            }
        }
    }

    /**
     * The configurable panel's fields: empty for a product without variations, and for a configurable product its
     * attributes and variations as its panel serialises them, where the editor left them unchanged.
     *
     * @param array $post
     * @param array $record
     * @param bool $scoped
     * @param string $type
     * @return void
     */
    private function configurablePanel(array &$post, array $record, bool $scoped, string $type): void
    {
        if (!array_key_exists('affect_configurable_product_attributes', $record)) {
            return;
        }
        $configurable = $type === 'configurable' && !empty($record['configurable-matrix']);
        if ($configurable && $scoped) {
            return;
        }
        $affect = $this->posted($record['affect_configurable_product_attributes']);
        $post += ['affect_configurable_product_attributes' => $affect];
        if (array_key_exists('is_downloadable', $record) && !($scoped && $type === 'downloadable')) {
            $post += ['is_downloadable' => $this->posted($record['is_downloadable'])];
        }
        $post += ['new-variations-attribute-set-id' => $this->posted($record['product']['attribute_set_id'] ?? '')];
        if (!$configurable) {
            $post += ['configurable-matrix-serialized' => '[]', 'associated_product_ids_serialized' => '[]'];
            return;
        }

        $matrix = array_values($record['configurable-matrix']);
        $ids = array_map(static fn ($row) => (string) ($row['id'] ?? ''), $matrix);
        $posted = json_decode((string) ($post['associated_product_ids_serialized'] ?? ''), true);
        if (!is_array($posted) || array_map('strval', $posted) !== $ids) {
            return;
        }
        $post['associated_product_ids_serialized'] = json_encode($ids, JSON_THROW_ON_ERROR);
        if (!array_key_exists('configurable-matrix-serialized', $post)) {
            foreach ($matrix as $index => &$row) {
                $row = array_map(fn ($value) => $this->number($value), $row) + ['record_id' => $index, 'image' => []];
            }
            unset($row);
            $post['configurable-matrix-serialized'] = json_encode(
                $matrix,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        }

        $stored = $record['product']['configurable_attributes_data'] ?? null;
        $options = $post['product']['configurable_attributes_data'] ?? null;
        if (!is_array($stored) || !is_array($options)
            || $this->strings(array_keys($options)) !== $this->strings(array_keys($stored))
            || $this->strings($post['attributes'] ?? []) !== $this->strings($record['attributes'] ?? [])
        ) {
            return;
        }
        foreach ($stored as $id => $option) {
            $values = $this->strings(array_column((array) ($options[$id]['values'] ?? []), 'value_index'));
            $storedValues = $this->strings(array_column((array) ($option['values'] ?? []), 'value_index'));
            if ($values !== $storedValues || !$this->same($options[$id]['label'] ?? null, $option['label'] ?? null)
                || !$this->same($options[$id]['position'] ?? null, $option['position'] ?? null)
            ) {
                return;
            }
        }
        $post['product']['configurable_attributes_data'] = $this->posted($stored);
        if (isset($record['attribute_codes']) && !array_key_exists('attribute_codes', $post)) {
            $post['attribute_codes'] = $this->posted($record['attribute_codes']);
        }
    }

    /**
     * Bundle options and selections with the columns and row bookkeeping Magento's dynamic rows post.
     *
     * @param array $post
     * @param array $record
     * @return void
     */
    private function bundle(array &$post, array $record): void
    {
        $options = $post['bundle_options']['bundle_options'] ?? null;
        $stored = $this->keyed($record['bundle_options']['bundle_options'] ?? null, 'option_id');
        if (!is_array($options) || $stored === null) {
            return;
        }
        $index = 0;
        foreach ($options as $key => $option) {
            if (!is_array($option)) {
                return;
            }
            $storedOption = $stored[(string) ($option['option_id'] ?? '')] ?? [];
            $storedSelections = $this->keyed($storedOption['bundle_selections'] ?? [], 'selection_id') ?? [];
            $selections = [];
            foreach ((array) ($option['bundle_selections'] ?? []) as $selectionKey => $selection) {
                $selection = $this->row(
                    (array) $selection,
                    $storedSelections[(string) ($selection['selection_id'] ?? '')] ?? []
                );
                if (($selection['selection_price_type'] ?? '') === '') {
                    $selection['selection_price_type'] = '0';
                }
                $selections[$selectionKey] = $selection + [
                    'initialize' => 'true', 'record_id' => (string) ($selection['product_id'] ?? ''),
                ];
            }
            unset($option['bundle_selections']);
            $row = $this->row($option, array_diff_key($storedOption, ['bundle_selections' => true]));
            $row['bundle_selections'] = $selections;
            $options[$key] = $row + [
                'initialize' => 'true',
                'record_id' => (string) $index++,
                'delete' => '',
                'bundle_button_proxy' => array_values(array_map(
                    static fn ($selection) => ['entity_id' => (string) ($selection['product_id'] ?? '')],
                    $selections
                )),
            ];
        }
        $post['bundle_options']['bundle_options'] = $options;
    }

    /**
     * Downloadable links and samples with the columns, file details and row bookkeeping Magento's form posts.
     *
     * @param array $post
     * @param array $record
     * @return void
     */
    private function downloadable(array &$post, array $record): void
    {
        foreach (['link' => 'link_id', 'sample' => 'sample_id'] as $kind => $id) {
            $rows = $post['downloadable'][$kind] ?? null;
            $stored = $this->keyed($record['downloadable'][$kind] ?? null, $id);
            if (!is_array($rows) || $stored === null) {
                continue;
            }
            $index = 0;
            foreach ($rows as $key => $row) {
                $row = $this->row((array) $row, $stored[(string) ($row[$id] ?? '')] ?? []);
                if ($kind === 'link' && is_array($row['sample'] ?? null) && ($row['sample']['type'] ?? '') === '') {
                    $row['sample']['type'] = 'file';
                }
                foreach ((array) ($row['file'] ?? []) as $fileKey => $file) {
                    if (is_array($file) && isset($file['name'])) {
                        $row['file'][$fileKey] = $file + [
                            'previewType' => $this->previewType($file),
                            'id' => strtr(base64_encode((string) $file['name']), '+/=', ':_-'),
                        ];
                    }
                }
                $rows[$key] = $row + ['initialize' => 'true', 'record_id' => (string) $index++];
            }
            $post['downloadable'][$kind] = $rows;
        }
    }

    /**
     * Grouped products' rows with the columns and row bookkeeping Magento's dynamic rows post.
     *
     * @param array $post
     * @param array $record
     * @return void
     */
    private function grouped(array &$post, array $record): void
    {
        $rows = $post['links']['associated'] ?? null;
        $stored = $this->keyed($record['links']['associated'] ?? null, 'id');
        if (!is_array($rows) || $stored === null) {
            return;
        }
        foreach ($rows as $key => $row) {
            $row = $this->row((array) $row, $stored[(string) ($row['id'] ?? '')] ?? []);
            $rows[$key] = $row + ['initialize' => 'true', 'record_id' => (string) ($row['id'] ?? '')];
        }
        $post['links']['associated'] = $rows;
    }

    /**
     * A posted row with the stored row's columns it left out (in a column of columns too), in the stored row's order.
     *
     * @param array $row
     * @param array $stored
     * @return array
     */
    private function row(array $row, array $stored): array
    {
        $ordered = [];
        foreach ($stored as $key => $value) {
            if (!array_key_exists($key, $row)) {
                $ordered[$key] = $this->posted($value);
            } elseif (is_array($row[$key]) && is_array($value) && !array_is_list($value)) {
                $ordered[$key] = $this->row($row[$key], $value);
            } else {
                $ordered[$key] = $row[$key];
            }
        }
        return $ordered + $row;
    }

    /**
     * Rows by their id, or null when a row has none.
     *
     * @param mixed $rows
     * @param string $id
     * @return array<string,array>|null
     */
    private function keyed(mixed $rows, string $id): ?array
    {
        if (!is_array($rows)) {
            return null;
        }
        $keyed = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row[$id])) {
                return null;
            }
            $keyed[(string) $row[$id]] = $row;
        }
        return $keyed;
    }

    /**
     * A value as a browser posts it.
     *
     * @param mixed $value
     * @return mixed
     */
    private function posted(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($item) => $this->posted($item), $value);
        }
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            is_float($value) => (string) $this->number($value),
            default => (string) $value,
        };
    }

    /**
     * A number as a script serialises it: a whole float without its fraction.
     *
     * @param mixed $value
     * @return mixed
     */
    private function number(mixed $value): mixed
    {
        return is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX ? (int) $value : $value;
    }

    /**
     * The values of a list as strings.
     *
     * @param mixed $values
     * @return string[]
     */
    private function strings(mixed $values): array
    {
        return array_map('strval', array_values((array) $values));
    }

    /**
     * Whether a posted value is the stored value.
     *
     * @param mixed $posted
     * @param mixed $stored
     * @return bool
     */
    private function same(mixed $posted, mixed $stored): bool
    {
        return is_scalar($posted) && (is_scalar($stored) || $stored === null)
            && (string) $posted === (string) $this->posted($stored);
    }

    /**
     * The preview type Magento's file uploader gives a file.
     *
     * @param array $file
     * @return string
     */
    private function previewType(array $file): string
    {
        $type = explode('/', (string) ($file['type'] ?? ''))[0];
        return in_array($type, ['image', 'video'], true) ? $type : 'document';
    }
}
