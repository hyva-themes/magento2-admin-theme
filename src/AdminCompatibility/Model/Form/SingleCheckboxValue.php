<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

/**
 * Mirrors how Magento_Ui/js/form/element/single-checkbox treats a value with a valueMap.
 *
 * The component checks the box only for the mapped true value; any other stored value (for example "0.0000" or
 * "1.0000" written through a decimal representation) shows unchecked and stays the field's value, so an untouched
 * save posts it back unchanged. Only toggling the box replaces it with a mapped value.
 */
class SingleCheckboxValue
{
    /**
     * The value the component starts from when the data provider has none (single-checkbox initConfig).
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Stateless checkbox value calculation.
    public static function fallback(array $config): mixed
    {
        if (isset($config['value'])) {
            return $config['value'];
        }
        $default = $config['default'] ?? '';

        return $default !== '' && $default !== null ? $default : ($config['valueMap']['false'] ?? '');
    }

    /**
     * @return array{checked: bool, value: string, pristine: ?string}|null
     *         pristine is the stored value an untouched box must post when it matches neither mapped value
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Stateless checkbox value mapping.
    public static function resolve(array $map, mixed $value): ?array
    {
        if (!isset($map['true'], $map['false']) || !is_scalar($map['true']) || !is_scalar($map['false'])
            || (string) $map['true'] === (string) $map['false'] || ($value !== null && !is_scalar($value))
        ) {
            return null;
        }
        $value = (string) $value;
        $mapped = in_array($value, [(string) $map['true'], (string) $map['false']], true);

        return [
            'checked' => $value === (string) $map['true'],
            'value' => $value,
            'pristine' => $mapped ? null : $value,
        ];
    }

    /**
     * Whether a stored boolean is a representation of false, as Magento's Boolean source and int columns read it.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared boolean value check for customer forms.
    public static function isFalse(mixed $value): bool
    {
        return $value === null || $value === false || $value === ''
            || (is_numeric($value) && (float) $value === 0.0);
    }
}
