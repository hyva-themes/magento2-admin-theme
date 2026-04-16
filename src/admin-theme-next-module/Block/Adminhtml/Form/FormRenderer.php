<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Block\Adminhtml\Form;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use Psr\Log\LoggerInterface;

/**
 * Generic block for rendering any Magento admin form UI component
 * with Alpine.js and Tailwind CSS.
 *
 * Mirrors the ListGrid approach: accepts a UI component namespace,
 * prepares the component, and extracts fieldsets/fields/buttons/data
 * as simple arrays for the template.
 */
class FormRenderer extends Template
{
    private ?UiComponentInterface $formComponent = null;

    public function __construct(
        Context $context,
        private readonly UiComponentFactory $uiComponentFactory,
        private readonly ButtonProviderFactory $buttonProviderFactory,
        private readonly LoggerInterface $logger,
        private readonly ObjectManagerInterface $objectManager,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Get or create the form UI component (cached for the request).
     */
    private function getFormComponent(): ?UiComponentInterface
    {
        if ($this->formComponent !== null) {
            return $this->formComponent;
        }

        $namespace = (string) ($this->getData('namespace') ?? '');
        if ($namespace === '') {
            return null;
        }

        try {
            $component = $this->uiComponentFactory->create($namespace);
            $this->prepareComponent($component);
            $this->formComponent = $component;
            return $component;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva form component creation failed: ' . $e->getMessage(),
                [
                'namespace' => $namespace,
                'exception' => $e,
                ]
            );
            return null;
        }
    }

    /**
     * Extract fieldsets with their fields from the form UI component.
     *
     * @return list<array{name: string, label: string, sortOrder: int, collapsible: bool, opened: bool, visible: bool, fields: list<array>}>
     */
    public function getFieldsets(): array
    {
        $component = $this->getFormComponent();
        if ($component === null) {
            return [];
        }

        try {
            return $this->sortFieldsetsByOrder($this->collectFieldsets($component));
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva form getFieldsets failed: ' . $e->getMessage(),
                [
                'namespace' => (string) ($this->getData('namespace') ?? ''),
                'exception' => $e,
                ]
            );
            return [];
        }
    }

    /**
     * Recursively collect fieldsets, flattening nested groups.
     *
     * @return list<array{name: string, label: string, sortOrder: int, collapsible: bool, opened: bool, visible: bool, fields: list<array>}>
     */
    private function collectFieldsets(UiComponentInterface $component): array
    {
        $fieldsets = [];

        foreach ($component->getChildComponents() as $child) {
            if (!$child instanceof Fieldset) {
                continue;
            }

            $config = $child->getData('config') ?? [];
            $fieldset = [
                'name'        => $child->getName(),
                'label'       => (string) ($config['label'] ?? ''),
                'sortOrder'   => (int) ($config['sortOrder'] ?? 0),
                'collapsible' => (bool) ($config['collapsible'] ?? false),
                'opened'      => (bool) ($config['opened'] ?? true),
                'visible'     => (bool) ($config['visible'] ?? true),
                'fields'      => [],
            ];

            $nestedFieldsets = [];
            foreach ($child->getChildComponents() as $fieldsetChild) {
                if ($fieldsetChild instanceof Field) {
                    $fieldConfig = $this->extractFieldConfig($fieldsetChild);
                    if ($fieldConfig !== null) {
                        $fieldset['fields'][] = $fieldConfig;
                    }
                    continue;
                }

                if ($fieldsetChild instanceof Fieldset) {
                    $nestedFieldsets = array_merge($nestedFieldsets, $this->collectFieldsets($fieldsetChild));
                }
            }

            usort($fieldset['fields'], fn ($a, $b) => $a['sortOrder'] <=> $b['sortOrder']);
            if ($fieldset['fields'] !== []) {
                $fieldsets[] = $fieldset;
            }

            if ($nestedFieldsets !== []) {
                $fieldsets = array_merge($fieldsets, $this->sortFieldsetsByOrder($nestedFieldsets));
            }
        }

        return $fieldsets;
    }

    /**
     * Sort fieldsets by sort order while preserving insertion order ties.
     *
     * @param list<array{name: string, label: string, sortOrder: int, collapsible: bool, opened: bool, visible: bool, fields: list<array>}> $fieldsets
     * @return list<array{name: string, label: string, sortOrder: int, collapsible: bool, opened: bool, visible: bool, fields: list<array>}>
     */
    private function sortFieldsetsByOrder(array $fieldsets): array
    {
        $indexed = [];
        foreach ($fieldsets as $index => $fieldset) {
            $indexed[] = ['index' => $index, 'fieldset' => $fieldset];
        }

        usort(
            $indexed,
            static function (array $a, array $b): int {
                $sortDiff = ((int) ($a['fieldset']['sortOrder'] ?? 0)) <=> ((int) ($b['fieldset']['sortOrder'] ?? 0));
                return $sortDiff !== 0 ? $sortDiff : ($a['index'] <=> $b['index']);
            }
        );

        return array_values(array_map(static fn (array $item): array => $item['fieldset'], $indexed));
    }

    /**
     * Extract field configuration from a UI component field.
     *
     * @return array|null
     */
    private function extractFieldConfig(UiComponentInterface $field): ?array
    {
        $config = $field->getData('config') ?? [];

        $formElement = (string) ($config['formElement'] ?? 'input');
        $dataType = (string) ($config['dataType'] ?? 'text');
        $visible = $config['visible'] ?? true;
        $label = $this->resolveFieldLabel($field, $config, $formElement);

        // Hidden primary key fields: render as hidden inputs
        if ($visible === false || $visible === 'false') {
            return [
                'code'        => $field->getName(),
                'label'       => '',
                'formElement' => 'hidden',
                'dataType'    => $dataType,
                'required'    => false,
                'visible'     => false,
                'disabled'    => false,
                'sortOrder'   => (int) ($config['sortOrder'] ?? 0),
                'options'     => [],
                'validation'  => [],
                'rows'        => 4,
                'default'     => $config['default'] ?? null,
                'notice'      => '',
                'tooltip'     => null,
                'placeholder' => '',
                'source'      => (string) ($config['source'] ?? $field->getName()),
                'dataScope'   => $this->resolveDataScope($field, $config),
            ];
        }

        return [
            'code'        => $field->getName(),
            'label'       => $label,
            'formElement' => $formElement,
            'dataType'    => $dataType,
            'required'    => (bool) ($config['validation']['required-entry'] ?? false),
            'visible'     => true,
            'disabled'    => (bool) ($config['disabled'] ?? false),
            'sortOrder'   => (int) ($config['sortOrder'] ?? 0),
            'options'     => $this->resolveFieldOptions($field),
            'validation'  => (array) ($config['validation'] ?? []),
            'rows'        => (int) ($config['rows'] ?? 4),
            'default'     => $config['default'] ?? null,
            'notice'      => (string) ($config['notice'] ?? ''),
            'tooltip'     => $config['tooltip'] ?? null,
            'placeholder' => (string) ($config['placeholder'] ?? ''),
            'source'      => (string) ($config['source'] ?? $field->getName()),
            'dataScope'   => $this->resolveDataScope($field, $config),
        ];
    }

    /**
     * Resolve the field label from UI component config.
     *
     * For some checkbox fields (for example, synonyms mergeOnConflict),
     * Magento stores the human-readable text under checkbox description
     * instead of the top-level field label.
     */
    private function resolveFieldLabel(UiComponentInterface $field, array $config, string $formElement): string
    {
        $label = trim((string) ($config['label'] ?? ''));
        if ($label !== '') {
            return $label;
        }

        if ($formElement === 'checkbox') {
            $description = trim((string) ($config['description'] ?? ''));
            if ($description !== '') {
                return $description;
            }

            foreach ($field->getChildComponents() as $child) {
                $childConfig = $child->getData('config') ?? [];
                $childDescription = trim((string) ($childConfig['description'] ?? ''));
                if ($childDescription !== '') {
                    return $childDescription;
                }
            }
        }

        return $field->getName();
    }

    /**
     * Resolve the dataScope for a field — this determines which key in the
     * DataProvider data maps to this field.
     */
    private function resolveDataScope(UiComponentInterface $field, array $config): string
    {
        // Explicit dataScope in config takes priority
        if (!empty($config['dataScope'])) {
            return (string) $config['dataScope'];
        }

        // Check component-level context for dataScope
        $context = $field->getContext();
        if ($context) {
            $dataScope = $field->getData('dataScope');
            if ($dataScope !== null && $dataScope !== '') {
                return (string) $dataScope;
            }
        }

        return $field->getName();
    }

    /**
     * Resolve options for select/multiselect fields.
     *
     * @return list<array{value: string, label: string}>
     */
    private function resolveFieldOptions(UiComponentInterface $field): array
    {
        $config = $field->getData('config') ?? [];
        $options = $config['options'] ?? null;

        if ($options !== null) {
            return $this->resolveOptionsSource($options, $field);
        }

        return [];
    }

    /**
     * Resolve an options source (object, class name, or array).
     *
     * @return list<array{value: string, label: string}>
     */
    private function resolveOptionsSource(mixed $optionsSource, UiComponentInterface $field): array
    {
        if (is_array($optionsSource)) {
            return $this->flattenOptionArray($optionsSource);
        }

        if (is_object($optionsSource)) {
            try {
                if ($optionsSource instanceof OptionSourceInterface) {
                    return $this->flattenOptionArray($optionsSource->toOptionArray());
                }
                if (method_exists($optionsSource, 'toOptionArray')) {
                    return $this->flattenOptionArray($optionsSource->toOptionArray());
                }
            } catch (\Throwable $e) {
                $this->logger->debug(
                    'Form field options from object failed: ' . $e->getMessage(),
                    [
                    'field' => $field->getName(),
                    ]
                );
            }
        }

        if (is_string($optionsSource) && $optionsSource !== '') {
            try {
                $source = $this->objectManager->get($optionsSource);
                if ($source instanceof OptionSourceInterface) {
                    return $this->flattenOptionArray($source->toOptionArray());
                }
                if (method_exists($source, 'toOptionArray')) {
                    return $this->flattenOptionArray($source->toOptionArray());
                }
            } catch (\Throwable $e) {
                $this->logger->warning(
                    'Form field options resolution failed: ' . $e->getMessage(),
                    [
                    'field' => $field->getName(),
                    'class' => $optionsSource,
                    ]
                );
            }
        }

        return [];
    }

    /**
     * Flatten a nested toOptionArray() result into a flat list with indentation.
     *
     * @return list<array{value: string, label: string}>
     */
    private function flattenOptionArray(array $options, int $indent = 0): array
    {
        $flat = [];
        foreach ($options as $option) {
            if (!is_array($option)) {
                continue;
            }
            $value = $option['value'] ?? null;
            $label = (string) ($option['label'] ?? '');
            if (is_array($value)) {
                foreach ($this->flattenOptionArray($value, $indent + 1) as $nestedOption) {
                    $flat[] = $nestedOption;
                }
            } else {
                $prefix = $indent > 0 ? str_repeat("\xc2\xa0\xc2\xa0", $indent) : '';
                $flat[] = ['value' => (string) ($value ?? ''), 'label' => $prefix . $label];
            }
        }
        return $flat;
    }

    /**
     * Get toolbar buttons from the form UI component.
     *
     * @return list<array{name: string, label: string, class: string, sort_order: int, url: string, on_click: string, options: array}>
     */
    public function getToolbarButtons(): array
    {
        $component = $this->getFormComponent();
        if ($component === null) {
            return [];
        }

        $raw = $component->getData('buttons') ?? [];
        if (!is_array($raw)) {
            return [];
        }

        $buttons = [];
        foreach ($raw as $name => $buttonData) {
            if (is_string($buttonData)) {
                $resolved = $this->resolveButtonProvider($buttonData);
                if ($resolved === []) {
                    continue;
                }
                $buttons[] = $this->normalizeFormButton(is_string($name) ? $name : '', $resolved);
                continue;
            }
            if (is_array($buttonData)) {
                foreach ($buttonData as $subKey => $subValue) {
                    if (is_string($subValue) && str_contains($subValue, '\\')) {
                        $resolved = $this->resolveButtonProvider($subValue);
                        if ($resolved !== []) {
                            $buttons[] = $this->normalizeFormButton(is_string($subKey) ? $subKey : '', $resolved);
                        }
                    }
                }
            }
        }

        usort($buttons, fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
        return array_values($buttons);
    }

    /**
     * Normalize a button data array for the template.
     */
    private function normalizeFormButton(string $name, array $buttonData): array
    {
        $url = '';
        if (!empty($buttonData['on_click']) && is_string($buttonData['on_click'])) {
            if (preg_match('/location\.href\s*=\s*[\'"]([^\'"]+)[\'"]/', $buttonData['on_click'], $m)) {
                $url = $m[1];
            }
            if (preg_match('/deleteConfirm\([^,]+,\s*[\'"]([^\'"]+)[\'"]\)/', $buttonData['on_click'], $m)) {
                $url = $m[1];
            }
        }

        return [
            'name'       => $name,
            'label'      => (string) ($buttonData['label'] ?? ''),
            'class'      => (string) ($buttonData['class'] ?? ''),
            'sort_order' => (int) ($buttonData['sort_order'] ?? 0),
            'url'        => $url,
            'on_click'   => (string) ($buttonData['on_click'] ?? ''),
            'options'    => (array) ($buttonData['options'] ?? []),
        ];
    }

    /**
     * Resolve a button provider FQCN to its button data array.
     */
    private function resolveButtonProvider(string $providerClass): array
    {
        try {
            $provider = $this->buttonProviderFactory->create($providerClass);
            $data = $provider->getButtonData();
            return is_array($data) ? $data : [];
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva form button provider failed: ' . $e->getMessage(),
                [
                'provider' => $providerClass,
                'exception' => $e,
                ]
            );
            return [];
        }
    }

    /**
     * Load form data from the DataProvider.
     *
     * @return array<string, mixed>
     */
    public function getFormData(): array
    {
        $component = $this->getFormComponent();
        if ($component === null) {
            return [];
        }

        try {
            $context = $component->getContext();
            $dataProvider = $context->getDataProvider();
            $allData = $dataProvider->getData();

            if (empty($allData)) {
                return [];
            }

            return (array) (reset($allData) ?: []);
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva form data loading failed: ' . $e->getMessage(),
                [
                'namespace' => (string) ($this->getData('namespace') ?? ''),
                'exception' => $e,
                ]
            );
            return [];
        }
    }

    /**
     * Get the save URL from the DataSource submit_url config.
     */
    public function getSaveUrl(): string
    {
        $component = $this->getFormComponent();
        if ($component === null) {
            return '';
        }

        try {
            foreach ($component->getChildComponents() as $child) {
                $config = $child->getData('config') ?? [];
                if (isset($config['submit_url'])) {
                    return $this->getUrl((string) $config['submit_url'], ['_current' => true]);
                }
            }

            $context = $component->getContext();
            $dataProvider = $context->getDataProvider();
            $configData = $dataProvider->getConfigData();
            if (isset($configData['submit_url'])) {
                return $this->getUrl((string) $configData['submit_url'], ['_current' => true]);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Hyva form getSaveUrl failed: ' . $e->getMessage());
        }

        return '';
    }

    /**
     * Get the primary field name (e.g. 'block_id', 'page_id').
     */
    public function getPrimaryField(): string
    {
        return (string) ($this->getData('primary_field') ?? 'id');
    }

    /**
     * Get the entity ID from form data (0 for new entities).
     */
    public function getEntityId(): int
    {
        $data = $this->getFormData();
        $primaryField = $this->getPrimaryField();
        return (int) ($data[$primaryField] ?? 0);
    }

    /**
     * Check if this is a new entity (no ID).
     */
    public function isNewEntity(): bool
    {
        return $this->getEntityId() === 0;
    }

    /**
     * Get the form title from form data or component config.
     */
    public function getFormTitle(): string
    {
        $component = $this->getFormComponent();
        $data = $this->getFormData();

        // Try common title fields
        foreach (['title', 'name'] as $field) {
            if (!empty($data[$field])) {
                return (string) $data[$field];
            }
        }

        // Fall back to component label
        if ($component !== null) {
            $label = $component->getData('label') ?? $component->getData('config/label') ?? '';
            if ($label !== '') {
                return (string) $label;
            }
        }

        return $this->isNewEntity() ? (string) __('New') : (string) __('Edit');
    }

    /**
     * Get fieldset column assignment map from layout XML arguments.
     * Returns fieldset name => 'main' or 'side'.
     *
     * @return array<string, string>
     */
    public function getColumnMap(): array
    {
        $map = $this->getData('column_map');
        return is_array($map) ? $map : [];
    }

    /**
     * Get the column assignment for a fieldset ('main' or 'side').
     */
    public function getFieldsetColumn(string $fieldsetName): string
    {
        $map = $this->getColumnMap();
        return $map[$fieldsetName] ?? 'main';
    }

    /**
     * Build the initial form state for Alpine.js — keyed by field code.
     *
     * @return array<string, mixed>
     */
    public function getFormInitialState(): array
    {
        $data = $this->getFormData();
        $fieldsets = $this->getFieldsets();
        $state = [];

        foreach ($fieldsets as $fieldset) {
            foreach ($fieldset['fields'] as $field) {
                $code = $field['code'];
                $dataScope = $field['dataScope'] ?? $code;

                // Read value from data using dataScope, fall back to code
                $value = $data[$dataScope] ?? $data[$code] ?? $field['default'] ?? null;

                if ($field['formElement'] === 'multiselect') {
                    if (is_array($value)) {
                        $state[$code] = array_map(
                            static fn (mixed $item): string => is_scalar($item) ? (string) $item : '',
                            $value
                        );
                    } elseif (is_string($value) && $value !== '') {
                        $state[$code] = array_map('trim', explode(',', $value));
                    } else {
                        $state[$code] = $field['default'] !== null ? [$this->normalizeStateValue($field['default'])] : [];
                    }
                } elseif ($field['formElement'] === 'checkbox' || $field['dataType'] === 'boolean') {
                    if ($value === null && $field['default'] !== null) {
                        $state[$code] = $this->normalizeStateValue($field['default']);
                    } else {
                        $state[$code] = $value === null ? '0' : $this->normalizeStateValue($value);
                    }
                } else {
                    $state[$code] = $value !== null ? $this->normalizeStateValue($value) : '';
                }
            }
        }

        return $state;
    }

    /**
     * Normalize a field value to a string safe for Alpine state.
     */
    private function normalizeStateValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return '';
    }

    /**
     * Get the editor URL for WYSIWYG fields.
     */
    public function getEditorUrl(string $fieldCode): string
    {
        return $this->getUrl('hyva_admin/editor/index', ['field' => $fieldCode]);
    }

    /**
     * Render a single form field using a per-formElement template.
     */
    public function renderFormField(array $field): string
    {
        $template = $this->resolveFieldTemplate($field);
        if ($template === '') {
            return '';
        }

        /** @var \Magento\Framework\View\Element\Template $templateBlock */
        $templateBlock = $this->getLayout()->createBlock(\Magento\Framework\View\Element\Template::class);

        return (string) $templateBlock
            ->setTemplate($template)
            ->setData('form_block', $this)
            ->setData('field', $field)
            ->toHtml();
    }

    /**
     * Render the shared field label, including optional tooltip UI.
     */
    public function renderFieldLabel(array $field, string $wrapperClass = ''): string
    {
        /** @var \Magento\Framework\View\Element\Template $templateBlock */
        $templateBlock = $this->getLayout()->createBlock(\Magento\Framework\View\Element\Template::class);

        return (string) $templateBlock
            ->setTemplate('Magento_Ui::form/element/label.phtml')
            ->setData('field', $field)
            ->setData('wrapper_class', $wrapperClass)
            ->toHtml();
    }

    private const FIELD_TEMPLATE_MAP = [
        'hidden'      => 'Magento_Ui::form/element/hidden.phtml',
        'checkbox'    => 'Magento_Ui::form/element/checkbox.phtml',
        'wysiwyg'     => 'Magento_Ui::form/element/wysiwyg.phtml',
        'textarea'    => 'Magento_Ui::form/element/textarea.phtml',
        'select'      => 'Magento_Ui::form/element/select.phtml',
        'multiselect' => 'Magento_Ui::form/element/multiselect.phtml',
        'date'        => 'Magento_Ui::form/element/date.phtml',
        'input'       => 'Magento_Ui::form/element/input.phtml',
    ];

    /**
     * Resolve the template path for a form field based on its formElement and dataType.
     * Returns the unsupported placeholder template for unknown formElement types.
     */
    private function resolveFieldTemplate(array $field): string
    {
        $formElement = (string) ($field['formElement'] ?? 'input');
        $dataType = (string) ($field['dataType'] ?? 'text');

        if ($formElement === 'hidden') {
            return self::FIELD_TEMPLATE_MAP['hidden'];
        }

        if ($dataType === 'boolean') {
            return self::FIELD_TEMPLATE_MAP['checkbox'];
        }

        if ($dataType === 'date' && !isset(self::FIELD_TEMPLATE_MAP[$formElement])) {
            return self::FIELD_TEMPLATE_MAP['date'];
        }

        if (isset(self::FIELD_TEMPLATE_MAP[$formElement])) {
            return self::FIELD_TEMPLATE_MAP[$formElement];
        }

        $this->logger->info(
            'Hyva form: unsupported formElement type',
            [
            'formElement' => $formElement,
            'dataType' => $dataType,
            'field' => $field['code'] ?? '',
            'namespace' => (string) ($this->getData('namespace') ?? ''),
            ]
        );

        return 'Magento_Ui::form/element/unsupported.phtml';
    }

    /**
     * Recursively prepare the UI component.
     */
    private function prepareComponent(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }
}
