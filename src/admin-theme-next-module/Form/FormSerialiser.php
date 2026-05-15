<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Form;

/**
 * Transform a Hyvä form's resolved field config + Alpine state snapshot into
 * the flat list of FormData entries the legacy save controllers accept.
 *
 * Design constraint: the legacy save controllers (e.g.
 * Magento\Catalog\Controller\Adminhtml\Product\Save,
 * Magento\Customer\Controller\Adminhtml\Index\Save,
 * Magento\Cms\Controller\Adminhtml\Page\Save,
 * Magento\CatalogRule\Controller\Adminhtml\Promo\Catalog\Save,
 * Magento\SalesRule\Controller\Adminhtml\Promo\Quote\Save) read
 * `$this->getRequest()->getPostValue('<scope>')` where `<scope>` is the
 * top-level POST wrapper key (`product`, `customer`, `page`, etc.).
 * Vendor's UI components emit each field as `<scope>[<dataScope>]`, with
 * nested collections (`tier_price`, `media_gallery`) as
 * `<scope>[<collection>][<index>][<column>]`. Files arrive as multipart
 * file parts under the same nesting.
 *
 * This serialiser produces a list of entries; each entry is one of:
 *
 *  - `['type' => 'value', 'name' => 'product[name]', 'value' => 'Joust']`
 *  - `['type' => 'file',  'name' => 'image', 'file' => UploadedFileMeta]`
 *  - `['type' => 'value', 'name' => 'product[tier_price][0][value]', 'value' => '10']`
 *
 * The JS counterpart (web/js/hyva-form-serialiser.js) walks the same field
 * config + Alpine state to build a `FormData` for fetch(). Keeping the
 * shape-decision logic in one PHP class lets us PHPUnit-test the contract
 * end-to-end against reference fixtures captured from the legacy form.
 *
 * Files are not embedded directly in the result (a PHP unit test can't hold
 * a real UploadedFile cleanly); instead, file fields produce a
 * `file_marker` entry the JS layer recognises and replaces with the real
 * `File` object at submit time. Tests assert that file fields produce the
 * expected marker name; runtime asserts the multipart body contains the
 * stream.
 */
class FormSerialiser
{
    /**
     * formElement values whose primitive HTML control posts a file part
     * rather than a text/scalar value. The list mirrors Magento's UI-component
     * `formElement` taxonomy (`fileUploader`, `imageUploader` are the two
     * file-stream elements; `file` is the simpler `<input type="file">` form
     * many import / export forms use).
     */
    private const FILE_FORM_ELEMENTS = ['file', 'fileUploader', 'imageUploader'];

    /**
     * Primitive `type` values produced by ComponentResolver that represent a
     * file-stream input. Mirrors FILE_FORM_ELEMENTS for the primitive code
     * path (resolver emits e.g. `file_uploader` for `fileUploader` so the
     * template map can register a dedicated renderer).
     */
    private const FILE_PRIMITIVE_TYPES = ['file', 'file_uploader', 'image_uploader'];

    /**
     * Field `dataType` values whose state may be array-shaped and should
     * therefore be serialised as repeated entries under the same name with
     * `[]` suffix (the legacy multiselect shape, e.g.
     * `customer[group_id][]=1&customer[group_id][]=2` would be `customer[group_id]`
     * for a single value but multiple parts for a multi-select). We only
     * special-case `multiselect` form-element here; other array values are
     * surfaced through `parent_collection` metadata.
     */
    private const MULTISELECT_FORM_ELEMENTS = ['multiselect'];

    /**
     * Take a resolved-fieldsets structure (the output of
     * `FormRenderer::getFieldsets()`) plus an Alpine form-state snapshot and
     * emit the flat list of entries a legacy save controller expects to find
     * in `$_POST` / `$_FILES`.
     *
     * @param  list<array<string, mixed>> $fieldsets
     * @param  array<string, mixed>       $state
     * @param  array<string, mixed>       $meta    Optional control state:
     *                                             `scope` overrides the
     *                                             input-name scope; `form_key`
     *                                             / `back` / `auto_apply` are
     *                                             appended verbatim when set.
     *
     * @return list<array{type: string, name: string, value?: string, code?: string}>
     */
    public function serialise(array $fieldsets, array $state, array $meta = []): array
    {
        $scope = (string) ($meta['scope'] ?? '');
        $entries = [];

        // Control fields always come first (legacy form is order-tolerant but
        // form_key must be present for ACL/CSRF).
        if (!empty($meta['form_key'])) {
            $entries[] = $this->valueEntry('form_key', (string) $meta['form_key']);
        }
        if (isset($meta['back'])) {
            $entries[] = $this->valueEntry('back', (string) $meta['back']);
        }
        if (isset($meta['auto_apply'])) {
            $entries[] = $this->valueEntry('auto_apply', (string) $meta['auto_apply']);
        }

        foreach ($fieldsets as $fieldset) {
            $entries = $this->collectFromChildren(
                $entries,
                $scope,
                (array) ($fieldset['children'] ?? []),
                $state
            );
            // Backwards-compat path: some fieldset shapes (legacy
            // ResolvedForm.fieldsets used to expose a flat `fields` array
            // alongside `children`) ship a plain `fields` list. Walk it too
            // so callers that pass either shape work.
            $entries = $this->collectFromFlatFields(
                $entries,
                $scope,
                (array) ($fieldset['fields'] ?? []),
                $state
            );
        }
        return $entries;
    }

    /**
     * Walk `children` entries (the primary post-Slice-A shape: every fieldset
     * holds a `children` list of typed entries — field / dynamic_rows /
     * file_uploader / container / etc.). Containers recurse; non-field
     * primitives that don't contribute to POST data are skipped.
     *
     * @param  list<array{type: string, name: string, value?: string, code?: string}> $entries
     * @param  list<array<string, mixed>>  $children
     * @param  array<string, mixed>        $state
     *
     * @return list<array{type: string, name: string, value?: string, code?: string}>
     */
    private function collectFromChildren(array $entries, string $scope, array $children, array $state): array
    {
        foreach ($children as $entry) {
            $type = (string) ($entry['type'] ?? '');
            switch ($type) {
                case 'field':
                    $entries = $this->appendFieldEntry($entries, $scope, (array) ($entry['config'] ?? []), $state);
                    break;
                case 'dynamic_rows':
                    $entries = $this->appendDynamicRowsEntries($entries, $scope, (array) ($entry['config'] ?? $entry), $state);
                    break;
                case 'file_uploader':
                case 'image_uploader':
                case 'file':
                    $entries = $this->appendFilePrimitiveEntry($entries, $scope, (array) ($entry['config'] ?? $entry), $state);
                    break;
                case 'container':
                    $entries = $this->collectFromChildren($entries, $scope, (array) ($entry['children'] ?? []), $state);
                    break;
                // Buttons, modals, insert_form, insert_listing, component
                // primitives do not contribute POST data — they're UI-only.
                default:
                    // Unknown types pass through; explicit code-only entries
                    // (no `type`) get treated as fields when they carry a `code`.
                    if (isset($entry['code'])) {
                        $entries = $this->appendFieldEntry($entries, $scope, $entry, $state);
                    }
                    break;
            }
        }
        return $entries;
    }

    /**
     * Walk a flat `fields` list — kept as a backwards-compat surface for
     * fieldsets that haven't moved to the `children` shape yet (the test
     * fixtures and the FormRenderer template still read `fields` directly).
     *
     * @param  list<array{type: string, name: string, value?: string, code?: string}> $entries
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>        $state
     *
     * @return list<array{type: string, name: string, value?: string, code?: string}>
     */
    private function collectFromFlatFields(array $entries, string $scope, array $fields, array $state): array
    {
        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }
            // Hidden + visible scalar fields all flow through appendFieldEntry,
            // which discriminates on formElement.
            $entries = $this->appendFieldEntry($entries, $scope, $field, $state);
        }
        return $entries;
    }

    /**
     * Emit one (or more, for multiselect) entry for a scalar field. Files
     * surface as file_marker entries the JS layer replaces.
     *
     * @param  list<array{type: string, name: string, value?: string, code?: string}> $entries
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $state
     *
     * @return list<array{type: string, name: string, value?: string, code?: string}>
     */
    private function appendFieldEntry(array $entries, string $scope, array $field, array $state): array
    {
        $code = (string) ($field['code'] ?? '');
        if ($code === '') {
            return $entries;
        }
        $formElement = (string) ($field['formElement'] ?? '');
        $name = $this->getFieldInputName($scope, $field);

        if (in_array($formElement, self::FILE_FORM_ELEMENTS, true)) {
            $entries[] = ['type' => 'file_marker', 'name' => $name, 'code' => $code];
            return $entries;
        }

        if (in_array($formElement, self::MULTISELECT_FORM_ELEMENTS, true)) {
            $values = $state[$code] ?? [];
            if (!is_array($values)) {
                $values = $values === '' || $values === null ? [] : [$values];
            }
            if ($values === []) {
                // Magento expects an empty multiselect to post a single empty
                // value so persistence clears the prior selection. Match.
                $entries[] = $this->valueEntry($name . '[]', '');
                return $entries;
            }
            foreach ($values as $v) {
                $entries[] = $this->valueEntry($name . '[]', $this->normaliseScalar($v));
            }
            return $entries;
        }

        $rawValue = $state[$code] ?? '';
        $entries[] = $this->valueEntry($name, $this->normaliseScalar($rawValue));
        return $entries;
    }

    /**
     * Emit per-row, per-column entries for a `dynamic_rows` primitive. The
     * config carries the parent collection code (e.g. `tier_price`) and the
     * per-column field config (each column is itself a field config with its
     * own `code`, `formElement`, and `dataType`). State holds an indexed
     * array of row objects under the collection's code; we walk both and
     * emit `<scope>[<collection>][<index>][<column>]` entries.
     *
     * @param  list<array{type: string, name: string, value?: string, code?: string}> $entries
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $state
     *
     * @return list<array{type: string, name: string, value?: string, code?: string}>
     */
    private function appendDynamicRowsEntries(array $entries, string $scope, array $config, array $state): array
    {
        $collection = (string) ($config['code'] ?? '');
        if ($collection === '') {
            return $entries;
        }
        $columns = (array) ($config['columns'] ?? []);
        $rows = $state[$collection] ?? [];
        if (!is_array($rows)) {
            return $entries;
        }
        if ($rows === []) {
            // Empty collections still need a per-collection marker so the
            // legacy controller knows to clear the prior rows. Vendor uses
            // `<scope>[<collection>]=` (a zero-valued string), so emit one.
            $entries[] = $this->valueEntry($this->collectionName($scope, $collection), '');
            return $entries;
        }
        $rowIndex = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                $rowIndex++;
                continue;
            }
            foreach ($columns as $column) {
                if (!is_array($column)) {
                    continue;
                }
                $columnCode = (string) ($column['code'] ?? '');
                if ($columnCode === '') {
                    continue;
                }
                $columnFormElement = (string) ($column['formElement'] ?? '');
                $name = $this->getNestedRowInputName($scope, $collection, $rowIndex, $columnCode);

                if (in_array($columnFormElement, self::FILE_FORM_ELEMENTS, true)) {
                    $entries[] = ['type' => 'file_marker', 'name' => $name, 'code' => $columnCode];
                    continue;
                }
                if (in_array($columnFormElement, self::MULTISELECT_FORM_ELEMENTS, true)) {
                    $values = $row[$columnCode] ?? [];
                    if (!is_array($values)) {
                        $values = $values === '' || $values === null ? [] : [$values];
                    }
                    if ($values === []) {
                        $entries[] = $this->valueEntry($name . '[]', '');
                        continue;
                    }
                    foreach ($values as $v) {
                        $entries[] = $this->valueEntry($name . '[]', $this->normaliseScalar($v));
                    }
                    continue;
                }
                $rawValue = $row[$columnCode] ?? '';
                $entries[] = $this->valueEntry($name, $this->normaliseScalar($rawValue));
            }
            $rowIndex++;
        }
        return $entries;
    }

    /**
     * Emit a file_marker entry for a primitive-level file/image uploader
     * (no parent field config; the primitive itself names the field).
     *
     * @param  list<array{type: string, name: string, value?: string, code?: string}> $entries
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $state
     *
     * @return list<array{type: string, name: string, value?: string, code?: string}>
     */
    private function appendFilePrimitiveEntry(array $entries, string $scope, array $config, array $state): array
    {
        $code = (string) ($config['code'] ?? '');
        if ($code === '') {
            return $entries;
        }
        $name = $this->getFieldInputName($scope, $config);
        $entries[] = ['type' => 'file_marker', 'name' => $name, 'code' => $code];
        return $entries;
    }

    /**
     * Resolve the HTML input name for a scalar field, using source/dataScope
     * semantics when explicitly scoped. Mirrors
     * FormRenderer::getFieldInputName() so the serialiser and the renderer
     * stay in lock-step.
     *
     * When `dataScope` contains a dot — e.g. `quantity_and_stock_status.qty`
     * on the product form — the segments are emitted as nested PHP-array
     * brackets (`product[quantity_and_stock_status][qty]`). This matches
     * what the legacy product save controller expects and is the same
     * convention `Magento\Framework\Data\Form\Element\Fieldset` uses when
     * naming nested form controls.
     *
     * @param  array<string, mixed> $field
     */
    public function getFieldInputName(string $scope, array $field): string
    {
        $code = (string) ($field['code'] ?? '');
        $dataScope = (string) ($field['dataScope'] ?? $code);
        $localKey = $dataScope !== '' ? $dataScope : $code;

        if ($localKey === '') {
            return '';
        }
        return $this->buildBracketName($scope, $localKey);
    }

    /**
     * Build a bracket-notation POST name from a scope + dot-notation local
     * key. Empty scope means the local key is the full name; a multi-segment
     * local key gets each segment in its own bracket pair.
     */
    private function buildBracketName(string $scope, string $localKey): string
    {
        $segments = str_contains($localKey, '.') ? explode('.', $localKey) : [$localKey];
        if ($scope === '') {
            $head = array_shift($segments);
            $name = (string) $head;
        } else {
            $name = $scope;
        }
        foreach ($segments as $segment) {
            $name .= '[' . $segment . ']';
        }
        return $name;
    }

    /**
     * Resolve the HTML input name for a single column inside a dynamic-rows
     * collection — the `<scope>[<collection>][<index>][<column>]` shape
     * vendor product save expects for tier_price, media_gallery, custom_options.
     */
    public function getNestedRowInputName(string $scope, string $collectionCode, int $rowIndex, string $columnCode): string
    {
        $base = $this->collectionName($scope, $collectionCode);
        return $base . '[' . $rowIndex . '][' . $columnCode . ']';
    }

    /**
     * Resolve the bare collection name (`<scope>[<collection>]` or just
     * `<collection>` when unscoped).
     */
    private function collectionName(string $scope, string $collectionCode): string
    {
        return $scope !== ''
            ? $scope . '[' . $collectionCode . ']'
            : $collectionCode;
    }

    /**
     * @return array{type: string, name: string, value: string}
     */
    private function valueEntry(string $name, string $value): array
    {
        return ['type' => 'value', 'name' => $name, 'value' => $value];
    }

    private function normaliseScalar(mixed $value): string
    {
        if ($value === null || $value === false) {
            return '';
        }
        if ($value === true) {
            return '1';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }
        if (is_array($value)) {
            // Defensive: arrays should be handled by multiselect / dynamic_rows
            // paths; fallthrough here means malformed state. JSON-encode rather
            // than throwing so the serialiser never blocks form submission.
            return (string) json_encode($value);
        }
        return '';
    }
}
