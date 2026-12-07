<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\CatalogPriceRule;

use Hyva\AdminCompatibility\Model\RuleForm\FieldTranslator;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;

class FormFields
{
    public function __construct(private readonly FieldTranslator $translator)
    {
    }

    /**
     * @param array<string, array> $sections groups other classes translate, keyed by the form child they replace
     *        (label, order, fields, hidden and inputCount)
     */
    public function prepare(UiComponentInterface $form, array $record, array $conditions, array $sections = []): ?array
    {
        $groups = [$conditions];
        $hidden = [];
        $seen = [];
        $inputCount = 3;
        foreach ($sections as $section) {
            $inputCount += $section['inputCount'];
            if ($section['fields']) {
                $groups[] = ['label' => $section['label'], 'fields' => $section['fields'], 'order' => $section['order']];
            }
            if ($section['hidden']) {
                $hidden[] = $section['hidden'];
            }
        }
        foreach ($form->getChildComponents() as $name => $group) {
            if ($group instanceof DataSource || $name === 'block_promo_catalog_edit_tab_conditions' || isset($sections[$name])) {
                continue;
            }
            $config = (array) $group->getData('config');
            $label = $config['label'] ?? '';
            if (!$group instanceof Fieldset || !$this->isText($label) || $this->hasBehavior($config)
                || !empty($config['dataScope']) || ($config['visible'] ?? true) === false
            ) {
                return null;
            }

            $fields = [];
            $children = $group->getChildComponents();
            uasort($children, static fn (UiComponentInterface $left, UiComponentInterface $right): int =>
                (int) $left->getData('config/sortOrder') <=> (int) $right->getData('config/sortOrder'));
            foreach ($children as $child) {
                $configField = (array) $child->getData('config');
                $name = $configField['dataScope'] ?? $child->getName();
                if (!$child instanceof Field || !is_string($name) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $name)
                    || isset($seen[$name]) || in_array($name, ['form_key', 'back', 'auto_apply', 'rule', 'conditions', 'actions'], true)
                    || $this->hasBehavior($configField, $name)
                    || ($field = $this->translator->translate($configField, $name, $record[$name] ?? null, 'ha-catalog-price-rule-')) === null
                ) {
                    return null;
                }
                $seen[$name] = true;
                $inputCount += in_array($field['type'], ['select', 'multiselect'], true)
                    ? max(1, count($field['optionValues'])) : 2;
                if ($field['type'] === 'hidden') {
                    $hidden[] = $field;
                } else {
                    $fields[] = $field;
                }
            }

            if ($fields) {
                $groups[] = ['label' => $label, 'fields' => $fields, 'order' => (int) ($config['sortOrder'] ?? 0)];
            }
        }
        if (!isset(
            $seen['rule_id'],
            $seen['name'],
            $seen['is_active'],
            $seen['website_ids'],
            $seen['customer_group_ids'],
            $seen['simple_action'],
            $seen['discount_amount']
        )) {
            return null;
        }
        usort($groups, static fn (array $left, array $right): int => $left['order'] <=> $right['order']);
        return ['groups' => $groups, 'hidden' => $hidden, 'inputCount' => $inputCount];
    }

    private function hasBehavior(array $config, string $field = ''): bool
    {
        foreach (['imports', 'exports', 'links', 'listens', 'deps', 'service', 'additionalForGroup', 'componentDisabled'] as $key) {
            if (!empty($config[$key])) {
                return true;
            }
        }
        $switcher = $config['switcherConfig'] ?? [];
        if (!$switcher) {
            return false;
        }
        if ($field !== 'simple_action' || ($switcher['enabled'] ?? null) !== true) {
            return true;
        }
        $ranges = [
            'by_percent' => '0.00-100.00',
            'to_percent' => '0.00-100.00',
            'by_fixed' => 'false',
            'to_fixed' => 'false',
        ];
        foreach ($switcher['rules'] ?? [] as $rule) {
            $value = $rule['value'] ?? '';
            if (!isset($ranges[$value]) || count($rule['actions'] ?? []) !== 1 || $rule['actions'][0] !== [
                'target' => 'catalog_rule_form.catalog_rule_form.actions.discount_amount',
                'callback' => 'setValidation',
                'params' => ['validate-number-range', $ranges[$value]],
            ]) {
                return true;
            }
            unset($ranges[$value]);
        }
        return $ranges !== [];
    }

    private function isText(mixed $value): bool
    {
        return is_string($value) || $value instanceof Phrase;
    }
}
