<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Cms;

use Hyva\AdminCompatibility\Model\Form\BlockFieldInterface;
use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\ProviderRemainder;
use Hyva\AdminCompatibility\Model\Form\SelectInitialValue;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\Value;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\HtmlContent;
use Magento\Ui\Config\DataFactory;

class FormFields
{
    private const PAGE_BUILDER = 'Magento_PageBuilder/js/form/element/wysiwyg';

    /**
     * Page and block data the editor posts in its own way (ids, store views) or that Magento's form does not post as
     * such (Adobe Commerce's staging ids). The rest of the record goes as Magento's form posts it.
     */
    private const MAGENTO_DATA = ['page_id', 'block_id', 'store_id', 'stores', 'row_id', 'created_in', 'updated_in'];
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
        private readonly DataFactory $uiConfig,
        private readonly ProviderRemainder $providerRemainder,
        private readonly array $externalEditor = [],
        private readonly array $legacyGroups = [],
        private readonly array $blockFields = []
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
                || !empty($config['dataScope']) || !Value::isText($config['label'] ?? '')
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
                $blockField = $this->blockField($form, $group, $child, $record);
                if ($blockField !== false) {
                    if ($blockField === null || array_intersect_key($seen, array_flip($blockField['inputs']))) {
                        $this->diagnostics->record('form-field-unsupported', [
                            'component' => $namespace, 'group' => $group->getName(), 'field' => $child->getName(),
                            'class' => $child::class,
                        ]);
                        return null;
                    }
                    $seen += array_fill_keys($blockField['inputs'], true);
                    $fields[] = $blockField['field'];
                    $inputCount += count($blockField['inputs']);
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
        // What a module adds to the page or block data without a field: Magento's form posts it with every save.
        $providerValues = $this->providerRemainder->inputs(
            array_diff_key($record, array_flip(self::MAGENTO_DATA)),
            $hidden + $duplicateFields + $seen + $this->declaredFields($form)
        );
        if ($providerValues === null) {
            $this->diagnostics->record('form-provider-data-unsupported', ['component' => $namespace]);
            return null;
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
            'providerValues' => $providerValues,
            // Unchanged content goes back exactly as stored, as Magento's form posts it (a textarea's value loses
            // carriage returns).
            'originalContent' => $id ? $rawContent : null,
        ];
    }

    /**
     * The data names of every field the form declares: the editor shows, keeps or deliberately leaves out each one.
     *
     * @param UiComponentInterface $component
     * @return array<string,true>
     */
    private function declaredFields(UiComponentInterface $component): array
    {
        $names = [];
        foreach ($component->getChildComponents() as $child) {
            if ($child instanceof Field) {
                $name = $child->getData('config/dataScope') ?? $child->getName();
                if (is_string($name) && $name !== '') {
                    $names[$name] = true;
                }
            }
            $names += $this->declaredFields($child);
        }

        return $names;
    }

    /**
     * A container whose only content is a PHP block registered on `blockFields`, such as Adobe Commerce's page hierarchy.
     *
     * @return array{field: array, inputs: list<string>}|false|null false when the child is not such a container
     */
    private function blockField(
        UiComponentInterface $form,
        UiComponentInterface $group,
        UiComponentInterface $child,
        array $record
    ): array|false|null {
        if (!$this->blockFields || $child instanceof Field || $child->getChildComponents() && !$this->singleHtmlContent($child)) {
            return false;
        }
        $namespace = (string) $form->getContext()->getNamespace();
        $declaration = $this->uiConfig->create(['componentName' => $namespace])->get($namespace);
        $declared = (array) ($declaration['children'][$group->getName()]['children'][$child->getName()] ?? []);
        $class = $this->declaredBlock($declared);
        $adapter = null;
        foreach ($this->blockFields as $type => $candidate) {
            if ($class !== null && is_a($class, (string) $type, true) && $candidate instanceof BlockFieldInterface) {
                $adapter = $candidate;
            }
        }
        if ($adapter === null) {
            return false;
        }
        // A form built outside the page layout never creates the htmlContent block, and Magento then drops the
        // component, so the block comes from the declaration whenever the component itself is missing.
        $content = $this->singleHtmlContent($child);
        $block = $content?->getBlock() ?: $form->getContext()->getPageLayout()->createBlock($class);
        if (!$block instanceof $class) {
            return null;
        }
        $config = (array) $child->getData('config');
        $contentConfig = (array) ($content
            ? $content->getData('config')
            : ($declared['children']['html_content']['arguments']['data']['config'] ?? []));
        if ($this->hasBehavior($config) || $this->hasBehavior($contentConfig) || !empty($contentConfig['isAjaxLoaded'])
            || !empty($config['dataScope'])
        ) {
            return null;
        }
        $native = $adapter->prepare($block, $config, $record);
        $inputs = $native['inputs'] ?? null;
        if (!is_array($native) || !is_string($native['template'] ?? null) || !is_array($inputs) || !$inputs
            || array_filter($inputs, static fn ($input): bool => !is_string($input) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $input))
        ) {
            return null;
        }
        $name = (string) $child->getName();

        return ['inputs' => array_values($inputs), 'field' => [
            'type' => 'block',
            'id' => 'hyva-admin-cms-field-' . $name,
            'name' => $name,
            'scope' => $name,
            'scopeLabel' => '',
            'label' => (string) ($native['label'] ?? $config['label'] ?? ''),
            'notice' => '',
            'value' => '',
            'required' => false,
            'disabled' => false,
            'omitUntouched' => false,
            'validation' => [],
            'options' => [],
            'optionValues' => [],
            'valueMap' => [],
            'nativeTemplate' => $native['template'],
            'block' => (array) ($native['data'] ?? []),
        ]];
    }

    private function singleHtmlContent(UiComponentInterface $child): ?HtmlContent
    {
        $contents = $child->getChildComponents();
        $content = count($contents) === 1 ? reset($contents) : null;

        return $content instanceof HtmlContent && !$content->getChildComponents() ? $content : null;
    }

    /**
     * The block class of a container declared as exactly one htmlContent holding one plain block.
     */
    private function declaredBlock(array $container): ?string
    {
        $children = (array) ($container['children'] ?? []);
        $content = (array) ($children['html_content'] ?? []);
        $layout = $content['arguments']['block']['layout'] ?? null;
        if (($container['attributes']['class'] ?? null) !== Container::class || array_keys($children) !== ['html_content']
            || ($content['attributes']['class'] ?? null) !== HtmlContent::class || !empty($content['children'])
            || !is_string($layout)
        ) {
            return null;
        }
        $xml = simplexml_load_string($layout, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $block = $xml && $xml->getName() === 'layout' && count($xml->children()) === 1 ? $xml->block : null;
        if (!$block || count($block->attributes()) !== 2 || count($block->children()) !== 0
            || (string) $block['name'] !== ($content['arguments']['block']['name'] ?? null)
        ) {
            return null;
        }
        $class = ltrim((string) $block['class'], '\\');

        return $class !== '' && class_exists($class) ? $class : null;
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
        if (!Value::isText($label) || !Value::isText($notice) || !is_array($validation)) {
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
                if (!isset($option['value'], $option['label']) || !is_scalar($option['value']) || !Value::isText($option['label'])) {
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
        // Magento's select without a caption shows its first option for a missing value, and the form posts it.
        $value = SelectInitialValue::resolve($value, $config, $options);
        if (Value::isText($caption) && !in_array('', $values, true)) {
            $options = [['label' => $caption, 'value' => ''], ...$options];
            $values[] = '';
        }
        if (!in_array((string) $value, $values, true)) {
            if ((string) $value !== '') {
                return null;
            }
            $options = [['label' => Value::isText($caption) ? $caption : __('Please select'), 'value' => ''], ...$options];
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

    private function ordered(UiComponentInterface $parent): array
    {
        $children = $parent->getChildComponents();
        uasort($children, static fn (UiComponentInterface $left, UiComponentInterface $right): int =>
            (int) $left->getData('config/sortOrder') <=> (int) $right->getData('config/sortOrder'));

        return $children;
    }
}
