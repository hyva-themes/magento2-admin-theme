<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Cms;

use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;

class FormFields
{
    private const PAGE_BUILDER = 'Magento_PageBuilder/js/form/element/wysiwyg';
    private const ELEMENTS = [
        'input' => 'abstract',
        'select' => 'select',
        'multiselect' => 'multiselect',
        'textarea' => 'textarea',
        'checkbox' => 'single-checkbox',
        'date' => 'date',
        'wysiwyg' => 'wysiwyg',
    ];

    private const VALIDATION = [
        'required-entry', 'max_text_length', 'no-marginal-whitespace', 'validate-wysiwyg-content-characters',
        'validate-date', 'validate-date-range',
    ];

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly FieldExtensions $extensions,
        private readonly array $externalEditor = [],
        private readonly array $legacyGroups = []
    ) {
    }

    public function prepare(
        UiComponentInterface $form,
        array $record,
        string $idField,
        int $id,
        array $draft = [],
        bool $allowEditorSelection = true
    ): ?array {
        $groups = [];
        $dates = [];
        $hidden = $id ? [$idField => (string) $id] : [];
        $seen = [$idField => true];
        $values = array_replace($record, $draft);
        $editorField = $this->externalEditor['enabledField'] ?? '';
        $stylesField = $this->externalEditor['stylesField'] ?? '';
        $previewField = $this->externalEditor['previewField'] ?? '';
        $ignoredFields = $this->externalEditor['ignoredFields'] ?? [];
        $group = $form->getComponent($idField === 'page_id' ? 'content' : 'general');
        $liveviewConfig = (array) ($editorField !== '' ? $group?->getComponent($editorField)?->getData('config') : []);
        $selectExisting = $id && $idField === 'page_id' && !empty($this->externalEditor['selectOnExistingPage']);
        $selectEditor = $allowEditorSelection && (!$id || $selectExisting)
            && $liveviewConfig && !$this->isInactive($liveviewConfig);
        $savedLiveview = $id && !empty($record[$editorField]);
        if (!$selectEditor && $editorField !== '') {
            $values[$editorField] = $savedLiveview ? '1' : '0';
        }
        if ($selectEditor && !isset($values[$editorField]) && $idField === 'block_id'
            && !empty($this->externalEditor['blocksEnabledPath'])
            && $this->config->isSetFlag($this->externalEditor['blocksEnabledPath'])
        ) {
            $values[$editorField] = '1';
        }
        $liveview = !empty($values[$editorField]);
        $content = (array) $group?->getComponent('content')?->getData('config');
        $pageBuilder = $this->isPageBuilder($content);
        $rawContent = $values['content'] ?? '';
        if (!is_string($rawContent)) {
            return null;
        }
        $protectedContent = ($liveview && !$selectEditor)
            || (!$pageBuilder && preg_match('/<[^>]+\sdata-content-type\s*=/i', $rawContent));
        $preserveContent = $protectedContent || ($id && $selectEditor);
        $duplicateFields = $preserveContent ? ['content' => $rawContent] : [];
        if ($protectedContent && $liveview) {
            $duplicateFields[$editorField] = '1';
            if ($idField === 'block_id' && $previewField !== '' && isset($record[$previewField])) {
                $duplicateFields[$previewField] = (string) $record[$previewField];
            }
        }
        if ($preserveContent && $stylesField !== '' && isset($record[$stylesField]) && $group?->getComponent($stylesField)) {
            $duplicateFields[$stylesField] = empty($record[$stylesField]) ? '0' : '1';
        }
        $inputCount = $id && $idField === 'page_id' ? 8 : 7;
        $namespace = (string) $form->getContext()->getNamespace();

        foreach ($this->ordered($form) as $group) {
            if ($group instanceof DataSource || in_array($group->getName(), $this->legacyGroups, true)) {
                continue;
            }
            $config = (array) $group->getData('config');
            if (!$group instanceof Fieldset || $this->hasBehavior($config)
                || !empty($config['dataScope']) || !$this->isText($config['label'] ?? '')
            ) {
                $this->diagnostics->record('form-group-unsupported', [
                    'component' => $namespace, 'group' => $group->getName(), 'class' => $group::class,
                    'control' => $config['component'] ?? '',
                ]);
                return null;
            }

            $fields = [];
            foreach ($this->ordered($group) as $child) {
                $configField = $this->extensions->configuration($child);
                $name = $configField['dataScope'] ?? $child->getName();
                if (in_array($child->getName(), [$editorField, $stylesField], true)) {
                    $allowed = $name === $editorField ? $selectEditor : !$protectedContent && !$this->isInactive($configField);
                    if ($allowed) {
                        if (!$child instanceof Field || ($field = $this->field($configField, $name, $values, $namespace)) === null
                            || $field['type'] !== 'checkbox'
                        ) {
                            return null;
                        }
                        if ($name === $editorField && !empty($this->externalEditor['toggleLabel'])) {
                            $field['label'] = (string) __($this->externalEditor['toggleLabel']);
                        }
                        $fields[] = $field;
                        $inputCount += 2;
                    } elseif (!$id && $name === $stylesField && isset($configField['default'])) {
                        $hidden[$stylesField] = (string) $configField['default'];
                    }
                    continue;
                }
                if ($selectEditor && $idField === 'block_id' && $child->getName() === $previewField
                    && !$this->isInactive($configField)
                ) {
                    if (!$child instanceof Field || $this->hasBehavior($configField)) {
                        return null;
                    }
                    $field = $this->field($configField, $name, $values, $namespace);
                    if ($field === null) {
                        return null;
                    }
                    $fields[] = $field;
                    $inputCount++;
                    continue;
                }
                if (in_array($child->getName(), [$idField, $previewField, ...$ignoredFields], true)) {
                    continue;
                }
                if (!$child instanceof Field || !is_string($name) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $name)
                    || in_array($name, ['form_key', 'back', 'stores', 'page_id', 'block_id'], true)
                    || isset($seen[$name]) || $this->hasBehavior($configField)
                ) {
                    $this->diagnostics->record('form-field-unsupported', [
                        'component' => $namespace, 'group' => $group->getName(), 'field' => $child->getName(),
                        'class' => $child::class, 'control' => $configField['component'] ?? '',
                    ]);
                    return null;
                }
                $seen[$name] = true;

                if ($name === 'content' && $protectedContent) {
                    if (!$this->isSupportedWysiwyg($configField)) {
                        return null;
                    }
                    continue;
                }

                $inactive = $this->isInactive($config) || $this->isInactive($configField);
                $field = $this->field($configField, $name, $inactive ? $record : $values, $namespace);
                if ($field === null && !$inactive && array_key_exists($name, $draft)) {
                    $field = $this->field($configField, $name, $record, $namespace);
                    if ($field !== null) {
                        $field['notice'] = trim($field['notice'] . ' ' . __('The submitted value is no longer available.'));
                    }
                }
                if ($field === null) {
                    $this->diagnostics->record('form-field-unsupported', [
                        'component' => $namespace, 'group' => $group->getName(), 'field' => $child->getName(),
                        'control' => $configField['component'] ?? '', 'fieldType' => $configField['formElement'] ?? '',
                    ]);
                    return null;
                }
                if (!$inactive && array_key_exists($name, $draft) && (!empty($field['displayText']) || !empty($field['readOnly']))) {
                    $field = $this->field($configField, $name, $record, $namespace);
                    if ($field === null) {
                        return null;
                    }
                }
                if ($field['type'] === 'date') {
                    $dates[$name] = $field['validation']['validate-date-range'] ?? '';
                }
                $showDisabled = !empty($configField['disabled']) && empty($configField['componentDisabled'])
                    && ($configField['visible'] ?? true) && !$this->isInactive($config)
                    && in_array($field['type'], ['input', 'textarea'], true);
                if ($showDisabled) {
                    $field['disabled'] = true;
                    $field['preserveDisabled'] = true;
                } elseif ($inactive) {
                    if (isset($record[$name])) {
                        $hidden[$name] = $field['value'];
                        $inputCount += is_array($field['value']) ? count($field['value']) : 1;
                    }
                    continue;
                }
                $fields[] = $field;
                $inputCount += $field['type'] === 'multiselect' ? count($field['optionValues']) : 2;
            }
            if ($fields) {
                $groups[] = [
                    'id' => 'hyva-admin-cms-section-' . $group->getName(),
                    'label' => (string) (($config['label'] ?? '') ?: __('General')),
                    'fields' => $fields,
                ];
            }
        }

        $limit = (int) ini_get('max_input_vars');
        if (!isset($seen['title'], $seen['content'], $seen['store_id']) || !$groups || ($limit > 0 && $inputCount > $limit)) {
            $this->diagnostics->record($limit > 0 && $inputCount > $limit ? 'form-input-limit-exceeded' : 'form-required-controls-missing', [
                'component' => $namespace,
            ]);
            return null;
        }
        foreach ($dates as $start) {
            if ($start !== '' && (!is_string($start) || !array_key_exists($start, $dates))) {
                return null;
            }
        }

        return [
            'groups' => $groups,
            'hidden' => $hidden,
            'dates' => $dates,
            'protectedContent' => (bool) $protectedContent,
            'duplicateFields' => $duplicateFields,
            'selectEditor' => (bool) $selectEditor,
            'editorField' => $editorField,
            'previewField' => $previewField,
            'editorContentFields' => array_filter(['content', $stylesField, $previewField]),
            'liveview' => $liveview,
            'savedLiveview' => $savedLiveview,
            'pageBuilder' => $pageBuilder,
        ];
    }

    private function field(array $config, string $name, array $record, string $namespace): ?array
    {
        $config = $this->extensions->prepareField($config);
        if ($config === null) {
            return null;
        }
        $element = $config['formElement'] ?? null;
        if (!is_string($element) || !isset(self::ELEMENTS[$element])) {
            return null;
        }
        $expected = 'Magento_Ui/js/form/element/' . self::ELEMENTS[$element];
        $label = $config['label'] ?? '';
        $notice = $config['notice'] ?? '';
        $validation = $config['validation'] ?? [];
        if (!$this->isText($label) || !$this->isText($notice) || !is_array($validation)) {
            return null;
        }
        $component = $config['component'] ?? '';
        $standard = $component === $expected || $this->isSupportedWysiwyg($config);
        $template = $config['nativePresentation']['nativeTemplate'] ?? (!$standard && is_string($component)
            ? $this->extensions->template($component, $config) : null);
        $constraints = $this->extensions->validation($element, $validation, self::VALIDATION, $namespace . '.' . $name);
        if ((!$standard && $template === null) || $constraints === null) {
            return null;
        }

        $value = $record[$name] ?? $config['value'] ?? $config['default'] ?? '';
        $options = [];
        $optionValues = [];
        $valueMap = $config['valueMap'] ?? [];
        if (in_array($element, ['select', 'multiselect'], true)) {
            $result = $this->options($config, $element, $value);
            if ($result === null) {
                return null;
            }
            [$options, $optionValues, $value] = $result;
        } elseif (!is_scalar($value)) {
            return null;
        } elseif ($element === 'checkbox'
            && (!isset($valueMap['true'], $valueMap['false']) || !is_scalar($valueMap['true']) || !is_scalar($valueMap['false']))
        ) {
            return null;
        } elseif ($element === 'date') {
            if (!empty($config['options']['showsTime']) || !empty($config['options']['timeOnly'])) {
                return null;
            }
            if ($value !== '' && (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
                || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)))
            ) {
                return null;
            }
        }

        return [
            'type' => $element,
            'id' => 'hyva-admin-cms-field-' . $name,
            'name' => $name,
            'scope' => $name,
            'scopeLabel' => '',
            'label' => (string) ($label ?: ($name === 'content' ? __('Content') : $name)),
            'notice' => $element === 'wysiwyg' ? '' : (string) $notice,
            'value' => $value,
            'required' => !empty($validation['required-entry']),
            'disabled' => false,
            'omitUntouched' => false,
            'omitEmptySentinel' => $name === 'store_id',
            'validation' => $validation,
            'options' => $options,
            'optionValues' => $optionValues,
            'valueMap' => $valueMap,
            'allowUtf8mb4' => ($config['validationParams']['allowUtf8mb4'] ?? false) === true,
            'allowVariables' => (bool) ($config['wysiwygConfigData']['add_variables'] ?? true),
            'allowTables' => $element === 'wysiwyg',
            'pageBuilder' => $element === 'wysiwyg' && $this->isPageBuilder($config),
            'visualMode' => $element === 'wysiwyg' && !$this->isPageBuilder($config) && ($config['wysiwyg'] ?? false) ? 'default' : '',
        ] + ($config['nativePresentation'] ?? []) + $constraints + ($template === null ? [] : ['nativeTemplate' => $template]);
    }

    private function options(array $config, string $element, mixed $value): ?array
    {
        $options = $config['options'] ?? null;
        if (!is_array($options)) {
            return null;
        }
        $caption = $config['caption'] ?? null;
        $values = [];
        foreach (PickerConfig::optionGroups($options) as $group) {
            foreach ($group as $option) {
                if (!isset($option['value'], $option['label']) || !is_scalar($option['value']) || !$this->isText($option['label'])) {
                    return null;
                }
                if (empty($option['disabled'])) {
                    $values[] = (string) $option['value'];
                }
            }
        }
        if ($element === 'multiselect') {
            $selection = is_array($value) ? $value : [$value];
            if (array_filter($selection, static fn ($selected) => !is_scalar($selected))
                || array_diff(array_map('strval', $selection), $values)
            ) {
                return null;
            }

            return [$options, $values, $selection];
        }
        if (!is_scalar($value)) {
            return null;
        }
        if ($this->isText($caption) && !in_array('', $values, true)) {
            $options = [['label' => $caption, 'value' => ''], ...$options];
            $values[] = '';
        }
        if (!in_array((string) $value, $values, true)) {
            if ((string) $value !== '') {
                return null;
            }
            $options = [['label' => $this->isText($caption) ? $caption : __('Please select'), 'value' => ''], ...$options];
        }

        return [$options, $values, $value];
    }

    private function isSupportedWysiwyg(array $config): bool
    {
        return ($config['formElement'] ?? '') === 'wysiwyg' && in_array($config['component'] ?? '', [
            'Magento_Ui/js/form/element/wysiwyg', 'Magento_PageBuilder/js/form/element/wysiwyg',
        ], true);
    }

    private function isPageBuilder(array $config): bool
    {
        return $this->config->isSetFlag('cms/pagebuilder/enabled')
            && ($config['component'] ?? null) === self::PAGE_BUILDER
            && ($config['wysiwygConfigData']['is_pagebuilder_enabled'] ?? true);
    }

    private function isInactive(array $config): bool
    {
        return !empty($config['componentDisabled']) || !empty($config['disabled'])
            || (isset($config['visible']) && !$config['visible']);
    }

    private function hasBehavior(array $config): bool
    {
        foreach (['switcherConfig', 'imports', 'exports', 'links', 'listens', 'deps', 'service', 'additionalForGroup'] as $key) {
            if (!empty($config[$key])) {
                return true;
            }
        }

        return false;
    }

    private function isText(mixed $value): bool
    {
        return is_string($value) || $value instanceof Phrase;
    }

    private function ordered(UiComponentInterface $parent): array
    {
        $children = $parent->getChildComponents();
        uasort($children, static fn (UiComponentInterface $left, UiComponentInterface $right): int =>
            (int) $left->getData('config/sortOrder') <=> (int) $right->getData('config/sortOrder'));

        return $children;
    }
}
