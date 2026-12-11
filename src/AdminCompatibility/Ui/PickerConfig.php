<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Hyva\AdminShell\Ui\ControlClasses as Classes;

class PickerConfig
{
    // phpcs:ignore Magento2.Functions.StaticFunction -- Preserve the helper API used by compatibility templates and adapters.
    public static function labels(): array
    {
        return [
            'search' => (string) __('Search options'),
            'empty' => (string) __('No matching options.'),
            'close' => (string) __('Close'),
            'done' => (string) __('Done'),
            'choose' => (string) __('Choose an option'),
            'none' => (string) __('None selected'),
            'makeDefault' => (string) __('Make default'),
            'isDefault' => (string) __('Default: shown first'),
            'count' => (string) __('%1 of %2'),
        ];
    }

    // phpcs:ignore Magento2.Functions.StaticFunction -- Preserve the helper API used by compatibility templates and adapters.
    public static function classes(): array
    {
        return [
            'quiet' => Classes::QUIET_BUTTON,
            'icon' => Classes::button('small', 'quiet', true),
            'primary' => Classes::PRIMARY_BUTTON,
            'input' => Classes::INPUT,
            'inline' => Classes::INLINE_INPUT,
            'help' => Classes::HELP,
            'error' => Classes::HELP_ERROR,
            'switch' => Classes::SWITCH,
        ];
    }

    // phpcs:ignore Magento2.Functions.StaticFunction -- Preserve the helper API used by compatibility templates and adapters.
    public static function optionGroups(array $options, string $parent = '', bool $disabled = false): array
    {
        $groups = [];
        foreach ($options as $key => $option) {
            if (!is_array($option)) {
                $option = ['value' => $key, 'label' => $option];
            }
            $option['disabled'] = $disabled || !empty($option['disabled']) || !empty($option['attributes']['disabled']);
            if (is_array($option['value'] ?? null)) {
                $label = trim((string) ($option['label'] ?? ''));
                $heading = $parent === '' ? $label : $parent . ' › ' . $label;
                foreach (self::optionGroups($option['value'], $heading, $option['disabled']) as $group => $children) {
                    $groups[$group] = [...($groups[$group] ?? []), ...$children];
                }
            } else {
                $groups[$parent][] = $option;
            }
        }

        return $groups;
    }
}
