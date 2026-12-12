<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Ui\PickerConfig;

/**
 * Mirrors the value Magento_Ui/js/form/element/select starts from (getInitialValue).
 *
 * A select without a caption shows its first option when the record has no value, and the form posts that option.
 * The caption is the `caption` setting, or an option whose value is null or the `captionValue` ('' by default), which
 * the select lifts out of its list. With a caption the select stays empty. A multiselect has no such fallback.
 */
class SelectInitialValue
{
    /**
     * The select's value: the given one, or the first option when it is empty and the select has no caption.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Stateless value calculation shared by the form builders.
    public static function resolve(mixed $value, array $config, array $options): mixed
    {
        if (($value !== null && !is_scalar($value)) || (string) $value !== '' || self::hasCaption($config, $options)) {
            return $value;
        }

        return self::firstOption($options) ?? $value;
    }

    /**
     * Whether the select has a caption: its own setting, or an option the select reads as one.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Stateless option check shared by the form builders.
    public static function hasCaption(array $config, array $options): bool
    {
        if (!empty($config['caption'])) {
            return true;
        }
        $captionValue = is_scalar($config['captionValue'] ?? null) ? (string) $config['captionValue'] : '';
        foreach (PickerConfig::optionGroups($options) as $group) {
            foreach ($group as $option) {
                $optionValue = $option['value'] ?? null;
                if ($optionValue === null || (is_scalar($optionValue) && (string) $optionValue === $captionValue)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The value of the first option, nested groups included, as the select's findFirst() reads it.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Stateless option lookup shared by the form builders.
    public static function firstOption(array $options): ?string
    {
        foreach (PickerConfig::optionGroups($options) as $group) {
            foreach ($group as $option) {
                return is_scalar($option['value'] ?? null) ? (string) $option['value'] : null;
            }
        }

        return null;
    }
}
