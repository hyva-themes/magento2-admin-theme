<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\RuleForm;

use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Catalog\Ui\Component\Product\Form\Categories\Options;
use Magento\CatalogRule\Model\Rule;
use Magento\CatalogRule\Model\Rule\Condition\Combine;
use Magento\CatalogRule\Model\Rule\Condition\Product;
use Magento\CatalogRule\Model\Rule\Condition\ProductFactory;
use Magento\CatalogWidget\Model\Rule as WidgetRule;
use Magento\CatalogWidget\Model\Rule\Condition\Combine as WidgetCombine;
use Magento\CatalogWidget\Model\Rule\Condition\Product as WidgetProduct;
use Magento\CatalogWidget\Model\Rule\Condition\ProductFactory as WidgetProductFactory;
use Magento\Rule\Model\Condition\AbstractCondition;
use Magento\Rule\Model\Condition\Product\AbstractProduct;

class ProductConditionTree
{
    public const MAX_DEPTH = 20;

    public function __construct(
        private readonly ProductFactory $products,
        private readonly WidgetProductFactory $widgetProducts,
        private readonly Options $categories
    ) {
    }

    public function prepare(Rule|WidgetRule $rule, array $posted = []): ?array
    {
        $widget = $rule instanceof WidgetRule;
        $combineType = $widget ? WidgetCombine::class : Combine::class;
        $productType = $widget ? WidgetProduct::class : Product::class;
        $products = $widget ? $this->widgetProducts : $this->products;
        if ($posted) {
            if (!$this->supportsPosted($posted, $combineType, $productType)) {
                return null;
            }
            $rule->loadPost(['conditions' => $posted]);
        }
        $root = $rule->getConditions();
        if (!$root instanceof $combineType || $root->getType() !== $combineType) {
            return null;
        }
        $options = PickerConfig::optionGroups($root->getNewChildSelectOptions());
        $fields = [];
        $choices = [];
        foreach ($options as $group => $entries) {
            foreach ($entries as $option) {
                if (!ConditionOptions::isOption($option)) {
                    return null;
                }
                $value = (string) $option['value'];
                if ($value === '' || !empty($option['disabled'])) {
                    continue;
                }
                $choice = $value;
                if ($value !== $combineType) {
                    [$type, $attribute] = array_pad(explode('|', $value, 2), 2, '');
                    if ($type !== $productType || !preg_match('/^[a-z][a-z0-9_]*$/D', $attribute)) {
                        return null;
                    }
                    $field = $products->create()->setRule($rule)->setAttribute($attribute);
                    $productField = $this->field($field, $attribute, (string) $option['label']);
                    if ($productField === null) {
                        return null;
                    }
                    $fields[$attribute] = $productField;
                    $choice = $attribute;
                }
                $choices[$group][] = ['value' => $choice, 'label' => (string) $option['label']];
            }
        }
        $combine = [
            'type' => $combineType,
            'aggregators' => ConditionOptions::normaliseOptions($root->getAggregatorSelectOptions()),
            'values' => ConditionOptions::normaliseOptions($root->getValueSelectOptions()),
        ];
        $count = 0;
        $tree = $this->translate($root, $fields, $combine, $productType, 0, $count);
        if ($tree === null || !$choices) {
            return null;
        }
        return [
            'combine' => $combine,
            'product' => $productType,
            'fields' => $fields,
            'choices' => $choices,
            'root' => $tree,
            'inputCount' => $count,
            'maxDepth' => self::MAX_DEPTH,
        ];
    }

    private function supportsPosted(array $posted, string $combineType, string $productType): bool
    {
        if (!ConditionOptions::supportsPaths($posted, $combineType, [$combineType], self::MAX_DEPTH)) {
            return false;
        }
        foreach ($posted as $node) {
            if (!in_array($node['type'] ?? null, [$combineType, $productType], true)) {
                return false;
            }
            if ($node['type'] === $combineType) {
                if (array_diff(array_keys($node), ['type', 'aggregator', 'value', 'new_child'])
                    || !in_array($node['aggregator'] ?? null, ['all', 'any'], true)
                    || !in_array($node['value'] ?? null, ['0', '1', 0, 1], true)
                    || ($node['new_child'] ?? '') !== ''
                ) {
                    return false;
                }
            } elseif (array_diff(array_keys($node), ['type', 'attribute', 'operator', 'value'])
                || !is_string($node['attribute'] ?? null) || !is_string($node['operator'] ?? null)
                || !(is_scalar($node['value'] ?? '') || is_array($node['value']))
            ) {
                return false;
            }
        }

        return true;
    }

    private function field(AbstractProduct $condition, string $attribute, string $label): ?array
    {
        $operators = ConditionOptions::normaliseOptions($condition->getOperatorSelectOptions());
        $element = $condition->getValueElementType();
        if (!$operators || !in_array($element, ['text', 'select', 'multiselect', 'date'], true)) {
            return null;
        }
        return [
            'label' => $label,
            'operators' => $operators,
            'element' => $element,
            'options' => $attribute === 'category_ids' ? ConditionOptions::categoryOptions((array) $this->categories->toOptionArray())
                : ConditionOptions::normaliseOptions((array) $condition->getValueSelectOptions()),
        ];
    }

    private function translate(
        AbstractCondition $node,
        array $fields,
        array $combine,
        string $productType,
        int $depth,
        int &$count
    ): ?array {
        if ($depth > self::MAX_DEPTH) {
            return null;
        }
        if (is_a($node, $combine['type']) && $node->getType() === $combine['type']) {
            $aggregator = (string) $node->getAggregator();
            $value = (string) (int) (bool) $node->getValue();
            if (!in_array($aggregator, array_column($combine['aggregators'], 'value'), true)
                || !in_array($value, array_column($combine['values'], 'value'), true)
            ) {
                return null;
            }
            $children = [];
            $count += 3;
            foreach ($node->getConditions() as $child) {
                $condition = $this->translate($child, $fields, $combine, $productType, $depth + 1, $count);
                if ($condition === null) {
                    return null;
                }
                $children[] = $condition;
            }
            return ['aggregator' => $aggregator, 'value' => $value, 'children' => $children];
        }

        $attribute = $node->getAttribute();
        $value = $node->getData('value') ?? '';
        $operator = (string) $node->getOperator();
        if (!$node instanceof $productType || $node->getType() !== $productType || !isset($fields[$attribute])
            || !in_array($operator, array_column($fields[$attribute]['operators'], 'value'), true)
            || (!is_scalar($value) && !is_array($value))
        ) {
            return null;
        }
        $element = $fields[$attribute]['element'];
        if (is_array($value)) {
            foreach ($value as $selected) {
                if (!is_scalar($selected)) {
                    return null;
                }
            }
            $value = array_map('strval', $value);
            if ($element !== 'multiselect') {
                $value = implode(',', $value);
            }
        } else {
            $value = (string) $value;
        }
        $count += 3 + max(1, is_array($value) ? count($value) : 1);
        $field = ['attribute' => $attribute, 'operator' => $operator, 'value' => $value];
        if ($element === 'date' && $value !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D', $value)) {
            if ($productType !== WidgetProduct::class || ($timestamp = strtotime($value)) === false) {
                return null;
            }
            $field['dateValue'] = date('Y-m-d', $timestamp);
        }

        return $field;
    }

}
