<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes 2020-present. All rights reserved.
 * This product is licensed per Magento install
 * See https://hyva.io/license
 */
declare(strict_types=1);

namespace Hyva\AdminThemeNext\ViewModel\Catalog;

use Magento\Catalog\Model\Category;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Registry;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\UrlInterface;
use Magento\Ui\Config\DataFactory as UiConfigDataFactory;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\Template;

class CategoryPage implements ArgumentInterface
{
    private const TEMPLATE_TREE_LEVEL = 'Magento_Catalog::catalog/category/tree/level.phtml';
    private const TEMPLATE_FORM_FIELD = 'Magento_Catalog::catalog/category/tree/field.phtml';
    /**
     * @var string[]
     */
    private const BUILTIN_FIELD_CODES = [
        'name',
        'url_key',
        'is_active',
        'include_in_menu',
        'description',
        'display_mode',
        'landing_page',
        'is_anchor',
        'available_sort_by',
        'default_sort_by',
        'filter_price_range',
        'custom_use_parent_settings',
        'custom_apply_to_products',
        'custom_design',
        'page_layout',
        'custom_design_from',
        'custom_design_to',
        'custom_layout_update',
        'custom_layout_update_file',
        'meta_title',
        'meta_keywords',
        'meta_description',
    ];
    /**
     * @var string[]
     */
    private const SYSTEM_ATTRIBUTE_CODES = [
        'attribute_set_id',
        'children_count',
        'created_at',
        'entity_id',
        'level',
        'parent_id',
        'path',
        'position',
        'updated_at',
    ];

    private Registry $registry;
    private RequestInterface $request;
    private UrlInterface $urlBuilder;
    private Json $json;
    private FormKey $formKey;
    private EavConfig $eavConfig;
    private UiConfigDataFactory $uiConfigDataFactory;
    /**
     * @var array<string, AbstractAttribute|false>
     */
    private array $attributeCache = [];
    /**
     * @var array<string, array{label:string,fields:array<int, string>}>|null
     */
    private ?array $uiFieldsetMap = null;
    /**
     * @var array<string, array{group:string,form_element:string,visible:bool}>|null
     */
    private ?array $uiFieldMetaMap = null;

    public function __construct(
        Registry $registry,
        RequestInterface $request,
        UrlInterface $urlBuilder,
        Json $json,
        FormKey $formKey,
        EavConfig $eavConfig,
        UiConfigDataFactory $uiConfigDataFactory
    ) {
        $this->registry = $registry;
        $this->request = $request;
        $this->urlBuilder = $urlBuilder;
        $this->json = $json;
        $this->formKey = $formKey;
        $this->eavConfig = $eavConfig;
        $this->uiConfigDataFactory = $uiConfigDataFactory;
    }

    public function getCurrentCategory(): ?Category
    {
        $category = $this->registry->registry('current_category');
        if ($category instanceof Category) {
            return $category;
        }

        $category = $this->registry->registry('category');
        return $category instanceof Category ? $category : null;
    }

    public function getCurrentCategoryId(): int
    {
        return (int) ($this->getCurrentCategory()?->getId() ?? 0);
    }

    public function getStoreId(): int
    {
        return (int) $this->request->getParam('store', 0);
    }

    public function getParentId(): int
    {
        $requestParent = (int) $this->request->getParam('parent', 0);
        if ($requestParent > 0) {
            return $requestParent;
        }

        return (int) ($this->getCurrentCategory()?->getParentId() ?? 0);
    }

    public function getSaveUrl(): string
    {
        return $this->urlBuilder->getUrl('catalog/category/save', ['store' => $this->getStoreId()]);
    }

    public function getEditUrl(int $categoryId, ?int $storeId = null): string
    {
        $params = ['id' => $categoryId];
        $resolvedStoreId = $storeId ?? $this->getStoreId();
        if ($resolvedStoreId > 0) {
            $params['store'] = $resolvedStoreId;
        }

        return $this->urlBuilder->getUrl('catalog/category/edit', $params);
    }

    public function getEditorUrl(string $fieldCode): string
    {
        $params = ['field' => $fieldCode];
        $storeId = $this->getStoreId();
        if ($storeId > 0) {
            $params['store'] = $storeId;
        }

        return $this->urlBuilder->getUrl('hyva_admin_next/editor/index', $params);
    }

    public function getAddUrl(int $parentId, bool $isRoot = false): string
    {
        $params = ['parent' => $parentId];
        if ($this->getStoreId() > 0) {
            $params['store'] = $this->getStoreId();
        }
        if ($isRoot) {
            $params['is_root'] = 1;
        }

        return $this->urlBuilder->getUrl('catalog/category/add', $params);
    }

    public function getFormKey(): string
    {
        return $this->formKey->getFormKey();
    }

    public function getFieldValue(string $field, string $default = ''): string
    {
        $value = $this->getCurrentCategory()?->getData($field);

        if (is_array($value) || is_object($value)) {
            return $default;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if ($value === null) {
            return $default;
        }

        return (string) $value;
    }

    public function getYesNoValue(string $field, bool $default = true): string
    {
        $fallback = $default ? '1' : '0';
        $value = $this->getFieldValue($field, $fallback);

        return $value === '0' ? '0' : '1';
    }

    /**
     * @return string[]
     */
    public function getFieldArrayValue(string $field): array
    {
        $value = $this->getCurrentCategory()?->getData($field);
        if (is_array($value)) {
            return array_values(array_filter(array_map(static fn ($item): string => (string) $item, $value), static fn (string $item): bool => $item !== ''));
        }

        if (is_string($value) && $value !== '') {
            $parts = array_map('trim', explode(',', $value));
            return array_values(array_filter($parts, static fn (string $item): bool => $item !== ''));
        }

        return [];
    }

    /**
     * @return array<int, array{value:string,label:string}>
     */
    public function getAttributeOptions(string $attributeCode): array
    {
        $attribute = $this->getCategoryAttribute($attributeCode);
        if (!$attribute || !$attribute->usesSource()) {
            return [];
        }

        $options = [];
        foreach ($attribute->getSource()->getAllOptions(false) as $option) {
            if (!is_array($option)) {
                continue;
            }
            $value = isset($option['value']) ? (string) $option['value'] : '';
            $label = isset($option['label']) ? (string) $option['label'] : '';
            if ($value === '') {
                continue;
            }
            $options[] = [
                'value' => $value,
                'label' => $label,
            ];
        }

        return $options;
    }

    public function isOptionSelected(string $attributeCode, string $optionValue): bool
    {
        if ($optionValue === '') {
            return false;
        }

        return in_array($optionValue, $this->getFieldArrayValue($attributeCode), true);
    }

    public function getTreeData(string $treeJson): array
    {
        if ($treeJson === '') {
            return [];
        }

        try {
            $data = $this->json->unserialize($treeJson);
        } catch (\InvalidArgumentException $exception) {
            return [];
        }

        return is_array($data) ? $data : [];
    }

    public function getRootCategoryId(): int
    {
        return Category::TREE_ROOT_ID;
    }

    public function getCurrentCategoryPathIds(): array
    {
        $pathIds = $this->getCurrentCategory()?->getPathIds();
        if (!is_array($pathIds)) {
            return [];
        }

        return array_map('intval', $pathIds);
    }

    public function canShowForm(): bool
    {
        return $this->getCurrentCategory() !== null;
    }

    public function getDefaultName(): string
    {
        $name = $this->getFieldValue('name');
        if ($name !== '') {
            return $name;
        }

        return (string) __('New Category');
    }

    /**
     * @return array<int, array{
     *     title:string,
     *     column:string,
     *     fields:array<int, array{
     *         code:string,
     *         label:string,
     *         type:string,
     *         required?:bool,
     *         span?:string,
     *         rows?:int,
     *         size?:int,
     *         options_attribute?:string,
     *         default_bool?:bool
     *     }>
     * }>
     */
    public function getFormSections(): array
    {
        $sections = [
            [
                'title' => (string) __('General'),
                'column' => 'main',
                'fields' => [
                    ['code' => 'name', 'label' => (string) __('Name'), 'type' => 'text', 'required' => true],
                    ['code' => 'url_key', 'label' => (string) __('URL Key'), 'type' => 'text'],
                    ['code' => 'is_active', 'label' => (string) __('Is Active'), 'type' => 'boolean', 'default_bool' => true],
                    ['code' => 'include_in_menu', 'label' => (string) __('Include in Menu'), 'type' => 'boolean', 'default_bool' => true],
                    ['code' => 'description', 'label' => (string) __('Description'), 'type' => 'textarea', 'rows' => 6, 'span' => 'full'],
                ],
            ],
            [
                'title' => (string) __('Display Settings'),
                'column' => 'side',
                'fields' => [
                    [
                        'code' => 'display_mode',
                        'label' => (string) __('Display Mode'),
                        'type' => 'select',
                        'options_attribute' => 'display_mode',
                    ],
                    [
                        'code' => 'landing_page',
                        'label' => (string) __('CMS Block'),
                        'type' => 'select',
                        'options_attribute' => 'landing_page',
                    ],
                    ['code' => 'is_anchor', 'label' => (string) __('Is Anchor'), 'type' => 'boolean', 'default_bool' => false],
                    [
                        'code' => 'available_sort_by',
                        'label' => (string) __('Available Product Listing Sort By'),
                        'type' => 'multiselect',
                        'options_attribute' => 'available_sort_by',
                        'rows' => 5,
                        'size' => 5,
                        'depends' => [
                            ['field' => 'is_anchor', 'operator' => 'equals', 'value' => '1'],
                        ],
                    ],
                    [
                        'code' => 'default_sort_by',
                        'label' => (string) __('Default Product Listing Sort By'),
                        'type' => 'select',
                        'options_attribute' => 'default_sort_by',
                        'depends' => [
                            ['field' => 'is_anchor', 'operator' => 'equals', 'value' => '1'],
                        ],
                    ],
                    [
                        'code' => 'filter_price_range',
                        'label' => (string) __('Layered Navigation Price Step'),
                        'type' => 'number',
                        'depends' => [
                            ['field' => 'is_anchor', 'operator' => 'equals', 'value' => '1'],
                        ],
                    ],
                ],
            ],
            [
                'title' => (string) __('Design'),
                'column' => 'side',
                'fields' => [
                    ['code' => 'custom_use_parent_settings', 'label' => (string) __('Use Parent Category Settings'), 'type' => 'boolean', 'default_bool' => true],
                    ['code' => 'custom_apply_to_products', 'label' => (string) __('Apply Design to Products'), 'type' => 'boolean', 'default_bool' => false],
                    ['code' => 'custom_design', 'label' => (string) __('New Theme'), 'type' => 'select', 'options_attribute' => 'custom_design'],
                    ['code' => 'page_layout', 'label' => (string) __('Layout'), 'type' => 'select', 'options_attribute' => 'page_layout'],
                    ['code' => 'custom_design_from', 'label' => (string) __('Active From'), 'type' => 'date'],
                    ['code' => 'custom_design_to', 'label' => (string) __('Active To'), 'type' => 'date'],
                    ['code' => 'custom_layout_update', 'label' => (string) __('Layout Update XML'), 'type' => 'textarea', 'rows' => 5],
                    ['code' => 'custom_layout_update_file', 'label' => (string) __('Custom Layout Update'), 'type' => 'select', 'options_attribute' => 'custom_layout_update_file'],
                ],
            ],
            [
                'title' => (string) __('Search Engine Optimization'),
                'column' => 'side',
                'fields' => [
                    ['code' => 'meta_title', 'label' => (string) __('Meta Title'), 'type' => 'text'],
                    ['code' => 'meta_keywords', 'label' => (string) __('Meta Keywords'), 'type' => 'textarea', 'rows' => 3],
                    ['code' => 'meta_description', 'label' => (string) __('Meta Description'), 'type' => 'textarea', 'rows' => 4],
                ],
            ],
        ];

        $customSections = $this->getCustomAttributeSections();
        $sections = $this->mergeCustomSections($sections, $customSections);

        return $sections;
    }

    /**
     * @return array<string, string|array<int, string>>
     */
    public function getFormInitialState(): array
    {
        $state = [];
        foreach ($this->getFormSections() as $section) {
            $fields = is_array($section['fields'] ?? null) ? $section['fields'] : [];
            foreach ($fields as $field) {
                if (!is_array($field)) {
                    continue;
                }
                $code = (string) ($field['code'] ?? '');
                if ($code === '' || array_key_exists($code, $state)) {
                    continue;
                }
                $type = (string) ($field['type'] ?? 'text');
                if ($type === 'multiselect') {
                    $state[$code] = $this->getFieldMultiValue($field);
                    continue;
                }
                $state[$code] = $this->getFieldScalarValue($field);
            }
        }

        return $state;
    }

    /**
     * @param  array<string, mixed> $field
     * @return array<int, array{value:string,label:string}>
     */
    public function getFieldOptions(array $field): array
    {
        $type = (string) ($field['type'] ?? 'text');
        if ($type === 'boolean') {
            return [
                ['value' => '1', 'label' => (string) __('Yes')],
                ['value' => '0', 'label' => (string) __('No')],
            ];
        }

        $attributeCode = (string) ($field['options_attribute'] ?? $field['code'] ?? '');
        if ($attributeCode === '') {
            return [];
        }

        $options = $this->getAttributeOptions($attributeCode);
        if ($attributeCode === 'available_sort_by' && $options !== [] && $this->getFieldArrayValue('available_sort_by') === []) {
            return $options;
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $field
     */
    public function getFieldInputName(array $field): string
    {
        $code = (string) ($field['code'] ?? '');
        $type = (string) ($field['type'] ?? 'text');

        return $type === 'multiselect' ? $code . '[]' : $code;
    }

    /**
     * @param array<string, mixed> $field
     */
    public function getHtmlInputType(array $field): string
    {
        $type = (string) ($field['type'] ?? 'text');

        return match ($type) {
            'date' => 'date',
            'number' => 'number',
            default => 'text',
        };
    }

    /**
     * @param array<string, mixed> $field
     */
    public function getFieldScalarValue(array $field): string
    {
        $code = (string) ($field['code'] ?? '');
        $type = (string) ($field['type'] ?? 'text');

        if ($code === '') {
            return '';
        }

        if ($type === 'boolean') {
            return $this->getYesNoValue($code, (bool) ($field['default_bool'] ?? false));
        }

        if ($type === 'select' && $code === 'default_sort_by') {
            $currentValue = $this->getFieldValue($code);
            if ($currentValue !== '') {
                return $currentValue;
            }
            $availableValues = $this->getFieldArrayValue('available_sort_by');
            if ($availableValues !== []) {
                return (string) reset($availableValues);
            }
        }

        return $this->getFieldValue($code);
    }

    /**
     * @param  array<string, mixed> $field
     * @return string[]
     */
    public function getFieldMultiValue(array $field): array
    {
        $code = (string) ($field['code'] ?? '');
        if ($code === '') {
            return [];
        }

        $values = $this->getFieldArrayValue($code);
        if ($code === 'available_sort_by' && $values === []) {
            $options = $this->getFieldOptions($field);
            return array_values(array_map(static fn (array $option): string => (string) $option['value'], $options));
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $field
     */
    public function renderFormField(AbstractBlock $parentBlock, array $field): string
    {
        return (string) $parentBlock->getLayout()
            ->createBlock(Template::class)
            ->setTemplate(self::TEMPLATE_FORM_FIELD)
            ->setData('view_model', $this)
            ->setData('field', $field)
            ->toHtml();
    }

    /**
     * @param array<string, mixed> $field
     */
    public function getFieldVisibilityExpression(array $field): string
    {
        $depends = $field['depends'] ?? null;
        if (!is_array($depends) || $depends === []) {
            return '';
        }

        $conditions = [];
        foreach ($depends as $condition) {
            if (!is_array($condition)) {
                continue;
            }
            $expression = $this->buildConditionExpression($condition);
            if ($expression !== '') {
                $conditions[] = '(' . $expression . ')';
            }
        }

        if ($conditions === []) {
            return '';
        }

        return implode(' && ', $conditions);
    }

    /**
     * @param array<string, mixed> $field
     */
    public function getFieldDisabledExpression(array $field): string
    {
        $visibilityExpression = $this->getFieldVisibilityExpression($field);
        if ($visibilityExpression === '') {
            return '';
        }

        return '!' . '(' . $visibilityExpression . ')';
    }

    public function renderTreeLevel(
        AbstractBlock $parentBlock,
        array $nodes,
        int $depth,
        int $currentCategoryId,
        array $currentPathIds
    ): string {
        return (string) $parentBlock->getLayout()
            ->createBlock(Template::class)
            ->setTemplate(self::TEMPLATE_TREE_LEVEL)
            ->setData('view_model', $this)
            ->setData('nodes', $nodes)
            ->setData('depth', $depth)
            ->setData('current_category_id', $currentCategoryId)
            ->setData('current_path_ids', $currentPathIds)
            ->toHtml();
    }

    private function getCategoryAttribute(string $attributeCode): ?AbstractAttribute
    {
        if ($attributeCode === '') {
            return null;
        }

        if (array_key_exists($attributeCode, $this->attributeCache)) {
            $cachedAttribute = $this->attributeCache[$attributeCode];
            return $cachedAttribute === false ? null : $cachedAttribute;
        }

        try {
            $attribute = $this->eavConfig->getAttribute(Category::ENTITY, $attributeCode);
        } catch (\Throwable $exception) {
            $this->attributeCache[$attributeCode] = false;
            return null;
        }

        if (!$attribute instanceof AbstractAttribute || !$attribute->getId()) {
            $this->attributeCache[$attributeCode] = false;
            return null;
        }

        $this->attributeCache[$attributeCode] = $attribute;
        return $attribute;
    }

    /**
     * @return array<int, array{
     *     code:string,
     *     label:string,
     *     type:string,
     *     required?:bool,
     *     rows?:int,
     *     options_attribute?:string
     * }>
     */
    /**
     * @return array<int, array{
     *     title:string,
     *     column:string,
     *     fields:array<int, array<string, mixed>>
     * }>
     */
    private function getCustomAttributeSections(): array
    {
        $groupedFields = [];
        $uiFieldsetMap = $this->getUiFieldsetMap();
        $uiFieldMetaMap = $this->getUiFieldMetaMap();

        foreach ($this->getAllCategoryAttributes() as $attribute) {
            if (!$attribute instanceof AbstractAttribute) {
                continue;
            }

            $code = (string) $attribute->getAttributeCode();
            if ($code === '' || in_array($code, self::BUILTIN_FIELD_CODES, true)) {
                continue;
            }

            if (in_array($code, self::SYSTEM_ATTRIBUTE_CODES, true)) {
                continue;
            }

            $uiMeta = $uiFieldMetaMap[$code] ?? ['group' => '', 'form_element' => '', 'visible' => false];
            $hasUiPlacement = isset($uiFieldMetaMap[$code]) && (bool) ($uiMeta['visible'] ?? false);
            $isUserDefined = (bool) $attribute->getIsUserDefined();
            if (!$hasUiPlacement && !$isUserDefined) {
                continue;
            }

            $frontendInput = (string) $attribute->getFrontendInput();
            $uiFormElement = (string) ($uiMeta['form_element'] ?? '');
            $type = $this->mapFrontendInputToFieldType($frontendInput, $uiFormElement);
            $label = (string) $attribute->getStoreLabel();
            if ($label === '') {
                $label = (string) $attribute->getDefaultFrontendLabel();
            }
            if ($label === '') {
                $label = $code;
            }

            $field = [
                'code' => $code,
                'label' => $label,
                'type' => $type,
                'required' => (bool) $attribute->getIsRequired(),
            ];

            if ($type === 'select' || $type === 'multiselect') {
                $field['options_attribute'] = $code;
            }
            if ($type === 'textarea' || $type === 'wysiwyg') {
                $field['rows'] = $type === 'wysiwyg' ? 12 : 8;
                $field['span'] = 'full';
            }

            $groupCode = (string) ($uiMeta['group'] ?? '');
            if ($groupCode === '' || !isset($uiFieldsetMap[$groupCode])) {
                $groupCode = 'custom_attributes';
            }

            if (!isset($groupedFields[$groupCode])) {
                $groupedFields[$groupCode] = [];
            }
            $groupedFields[$groupCode][(int) $attribute->getSortOrder()] = $field;
        }

        if ($groupedFields === []) {
            return [];
        }

        $sections = [];
        foreach ($groupedFields as $groupCode => $fields) {
            ksort($fields);
            $sectionLabel = $uiFieldsetMap[$groupCode]['label'] ?? (string) __('Custom Attributes');
            $sections[] = [
                'title' => $sectionLabel,
                'column' => 'main',
                'fields' => array_values($fields),
            ];
        }

        return $sections;
    }

    private function mapFrontendInputToFieldType(string $frontendInput, string $uiFormElement = ''): string
    {
        if ($uiFormElement === 'wysiwyg') {
            return 'wysiwyg';
        }

        return match ($frontendInput) {
            'textarea' => 'textarea',
            'select' => 'select',
            'multiselect' => 'multiselect',
            'media_image' => 'image',
            'boolean' => 'boolean',
            default => 'text',
        };
    }

    /**
     * @param  array<int, array<string, mixed>> $baseSections
     * @param  array<int, array<string, mixed>> $customSections
     * @return array<int, array<string, mixed>>
     */
    private function mergeCustomSections(array $baseSections, array $customSections): array
    {
        foreach ($customSections as $customSection) {
            if (!is_array($customSection)) {
                continue;
            }

            $customTitle = (string) ($customSection['title'] ?? '');
            $customColumn = (string) ($customSection['column'] ?? 'main');
            $customFields = is_array($customSection['fields'] ?? null) ? $customSection['fields'] : [];
            if ($customTitle === '' || $customFields === []) {
                continue;
            }

            $merged = false;
            foreach ($baseSections as $index => $baseSection) {
                if (!is_array($baseSection)) {
                    continue;
                }
                $baseTitle = (string) ($baseSection['title'] ?? '');
                $baseColumn = (string) ($baseSection['column'] ?? 'main');
                if ($baseTitle !== $customTitle || $baseColumn !== $customColumn) {
                    continue;
                }

                $existingFields = is_array($baseSection['fields'] ?? null) ? $baseSection['fields'] : [];
                $existingCodes = [];
                foreach ($existingFields as $existingField) {
                    if (is_array($existingField)) {
                        $existingCodes[] = (string) ($existingField['code'] ?? '');
                    }
                }

                foreach ($customFields as $customField) {
                    if (!is_array($customField)) {
                        continue;
                    }
                    $customCode = (string) ($customField['code'] ?? '');
                    if ($customCode !== '' && in_array($customCode, $existingCodes, true)) {
                        continue;
                    }
                    $existingFields[] = $customField;
                }

                $baseSections[$index]['fields'] = $existingFields;
                $merged = true;
                break;
            }

            if (!$merged) {
                $baseSections[] = $customSection;
            }
        }

        return $baseSections;
    }

    /**
     * @return array<string, array{label:string,fields:array<int, string>}>
     */
    private function getUiFieldsetMap(): array
    {
        if ($this->uiFieldsetMap !== null) {
            return $this->uiFieldsetMap;
        }

        $this->uiFieldsetMap = [];
        $uiConfig = $this->getCategoryUiConfig();
        $groups = is_array($uiConfig['children'] ?? null) ? $uiConfig['children'] : [];

        foreach ($groups as $groupCode => $groupNode) {
            if (!is_array($groupNode)) {
                continue;
            }

            if (($groupNode['arguments']['data']['config']['componentDisabled'] ?? false) === true) {
                continue;
            }

            $groupLabel = (string) ($groupNode['arguments']['data']['config']['label'] ?? '');
            if ($groupLabel === '') {
                $groupLabel = ucwords(str_replace('_', ' ', (string) $groupCode));
            }

            $fieldCodes = [];
            $children = is_array($groupNode['children'] ?? null) ? $groupNode['children'] : [];
            foreach ($children as $fieldCode => $fieldNode) {
                if (!is_array($fieldNode)) {
                    continue;
                }
                $nestedChildren = is_array($fieldNode['children'] ?? null) ? $fieldNode['children'] : [];
                if ($nestedChildren !== []) {
                    foreach (array_keys($nestedChildren) as $nestedFieldCode) {
                        $fieldCodes[] = (string) $nestedFieldCode;
                    }
                    continue;
                }
                $fieldCodes[] = (string) $fieldCode;
            }

            $this->uiFieldsetMap[(string) $groupCode] = [
                'label' => $groupLabel,
                'fields' => $fieldCodes,
            ];
        }

        return $this->uiFieldsetMap;
    }

    /**
     * @return array<string, array{group:string,form_element:string,visible:bool}>
     */
    private function getUiFieldMetaMap(): array
    {
        if ($this->uiFieldMetaMap !== null) {
            return $this->uiFieldMetaMap;
        }

        $this->uiFieldMetaMap = [];
        $uiConfig = $this->getCategoryUiConfig();
        $groups = is_array($uiConfig['children'] ?? null) ? $uiConfig['children'] : [];

        foreach ($groups as $groupCode => $groupNode) {
            if (!is_array($groupNode)) {
                continue;
            }

            $children = is_array($groupNode['children'] ?? null) ? $groupNode['children'] : [];
            foreach ($children as $fieldCode => $fieldNode) {
                if (!is_array($fieldNode)) {
                    continue;
                }

                $formElement = (string) ($fieldNode['arguments']['data']['config']['formElement'] ?? '');
                $visible = (bool) ($fieldNode['arguments']['data']['config']['visible'] ?? true);
                $this->uiFieldMetaMap[(string) $fieldCode] = [
                    'group' => (string) $groupCode,
                    'form_element' => $formElement,
                    'visible' => $visible,
                ];

                $nestedChildren = is_array($fieldNode['children'] ?? null) ? $fieldNode['children'] : [];
                foreach ($nestedChildren as $nestedFieldCode => $nestedFieldNode) {
                    if (!is_array($nestedFieldNode)) {
                        continue;
                    }
                    $nestedFormElement = (string) ($nestedFieldNode['arguments']['data']['config']['formElement'] ?? '');
                    $nestedVisible = (bool) ($nestedFieldNode['arguments']['data']['config']['visible'] ?? true);
                    $this->uiFieldMetaMap[(string) $nestedFieldCode] = [
                        'group' => (string) $groupCode,
                        'form_element' => $nestedFormElement,
                        'visible' => $nestedVisible,
                    ];
                }
            }
        }

        return $this->uiFieldMetaMap;
    }

    /**
     * @return array<string, mixed>
     */
    private function getCategoryUiConfig(): array
    {
        try {
            $config = $this->uiConfigDataFactory
                ->create(['componentName' => 'category_form'])
                ->get('category_form');
        } catch (\Throwable $exception) {
            return [];
        }

        return is_array($config) ? $config : [];
    }

    /**
     * @return AbstractAttribute[]
     */
    private function getAllCategoryAttributes(): array
    {
        try {
            $attributes = $this->eavConfig->getEntityAttributes(Category::ENTITY);
        } catch (\Throwable $exception) {
            return [];
        }

        if (!is_array($attributes)) {
            return [];
        }

        return array_values(array_filter($attributes, static fn ($attribute): bool => $attribute instanceof AbstractAttribute));
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function buildConditionExpression(array $condition): string
    {
        $field = (string) ($condition['field'] ?? '');
        $operator = (string) ($condition['operator'] ?? 'equals');
        $value = isset($condition['value']) ? (string) $condition['value'] : '';
        if ($field === '') {
            return '';
        }

        $fieldType = $this->getFieldTypeByCode($field);
        $fieldExpr = 'formState[' . $this->json->serialize($field) . ']';
        $isArrayExpr = 'Array.isArray(' . $fieldExpr . ')';
        $valueExpr = $this->json->serialize($value);

        if ($fieldType === 'multiselect') {
            if ($operator === 'not_empty') {
                return $isArrayExpr . ' && ' . $fieldExpr . '.length > 0';
            }
            if ($operator === 'empty') {
                return '!' . '(' . $isArrayExpr . ' && ' . $fieldExpr . '.length > 0' . ')';
            }
            if ($operator === 'not_equals') {
                return '!' . '(' . $isArrayExpr . ' && ' . $fieldExpr . '.includes(' . $valueExpr . ')' . ')';
            }
            return $isArrayExpr . ' && ' . $fieldExpr . '.includes(' . $valueExpr . ')';
        }

        $scalarExpr = "String(" . $fieldExpr . " || '')";
        if ($operator === 'not_empty') {
            return $scalarExpr . " !== ''";
        }
        if ($operator === 'empty') {
            return $scalarExpr . " === ''";
        }
        if ($operator === 'not_equals') {
            return $scalarExpr . ' !== ' . $valueExpr;
        }

        return $scalarExpr . ' === ' . $valueExpr;
    }

    private function getFieldTypeByCode(string $code): string
    {
        foreach ($this->getFormSections() as $section) {
            $fields = is_array($section['fields'] ?? null) ? $section['fields'] : [];
            foreach ($fields as $field) {
                if (!is_array($field)) {
                    continue;
                }
                if ((string) ($field['code'] ?? '') === $code) {
                    return (string) ($field['type'] ?? 'text');
                }
            }
        }

        return 'text';
    }
}
