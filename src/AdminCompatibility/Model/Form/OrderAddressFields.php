<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Customer\Block\Adminhtml\Edit\Renderer\Region;
use Magento\Customer\Block\Adminhtml\Sales\Order\Address\Form\Renderer\Vat;
use Magento\Directory\Helper\Data as Directory;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Multiline;

class OrderAddressFields extends LegacyFields
{
    public function __construct(private readonly Directory $directory)
    {
    }

    public function translate(Form $form): ?array
    {
        $translated = parent::translate($form);
        if (!$translated || count($translated['groups']) !== 1 || $translated['hidden']) {
            return null;
        }
        $group = $translated['groups'][0];
        $fields = array_column($group['fields'], null, 'name');
        $prefix = $form->getHtmlNamePrefix();
        $name = static fn (string $field): string => $prefix ? $prefix . '[' . $field . ']' : $field;
        $country = $fields[$name('country_id')] ?? [];
        $region = $fields[$name('region')] ?? [];
        $regionId = $fields[$name('region_id')] ?? [];
        if (($country['type'] ?? '') !== 'select' || ($region['type'] ?? '') !== 'address_region'
            || ($regionId['type'] ?? '') !== 'hidden' || !$form->getElement('region_id')->getNoDisplay()
            || $country['disabled'] || $region['disabled'] || $regionId['disabled']
        ) {
            return null;
        }
        $group['label'] = __('Order Address Information');
        unset($fields[$name('region_id')]);
        $fields[$name('region')] = $this->region($country, $region, $regionId);
        $group['fields'] = array_values($fields);

        return ['groups' => [$group], 'hidden' => []];
    }

    public function field(AbstractElement $element): ?array
    {
        $renderer = $element->getRenderer();
        if ($element->getId() === 'vat_id' && $renderer instanceof Vat
            && in_array($renderer::class, [Vat::class, Vat::class . '\\Interceptor'], true)
            && $renderer->getTemplate() === 'Magento_Customer::sales/order/create/address/form/renderer/vat.phtml'
        ) {
            $copy = clone $element;
            $field = parent::field($copy->setRenderer(Form::getFieldsetElementRenderer()));
            return $field && $field['type'] === 'text' ? $field + ['validateVat' => !$field['disabled']] : null;
        }
        if ($element->getId() === 'region') {
            if (!$renderer || !in_array($renderer::class, [Region::class, Region::class . '\\Interceptor'], true)) {
                return null;
            }
            $copy = clone $element;
            $field = parent::field($copy->setRenderer(Form::getFieldsetElementRenderer()));
            return $field && $field['type'] === 'text' ? ['type' => 'address_region'] + $field : null;
        }
        if ($element->getId() === 'country_id' && is_array($element->getValues())) {
            $metadata = array_flip(['is_default', 'is_region_visible', 'is_region_required', 'is_zipcode_optional']);
            $copy = clone $element;
            $copy->setValues(array_map(static fn ($option) => is_array($option)
                ? array_diff_key($option, $metadata) : $option, $element->getValues()));
            return parent::field($copy);
        }
        if (!$element instanceof Multiline) {
            return parent::field($element);
        }
        if ($element::class !== Multiline::class || (int) $element->getLineCount() < 1) {
            return null;
        }
        $value = $element->getValue();
        $lines = is_array($value) ? array_values($value) : explode("\n", (string) $value);
        if (count($lines) !== count(array_filter($lines, 'is_scalar'))) {
            return null;
        }
        $copy = clone $element;
        $field = parent::field($copy->setValue(''));

        return $field ? [
            'type' => 'address_multiline',
            'lines' => array_slice(array_pad($lines, (int) $element->getLineCount(), ''), 0, (int) $element->getLineCount()),
        ] + $field : null;
    }

    public function region(array $country, array $field, array $regionId): array
    {
        $data = $this->directory->getRegionData();
        $regions = [];
        foreach ($country['options'] as $group) {
            $options = is_array($group['value']) ? $group['value'] : [$group];
            foreach ($options as $option) {
                $code = (string) $option['value'];
                $regions[$code] = $data[$code] ?? [];
            }
        }
        foreach ($regions as &$rows) {
            uasort($rows, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
            $rows = array_map(static fn ($id, array $row): array => [
                'value' => (string) $id, 'label' => $row['name'], 'code' => $row['code'],
            ], array_keys($rows), $rows);
        }
        unset($rows);
        $regions = array_filter($regions);
        $options = $regions[$country['value']] ?? [];
        $selected = (string) $regionId['value'];
        if ($options && $selected === '') {
            foreach ($options as $option) {
                if (strcasecmp((string) $field['value'], $option['label']) === 0
                    || strcasecmp((string) $field['value'], (string) $option['code']) === 0
                ) {
                    $selected = $option['value'];
                    break;
                }
            }
        }

        $field['region'] = [
            'countryId' => $country['id'], 'regions' => $regions,
            'required' => $data['config']['regions_required'],
            'options' => $options, 'selected' => $selected, 'selectId' => $regionId['id'], 'selectName' => $regionId['name'],
            'requiredHere' => in_array($country['value'], $data['config']['regions_required'], true),
        ];

        return $field;
    }
}
