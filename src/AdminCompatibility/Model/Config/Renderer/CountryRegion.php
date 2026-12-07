<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory;
use Magento\Framework\Data\Form\Element\AbstractElement;

class CountryRegion implements FieldRendererInterface
{
    public function __construct(private readonly CollectionFactory $regions)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if ($field['type'] !== 'text') {
            return null;
        }

        $prefix = substr($field['id'], 0, -strlen('region_id'));
        $countryId = $prefix . 'country_id';
        $country = $form->getForm()->getElement($countryId);
        if (!$country) {
            return $field;
        }

        $regions = [];
        foreach ($this->regions->create()->toOptionArray() as $region) {
            if (!empty($region['country_id'])) {
                $regions[$region['country_id']][] = [
                    'value' => (string) $region['value'],
                    'label' => (string) $region['label'],
                ];
            }
        }

        $emptyLabel = (string) __('Please select a region, state or province.');
        $requiredWhenListed = empty($element->getFieldConfig()['hyva_admin_optional_region']);
        $field['widget'] = [
            'kind' => 'region',
            'requiredWhenListed' => $requiredWhenListed,
            'countryId' => $countryId,
            'postcodeId' => $prefix . 'postcode',
            'regions' => $regions,
            'emptyLabel' => $emptyLabel,
            'validation' => $field['validation'],
            'required' => $field['required'],
        ];
        $options = $regions[(string) $country->getValue()] ?? [];
        if ($options) {
            $options = [['value' => '', 'label' => $emptyLabel], ...$options];
            $field['type'] = 'select';
            $field['options'] = $options;
            if ($requiredWhenListed) {
                $field['required'] = true;
                $field['validation'] = array_values(array_unique([...$field['validation'], 'required-entry']));
            }
            $field['value'] = $this->getSelectedValue((string) $field['value'], $options);
        }

        return $field;
    }

    private function getSelectedValue(string $value, array $options): string
    {
        foreach ($options as $option) {
            if ($value === $option['value'] || $value === $option['label']) {
                return $option['value'];
            }
        }

        return '';
    }
}
