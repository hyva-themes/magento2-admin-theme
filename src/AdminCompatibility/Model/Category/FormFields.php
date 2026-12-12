<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\SelectInitialValue;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Catalog\Model\Category;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use Magento\Ui\Component\Modal;

class FormFields
{
    private const COMPONENTS = [
        'input' => 'Magento_Ui/js/form/element/abstract',
        'textarea' => 'Magento_Ui/js/form/element/textarea',
        'select' => 'Magento_Ui/js/form/element/select',
        'multiselect' => 'Magento_Ui/js/form/element/multiselect',
        'checkbox' => 'Magento_Ui/js/form/element/single-checkbox',
        'hidden' => 'Magento_Ui/js/form/element/abstract',
        'date' => 'Magento_Ui/js/form/element/date',
    ];

    private const CONFIG_FIELDS = ['available_sort_by', 'default_sort_by', 'filter_price_range'];
    private const IDENTITY_FIELDS = ['id', 'parent', 'path', 'level', 'store_id'];
    private const LEGACY_CONTENT = [
        'image' => 'Magento_Ui/js/form/element/image-uploader',
    ];

    /**
     * Category form fields, with module groups and content previews that keep the original page.
     *
     * @param DesignFields $designFields
     * @param Description $description
     * @param FallbackDiagnostics $diagnostics
     * @param FieldExtensions $extensions
     * @param InheritedSettings $inherited
     * @param string[] $legacyGroups Fieldsets listed as sections that open on the original page.
     * @param array<string,string> $legacyContent Content controls by name, shown as a link to the original page.
     * @param array<string,string> $legacyNotes One line on what a listed fieldset is for, by fieldset name.
     */
    public function __construct(
        private readonly DesignFields $designFields,
        private readonly Description $description,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly FieldExtensions $extensions,
        private readonly InheritedSettings $inherited,
        private readonly array $legacyGroups = [],
        private readonly array $legacyContent = [],
        private readonly array $legacyNotes = []
    ) {
    }

    /**
     * Groups of category fields with the posted names and input count, or null when a group is not supported.
     *
     * @param UiComponentInterface $form
     * @param array $record
     * @param Category $category
     * @return array<string, mixed>|null
     */
    public function prepare(UiComponentInterface $form, array $record, Category $category): ?array
    {
        $groups = [];
        $legacy = [];
        $assignments = null;
        $names = array_fill_keys(['entity_id', 'store_id', 'form_key', 'parent', 'category_products'], true);
        $inputCount = 0;
        foreach ($this->ordered($form) as $name => $group) {
            $config = (array) $group->getData('config');
            if ($group instanceof DataSource || !$this->isVisible($config)) {
                continue;
            }
            if ($this->isIndependentModal($group, $config)) {
                continue;
            }
            if (!$group instanceof Fieldset || !in_array($group->getData('config/dataScope'), ['', null], true)) {
                $this->diagnostics->record('form-group-unsupported', [
                    'component' => 'category_form', 'group' => $name, 'class' => $group::class,
                    'control' => $config['component'] ?? '',
                ]);
                return null;
            }
            $label = (string) $group->getData('config/label');
            if (in_array($name, $this->legacyGroups, true)) {
                $legacy[] = ['id' => $name, 'label' => $label, 'note' => (string) ($this->legacyNotes[$name] ?? '')];
                continue;
            }
            if ($this->hasBehavior($config)) {
                $this->diagnostics->record('form-group-unsupported', [
                    'component' => 'category_form', 'group' => $name, 'control' => $config['component'] ?? '',
                ]);
                return null;
            }
            if ($this->designFields->isGroup($name) && !$this->designFields->canEdit()) {
                continue;
            }
            if ($name === 'assign_products') {
                $assignments = $label ?: (string) __('Products in Category');
                continue;
            }

            $fields = $this->fields($group, $name, $record, $category);
            if ($fields === null) {
                return null;
            }
            if ($name === 'content') {
                foreach (array_keys($this->legacyContent) as $control) {
                    $preview = $group->getComponent($control);
                    if ($preview && $this->isVisible((array) $preview->getData('config'))) {
                        $legacy[] = [
                            'id' => $name,
                            'label' => (string) ($preview->getData('config/label') ?: __('Content'))
                        ];
                    }
                }
            }
            foreach ($fields as $field) {
                $fieldNames = [$field['name']];
                if (isset($field['inherit'])) {
                    $fieldNames[] = $field['inherit']['name'];
                    $inputCount++;
                }
                foreach ($fieldNames as $fieldName) {
                    if (isset($names[$fieldName])) {
                        return null;
                    }
                    $names[$fieldName] = true;
                }
                $inputCount += match ($field['type']) {
                    'checkbox' => 2,
                    'multiselect' => count($field['options'], COUNT_RECURSIVE) + 1,
                    default => 1,
                };
            }
            if ($fields) {
                $groups[] = ['id' => $name, 'label' => $label ?: (string) __('General'), 'fields' => $fields];
            }
        }

        return $groups ? [
            'groups' => $groups, 'legacySections' => $legacy, 'names' => $names,
            'inputCount' => $inputCount, 'assignments' => $assignments,
        ] : null;
    }

    /**
     * Fields of one fieldset in sort order, or null when one is not supported.
     *
     * @param UiComponentInterface $group
     * @param string $section
     * @param array $record
     * @param Category $category
     * @return array<int, array<string, mixed>>|null
     */
    private function fields(UiComponentInterface $group, string $section, array $record, Category $category): ?array
    {
        $fields = [];
        $legacyContent = self::LEGACY_CONTENT + $this->legacyContent;
        foreach ($this->ordered($group) as $name => $child) {
            $config = $this->extensions->configuration($child);
            if (!empty($config['componentDisabled'])
                || (!($config['visible'] ?? true) && ($config['formElement'] ?? '') !== 'hidden')
            ) {
                continue;
            }
            if ($section === 'general' && ($config['formElement'] ?? '') === 'hidden'
                && in_array($name, self::IDENTITY_FIELDS, true)
            ) {
                continue;
            }
            if ($section === 'content' && $name === 'description' && $child instanceof Field
                && !$child->getChildComponents()
            ) {
                $description = $this->description->prepare($config, $record, $category);
                if ($description === null) {
                    $this->diagnostics->record('form-field-unsupported', [
                        'component' => 'category_form', 'group' => $section, 'field' => $name, 'class' => $child::class,
                        'control' => $config['component'] ?? '',
                    ]);
                    return null;
                }
                $fields[] = $description;
                continue;
            }
            if ($section === 'content' && isset($legacyContent[$name])
                && in_array($config['component'] ?? '', (array) $legacyContent[$name], true)
            ) {
                continue;
            }
            if ($child instanceof Container && ($config['component'] ?? '') === 'Magento_Ui/js/form/components/group'
                && empty($config['dataScope']) && !$this->hasBehavior($config)
            ) {
                $nested = $this->fields($child, $section, $record, $category);
                if ($nested === null) {
                    return null;
                }
                $fields = [...$fields, ...$nested];
                continue;
            }
            if (!$child instanceof Field || $child->getChildComponents()) {
                $this->diagnostics->record('form-field-unsupported', [
                    'component' => 'category_form', 'group' => $section, 'field' => $name, 'class' => $child::class,
                    'control' => $config['component'] ?? '',
                ]);
                return null;
            }
            $scope = (string) ($config['dataScope'] ?? '');
            $designGroup = $this->designFields->isGroup($section);
            $parentControlled = $designGroup && $this->designFields->usesParent($scope);
            if ($parentControlled) {
                $config = $this->designFields->normalizeParentField($scope, $config);
                if ($config === null) {
                    return null;
                }
            }
            if ($section === 'display_settings' && str_starts_with($name, 'use_config.')
                && in_array(substr($name, 11), self::CONFIG_FIELDS, true) && $scope === $name
                && ($config['component'] ?? '') === self::COMPONENTS['checkbox']
            ) {
                continue;
            }
            $redirect = $section === 'search_engine_optimization' && $name === 'url_key_create_redirect'
                && ($config['component'] ?? '') === 'Magento_Catalog/js/components/url-key-handle-changes';
            if ($redirect) {
                $originalKey = (string) $category->getOrigData('url_key');
                if (!$category->getId() || (int) $category->getLevel() === 1 || $originalKey === '') {
                    continue;
                }
                $config['component'] = self::COMPONENTS['checkbox'];
                $config['label'] = (string) ($config['description'] ?? __('Create Permanent Redirect for old URL'));
                $config['disabled'] = false;
                $config['valueMap']['true'] = $originalKey;
                $config['value'] = !empty($config['value']) ? $originalKey : '';
            }

            $field = $this->field($config, $scope, $record, $category);
            if ($field === null) {
                $this->diagnostics->record('form-field-unsupported', [
                    'component' => 'category_form', 'group' => $section, 'field' => $name,
                    'control' => $config['component'] ?? '', 'fieldType' => $config['formElement'] ?? '',
                ]);
                return null;
            }
            if ($field['type'] === 'date') {
                $field = $designGroup
                    ? $this->designFields->prepareDate($field, (array) ($config['options'] ?? [])) : null;
                if ($field === null) {
                    return null;
                }
            }
            if ($parentControlled && isset($field['inherit'])) {
                $field['inherit']['parentControlled'] = true;
                $field['inherit']['parentDisabled'] = $this->designFields->parentSettingsEnabled($group, $record);
            }
            if ($redirect) {
                $field['redirectWhenChanged'] = true;
            }
            if ($section === 'display_settings' && in_array($scope, self::CONFIG_FIELDS, true)
                && !$field['disabled']
            ) {
                $checkbox = $group->getChildComponents()['use_config.' . $scope] ?? null;
                $configCheckbox = (array) $checkbox?->getData('config');
                if (($configCheckbox['component'] ?? '') !== self::COMPONENTS['checkbox']
                    || ($configCheckbox['exports']['checked'] ?? '')
                        !== 'ns = ${ $.ns }, index = ' . $scope . ' :disabled'
                ) {
                    return null;
                }
                $field['inherit'] = [
                    'name' => 'use_config[' . $scope . ']',
                    'checked' => !empty($record['use_config'][$scope]),
                    'label' => (string) ($configCheckbox['description'] ?? __('Use Config Settings')),
                    // Magento's box posts "true" or "false" (the record's booleans, as its form serializes them).
                    'value' => 'true',
                    'offValue' => 'false',
                ];
                $field = $this->withInherited($field, (int) $category->getStoreId());
            }
            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * One field from its UI component config, or null when its control or validation is not supported.
     *
     * @param array $config
     * @param string $scope
     * @param array $record
     * @param Category $category
     * @return array<string, mixed>|null
     */
    private function field(array $config, string $scope, array $record, Category $category): ?array
    {
        $config = $this->extensions->prepareField($config);
        if ($config === null) {
            return null;
        }
        $type = (string) ($config['formElement'] ?? '');
        $template = $type === 'hidden' ? 'ui/form/element/hidden' : 'ui/form/field';
        $validation = array_filter((array) ($config['validation'] ?? []));
        $allowedRules = ['required-entry', 'max_text_length', 'validate-zero-or-greater',
            'validate-number', 'validate-digits', 'validate-integer', 'less-than-equals-to', 'validate-trailing-hyphen',
            'no-marginal-whitespace'];
        if ($type === 'date') {
            $allowedRules[] = 'validate-date';
        }
        $component = $config['component'] ?? '';
        $standard = $component === (self::COMPONENTS[$type] ?? null);
        $nativeTemplate = $config['nativePresentation']['nativeTemplate'] ?? (!$standard && is_string($component)
            && isset(self::COMPONENTS[$type]) && $type !== 'hidden'
                ? $this->extensions->template($component, $config) : null);
        $extensionValidation = $this->extensions->validation($type, $validation, $allowedRules);
        if (!preg_match('/\A[a-zA-Z0-9_]+(?:\.[a-zA-Z0-9_]+)*\z/', $scope)
            || (!$standard && $nativeTemplate === null)
            || !in_array($config['source'] ?? '', ['', 'category'], true)
            || ($config['template'] ?? $template) !== $template
            || ($nativeTemplate === null && !empty($config['elementTmpl'])
                && $config['elementTmpl'] !== 'ui/form/element/' . $type)
            || $this->hasBehavior($config)
            || $extensionValidation === null
        ) {
            return null;
        }

        $value = $record;
        $parts = explode('.', $scope);
        foreach ($parts as $part) {
            $value = is_array($value) ? ($value[$part] ?? null) : null;
        }
        $value ??= $config['value'] ?? $config['default'] ?? '';
        if (!is_scalar($value) && !($type === 'multiselect' && is_array($value))) {
            return null;
        }
        $valueMap = (array) ($config['valueMap'] ?? []);
        if ($type === 'checkbox' && (!is_scalar($valueMap['true'] ?? null) || !is_scalar($valueMap['false'] ?? null))) {
            return null;
        }

        $options = (array) ($config['options'] ?? []);
        if ($type === 'select' || $type === 'multiselect') {
            $optionValues = $this->optionValues($options);
            $selected = $type === 'multiselect' && !is_array($value) ? explode(',', (string) $value) : (array) $value;
            if ($optionValues === null || array_filter($selected, static fn ($choice): bool => !is_scalar($choice))
                || array_diff(array_filter(array_map('strval', $selected), 'strlen'), $optionValues)
            ) {
                return null;
            }
            if ($type === 'select') {
                // Magento's select without a caption shows its first option for a missing value, and the form posts it.
                $value = SelectInitialValue::resolve($value, $config, $options);
            }
            if ($type === 'select' && (string) $value === '' && !in_array('', $optionValues, true)) {
                array_unshift(
                    $options,
                    ['value' => '', 'label' => (string) ($config['caption'] ?? __('Please select'))]
                );
            }
        }

        $name = array_shift($parts) . ($parts ? '[' . implode('][', $parts) . ']' : '');
        $lock = $category->isLockedAttribute($scope);
        $service = $config['service']['template'] ?? null;
        $inherit = (int) $category->getStoreId() && $service === 'ui/form/element/helper/service'
            && empty($config['serviceDisabled']) && !$lock;
        if ($service !== null && $service !== 'ui/form/element/helper/service') {
            return null;
        }

        $field = [
            'id' => 'category_' . str_replace('.', '_', $scope),
            'name' => $name,
            'scope' => $scope,
            'scopeLabel' => (string) ($config['scopeLabel'] ?? ''),
            'label' => (string) ($config['label'] ?? $config['description'] ?? ''),
            'notice' => (string) ($config['notice'] ?? ''),
            'type' => $type,
            'value' => is_bool($value) ? (string) (int) $value : $value,
            'valueMap' => array_map(static fn ($entry) => is_bool($entry) ? (string) (int) $entry : $entry, $valueMap),
            'options' => $options,
            'disabled' => $lock || (!$inherit && !empty($config['disabled'])),
            'required' => (bool) ($config['validation']['required-entry'] ?? $config['required'] ?? false),
            'validation' => $validation,
            'omitUntouched' => false,
            'addBefore' => (string) ($config['addbefore'] ?? ''),
            'addAfter' => is_string($config['addafter'] ?? null) ? $config['addafter'] : '',
        ] + ($config['nativePresentation'] ?? []) + $extensionValidation
            + ($nativeTemplate !== null ? ['nativeTemplate' => $nativeTemplate] : []);
        if ($inherit) {
            $field['inherit'] = [
                'name' => 'use_default[' . $scope . ']',
                'checked' => !empty($config['disabled']),
                'label' => (string) __('Use Default Value'),
                'value' => '1',
            ];
        }

        return $field;
    }

    /**
     * While a field uses the configuration, its control shows what the storefront then uses (display only).
     *
     * That is the sort options and default in the Default choice, the price step as the input's placeholder.
     *
     * @param array<string,mixed> $field
     * @param int $storeId
     * @return array<string, mixed>
     */
    private function withInherited(array $field, int $storeId): array
    {
        if ($field['scope'] === 'available_sort_by' && isset($field['toggles']) && is_array($field['toggles'])) {
            $values = $this->optionValues((array) $field['options']) ?? [];
            $sortBy = $this->inherited->sortBy($storeId);
            $on = array_values(array_intersect($sortBy['on'], $values));
            if ($on) {
                $field['toggles']['inherited'] = [
                    'on' => $on, 'default' => in_array($sortBy['default'], $on, true) ? $sortBy['default'] : $on[0],
                ];
            }
        }
        if ($field['scope'] === 'filter_price_range' && !isset($field['placeholder'])) {
            $step = $this->inherited->priceStep($storeId);
            if ($step !== '') {
                $field['placeholder'] = $step;
            }
        }

        return $field;
    }

    /**
     * Whether the component links to others through imports, exports, links, listens or a switcher.
     *
     * @param array $config
     * @return bool
     */
    private function hasBehavior(array $config): bool
    {
        return (bool) array_filter(array_intersect_key($config, array_flip([
            'imports', 'exports', 'links', 'listens', 'switcherConfig',
        ])));
    }

    /**
     * Whether the group is a modal with only empty containers, which the page can leave out.
     *
     * @param UiComponentInterface $group
     * @param array $config
     * @return bool
     */
    private function isIndependentModal(UiComponentInterface $group, array $config): bool
    {
        $modal = $group instanceof Modal
            || ($group instanceof Container && ($config['componentType'] ?? '') === Modal::NAME);
        if (!$modal || ($config['component'] ?? '') !== 'Magento_Ui/js/modal/modal-component'
            || !empty($config['dataScope']) || !empty($config['options']['autoOpen']) || $this->hasBehavior($config)
        ) {
            return false;
        }
        foreach ($group->getChildComponents() as $child) {
            $settings = (array) $child->getData('config');
            if (!$child instanceof Container || $child->getChildComponents()
                || !empty($settings['dataScope']) || $this->hasBehavior($settings)
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the component is visible and not disabled.
     *
     * @param array $config
     * @return bool
     */
    private function isVisible(array $config): bool
    {
        return ($config['visible'] ?? true) && empty($config['componentDisabled']);
    }

    /**
     * Values of the options, one level of option groups included, or null when an option is malformed.
     *
     * @param array $options
     * @param bool $mayGroup
     * @return string[]|null
     */
    private function optionValues(array $options, bool $mayGroup = true): ?array
    {
        $values = [];
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['label'], $option['value'])) {
                return null;
            }
            if (is_scalar($option['value'])) {
                $values[] = (string) $option['value'];
                continue;
            }
            $nested = $mayGroup && is_array($option['value']) ? $this->optionValues($option['value'], false) : null;
            if ($nested === null) {
                return null;
            }
            $values = [...$values, ...$nested];
        }

        return $values;
    }

    /**
     * Child components by name, in sort order.
     *
     * @param UiComponentInterface $element
     * @return array<string, UiComponentInterface>
     */
    private function ordered(UiComponentInterface $element): array
    {
        $parts = $element->getChildComponents();
        uasort($parts, static fn (UiComponentInterface $a, UiComponentInterface $b): int =>
            (int) $a->getData('config/sortOrder') <=> (int) $b->getData('config/sortOrder'));

        return $parts;
    }
}
