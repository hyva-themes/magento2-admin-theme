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

class FieldTranslator
{
    private const ELEMENTS = [
        'input' => 'abstract',
        'textarea' => 'textarea',
        'select' => 'select',
        'multiselect' => 'multiselect',
        'checkbox' => 'single-checkbox',
        'date' => 'date',
    ];
    private const VALIDATION = [
        'required-entry',
        'validate-date',
        'validate-digits',
        'validate-number',
        'validate-number-range',
        'validate-zero-or-greater',
        'max_text_length',
    ];

    public function translate(array $config, string $name, mixed $inputValue, string $prefix): ?array
    {
        $element = $config['formElement'] ?? '';
        $validation = $config['validation'] ?? [];
        $label = $config['label'] ?? '';
        $notice = $config['notice'] ?? '';
        if (!isset(self::ELEMENTS[$element]) || ($config['component'] ?? '') !== 'Magento_Ui/js/form/element/' . self::ELEMENTS[$element]
            || !$this->isText($label) || !$this->isText($notice) || !is_array($validation)
            || array_diff(array_keys(array_filter($validation)), self::VALIDATION)
            || (isset($validation['validate-number-range']) && $name !== 'discount_amount')
        ) {
            return null;
        }

        $value = $inputValue ?? $config['default'] ?? $config['value'] ?? '';
        $options = [];
        $values = [];
        $valueMap = $config['valueMap'] ?? [];
        if (in_array($element, ['select', 'multiselect'], true)) {
            $options = (array) ($config['options'] ?? []);
            if ($element === 'select' && !empty($config['caption']) && !in_array('', array_column($options, 'value'), true)) {
                array_unshift($options, ['value' => '', 'label' => (string) $config['caption']]);
            }
            $values = $this->optionValues($options);
            if ($values === []) {
                return null;
            }
            if ($element === 'multiselect') {
                $value = is_array($value) ? $value : ($value === '' ? [] : explode(',', (string) $value));
                if ($this->hasUnknownOptions($value, $values)) {
                    return null;
                }
            } elseif (!is_scalar($value) || ($value !== '' && !in_array((string) $value, $values, true))) {
                return null;
            } elseif ($value === '') {
                $value = $values[0];
            }
        } elseif (!is_scalar($value)) {
            return null;
        } elseif ($element === 'checkbox') {
            if (!isset($valueMap['true'], $valueMap['false']) || !is_scalar($valueMap['true']) || !is_scalar($valueMap['false'])) {
                return null;
            }
            $value = $value === '' ? $valueMap['false'] : $value;
        } elseif ($element === 'date') {
            if (!in_array($name, ['from_date', 'to_date'], true) || !empty($config['options']['showsTime'])
                || ($value !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}(?: 00:00:00)?$/D', (string) $value))
            ) {
                return null;
            }
            $value = substr((string) $value, 0, 10);
        }

        if ($name === 'discount_amount') {
            $validation += ['validate-number' => true, 'validate-zero-or-greater' => true];
        }
        if (($config['visible'] ?? true) === false) {
            if ($element === 'multiselect') {
                return null;
            }
            $element = 'hidden';
        }
        return [
            'type' => $element,
            'id' => $prefix . strtr($name, ['[' => '-', ']' => '']),
            'name' => $name,
            'scope' => $name,
            'scopeLabel' => '',
            'label' => (string) $label,
            'notice' => (string) $notice,
            'validation' => $validation,
            'value' => $value,
            'options' => $options,
            'optionValues' => $values,
            'valueMap' => $valueMap,
            'required' => $element !== 'checkbox' && !empty($validation['required-entry']),
            'disabled' => !empty($config['disabled']),
            'omitUntouched' => false,
            'omitEmptySentinel' => true,
        ];
    }

    private function optionValues(array $options): array
    {
        $values = [];
        foreach (PickerConfig::optionGroups($options) as $group) {
            foreach ($group as $option) {
                if (!isset($option['value'], $option['label']) || !is_scalar($option['value']) || !$this->isText($option['label'])) {
                    return [];
                }
                if (empty($option['disabled'])) {
                    $values[] = (string) $option['value'];
                }
            }
        }
        return $values;
    }

    private function hasUnknownOptions(array $selected, array $options): bool
    {
        foreach ($selected as $value) {
            if (!is_scalar($value) || !in_array((string) $value, $options, true)) {
                return true;
            }
        }
        return false;
    }

    private function isText(mixed $value): bool
    {
        return is_string($value) || $value instanceof Phrase;
    }
}
