<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\CartPriceRule;

use Hyva\AdminCompatibility\Model\RuleForm\ConditionOptions;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Framework\ObjectManagerInterface;
use Magento\Rule\Model\Condition\AbstractCondition;
use Magento\Rule\Model\ConditionFactory;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\Rule\Condition\Address;
use Magento\SalesRule\Model\Rule\Condition\AddressFactory;
use Magento\SalesRule\Model\Rule\Condition\Combine;
use Magento\SalesRule\Model\Rule\Condition\Product;
use Magento\SalesRule\Model\Rule\Condition\Product\Combine as ProductCombine;
use Magento\SalesRule\Model\Rule\Condition\Product\Found;
use Magento\SalesRule\Model\Rule\Condition\Product\FoundFactory;
use Magento\SalesRule\Model\Rule\Condition\Product\Subselect;
use Magento\SalesRule\Model\Rule\Condition\Product\SubselectFactory;
use Magento\SalesRule\Model\Rule\Condition\ProductFactory;

class ConditionTrees
{
    private const MAX_DEPTH = 20;
    private const ROOT_TYPES = ['conditions' => Combine::class, 'actions' => ProductCombine::class];
    private const POST_GROUP_TYPES = [Combine::class, ProductCombine::class, Found::class, Subselect::class];

    /**
     * @param array<string, array{options: string}> $listConditions conditions without an attribute whose value is a
     *        comma-separated list of record ids (Adobe Commerce's customer segment condition), keyed by condition class,
     *        with the collection class listing the records to choose from; optional modules are named as strings
     */
    public function __construct(
        private readonly AddressFactory $addresses,
        private readonly ProductFactory $products,
        private readonly FoundFactory $found,
        private readonly SubselectFactory $subselects,
        private readonly ConditionFactory $conditionFactory,
        private readonly ObjectManagerInterface $objects,
        private readonly array $listConditions = []
    ) {
    }

    public function prepare(Rule $rule, array $posted = []): ?array
    {
        if ($posted) {
            foreach (self::ROOT_TYPES as $name => $type) {
                if (!is_array($posted[$name] ?? null) || !$this->supportsPosted($posted[$name], $type)) {
                    return null;
                }
            }
            $rule->loadPost(array_intersect_key($posted, self::ROOT_TYPES));
        }
        $conditions = $rule->getConditions();
        $actions = $rule->getActions();
        if ($conditions->getType() !== Combine::class || $actions->getType() !== ProductCombine::class) {
            return null;
        }

        $groups = [
            Combine::class => $conditions,
            ProductCombine::class => $actions,
            Found::class => $this->found->create()->setRule($rule),
            Subselect::class => $this->subselects->create()->setRule($rule),
        ];
        $groupSpecifications = [];
        $fieldSpecifications = [];
        foreach ($groups as $type => $group) {
            $specification = [
                'label' => match ($type) {
                    Found::class => (string) __('Product attribute combination'),
                    Subselect::class => (string) __('Products subselection'),
                    default => (string) __('Conditions combination'),
                },
                // The group's line as a sentence: %1 aggregator, %2 result, %3–%5 a subselection's attribute,
                // operator and value (conditions.phtml has the default).
                'sentence' => match ($type) {
                    Found::class => (string) __('If an item is %2 in the cart with %1 of these conditions true'),
                    Subselect::class => (string) __('If %3 %4 %5 for a subselection of items in cart matching %1 of these conditions'),
                    default => '',
                },
                'aggregators' => ConditionOptions::normaliseOptions($group->getAggregatorSelectOptions()),
                'values' => ConditionOptions::normaliseOptions((array) $group->getValueSelectOptions()),
                'choices' => [],
            ];
            if ($type === Subselect::class) {
                $specification['comparison'] = [
                    'attributes' => ConditionOptions::normaliseOptions($group->getAttributeSelectOptions()),
                    'operators' => ConditionOptions::normaliseOptions($group->getOperatorSelectOptions()),
                ];
            }
            foreach (PickerConfig::optionGroups($group->getNewChildSelectOptions()) as $label => $entries) {
                foreach ($entries as $entry) {
                    if (!ConditionOptions::isOption($entry)) {
                        return null;
                    }
                    $key = (string) $entry['value'];
                    if ($key === '' || !empty($entry['disabled'])) {
                        continue;
                    }
                    if (!isset($groups[$key])) {
                        $field = $this->getField($rule, $key, (string) $entry['label']);
                        if ($field === null) {
                            return null;
                        }
                        $fieldSpecifications[$key] ??= $field;
                    }
                    $specification['choices'][$label][] = ['value' => $key, 'label' => (string) $entry['label']];
                }
            }
            $groupSpecifications[$type] = $specification;
        }

        $trees = [];
        foreach (['conditions' => $conditions, 'actions' => $actions] as $prefix => $root) {
            $count = 0;
            $translated = $this->translate($root, $groupSpecifications, $fieldSpecifications, 0, $count);
            if ($translated === null) {
                return null;
            }
            $trees[$prefix] = ['root' => $translated, 'inputCount' => $count, 'maxDepth' => self::MAX_DEPTH];
        }
        return ['groups' => $groupSpecifications, 'fields' => $fieldSpecifications, 'trees' => $trees];
    }

    private function supportsPosted(array $nodes, string $rootType): bool
    {
        if (!ConditionOptions::supportsPaths($nodes, $rootType, self::POST_GROUP_TYPES, self::MAX_DEPTH)) {
            return false;
        }
        foreach ($nodes as $node) {
            $type = $node['type'] ?? '';
            $keys = match ($type) {
                Combine::class, ProductCombine::class, Found::class => ['type', 'aggregator', 'value', 'new_child'],
                Subselect::class => ['type', 'aggregator', 'attribute', 'operator', 'value', 'new_child'],
                Product::class => ['type', 'attribute', 'attribute_scope', 'operator', 'value'],
                Address::class => ['type', 'attribute', 'operator', 'value'],
                default => isset($this->listConditions[$type]) ? ['type', 'attribute', 'operator', 'value'] : [],
            };
            if (!$keys || array_diff(array_keys($node), $keys) || ($node['new_child'] ?? '') !== '') {
                return false;
            }
            $value = $node['value'] ?? '';
            if (in_array($type, self::POST_GROUP_TYPES, true)) {
                if (!in_array($node['aggregator'] ?? null, ['all', 'any'], true)
                    || ($type === Subselect::class ? !is_scalar($value) : !in_array($value, ['0', '1', 0, 1], true))
                ) {
                    return false;
                }
                if ($type !== Subselect::class) {
                    continue;
                }
            }
            if (isset($this->listConditions[$type])) {
                if (($node['attribute'] ?? '') !== '' || !is_string($node['operator'] ?? null) || !is_scalar($value)) {
                    return false;
                }
                continue;
            }
            if (!is_string($node['attribute'] ?? null) || !is_string($node['operator'] ?? null)
                || !in_array($node['attribute_scope'] ?? '', ['', 'parent', 'children'], true)
                || (!is_scalar($value) && !is_array($value))
                || (is_array($value) && array_filter($value, static fn ($item) => !is_scalar($item)))
            ) {
                return false;
            }
        }

        return true;
    }

    private function getField(Rule $rule, string $key, string $label): ?array
    {
        if (isset($this->listConditions[$key])) {
            return $this->getListField($rule, $key, $label);
        }
        [$type, $code] = array_pad(explode('|', $key, 2), 2, '');
        if (!preg_match('/^(?:[a-z]+::)?[a-z][a-z0-9_]*$/D', $code)) {
            return null;
        }
        $condition = match ($type) {
            Address::class => $this->addresses->create(),
            Product::class => $this->products->create(),
            default => null,
        };
        if ($condition === null) {
            return null;
        }
        $condition->setRule($rule)->setAttribute($code);
        $operators = ConditionOptions::normaliseOptions($condition->getOperatorSelectOptions());
        $element = $condition->getValueElementType();
        if (!$operators || !in_array($element, ['text', 'select', 'multiselect', 'date'], true)) {
            return null;
        }

        $attribute = (string) $condition->getAttribute();
        return [
            'label' => $label,
            'type' => $type,
            'attribute' => $attribute,
            'attributeScope' => $condition->getAttributeScope(),
            'element' => $element,
            'operators' => $operators,
            // Categories are chosen with the shared category selector, which loads the tree as it is browsed.
            'options' => $attribute === 'category_ids' ? []
                : ConditionOptions::normaliseOptions((array) $condition->getValueSelectOptions()),
            'categories' => $attribute === 'category_ids',
        ];
    }

    /**
     * A condition whose value lists record ids, such as "Customer Segment is one of 1,3". Magento edits the ids in a text
     * box with a chooser grid and validates them as a comma-separated string, so the native list posts them joined.
     */
    private function getListField(Rule $rule, string $type, string $label): ?array
    {
        $source = $this->listConditions[$type]['options'] ?? '';
        if (!is_string($source) || !class_exists($source) || !class_exists($type)) {
            return null;
        }
        $condition = $this->conditionFactory->create($type);
        if (!$condition instanceof AbstractCondition || $condition->getValueElementType() !== 'text') {
            return null;
        }
        $condition->setRule($rule);
        $operators = ConditionOptions::normaliseOptions($condition->getOperatorSelectOptions());
        $options = ConditionOptions::normaliseOptions((array) $this->objects->create($source)->toOptionArray());
        if (!$operators) {
            return null;
        }
        return [
            'label' => $label,
            'type' => $type,
            'attribute' => '',
            'attributeScope' => '',
            'element' => 'multiselect',
            'joinValue' => true,
            'operators' => $operators,
            'options' => $options,
            'categories' => false,
        ];
    }

    private function translate(AbstractCondition $node, array $groups, array $fields, int $depth, int &$count): ?array
    {
        if ($depth > self::MAX_DEPTH) {
            return null;
        }
        $type = (string) $node->getType();
        if (isset($groups[$type])) {
            $result = $this->translateGroup($node, $groups[$type]);
            if ($result === null) {
                return null;
            }
            $count += $type === Subselect::class ? 5 : 3;
            $children = [];
            foreach ($node->getConditions() as $child) {
                $condition = $this->translate($child, $groups, $fields, $depth + 1, $count);
                if ($condition === null) {
                    return null;
                }
                $children[] = $condition;
            }
            return $result + ['children' => $children];
        }

        $scope = (string) $node->getAttributeScope();
        $key = isset($this->listConditions[$type]) && (string) $node->getAttribute() === '' && $scope === ''
            ? $type : $type . '|' . ($scope === '' ? '' : $scope . '::') . $node->getAttribute();
        $field = $fields[$key] ?? null;
        $operator = (string) $node->getOperator();
        $value = $node->getData('value') ?? '';
        if ($field === null || !in_array($operator, array_column($field['operators'], 'value'), true)
            || (!is_scalar($value) && !is_array($value))
        ) {
            return null;
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                if (!is_scalar($item)) {
                    return null;
                }
            }
            $value = array_map('strval', $value);
            if ($field['element'] !== 'multiselect' || !empty($field['joinValue'])) {
                $value = implode(',', $value);
            }
        } else {
            $value = (string) $value;
        }
        if ($field['element'] === 'date' && $value !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D', $value)) {
            return null;
        }

        $count += 3 + (int) ($scope !== '') + max(1, is_array($value) ? count($value) : 1);
        return ['attribute' => $key, 'operator' => $operator, 'value' => $value];
    }

    private function translateGroup(AbstractCondition $node, array $group): ?array
    {
        $type = (string) $node->getType();
        $aggregator = (string) $node->getAggregator();
        if (!in_array($aggregator, array_column($group['aggregators'], 'value'), true)) {
            return null;
        }
        if (isset($group['comparison'])) {
            $attribute = (string) $node->getAttribute();
            $operator = (string) $node->getOperator();
            $value = $node->getData('value');
            if (!in_array($attribute, array_column($group['comparison']['attributes'], 'value'), true)
                || !in_array($operator, array_column($group['comparison']['operators'], 'value'), true)
                || !is_scalar($value)
            ) {
                return null;
            }
            return ['type' => $type, 'aggregator' => $aggregator, 'attribute' => $attribute, 'operator' => $operator, 'value' => (string) $value];
        }
        return ['type' => $type, 'aggregator' => $aggregator, 'value' => (string) (int) (bool) $node->getValue()];
    }
}
