<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\RuleForm;

use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Framework\Phrase;

class ConditionOptions
{
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Cart and catalog rule translators share this condition-path check.
    public static function supportsPaths(array $nodes, string $rootType, array $groupTypes, int $maxDepth): bool
    {
        if (($nodes[1]['type'] ?? null) !== $rootType) {
            return false;
        }
        foreach ($nodes as $id => $node) {
            $id = (string) $id;
            if (!is_array($node) || !preg_match('/\A1(?:--[1-9][0-9]*){0,' . $maxDepth . '}\z/D', $id)) {
                return false;
            }
            if ($id !== '1') {
                $parent = substr($id, 0, strrpos($id, '--'));
                if (!in_array($nodes[$parent]['type'] ?? null, $groupTypes, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Cart and catalog rule translators share this option conversion.
    public static function categoryOptions(array $categories, string $parent = ''): array
    {
        $options = [];
        foreach ($categories as $category) {
            $name = (string) ($category['label'] ?? '');
            $id = (string) ($category['value'] ?? '');
            if ($name === '' || $id === '') {
                continue;
            }
            $label = $parent === '' ? $name : $parent . ' › ' . $name;
            $options[] = ['value' => $id, 'label' => $label];
            foreach (self::categoryOptions($category['optgroup'] ?? [], $label) as $child) {
                $options[] = $child;
            }
        }
        return $options;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- The rule translators use this conversion independently of rule models.
    public static function normaliseOptions(array $options): array
    {
        $normalised = [];
        foreach (PickerConfig::optionGroups($options) as $group => $entries) {
            foreach ($entries as $option) {
                if (!self::isOption($option) || !empty($option['disabled'])) {
                    continue;
                }
                $label = (string) $option['label'];
                $normalised[] = [
                    'value' => (string) $option['value'],
                    'label' => $group === '' ? $label : $group . ' › ' . $label,
                ];
            }
        }
        return $normalised;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- The rule translators share this option-shape check.
    public static function isOption(array $option): bool
    {
        return is_scalar($option['value'] ?? null)
            && (is_scalar($option['label'] ?? null) || ($option['label'] ?? null) instanceof Phrase);
    }
}
