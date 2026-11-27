<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Directory\Helper\Data as Directory;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\Checkbox;
use Magento\Framework\Data\Form\Element\Select;
use Magento\Tax\Block\Adminhtml\Rate\Form as RateForm;
use Magento\Tax\Block\Adminhtml\Rate\Title\Fieldset;
use Magento\Tax\Block\Adminhtml\Rate\TitleFactory;

class TaxRateFields
{
    public function __construct(
        private readonly LegacyFields $fields,
        private readonly TitleFactory $titles,
        private readonly Directory $directory
    ) {
    }

    public function prepare(RateForm $block, string $template, ?int $id = null, array $draft = []): ?array
    {
        if (!in_array($block::class, [RateForm::class, RateForm::class . '\\Interceptor'], true)
            || $block->getTemplate() !== $template || $block->getLayout()->getChildNames($block->getNameInLayout())
        ) {
            return null;
        }

        $block->setTemplate('')->toHtml();
        $form = $block->getForm();
        if (!$form instanceof Form || $form->getMethod() !== 'post'
            || ($id !== null && (int) $form->getElement('tax_calculation_rate_id')?->getValue() !== $id)
            || $form->getAction() !== $block->getUrl('tax/rate/save')
            || $block->getChildBlock('form_after')?->getTemplate() !== 'Magento_Tax::rate/js.phtml'
            || count($block->getLayout()->getChildNames($block->getNameInLayout())) !== 1
        ) {
            return null;
        }

        $data = $this->translate($form, $draft);

        return $data !== null ? $data + ['action' => $form->getAction()] : null;
    }

    public function translate(Form $form, array $draft = []): ?array
    {
        $country = $form->getElement('tax_country_id');
        $region = $form->getElement('tax_region_id');
        $range = $form->getElement('zip_is_range');
        if (!$country instanceof Select || !$region instanceof Select || !$range instanceof Checkbox
            || $range->getClass() !== 'zip-is-range-checkbox'
            || !$form->getElement('tax_postcode') || !$form->getElement('zip_from') || !$form->getElement('zip_to')
        ) {
            return null;
        }
        if (!$this->normaliseOptions($country, ['is_default', 'is_region_required', 'is_region_visible', 'is_zipcode_optional'])
            || !$this->normaliseOptions($region, ['title', 'country_id'])
        ) {
            return null;
        }
        $this->restoreValues($form, $draft);
        if ($draft && !in_array(
            (string) $region->getValue(),
            array_map('strval', array_column($region->getValues(), 'value')),
            true
        )) {
            $region->setValue('');
        }

        $activeRange = (bool) $range->getValue();
        $range->setChecked($activeRange)->setValue('1')->setClass('');
        $form->getElement('tax_postcode')->setRequired(true);

        foreach ($form->getElements() as $element) {
            if (!$element instanceof Fieldset) {
                continue;
            }
            if (!in_array($element::class, [Fieldset::class, Fieldset::class . '\\Interceptor'], true)) {
                return null;
            }
            $this->addTitles($element, $draft['title'] ?? []);
        }

        $regions = $this->directory->getRegionData();
        unset($regions['config']);
        $countryId = (string) ($country->getValue() ?: $country->getValues()[0]['value']);
        if ((string) $region->getValue() === '0') {
            $region->setValue('');
        }
        if (count($region->getValues()) <= 1) {
            $region->setDisabled(true);
        }
        $data = $this->fields->translate($form);
        if ($data === null) {
            return null;
        }

        foreach ($data['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $inactive = match ($field['name']) {
                    'tax_postcode' => $activeRange,
                    'zip_from', 'zip_to' => !$activeRange,
                    default => false,
                };
                if ($inactive) {
                    $field['hidden'] = true;
                    $field['disabled'] = true;
                }
            }
            unset($field);
        }
        unset($group);

        // The prepared region list describes the current country even when it is outside the directory updater's scope.
        unset($regions[$countryId]);
        foreach ($region->getValues() as $option) {
            if ($option['value'] !== '') {
                $regions[$countryId][(string) $option['value']] = ['name' => (string) $option['label']];
            }
        }

        return $data + ['regions' => $regions];
    }

    private function restoreValues(Form $form, array $draft): void
    {
        foreach (['code', 'tax_postcode', 'zip_from', 'zip_to', 'rate', 'zip_is_range'] as $name) {
            if (!isset($draft[$name])) {
                continue;
            }
            $field = $form->getElement($name);
            $type = $name === 'zip_is_range' ? 'checkbox' : 'text';
            if ($field && $field->getType() === $type && !$field->getDisabled() && !$field->getReadonly()) {
                $field->setValue($draft[$name]);
            }
        }
    }

    private function normaliseOptions(Select $element, array $metadata): bool
    {
        $values = $element->getValues();
        if (!is_array($values) || !$values) {
            return false;
        }

        $metadata = array_flip($metadata);
        foreach ($values as &$option) {
            if (!is_array($option) || !is_scalar($option['value'] ?? null) || !isset($option['label'])) {
                return false;
            }
            $option = array_diff_key($option, $metadata);
        }
        unset($option);
        $element->setValues(array_values($values));

        return true;
    }

    private function addTitles(Fieldset $fieldset, array $draft): void
    {
        $block = $this->titles->create();
        $titles = $block->getTitles();
        $note = __('Leave empty to use the tax identifier.');
        foreach ($block->getStores() as $store) {
            $id = (int) $store->getId();
            $fieldset->addField('tax_rate_title_' . $id, 'text', [
                'name' => 'title[' . $id . ']',
                'label' => $store->getName(),
                'value' => $draft[$id] ?? $titles[$id] ?? '',
                'required' => $id === 0,
                'note' => $note,
            ]);
            $note = '';
        }
    }
}
