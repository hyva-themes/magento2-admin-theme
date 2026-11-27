<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\Checkbox;
use Magento\Framework\Data\Form\Element\Editablemultiselect;
use Magento\Tax\Api\TaxClassManagementInterface;
use Magento\Tax\Block\Adminhtml\Rule\Edit\Form as RuleForm;
use Magento\Tax\Model\Rate\Provider;

class TaxRuleFields
{
    private const CLASSES = [
        'tax_customer_class' => TaxClassManagementInterface::TYPE_CUSTOMER,
        'tax_product_class' => TaxClassManagementInterface::TYPE_PRODUCT,
    ];

    public function __construct(
        private readonly LegacyFields $fields,
        private readonly SearchCriteriaBuilderFactory $criteria,
        private readonly Provider $rates
    ) {
    }

    public function translate(Form $form, RuleForm $block, array $draft = []): ?array
    {
        $actions = [];
        foreach (self::CLASSES as $name => $type) {
            $control = $this->editable($form, $name, '');
            $expected = $block->getTaxClassSelectConfig($type);
            if (!$control || $control->getSelectConfig() != $expected || array_diff_key($expected, array_flip([
                'new_url', 'save_url', 'delete_url', 'delete_confirm_message', 'target_select_id',
                'add_button_caption', 'submit_data', 'entity_id_name', 'entity_value_name', 'is_entity_editable',
            ]))
                || $expected['save_url'] !== $block->getUrl('tax/tax/ajaxSave/')
                || $expected['new_url'] !== $expected['save_url']
                || $expected['delete_url'] !== $block->getUrl('tax/tax/ajaxDelete/')
                || $expected['submit_data']['class_type'] !== $type
                || $expected['entity_id_name'] !== 'class_id' || $expected['entity_value_name'] !== 'class_name'
            ) {
                return null;
            }
            $selected = $control->getValue();
            $control->setValue(is_array($selected) && isset($selected['value']) ? [$selected['value']] : $selected);
            $this->setNative($control);
            if ($expected['is_entity_editable'] && !$control->getDisabled()) {
                $actions[$name] = ['type' => $type, 'save' => $expected['save_url'], 'delete' => $expected['delete_url']];
            }
        }

        $rate = $this->editable($form, 'tax_rate', 'TaxRateEditableMultiselect');
        if (!$rate || $rate->getSelectConfig() !== $block->getTaxRatesSelectConfig(['tax_rate' => $rate->getValue()])
            || !$this->addSelectedRates($rate, $draft['tax_rate'] ?? [])
        ) {
            return null;
        }
        $this->setNative($rate);

        $subtotal = $form->getElement('calculate_subtotal');
        if (!$subtotal instanceof Checkbox || $subtotal->getOnclick() !== 'this.value = this.checked ? 1 : 0;') {
            return null;
        }
        $subtotal->unsetData('onclick')->setValue('1');

        $data = $this->fields->translate($form);
        if ($data === null) {
            return null;
        }
        foreach ($data['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $this->applyDraft($field, $draft);
            }
            unset($field);
        }
        unset($group);

        return $data + ['classActions' => $actions, 'ratesEditable' => !$rate->getDisabled()];
    }

    private function editable(Form $form, string $name, string $js): ?Editablemultiselect
    {
        $control = $form->getElement($name);
        if (!$control instanceof Editablemultiselect || $control->getName() !== $name . '[]'
            || !in_array($control::class, [Editablemultiselect::class, Editablemultiselect::class . '\\Interceptor'], true)
            || (string) $control->getElementJsClass() !== $js
        ) {
            return null;
        }

        return $control;
    }

    private function setNative(Editablemultiselect $control): void
    {
        $control->unsetData('element_js_class')->unsetData('select_config');
    }

    private function addSelectedRates(Editablemultiselect $rate, array $draft): bool
    {
        $options = $rate->getValues();
        $selected = (array) $rate->getValue();
        if (!is_array($options) || array_filter($selected, static fn ($id) => !is_scalar($id) || !ctype_digit((string) $id))) {
            return false;
        }
        $missing = array_values(array_diff(array_unique(array_merge($selected, $draft)), array_column($options, 'value')));
        if ($missing) {
            $criteria = $this->criteria->create()->addFilter('tax_calculation_rate_id', $missing, 'in')->create();
            $rate->setValues(array_merge($options, $this->rates->toOptionArray($criteria)));
        }

        return true;
    }

    private function applyDraft(array &$field, array $draft): void
    {
        $value = $draft[$field['name'] ?? ''] ?? null;
        if ($value === null || $field['disabled']) {
            return;
        }
        if ($field['type'] === 'multiselect' && is_array($value)) {
            $available = array_column(array_filter($field['options'], static fn (array $option): bool =>
                empty($option['disabled']) && is_scalar($option['value'])), 'value');
            $field['value'] = array_values(array_intersect($value, $available));
            if (array_diff($value, $available)) {
                $field['notice'] = trim($field['notice'] . ' ' . __('Some selected options are no longer available.'));
            }
        } elseif (in_array($field['type'], ['text', 'checkbox'], true) && is_string($value)) {
            $field['value'] = $value;
        }
    }
}
