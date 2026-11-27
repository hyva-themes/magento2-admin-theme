<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Hyva\AdminCompatibility\Ui\PickerConfig;

class CreateScope
{
    public function prepare(array $configs): ?array
    {
        $website = $configs['website_id'] ?? [];
        $store = $configs['sendemail_store_id'] ?? [];
        $group = $configs['group_id'] ?? [];
        if (($website['component'] ?? '') !== 'Magento_Customer/js/form/element/website'
            || ($website['imports'] ?? []) !== ['customerId' => '${ $.provider }:data.customer.entity_id']
            || ($store['imports'] ?? []) !== ['value' => '${ $.provider }:data.customer.store_id']
            || ($store['filterBy']['field'] ?? '') !== 'website_id'
            || ($store['filterBy']['target'] ?? '') !== '${ $.provider }:${ $.parentScope }.website_id'
        ) {
            return null;
        }

        $groups = $this->enabledValues(PickerConfig::optionGroups($group['options'] ?? []));
        $storeGroups = PickerConfig::optionGroups($store['options'] ?? []);
        $websites = [];
        foreach (PickerConfig::optionGroups($website['options'] ?? []) as $options) {
            foreach ($options as $option) {
                if ($option['disabled']) {
                    continue;
                }
                $id = (string) ($option['value'] ?? '');
                $groupId = (string) ($option['group_id'] ?? '');
                $storeId = (string) ($option['default_store_view_id'] ?? '');
                $optionsByGroup = $this->storeOptions($storeGroups, $id);
                $storeValues = $this->enabledValues($optionsByGroup);
                $storeId = $storeId !== '' ? $storeId : ($storeValues[0] ?? '');
                if (!ctype_digit($id) || (int) $id < 1
                    || !in_array($groupId, $groups, true) || !in_array($storeId, $storeValues, true)
                ) {
                    return null;
                }
                $websites[$id] = [
                    'group' => $groupId,
                    'store' => $storeId,
                    'firstStore' => $storeValues[0],
                    'options' => $this->groupedOptions($optionsByGroup),
                ];
            }
        }
        return $websites ?: null;
    }

    private function enabledValues(array $groups): array
    {
        $values = [];
        foreach ($groups as $options) {
            foreach ($options as $option) {
                if (empty($option['disabled']) && isset($option['value']) && is_scalar($option['value'])) {
                    $values[] = (string) $option['value'];
                }
            }
        }
        return $values;
    }

    private function storeOptions(array $groups, string $website): array
    {
        $matching = [];
        foreach ($groups as $label => $options) {
            foreach ($options as $option) {
                if ((string) ($option['website_id'] ?? '') === $website && !empty($option['value'])) {
                    $matching[trim($label)][] = [
                        'value' => (string) $option['value'],
                        'label' => (string) $option['label'],
                        'disabled' => $option['disabled'],
                    ];
                }
            }
        }
        return $matching;
    }

    private function groupedOptions(array $groups): array
    {
        $result = [];
        foreach ($groups as $label => $options) {
            if ($label === '') {
                array_push($result, ...$options);
            } else {
                $result[] = ['label' => $label, 'value' => $options];
            }
        }
        return $result;
    }
}
