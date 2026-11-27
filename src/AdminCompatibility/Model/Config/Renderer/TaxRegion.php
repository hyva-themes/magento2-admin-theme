<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Directory\Helper\Data as Directory;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Tax\Block\Adminhtml\Frontend\Region\Updater;

class TaxRegion implements FieldRendererInterface
{
    public function __construct(private readonly Directory $directory)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $countryId = 'tax_defaults_country';
        $country = $form->getForm()->getElement($countryId);
        if (!$element->getRenderer() instanceof Updater || $field['type'] !== 'select' || !$country) {
            return null;
        }

        $data = $this->directory->getRegionData();
        $config = $data['config'];
        unset($data['config']);
        $regions = [];
        foreach ($data as $code => $countryRegions) {
            uasort($countryRegions, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
            foreach ($countryRegions as $id => $region) {
                $regions[$code][] = ['value' => (string) $id, 'label' => $region['name']];
            }
        }

        $options = $regions[(string) $country->getValue()] ?? [];
        $wildcard = ['value' => '0', 'label' => '*'];
        $field['options'] = [$wildcard, ...$options];
        if (!in_array((string) $field['value'], array_column($options, 'value'), true)) {
            $field['value'] = $wildcard['value'];
        }

        $field['widget'] = [
            'kind' => 'taxRegion',
            'countryId' => $countryId,
            'wildcard' => $wildcard,
            'regions' => $regions,
            'requiredCountries' => $config['regions_required'],
            'showAll' => (bool) $config['show_all_regions'],
        ];
        return $field;
    }
}
