<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Block\Adminhtml\Rule;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Rule\Model\AbstractModel as RuleModel;
use Magento\Rule\Model\Condition\AbstractCondition;
use Magento\Rule\Model\Condition\Combine as CombineCondition;
use Magento\Rule\Model\Condition\ConditionInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Ui\Component\Layout\Tabs\TabInterface as UiTabInterface;
use Psr\Log\LoggerInterface;

/**
 * Renders a rule's conditions tree (catalog price rule, cart price rule) as
 * an Alpine.js component with hidden inputs that match the legacy POST
 * shape (`rule[conditions][PATH][FIELD]`). Replaces the Prototype.js-driven
 * `varienRulesForm` widget the reset theme stripped out.
 *
 * Selected via `tab_overrides` on the form's layout XML — see
 * `Magento_CatalogRule/layout/catalog_rule_promo_catalog_edit.xml`.
 */
class Conditions extends Template implements UiTabInterface
{
    /**
     * Registry keys carrying the rule model for forms that wire this block in
     * via `tab_overrides`. The legacy code reads from these keys; we mirror
     * the lookup so we don't need a per-form subclass.
     */
    private const RULE_REGISTRY_KEYS = [
        'current_promo_catalog_rule',
        'current_promo_sales_rule',
    ];

    /**
     * Form-object names the legacy Prototype JS used to register each rule
     * form globally. Keyed by rule-family discriminator (catalog vs sales).
     */
    private const JS_FORM_OBJECT = [
        'catalog' => 'catalog_rule_form',
        'sales'   => 'sales_rule_form',
    ];

    public function __construct(
        Context $context,
        private readonly Registry $coreRegistry,
        private readonly Json $jsonSerializer,
        private readonly ObjectManagerInterface $objectManager,
        private readonly CategoryCollectionFactory $categoryCollectionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getTabLabel()
    {
        return __('Conditions');
    }

    public function getTabTitle()
    {
        return $this->getTabLabel();
    }

    public function canShowTab()
    {
        return $this->getRule() !== null;
    }

    public function isHidden()
    {
        return false;
    }

    public function getTabClass()
    {
        return null;
    }

    public function getTabUrl()
    {
        return null;
    }

    public function isAjaxLoaded()
    {
        return false;
    }

    /**
     * Locate the rule model from the registry. Catalog Rule and Cart Price
     * Rule each register the active rule under a different key.
     */
    public function getRule(): ?RuleModel
    {
        $registryKey = (string) $this->getData('rule_registry_key');
        $candidates = $registryKey !== '' ? [$registryKey] : self::RULE_REGISTRY_KEYS;

        foreach ($candidates as $key) {
            $rule = $this->coreRegistry->registry($key);
            if ($rule instanceof RuleModel) {
                return $rule;
            }
        }
        return null;
    }

    /**
     * Build the JSON payload Alpine consumes. Carries the existing tree
     * (root combine + leaves), the available "new child" types for the root
     * (so the +Add button renders without an AJAX call), and a per-condition
     * metadata blob (operators, input type, value options) so leaves can
     * render their own value editor.
     *
     * @return array{
     *   root: array<string, mixed>,
     *   newChildOptions: list<array<string, mixed>>,
     *   formName: string,
     *   inputName: string,
     *   metaByType: array<string, array<string, mixed>>
     * }
     */
    public function getConditionsPayload(): array
    {
        $rule = $this->getRule();
        if ($rule === null) {
            return $this->emptyPayload();
        }

        $treeSource = $this->getTreeSource();
        $rootCombine = $treeSource === 'actions' ? $rule->getActions() : $rule->getConditions();
        $rootCombine->setJsFormObject($this->getJsFormObject($rule));

        $newChildOptions = $this->filterPlaceholderOptions(
            $this->normaliseSelectOptions($rootCombine->getNewChildSelectOptions())
        );

        $metaByType = [];
        $tree = $this->treeFromCondition($rootCombine, '1', $metaByType, $newChildOptions);

        // Pre-populate metadata for every leaf type the user can pick so the
        // operator + value-option selects render correctly the moment a row
        // is added (no fallback to a string-input stub).
        foreach ($this->collectLeafTypes($newChildOptions) as $metaKey) {
            if (isset($metaByType[$metaKey])) {
                continue;
            }
            $meta = $this->buildMetaForTypeKey($metaKey);
            if ($meta !== null) {
                $metaByType[$metaKey] = $meta;
            }
        }

        return [
            'root'            => $tree,
            'newChildOptions' => $newChildOptions,
            'formName'        => 'rule',
            'inputName'       => 'rule[' . $treeSource . ']',
            'metaByType'      => $metaByType,
            'categoryTree'    => $this->getCategoryTree(),
            'productSearchUrl' => $this->getUrl('hyva_admin_next/rulechooser/products'),
        ];
    }

    /**
     * Which tree on the rule model this block renders. `'conditions'` (the
     * default) reads `$rule->getConditions()` and posts under `rule[conditions]`;
     * `'actions'` reads `$rule->getActions()` and posts under `rule[actions]`.
     * Sales Rule (Cart Price Rule) is the only form that wires the same block
     * twice with two different tree sources.
     */
    private function getTreeSource(): string
    {
        $source = (string) $this->getData('tree_source');
        return $source === 'actions' ? 'actions' : 'conditions';
    }

    /**
     * JS form object name the legacy Prototype JS expected to find on the
     * page (used by `Combine::setJsFormObject()` when composing element IDs).
     * Resolved from an explicit `js_form_object` data argument first, then
     * inferred from the rule model's registry key, then catalog rule's value
     * as a safe default.
     */
    private function getJsFormObject(RuleModel $rule): string
    {
        $explicit = (string) $this->getData('js_form_object');
        if ($explicit !== '') {
            return $explicit;
        }
        if ($this->coreRegistry->registry('current_promo_sales_rule') === $rule) {
            return self::JS_FORM_OBJECT['sales'];
        }
        return self::JS_FORM_OBJECT['catalog'];
    }

    /**
     * Build the category tree consumed by the Alpine category chooser.
     * Walks the admin category collection once and folds children under
     * their parents, so the front-end gets a single nested array.
     *
     * @return list<array<string, mixed>>
     */
    private function getCategoryTree(): array
    {
        try {
            $rootId = (int) $this->storeManager->getDefaultStoreView()->getRootCategoryId();
            $collection = $this->categoryCollectionFactory->create()
                ->addAttributeToSelect('name')
                ->addAttributeToSelect('is_active')
                ->addFieldToFilter('path', ['like' => '1/' . $rootId . '%']);

            $byId = [];
            $rootChildren = [];
            foreach ($collection as $category) {
                $byId[(int) $category->getId()] = [
                    'id'       => (int) $category->getId(),
                    'name'     => (string) $category->getName(),
                    'level'    => (int) $category->getLevel(),
                    'parentId' => (int) $category->getParentId(),
                    'children' => [],
                ];
            }

            foreach ($byId as $id => &$node) {
                $parentId = $node['parentId'];
                if ($parentId === $rootId) {
                    $rootChildren[] = &$node;
                    continue;
                }
                if (isset($byId[$parentId])) {
                    $byId[$parentId]['children'][] = &$node;
                }
            }
            unset($node);

            return $rootChildren;
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Hyva rule conditions: failed to build category tree',
                ['exception' => $e->getMessage()]
            );
            return [];
        }
    }

    public function getConditionsPayloadJson(): string
    {
        return $this->jsonSerializer->serialize($this->getConditionsPayload());
    }

    /**
     * @return array{root: array<string, mixed>, newChildOptions: list<array<string, mixed>>, formName: string, inputName: string, metaByType: array<string, array<string, mixed>>}
     */
    private function emptyPayload(): array
    {
        return [
            'root' => [
                'path'        => '1',
                'isCombine'   => true,
                'type'        => '',
                'aggregator'  => 'all',
                'value'       => '1',
                'attribute'   => '',
                'operator'    => '',
                'rawValue'    => '',
                'children'    => [],
            ],
            'newChildOptions' => [],
            'formName'        => 'rule',
            'inputName'       => 'rule[' . $this->getTreeSource() . ']',
            'metaByType'      => [],
        ];
    }

    /**
     * Walk the rule's condition tree, producing a serialisable representation
     * keyed by the legacy `--`-delimited path. Combine nodes carry their
     * children; leaf nodes carry attribute / operator / value plus a
     * `metaKey` pointing into `$metaByType` for their input rendering.
     *
     * @param array<string, array<string, mixed>> $metaByType
     * @param list<array<string, mixed>>          $newChildOptions
     * @return array<string, mixed>
     */
    private function treeFromCondition(
        ConditionInterface $condition,
        string $path,
        array &$metaByType,
        array $newChildOptions
    ): array {
        $type = (string) $condition->getType();
        if ($condition instanceof CombineCondition) {
            $children = [];
            $idx = 1;
            foreach ((array) $condition->getConditions() as $child) {
                if ($child instanceof ConditionInterface) {
                    $children[] = $this->treeFromCondition(
                        $child,
                        $path . '--' . $idx,
                        $metaByType,
                        $newChildOptions
                    );
                    $idx++;
                }
            }

            return [
                'path'            => $path,
                'isCombine'       => true,
                'type'            => $type,
                'aggregator'      => (string) ($condition->getAggregator() ?: 'all'),
                'value'           => (string) ($condition->getValue() ?: '1'),
                'attribute'       => '',
                'operator'        => '',
                'rawValue'        => '',
                'children'        => $children,
                'newChildOptions' => $newChildOptions,
            ];
        }

        $attribute = (string) $condition->getAttribute();
        $metaKey = $type . '|' . $attribute;
        if (!isset($metaByType[$metaKey])) {
            $metaByType[$metaKey] = $this->buildLeafMeta($condition);
        }

        $value = $condition->getValue();
        $rawValue = is_array($value) ? implode(',', array_map('strval', $value)) : (string) $value;

        return [
            'path'      => $path,
            'isCombine' => false,
            'type'      => $type,
            'attribute' => $attribute,
            'operator'  => (string) $condition->getOperator(),
            'rawValue'  => $rawValue,
            'metaKey'   => $metaKey,
            'children'  => [],
        ];
    }

    /**
     * Per-leaf metadata: human label, allowed operators, input type, and
     * (when applicable) the value-options list. Used by the template to
     * pick which input control to render and which operators to show.
     *
     * @return array{label: string, inputType: string, operators: list<array{value: string, label: string}>, valueOptions: list<array{value: string, label: string}>}
     */
    private function buildLeafMeta(AbstractCondition $condition): array
    {
        // Some attributes (sku, category_ids) return `null` from
        // getValueSelectOptions() because they're chooser-driven rather than
        // backed by a fixed option list — coalesce to [] so normalisation
        // doesn't choke.
        $operators = $condition->getOperatorSelectOptions() ?: [];
        $valueOptions = $condition->getValueSelectOptions() ?: [];
        $attribute = (string) $condition->getAttribute();

        // Identify chooser-driven attributes. `sku` and `category_ids` are
        // the two attributes the legacy widget binds to a popup chooser; the
        // Alpine front-end renders dedicated UI for each.
        $chooserType = '';
        if ($attribute === 'category_ids') {
            $chooserType = 'category-tree';
        } elseif ($attribute === 'sku') {
            $chooserType = 'product-grid';
        }

        return [
            'label'        => (string) $condition->getAttributeName(),
            'inputType'    => (string) $condition->getInputType(),
            'chooserType'  => $chooserType,
            'operators'    => $this->normaliseSelectOptions($operators),
            'valueOptions' => $this->normaliseSelectOptions($valueOptions),
        ];
    }

    /**
     * Walk the new-child select tree and collect every leaf entry's metaKey
     * (the `ClassName|attribute` pair fed to `metaByType`).
     *
     * @param  list<array<string, mixed>> $options
     * @return list<string>
     */
    private function collectLeafTypes(array $options): array
    {
        $keys = [];
        foreach ($options as $entry) {
            $value = $entry['value'] ?? null;
            if (is_array($value)) {
                foreach ($this->collectLeafTypes($value) as $nested) {
                    $keys[] = $nested;
                }
                continue;
            }
            if (is_string($value) && $value !== '' && !str_ends_with($value, 'Combine')) {
                $keys[] = $value;
            }
        }
        return $keys;
    }

    /**
     * Instantiate a leaf condition class with its `attribute` set, so we can
     * read input type / operator subset / value option list. Returns `null`
     * when the class cannot be instantiated (typo'd entry, abstract class).
     *
     * @return array<string, mixed>|null
     */
    private function buildMetaForTypeKey(string $metaKey): ?array
    {
        [$class, $attribute] = array_pad(explode('|', $metaKey, 2), 2, '');
        if ($class === '' || !class_exists($class)) {
            return null;
        }
        try {
            /** @var AbstractCondition $instance */
            $instance = $this->objectManager->create($class);
            if (!$instance instanceof AbstractCondition) {
                return null;
            }
            // Wire the rule so Product-style conditions can resolve their
            // attribute object via the rule's EAV-aware config (mirrors what
            // `NewConditionHtml::execute()` does on the legacy AJAX path).
            $rule = $this->getRule();
            if ($rule !== null) {
                $instance->setRule($rule);
            }
            $instance->setType($class)->setPrefix('conditions');
            if ($attribute !== '') {
                $instance->setAttribute($attribute);
            }
            return $this->buildLeafMeta($instance);
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Hyva rule conditions: failed to build leaf meta',
                ['metaKey' => $metaKey, 'exception' => $e->getMessage()]
            );
            return null;
        }
    }

    /**
     * Drop the placeholder option Magento's parent class injects at the top
     * of `getNewChildSelectOptions()` (a `{value: '', label: 'Please choose
     * a condition to add.'}` entry that doubles up with our select's
     * default `value=""` option).
     *
     * @param  list<array<string, mixed>> $options
     * @return list<array<string, mixed>>
     */
    private function filterPlaceholderOptions(array $options): array
    {
        return array_values(array_filter(
            $options,
            static fn (array $entry): bool => ($entry['value'] ?? null) !== ''
        ));
    }

    /**
     * Coerce Magento's select-option arrays (which mix scalars, optgroup
     * arrays, and `Phrase`/translated labels) into a flat
     * `[{value, label}]` list with optional grouping preserved as a nested
     * `value` array.
     *
     * @param  iterable<int|string, mixed> $options
     * @return list<array<string, mixed>>
     */
    private function normaliseSelectOptions(iterable $options): array
    {
        $out = [];
        foreach ($options as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $value = $entry['value'] ?? null;
            $label = (string) ($entry['label'] ?? '');
            if (is_array($value)) {
                $out[] = [
                    'label' => $label,
                    'value' => $this->normaliseSelectOptions($value),
                ];
                continue;
            }
            $out[] = [
                'value' => (string) ($value ?? ''),
                'label' => $label,
            ];
        }
        return $out;
    }
}
