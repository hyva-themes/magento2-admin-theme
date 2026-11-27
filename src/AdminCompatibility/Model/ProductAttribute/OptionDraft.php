<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\ProductAttribute;

final class OptionDraft
{
    public static function mode(array $data): ?string
    {
        return match ($data['frontend_input'] ?? null) {
            'select', 'multiselect' => 'select',
            'swatch_text' => 'swatch_text',
            'swatch_visual' => 'swatch_visual',
            default => null,
        };
    }

    public static function restore(array $field, array $data, array $stock): ?array
    {
        if ($field['readOnly']) {
            return isset($data['serialized_options']) ? null : $field;
        }
        if (!isset($data['serialized_options'])) {
            return null;
        }

        $field['multiple'] = $data['frontend_input'] === 'multiselect';
        $suffix = substr($field['mode'], 7);
        $options = $stock['option' . $suffix] ?? [];
        $swatches = $suffix !== '' ? ($stock['swatch' . $suffix]['value'] ?? []) : [];
        $defaults = $stock['default' . $suffix] ?? [];
        $deletions = $options['delete'] ?? [];
        $saved = array_column($field['rows'], null, 'key');
        $resetDefault = $data['reset_is-default_option'] ?? '';
        if (!is_array($options) || !is_array($swatches) || !is_array($deletions) || !is_array($defaults)
            || array_diff_key($saved, $deletions) || !in_array($resetDefault, ['', '1'], true)
            || (!$field['multiple'] && count($defaults) > 1)
            || array_filter($defaults, static fn ($value): bool => !is_string($value) || ($deletions[$value] ?? null) !== '')
        ) {
            return null;
        }

        $field['rows'] = [];
        $field['removedRows'] = [];
        $field['resetDefault'] = $resetDefault === '1';
        foreach ($deletions as $key => $deleted) {
            $key = (string) $key;
            $base = $saved[$key] ?? null;
            if (!in_array($deleted, ['', '1'], true)
                || ($base === null && ($deleted !== '' || !preg_match('/\Aoption_[1-9]\d{0,9}\z/', $key)))
                || ($field['defaultOnly'] && ($base === null || $deleted !== ''))
            ) {
                return null;
            }

            $row = $field['defaultOnly'] ? $base : self::row($key, $field, $options, $swatches);
            if ($row === null) {
                return null;
            }
            $row['selected'] = in_array($key, $defaults, true);
            $field[$deleted === '1' ? 'removedRows' : 'rows'][] = $row;
        }
        return $field;
    }

    private static function row(string $key, array $field, array $options, array $swatches): ?array
    {
        $order = $options['order'][$key] ?? null;
        $values = $options['value'][$key] ?? null;
        if (!is_string($order) || !ctype_digit($order) || !self::storeValues($values, $field['stores'])) {
            return null;
        }
        $row = ['key' => $key, 'order' => (int) $order, 'values' => $values];
        if ($field['mode'] === 'swatch_text') {
            $labels = $swatches[$key] ?? null;
            if (!self::storeValues($labels, $field['stores'])) {
                return null;
            }
            $row['swatches'] = $labels;
        }
        if ($field['mode'] === 'swatch_visual') {
            $visual = $swatches[$key] ?? null;
            if (!is_string($visual) || ($visual !== '' && !preg_match(
                '~\A(?:\#[a-f0-9]{3}(?:[a-f0-9]{3})?|(?:/(?!\.{1,2}/)[\w.-]+)+\.(?:jpe?g|gif|png|webp|avif))\z~i',
                $visual
            ))) {
                return null;
            }
            $row['visual'] = $visual;
        }
        return $row;
    }

    private static function storeValues(mixed $values, array $stores): bool
    {
        return is_array($values) && !array_diff_key($values, $stores) && !array_diff_key($stores, $values)
            && !array_filter($values, static fn ($value): bool => !is_string($value));
    }
}
