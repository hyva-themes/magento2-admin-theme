<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Model\Form\EditRevisionToken;
use Magento\Catalog\Model\Product;
use Magento\Framework\Data\Form\FormKey;

class EditRevision
{
    public const FIELD = 'hyva_admin_product_revision';

    public function __construct(
        private readonly EditRevisionToken $tokens,
        private readonly FormKey $formKey
    ) {
    }

    public function issue(Product $product, array $form): string
    {
        $values = [];
        foreach ($this->fields($product, $form) as $code => $field) {
            $values[$code] = [
                $this->tokens->fingerprint($field['value']),
                $field['inherit']['checked'] ?? null,
                (string) $field['label'],
            ];
        }
        return $this->tokens->issue([
            'context' => $this->context($product),
            'structure' => $form['structuralRevision'],
            'fields' => $values,
        ]);
    }

    public function read(Product $product, string $token): ?array
    {
        $revision = $this->tokens->read($token);
        return ($revision['context'] ?? null) === $this->context($product) && is_array($revision['fields'] ?? null)
            && is_string($revision['structure'] ?? null) ? $revision : null;
    }

    public function merge(Product $product, array $form, array $revision, array &$post): array
    {
        $conflicts = [];
        foreach ($this->fields($product, $form) as $code => $field) {
            if (!isset($revision['fields'][$code])) {
                continue;
            }
            [$original, $inherited] = $revision['fields'][$code];
            $value = $field['value'];
            $current = $this->tokens->fingerprint($value);
            $inheritsNow = $field['inherit']['checked'] ?? null;
            if ($original === $current && $inherited === $inheritsNow) {
                continue;
            }
            $posted = array_key_exists($code, $post['product']);
            $flag = $post['use_default'][$code] ?? null;
            if (!$posted && $flag === null) {
                continue;
            }
            $submitted = $posted ? $this->tokens->fingerprint($post['product'][$code]) : $original;
            $inheritsDraft = $flag === null ? $inherited : $flag === '1';
            if (($submitted !== $original || $inheritsDraft !== $inherited)
                && ($submitted !== $current || $inheritsDraft !== $inheritsNow)
            ) {
                $conflicts[] = (string) $field['label'];
                continue;
            }
            if ($inherited !== null && (isset($field['inherit']['defaultValue']) || !$inheritsNow)) {
                unset($post['product'][$code], $post['use_default'][$code]);
            } else {
                $post['product'][$code] = $value ?? '';
                if ($inheritsNow) {
                    $post['use_default'][$code] = '1';
                }
            }
        }
        return $conflicts;
    }

    public function reviewData(int $id, int $store, array $post, ?array $revision, bool $exists): array
    {
        $assignments = array_intersect_key((array) ($post['product'] ?? []), array_flip([
            'category_ids', 'website_ids', 'quantity_and_stock_status', 'stock_data', 'options', 'tier_price', 'media_gallery',
        ]));
        $assignments += array_intersect_key($post, array_flip([
            'links', 'sources', 'bundle_options', 'downloadable', 'configurable_attributes_data', 'associated_product_ids',
        ]));
        return [
            'product_exists' => $exists,
            'edit_params' => ['id' => $id, 'store' => $store],
            'edited' => $this->editedValues($post, $revision),
            'assignments' => $assignments,
        ];
    }

    private function editedValues(array $post, ?array $revision): array
    {
        $edited = [];
        $known = $revision['fields'] ?? array_fill_keys(['name', 'sku', 'price', 'description', 'short_description', 'url_key'], []);
        foreach ($known as $code => $baseline) {
            $value = $post['product'][$code] ?? null;
            $inherit = $post['use_default'][$code] ?? null;
            if (($value === null && $inherit === null) || (!is_scalar($value) && !is_array($value))) {
                continue;
            }
            if ($baseline && $baseline[0] === $this->tokens->fingerprint($value)
                && ($inherit === null || ($inherit === '1') === $baseline[1])
            ) {
                continue;
            }
            $edited[] = [
                'label' => $baseline[2] ?? ucfirst(str_replace('_', ' ', $code)),
                'value' => $inherit === '1' ? (string) __('Use Default Value')
                    : (is_array($value) ? implode(', ', array_filter($value, 'is_scalar')) : (string) $value),
            ];
        }
        return $edited;
    }

    private function fields(Product $product, array $form): array
    {
        $attributes = $product->getAttributes();
        $fields = [];
        foreach ($form['groups'] as $group) {
            foreach ($group['fields'] as $field) {
                if (preg_match('/\Aproduct\[([a-z0-9_]+)\](?:\[\])?\z/', $field['name'], $match)
                    && isset($attributes[$match[1]]) && (empty($field['disabled']) || isset($field['inherit']))
                    && (is_scalar($field['value']) || $field['value'] === null || $field['type'] === 'multiselect')
                ) {
                    if ($field['type'] === 'checkbox') {
                        $field['value'] = (string) $field['value'] === (string) $field['valueMap']['true']
                            ? $field['valueMap']['true'] : $field['valueMap']['false'];
                    }
                    if ($field['type'] === 'multiselect' && !is_array($field['value'])) {
                        $field['value'] = $field['value'] === '' || $field['value'] === null
                            ? [] : explode(',', (string) $field['value']);
                    }
                    $fields[$match[1]] = $field;
                }
            }
        }
        return $fields;
    }

    private function context(Product $product): array
    {
        return [(int) $product->getId(), (int) $product->getStoreId(), $this->formKey->getFormKey()];
    }
}
