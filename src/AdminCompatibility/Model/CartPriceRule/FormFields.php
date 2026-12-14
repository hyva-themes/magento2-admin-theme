<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\CartPriceRule;

use Hyva\AdminCompatibility\Model\RuleForm\FieldTranslator;
use Magento\Framework\Phrase;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use Magento\Ui\Component\Form as UiForm;

class FormFields
{
    private const SUBSTITUTIONS = [
        'conditions_apply_to' => 'conditions',
        'actions_apply_to' => 'actions',
        'store_view_labels' => 'labels',
    ];

    public function __construct(
        private readonly FieldTranslator $translator,
        private readonly StoreManagerInterface $stores
    ) {
    }

    /**
     * @param array<string, array> $sections groups other classes translate, keyed by the form child they replace
     *        (label, order, fields and inputCount)
     */
    public function prepare(UiForm $form, array $record, array $sections = []): ?array
    {
        $groups = [];
        $seen = [];
        $inputCount = 4;
        $shippingNotices = [];
        foreach ($sections as $section) {
            $inputCount += $section['inputCount'];
            if ($section['fields']) {
                $groups[] = ['label' => $section['label'], 'fields' => $section['fields'], 'order' => $section['order']];
            }
        }
        foreach ($form->getChildComponents() as $name => $group) {
            if ($group instanceof DataSource || $name === 'manage_coupon_codes' || isset($sections[$name])) {
                continue;
            }
            $config = (array) $group->getData('config');
            if (!$group instanceof Fieldset || !isset($config['label']) || !$this->supports($config)) {
                return null;
            }
            $fields = [];
            foreach ($group->getChildComponents() as $name => $child) {
                if (isset(self::SUBSTITUTIONS[$name])) {
                    $fields = [...$fields, ...($name === 'store_view_labels'
                        ? $this->storeLabels((array) ($record['store_labels'] ?? []))
                        : [['type' => 'cart_rule_tree', 'prefix' => self::SUBSTITUTIONS[$name]]])];
                    continue;
                }
                $fieldConfig = (array) $child->getData('config');
                $code = $fieldConfig['dataScope'] ?? $name;
                $label = $code === 'store_labels[0]';
                // A dotted data scope (Magento_Reward's "extension_attributes.reward_points_delta") posts as a nested
                // key, as Magento's form does, and reads its value from the same path of the record.
                $path = is_string($code) && !$label ? explode('.', $code) : [];
                if (!$child instanceof Field || !is_string($code)
                    || (!$label && !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*(?:\.[a-zA-Z][a-zA-Z0-9_]*)*$/D', $code))
                    || isset($seen[$code]) || in_array($code, ['form_key', 'rule_id', 'back', 'rule', 'conditions', 'actions'], true)
                    || !$this->supports($fieldConfig, $code)
                ) {
                    return null;
                }

                if ($code === 'coupon_type') {
                    $fieldConfig['component'] = 'Magento_Ui/js/form/element/select';
                } elseif ($code === 'use_auto_generation') {
                    $fieldConfig['label'] = $fieldConfig['description'] ?? __('Use Auto Generation');
                } elseif ($code === 'apply_to_shipping') {
                    $shippingNotices = [
                        'states' => (array) ($fieldConfig['notices'] ?? []),
                        'actions' => (array) ($fieldConfig['noticePerSimpleAction'] ?? []),
                    ];
                    $fieldConfig['notice'] = $shippingNotices['states'][(int) ($record[$code] ?? 0)] ?? '';
                    $fieldConfig['component'] = 'Magento_Ui/js/form/element/single-checkbox';
                }
                $value = $label ? ($record['store_labels'][0] ?? null) : $this->recordValue($record, $path);
                $postName = count($path) > 1 ? array_shift($path) . '[' . implode('][', $path) . ']' : $code;
                $field = $this->translator->translate($fieldConfig, $postName, $value, 'ha-cart-price-rule-');
                if ($field === null) {
                    return null;
                }
                $seen[$code] = true;
                $inputCount += $field['type'] === 'multiselect' ? max(1, count($field['optionValues'])) : 2;
                $fields[] = $field;
            }
            if ($fields) {
                $inputCount += count(array_filter($fields, static fn (array $field): bool => !empty($field['storeLabel'])));
                $groups[] = [
                    'label' => (string) $config['label'],
                    'fields' => $fields,
                    'order' => (int) ($config['sortOrder'] ?? 0),
                ];
            }
        }
        if (!isset(
            $seen['name'],
            $seen['website_ids'],
            $seen['customer_group_ids'],
            $seen['coupon_type'],
            $seen['coupon_code'],
            $seen['use_auto_generation'],
            $seen['uses_per_coupon'],
            $seen['simple_action'],
            $seen['discount_amount']
        )) {
            return null;
        }
        usort($groups, static fn (array $left, array $right): int => $left['order'] <=> $right['order']);
        $this->couponVisibility($groups);
        return ['groups' => $groups, 'inputCount' => $inputCount, 'shippingNotices' => $shippingNotices];
    }

    /**
     * Hide the coupon fields cart-price-rule.js hides for the rule's coupon type (its updateCoupons()), so the form
     * prints in that shape instead of closing up as the script runs: the code and auto generation for any type but
     * Specific Coupon, the uses per coupon for No Coupon. The script still sets which of them are disabled.
     *
     * @param array<int, array<string, mixed>> $groups
     */
    private function couponVisibility(array &$groups): void
    {
        $type = null;
        foreach ($groups as $group) {
            foreach ($group['fields'] as $field) {
                if (($field['name'] ?? null) === 'coupon_type') {
                    $type = (string) ($field['value'] ?? '');
                }
            }
        }
        if ($type === null) {
            return;
        }
        // A new rule's select shows its first option, No Coupon (1), until a value is chosen.
        $type = $type === '' ? '1' : $type;
        $hidden = [
            'coupon_code' => $type !== '2',
            'use_auto_generation' => $type !== '2',
            'uses_per_coupon' => $type === '1',
        ];
        foreach ($groups as &$group) {
            foreach ($group['fields'] as &$field) {
                $name = $field['name'] ?? null;
                if (is_string($name) && isset($hidden[$name])) {
                    $field['hidden'] = $hidden[$name];
                }
            }
            unset($field);
        }
        unset($group);
    }

    private function supports(array $config, string $code = ''): bool
    {
        foreach (['imports', 'exports', 'links', 'listens', 'deps', 'service', 'additionalForGroup', 'componentDisabled'] as $key) {
            if (!empty($config[$key])) {
                return false;
            }
        }
        $component = $config['component'] ?? '';
        if ($code === '') {
            return (is_string($config['label']) || $config['label'] instanceof Phrase)
                && in_array($component, ['', 'Magento_Ui/js/form/components/fieldset'], true)
                && empty($config['dataScope']) && empty($config['switcherConfig']);
        }
        if ($code === 'apply_to_shipping' && $component !== 'Magento_SalesRule/js/form/element/apply_to_shipping') {
            return false;
        }
        if (!in_array($code, ['coupon_type', 'use_auto_generation'], true)) {
            return empty($config['switcherConfig']);
        }
        if ($code === 'coupon_type' && ($component !== 'Magento_SalesRule/js/form/element/coupon-type'
            || (string) ($config['displayOnlyForCouponType'] ?? '') !== '2')
        ) {
            return false;
        }

        $switcher = $config['switcherConfig'] ?? [];
        if (($switcher['enabled'] ?? null) !== true) {
            return false;
        }
        $prefix = 'sales_rule_form.sales_rule_form.rule_information.';
        $expected = $code === 'coupon_type' ? [
            '1' => ['coupon_code' => 'hide', 'use_auto_generation' => 'hide', 'uses_per_coupon' => 'hide'],
            '2' => ['coupon_code' => 'show', 'use_auto_generation' => 'show', 'uses_per_coupon' => 'show'],
            '3' => ['coupon_code' => 'hide', 'use_auto_generation' => 'hide', 'uses_per_coupon' => 'show'],
        ] : ['0' => ['coupon_code' => 'enable'], '1' => ['coupon_code' => 'disable']];
        foreach ($switcher['rules'] ?? [] as $rule) {
            $value = $rule['value'] ?? '';
            $actions = [];
            foreach ($rule['actions'] ?? [] as $action) {
                if (array_keys($action) !== ['target', 'callback'] || !str_starts_with($action['target'], $prefix)) {
                    return false;
                }
                $actions[substr($action['target'], strlen($prefix))] = $action['callback'];
            }
            if (!isset($expected[$value]) || $actions !== $expected[$value]) {
                return false;
            }
            unset($expected[$value]);
        }
        return !$expected;
    }

    private function recordValue(array $record, array $path): mixed
    {
        $value = $record;
        foreach ($path as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }
        return $value;
    }

    private function storeLabels(array $labels): array
    {
        $fields = [];
        foreach ($this->stores->getWebsites() as $website) {
            foreach ($website->getGroups() as $group) {
                foreach ($group->getStores() as $store) {
                    $id = (int) $store->getId();
                    $field = $this->translator->translate([
                        'label' => $website->getName() . ' › ' . $group->getName() . ' › ' . $store->getName(),
                        'component' => 'Magento_Ui/js/form/element/abstract',
                        'formElement' => 'input',
                    ], 'store_labels[' . $id . ']', $labels[$id] ?? null, 'ha-cart-price-rule-');
                    if ($field !== null) {
                        $fields[] = $field + ['storeLabel' => true];
                    }
                }
            }
        }
        return $fields;
    }
}
