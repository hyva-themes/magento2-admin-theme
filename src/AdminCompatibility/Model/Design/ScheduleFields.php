<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Design;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\Date;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

class ScheduleFields
{
    public function __construct(
        private readonly LegacyFields $fields,
        private readonly ResolverInterface $locale,
        private readonly TimezoneInterface $timezone
    ) {
    }

    public function translate(Form $form, array $draft = []): ?array
    {
        $store = $form->getElement('store_id');
        if ($store?->getType() === 'hidden' && isset($draft['store_id'])
            && (string) $store->getValue() !== $draft['store_id']
        ) {
            $draft = [];
        }
        foreach (['date_from', 'date_to'] as $name) {
            $date = $form->getElement($name);
            if ($date instanceof Date && isset($draft[$name]) && !$date->getDisabled() && !$date->getReadonly()) {
                $date->setValue($draft[$name]);
            }
        }
        $data = $this->fields->translate($form);
        if ($data === null) {
            return null;
        }

        $dates = [];
        foreach ($form->getElements() as $group) {
            foreach ($group instanceof Fieldset ? $group->getElements() : [] as $element) {
                if (!$element instanceof Date) {
                    continue;
                }
                $date = $this->date($element);
                if ($date === null) {
                    return null;
                }
                $dates[$element->getName()] = $date;
            }
        }
        if (!isset($dates['design[date_from]'], $dates['design[date_to]'])) {
            return null;
        }

        foreach ($data['groups'] as $groupIndex => $group) {
            foreach ($group['fields'] as $index => $field) {
                $name = $field['name'] ?? '';
                if (isset($dates[$name])) {
                    $field = array_replace($field, $dates[$name]);
                } elseif ($field['type'] === 'select') {
                    if ($name === 'design[store_id]') {
                        $field['options'] = $this->storeOptions($field['options']);
                    }
                    $pending = match ($name) {
                        'design[store_id]' => $draft['store_id'] ?? null,
                        'design[design]' => $draft['design'] ?? null,
                        default => null,
                    };
                    if ($pending !== null && !$field['disabled']) {
                        $field = $this->selectValue($field, $pending);
                    }
                }
                $data['groups'][$groupIndex]['fields'][$index] = $field;
            }
        }

        return $data;
    }

    private function selectValue(array $field, string $value): array
    {
        foreach (PickerConfig::optionGroups($field['options']) as $options) {
            foreach ($options as $option) {
                if (empty($option['disabled']) && (string) $option['value'] === $value) {
                    $field['value'] = $value;
                    return $field;
                }
            }
        }

        if (!in_array('', array_column($field['options'], 'value'), true)) {
            array_unshift($field['options'], ['value' => '', 'label' => __('Choose an available option')]);
        }
        $field['value'] = '';
        $field['notice'] = trim($field['notice'] . ' ' . __('The previous selection is no longer available.'));

        return $field;
    }

    private function date(Date $element): ?array
    {
        $locale = $this->locale->getLocale();
        $pattern = $element->getDateFormat();
        if ($pattern !== $this->timezone->getDateFormatWithLongYear()
            || !preg_match('/\A(?:y{1,4}|M{1,2}|d{1,2}|[\s.\/\-\p{Cf}])+\z/u', (string) $pattern)
            || !preg_match('/\A[a-z]{2,3}(?:_[A-Za-z0-9]{2,8})*\z/', $locale)
            || $element->getTimeFormat() || $element->getMinDate() || $element->getMaxDate()
        ) {
            return null;
        }

        return [
            'type' => 'date',
            'value' => $element->getValueInstance()?->format('Y-m-d') ?? '',
            'localizedDate' => [
                'locale' => str_replace('_', '-', $locale),
                'pattern' => $pattern,
                'saved' => $element->getValue(),
            ],
        ];
    }

    private function storeOptions(array $options): array
    {
        $website = '';
        $groups = [];
        foreach ($options as $option) {
            if ($option['value'] === []) {
                $website = (string) $option['label'];
                continue;
            }
            if ($website !== '' && is_array($option['value'])) {
                $group = preg_replace('/\A[\s\p{Zs}]+/u', '', (string) $option['label']);
                $option['label'] = $website . ' › ' . $group;
            }
            $groups[] = $option;
        }

        return $groups;
    }
}
