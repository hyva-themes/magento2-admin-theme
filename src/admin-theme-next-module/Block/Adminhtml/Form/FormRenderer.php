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
use Magento\Customer\Controller\RegistryConstants;
use Magento\Framework\Config\DataInterfaceFactory;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\BlockInterface;
use Magento\Framework\View\Element\ComponentVisibilityInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use Magento\Ui\Component\Layout\Tabs\TabInterface as UiTabInterface;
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
    private ?string $resolvedPrimaryField = null;
    private bool $primaryFieldResolved = false;
    private string $resolvedInputNameScope = '';
    private bool $inputNameScopeResolved = false;

    public function __construct(
        Context $context,
        private readonly UiComponentFactory $uiComponentFactory,
        private readonly ButtonProviderFactory $buttonProviderFactory,
        private readonly LoggerInterface $logger,
        private readonly ObjectManagerInterface $objectManager,
        private readonly DataInterfaceFactory $uiConfigFactory,
        private readonly Registry $coreRegistry,
        private readonly array $fieldTemplateMap = [],
        private readonly array $componentTemplateMap = [],
        private readonly array $primitiveTemplateMap = [],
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
     * Top-level fieldsets without direct `Field` children are retained as
     * "stub" entries when `has_fields` is false, so consumers that render
     * tabs (e.g. customer_form) can still surface them as listing tabs.
     * Traditional non-tabs rendering filters them out via `has_fields`.
     *
     * @return list<array{name: string, label: string, sortOrder: int, collapsible: bool, opened: bool, visible: bool, has_fields: bool, listings: list<array{namespace: string, url: string}>, fields: list<array>}>
     */
    private function collectFieldsets(UiComponentInterface $component, array $rawParentChildren = []): array
    {
        $fieldsets = [];

        if ($rawParentChildren === []) {
            $namespace = (string) ($this->getData('namespace') ?? '');
            $rawTop = $namespace !== '' ? $this->loadRawComponentData($namespace) : [];
            $rawRoot = $rawTop[$namespace] ?? (reset($rawTop) ?: []);
            $rawParentChildren = is_array($rawRoot['children'] ?? null) ? $rawRoot['children'] : [];
        }

        foreach ($component->getChildComponents() as $child) {
            if (!$child instanceof Fieldset) {
                continue;
            }

            // Honour ComponentVisibilityInterface (e.g. AddressFieldset hides
            // the Addresses tab when editing a not-yet-created customer).
            if ($child instanceof ComponentVisibilityInterface && !$child->isComponentVisible()) {
                continue;
            }

            $config = $child->getData('config') ?? [];
            $rawChild = $rawParentChildren[$child->getName()] ?? [];
            $rawFieldsetChildren = is_array($rawChild['children'] ?? null) ? $rawChild['children'] : [];

            $fieldset = [
                'name'           => $child->getName(),
                'label'          => (string) ($config['label'] ?? ''),
                'sortOrder'      => (int) ($config['sortOrder'] ?? 0),
                'collapsible'    => (bool) ($config['collapsible'] ?? false),
                'opened'         => (bool) ($config['opened'] ?? true),
                'visible'        => (bool) ($config['visible'] ?? true),
                'has_fields'     => false,
                'has_primitives' => false,
                'listings'       => $this->extractListingStubs($child),
                'fields'         => [],
                'children'       => [],
            ];

            $nestedFieldsets = [];
            foreach ($child->getChildComponents() as $fieldsetChild) {
                if ($fieldsetChild instanceof Field) {
                    $fieldConfig = $this->extractFieldConfig($fieldsetChild);
                    if ($fieldConfig !== null) {
                        $fieldset['fields'][] = $fieldConfig;
                        $fieldset['children'][] = ['type' => 'field', 'config' => $fieldConfig];
                    }
                    continue;
                }

                if ($fieldsetChild instanceof Fieldset) {
                    foreach ($this->collectFieldsets($fieldsetChild, $rawFieldsetChildren) as $nestedFieldset) {
                        $nestedFieldsets[] = $nestedFieldset;
                    }
                    continue;
                }

                $rawForGrandchild = $rawFieldsetChildren[$fieldsetChild->getName()] ?? [];
                $primitive = $this->extractPrimitiveEntry($fieldsetChild, $rawForGrandchild);
                if ($primitive !== null) {
                    $fieldset['children'][] = $primitive;
                    $fieldset['has_primitives'] = true;
                }
            }

            usort($fieldset['fields'], fn ($a, $b) => $a['sortOrder'] <=> $b['sortOrder']);
            $fieldset['has_fields'] = $fieldset['fields'] !== [];
            $fieldsets[] = $fieldset;

            if ($nestedFieldsets !== []) {
                foreach ($this->sortFieldsetsByOrder($nestedFieldsets) as $nestedFieldset) {
                    $fieldsets[] = $nestedFieldset;
                }
            }
        }

        return $fieldsets;
    }

    /**
     * Collect metadata for `insertListing` descendants of a fieldset so the
     * template can inform users which legacy MUI grid powers a stub tab.
     *
     * @return list<array{namespace: string, url: string}>
     */
    private function extractListingStubs(UiComponentInterface $component): array
    {
        $listings = [];
        foreach ($component->getChildComponents() as $child) {
            $config = $child->getData('config') ?? [];
            $componentType = (string) ($child->getData('componentType') ?? ($config['componentType'] ?? ''));
            $namespace = '';

            if ($componentType === 'insertListing') {
                $namespace = (string) ($config['ns'] ?? $config['dataScope'] ?? $child->getName());
            } elseif (stripos($child->getName(), 'listing') !== false && isset($config['ns'])) {
                $namespace = (string) $config['ns'];
            }

            if ($namespace !== '') {
                $listings[] = [
                    'namespace' => $namespace,
                    'url'       => $this->getUrl('mui/index/render', ['namespace' => $namespace]),
                ];
                continue;
            }

            // Recurse so nested containers (customer_default_billing_address_wrapper, etc.)
            // don't hide their insertListing descendants from the template.
            if ($child->getChildComponents() !== []) {
                foreach ($this->extractListingStubs($child) as $listing) {
                    $listings[] = $listing;
                }
            }
        }

        return $listings;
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
            'size'        => (int) ($config['size'] ?? 0),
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
     * Resolve the HTML input name for a field.
     * Uses source/dataScope semantics when explicitly scoped (for example,
     * source=customer + dataScope=firstname => customer[firstname]).
     */
    public function getFieldInputName(array $field): string
    {
        $code = (string) ($field['code'] ?? '');
        $dataScope = (string) ($field['dataScope'] ?? $code);
        $localKey = $dataScope !== '' ? $dataScope : $code;

        if ($localKey === '') {
            return '';
        }

        $scope = $this->resolveInputNameScope();

        return $scope !== '' ? $scope . '[' . $localKey . ']' : $localKey;
    }

    /**
     * Resolve the form POST scope (wrapping prefix for field input names).
     *
     * Layout argument `input_name_scope` wins. Otherwise, inspect the
     * DataProvider payload shape — if `getFormData()` returns a single
     * top-level key whose value is an associative array, that key is the
     * POST scope (e.g. customer_form → `'customer'`). Ambiguous shapes
     * fall back to flat (no scope). Result is cached per-request.
     */
    private function resolveInputNameScope(): string
    {
        if ($this->inputNameScopeResolved) {
            return $this->resolvedInputNameScope;
        }
        $this->inputNameScopeResolved = true;

        $layoutArg = $this->getData('input_name_scope');
        if (is_string($layoutArg) && $layoutArg !== '') {
            return $this->resolvedInputNameScope = $layoutArg;
        }

        $data = $this->getFormData();
        if (count($data) === 1) {
            $key = (string) array_key_first($data);
            $value = $data[$key];
            if ($key !== '' && is_array($value) && $value !== [] && $this->isAssocArray($value)) {
                return $this->resolvedInputNameScope = $key;
            }
        }

        return $this->resolvedInputNameScope = '';
    }

    private function isAssocArray(array $arr): bool
    {
        if ($arr === []) {
            return false;
        }
        return array_keys($arr) !== range(0, count($arr) - 1);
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
     *
     * Buttons may express their target in multiple shapes, depending on
     * whether the provider relied on the legacy jQuery "button" widget:
     *   - on_click: "location.href = '...';"
     *   - on_click: "deleteConfirm('msg', 'url'[, {...}])"
     *   - data_attribute: ['url' => '...']  (widget reads this as confirmSetLocation)
     * We normalise these into a single url string so the template can render
     * a predictable link/submit/delete-confirm UI.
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
        if ($url === '' && isset($buttonData['data_attribute']['url'])) {
            $url = (string) $buttonData['data_attribute']['url'];
        }

        $options = (array) ($buttonData['options'] ?? []);
        foreach ($options as $optionKey => $option) {
            if (is_array($option)) {
                $options[$optionKey]['back_param'] = $this->resolveButtonBackParam($option);
            }
        }

        return [
            'name'       => $name,
            'label'      => (string) ($buttonData['label'] ?? ''),
            'class'      => (string) ($buttonData['class'] ?? ''),
            'sort_order' => (int) ($buttonData['sort_order'] ?? 0),
            'url'        => $url,
            'on_click'   => (string) ($buttonData['on_click'] ?? ''),
            'options'    => $options,
            'back_param' => $this->resolveButtonBackParam($buttonData),
        ];
    }

    /**
     * Resolve the "back" submit parameter intent from a legacy button config.
     *
     * Magento UI component buttons encode their post-save redirect intent in
     * their `data_attribute.mage-init` block. Two shapes appear in core:
     *
     *   1. `mage-init.button.event` — fired as a form event in the legacy JS.
     *      `save` is a plain submit; `saveAndContinueEdit` maps to `back=edit`.
     *
     *   2. `mage-init.buttonAdapter.actions[].params` — the split-button shape
     *      (CMS Page/Block). The legacy form/client.js reads the first param:
     *      when it's falsy, it appends `back/edit` to the submit URL so the
     *      controller returns to the edit page. When it's truthy, no `back`
     *      is appended and the controller redirects away (typically listing).
     *      A second param may override with an explicit `['back' => '<value>']`
     *      (e.g. `duplicate`) — that wins over the first-param inference.
     *
     * We return the resolved `back` string (empty when no back intent).
     */
    private function resolveButtonBackParam(array $buttonData): string
    {
        $dataAttr = (array) ($buttonData['data_attribute'] ?? []);
        $mageInit = (array) ($dataAttr['mage-init'] ?? []);

        $actions = $mageInit['buttonAdapter']['actions'] ?? null;
        if (is_array($actions)) {
            $explicitBack = '';
            $implicitBack = '';
            foreach ($actions as $action) {
                $params = (array) ($action['params'] ?? []);
                if ($params === []) {
                    continue;
                }
                foreach ($params as $param) {
                    if (is_array($param) && array_key_exists('back', $param)) {
                        $explicitBack = (string) $param['back'];
                        break 2;
                    }
                }
                if ($implicitBack === '' && array_key_exists(0, $params) && $params[0] === false) {
                    $implicitBack = 'edit';
                }
            }
            if ($explicitBack !== '') {
                return $explicitBack;
            }
            if ($implicitBack !== '') {
                return $implicitBack;
            }
            return '';
        }

        $event = $mageInit['button']['event'] ?? null;
        if (is_string($event) && $event === 'saveAndContinueEdit') {
            return 'edit';
        }

        return '';
    }

    /**
     * Render the form toolbar (title + action buttons) via the shared partial.
     *
     * All migrated forms delegate to this method from their edit template so
     * that the button-rendering logic stays in one place.
     */
    public function renderToolbar(): string
    {
        /** @var \Magento\Framework\View\Element\Template $templateBlock */
        $templateBlock = $this->getLayout()->createBlock(\Magento\Framework\View\Element\Template::class);

        return (string) $templateBlock
            ->setTemplate('Magento_Ui::form/toolbar.phtml')
            ->setData('form_block', $this)
            ->toHtml();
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

            // When the data provider returns multiple entities keyed by id
            // (e.g. Customer\DataProvider loads every row in the collection),
            // pick the row matching the current request parameter rather
            // than the first one — otherwise every edit page would prefill
            // with the first customer/page/block data in the admin.
            $requestFieldName = '';
            if (method_exists($dataProvider, 'getRequestFieldName')) {
                $requestFieldName = (string) $dataProvider->getRequestFieldName();
            }
            if ($requestFieldName !== '') {
                $requestedId = $this->getRequest()->getParam($requestFieldName);
                if ($requestedId !== null && isset($allData[$requestedId])) {
                    return (array) $allData[$requestedId];
                }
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
     *
     * Resolution order: explicit `primary_field` layout argument → UI component
     * root config `arguments/data/config/primaryFieldName` → `'id'`.
     */
    public function getPrimaryField(): string
    {
        if ($this->primaryFieldResolved) {
            return $this->resolvedPrimaryField ?? 'id';
        }
        $this->primaryFieldResolved = true;

        $layoutArg = $this->getData('primary_field');
        if (is_string($layoutArg) && $layoutArg !== '') {
            return $this->resolvedPrimaryField = $layoutArg;
        }

        $namespace = (string) ($this->getData('namespace') ?? '');
        if ($namespace !== '') {
            $raw = $this->loadRawComponentData($namespace);
            $config = $raw[$namespace]['arguments']['data']['config'] ?? [];
            $primaryFieldName = $config['primaryFieldName'] ?? null;
            if (is_string($primaryFieldName) && $primaryFieldName !== '') {
                return $this->resolvedPrimaryField = $primaryFieldName;
            }
        }

        return 'id';
    }

    /**
     * Resolve the input name used for the primary field (entity id) submission.
     *
     * If the primary field exists in the extracted UI fields, reuse the same
     * source/dataScope-aware mapping as other fields (for example
     * `customer[entity_id]`). Falls back to the plain primary field key.
     */
    public function getPrimaryFieldInputName(): string
    {
        $primaryField = $this->getPrimaryField();

        foreach ($this->getFieldsets() as $fieldset) {
            foreach ((array) ($fieldset['fields'] ?? []) as $field) {
                if (!is_array($field)) {
                    continue;
                }
                if ((string) ($field['code'] ?? '') !== $primaryField) {
                    continue;
                }

                $resolved = $this->getFieldInputName($field);
                if ($resolved !== '') {
                    return $resolved;
                }
            }
        }

        $scope = $this->resolveInputNameScope();
        return $scope !== '' ? $scope . '[' . $primaryField . ']' : $primaryField;
    }

    /**
     * Get the entity ID from form data (0 for new entities).
     */
    public function getEntityId(): int
    {
        $data = $this->getFormData();
        $primaryField = $this->getPrimaryField();

        $flat = (int) ($data[$primaryField] ?? 0);
        if ($flat > 0) {
            return $flat;
        }

        foreach ($this->getFieldsets() as $fieldset) {
            foreach ((array) ($fieldset['fields'] ?? []) as $field) {
                if (!is_array($field) || (string) ($field['code'] ?? '') !== $primaryField) {
                    continue;
                }
                $resolved = $this->resolveInitialFieldValue($data, $field);
                if ($resolved !== null && $resolved !== '') {
                    $id = (int) $resolved;
                    if ($id > 0) {
                        return $id;
                    }
                }
            }
        }

        foreach (['customer', 'page', 'block'] as $bucket) {
            if (!is_array($data[$bucket] ?? null)) {
                continue;
            }
            $raw = $data[$bucket][$primaryField] ?? null;
            if ($raw !== null && (string) $raw !== '' && (int) $raw > 0) {
                return (int) $raw;
            }
        }

        return 0;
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
     * Whether the UI component declares a tabbed layout
     * (`<settings><layout><type>tabs</type></layout></settings>`).
     *
     * The `<layout>` block lives as a top-level data item on the component
     * (see `module-ui/view/base/ui_component/etc/definition.map.xml`), not
     * inside `config`.
     */
    public function isTabsLayout(): bool
    {
        $component = $this->getFormComponent();
        if ($component === null) {
            return false;
        }

        $layout = $component->getData('layout');
        $type = is_array($layout) ? ($layout['type'] ?? '') : '';
        return (string) $type === 'tabs';
    }

    /**
     * The component-level label that legacy Magento renders above the tab
     * nav (e.g. "Customer Information" on `customer_form`).
     *
     * The `label` lives under the root `<argument name="data">` array
     * alongside `js_config` (see `customer_form.xml`), not inside `config`.
     */
    public function getComponentLabel(): string
    {
        $component = $this->getFormComponent();
        if ($component === null) {
            return '';
        }

        $label = $component->getData('label');
        if ($label === null || $label === '') {
            $config = $component->getData('config') ?? [];
            $label = $config['label'] ?? '';
        }

        return (string) $label;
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
     * Get htmlContent tab overrides configured in layout XML.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getTabOverrides(): array
    {
        $overrides = $this->getData('tab_overrides');
        return is_array($overrides) ? $overrides : [];
    }

    /**
     * Get content blocks configured in layout XML.
     *
     * Content blocks are legacy Magento blocks (e.g. conditions editors)
     * rendered as form sections alongside regular fieldsets.
     *
     * @return list<array{type: string, name: string, label: string, sortOrder: int, collapsible: bool, opened: bool, visible: bool, column: string, html: string}>
     */
    public function getContentBlocks(): array
    {
        $contentBlocks = $this->getData('content_blocks');
        if (!is_array($contentBlocks)) {
            return [];
        }

        $blocks = [];
        foreach ($contentBlocks as $name => $config) {
            if (!is_array($config)) {
                continue;
            }
            $html = $this->renderContentBlock((string) $name, $config);

            $blocks[] = [
                'type'        => 'content_block',
                'name'        => (string) $name,
                'label'       => (string) ($config['label'] ?? ''),
                'sortOrder'   => (int) ($config['sort_order'] ?? 0),
                'collapsible' => (bool) ($config['collapsible'] ?? true),
                'opened'      => (bool) ($config['opened'] ?? true),
                'visible'     => $html !== '',
                'column'      => (string) ($config['column'] ?? 'main'),
                'html'        => $html,
            ];
        }

        usort($blocks, static fn (array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);
        return $blocks;
    }

    /**
     * Render a single content block using layout child lookup or programmatic creation.
     *
     * Programmatic creation is preferred to avoid block-name collisions caused by
     * the Hyvä theme's layout handle duplication.
     */
    private function renderContentBlock(string $name, array $config): string
    {
        $blockClass = (string) ($config['block_class'] ?? '');
        $template = (string) ($config['template'] ?? '');
        $childName = (string) ($config['child_name'] ?? $name);
        $children = (array) ($config['children'] ?? []);

        try {
            if ($blockClass !== '') {
                $block = $this->getLayout()->createBlock($blockClass);
                $setTemplateMethod = 'setTemplate';
                if ($template !== '' && is_callable([$block, $setTemplateMethod])) {
                    $block->{$setTemplateMethod}($template);
                }
                foreach ($children as $alias => $childConfig) {
                    if (!is_array($childConfig)) {
                        continue;
                    }
                    $childClass = (string) ($childConfig['block_class'] ?? '');
                    if ($childClass === '') {
                        continue;
                    }
                    $childBlockInstance = $this->getLayout()->createBlock($childClass);
                    if (!empty($childConfig['template']) && is_callable([$childBlockInstance, $setTemplateMethod])) {
                        $childBlockInstance->{$setTemplateMethod}((string) $childConfig['template']);
                    }
                    $setChildMethod = 'setChild';
                    if (is_callable([$block, $setChildMethod])) {
                        $block->{$setChildMethod}((string) $alias, $childBlockInstance);
                    }
                }
                return (string) $block->toHtml();
            }

            $childBlock = $this->getChildBlock($childName);
            if ($childBlock) {
                return (string) $childBlock->toHtml();
            }
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Hyva form content block render failed: ' . $e->getMessage(),
                ['block' => $name, 'class' => $blockClass, 'exception' => $e]
            );
        }

        return '';
    }

    /**
     * Get all form sections (fieldsets + content blocks + htmlContent stubs).
     *
     * Section order follows the declaration order in the merged UI XML
     * config, matching legacy admin behaviour (e.g. `customer_form` declares
     * `customer_edit_tab_view_content` before the `customer` fieldset, so
     * Customer View is the first tab). `sortOrder` is used only as a
     * tie-breaker when two sections share the same declared position.
     *
     * htmlContent components (e.g. customer `Customer View`, `Orders`,
     * `Newsletter`) can't be instantiated via our programmatic factory path
     * because they rely on a layout-registered block, so we read the merged
     * UI XML config directly to surface them as stub tabs.
     *
     * @return list<array>
     */
    public function getAllSections(): array
    {
        $fieldsetsByName = [];
        foreach ($this->getFieldsets() as $fieldset) {
            $hasFields = (bool) ($fieldset['has_fields'] ?? false);
            $hasPrimitives = (bool) ($fieldset['has_primitives'] ?? false);
            $type = ($hasFields || $hasPrimitives) ? 'fieldset' : 'listing_stub';
            $fieldset['type'] = $type;
            $fieldsetsByName[$fieldset['name']] = $fieldset;
        }

        $stubsByName = [];
        foreach ($this->getHtmlContentStubs() as $stub) {
            $stubsByName[$stub['name']] = $stub;
        }

        // Iterate the raw UI config children in their declared order so each
        // section lands in the position the XML author intended.
        $namespace = (string) ($this->getData('namespace') ?? '');
        $raw = $namespace !== '' ? $this->loadRawComponentData($namespace) : [];
        $root = $raw[$namespace] ?? reset($raw) ?: [];
        $rawChildren = is_array($root['children'] ?? null) ? $root['children'] : [];

        $ordered = [];
        $seen = [];
        $index = 0;
        foreach (array_keys($rawChildren) as $childName) {
            $section = $fieldsetsByName[$childName] ?? $stubsByName[$childName] ?? null;
            if ($section === null) {
                continue;
            }
            $section['_declaredIndex'] = $index++;
            $ordered[] = $section;
            $seen[$childName] = true;
        }

        // Fieldsets/stubs that weren't declared at the root (e.g. content
        // blocks injected by layout XML) still need to appear — tack them on
        // at the end in their current order.
        foreach ($fieldsetsByName as $name => $section) {
            if (!isset($seen[$name])) {
                $section['_declaredIndex'] = $index++;
                $ordered[] = $section;
            }
        }
        foreach ($stubsByName as $name => $section) {
            if (!isset($seen[$name])) {
                $section['_declaredIndex'] = $index++;
                $ordered[] = $section;
            }
        }
        foreach ($this->getContentBlocks() as $block) {
            $block['_declaredIndex'] = $index++;
            $ordered[] = $block;
        }

        $ordered = $this->applyTabOverridesToSections($ordered);

        // Stable sort: declared position first, then sortOrder as tie-break.
        usort(
            $ordered,
            static function (array $a, array $b): int {
                $posCmp = ($a['_declaredIndex'] ?? 0) <=> ($b['_declaredIndex'] ?? 0);
                if ($posCmp !== 0) {
                    return $posCmp;
                }
                return ($a['sortOrder'] ?? 0) <=> ($b['sortOrder'] ?? 0);
            }
        );

        foreach ($ordered as &$section) {
            unset($section['_declaredIndex']);
        }
        return $ordered;
    }

    /**
     * Apply configured tab overrides to all discovered sections by name.
     *
     * This allows overriding both htmlContent stubs and top-level fieldset
     * listing stubs (e.g. customer `address`) through one mechanism.
     *
     * @param list<array> $sections
     * @return list<array>
     */
    private function applyTabOverridesToSections(array $sections): array
    {
        $tabOverrides = $this->getTabOverrides();
        if ($tabOverrides === []) {
            return $sections;
        }

        foreach ($sections as $idx => $section) {
            $name = (string) ($section['name'] ?? '');
            if ($name === '') {
                continue;
            }

            $overrideConfig = $tabOverrides[$name] ?? null;
            if (!is_array($overrideConfig)) {
                continue;
            }

            // Don't double-render a section that another pass has already
            // rendered as a tab_override.
            $sectionType = (string) ($section['type'] ?? '');
            if ($sectionType === 'tab_override') {
                continue;
            }

            $override = $this->renderTabOverride($name, $overrideConfig);
            if (!$override['visible'] || trim($override['html']) === '') {
                // Keep the original section as a safe fallback when an override
                // block fails to render, so tabs don't disappear from the nav.
                continue;
            }
            $section['type'] = 'tab_override';
            $section['visible'] = $override['visible'];
            $section['html'] = $override['html'];
            $section['column'] = (string) ($overrideConfig['column'] ?? ($section['column'] ?? 'main'));
            $section['sortOrder'] = (int) ($overrideConfig['sort_order'] ?? ($section['sortOrder'] ?? 0));
            if (isset($overrideConfig['label']) && is_string($overrideConfig['label']) && trim($overrideConfig['label']) !== '') {
                $section['label'] = (string) $overrideConfig['label'];
            }

            $sections[$idx] = $section;
        }

        return $sections;
    }

    /**
     * Read the raw merged UI config and surface top-level `htmlContent`
     * children as stub entries so they appear in the tab nav alongside
     * fieldsets. Useful for customer_form's `Customer View`, `Orders`,
     * `Newsletter`, `Billing Agreements`, `Product Reviews`, `Wish List`,
     * `Shopping cart` — all of which are htmlContent blocks in the base
     * module XML (or added by extension modules).
     *
     * @return list<array{type: string, name: string, label: string, sortOrder: int, visible: bool, has_fields: bool, listings: list<array{namespace: string, url: string}>, block_class: string, html?: string, column?: string}>
     */
    private function getHtmlContentStubs(): array
    {
        $namespace = (string) ($this->getData('namespace') ?? '');
        if ($namespace === '') {
            return [];
        }

        $raw = $this->loadRawComponentData($namespace);
        if ($raw === []) {
            return [];
        }

        $root = $raw[$namespace] ?? reset($raw) ?: [];
        $children = $root['children'] ?? [];
        if (!is_array($children)) {
            return [];
        }

        $stubs = [];
        foreach ($children as $name => $childData) {
            if (!is_array($childData)) {
                continue;
            }

            $componentType = (string) ($childData['arguments']['data']['config']['componentType']
                ?? $childData['componentType']
                ?? '');
            $className = (string) ($childData['attributes']['class'] ?? '');

            $isHtmlContent = $componentType === 'htmlContent'
                || $className === \Magento\Ui\Component\HtmlContent::class
                || is_subclass_of($className, \Magento\Ui\Component\HtmlContent::class, true);

            if (!$isHtmlContent) {
                continue;
            }

            $label = $this->extractHtmlContentLabel((string) $name, $childData);
            $sortOrder = (int) ($childData['arguments']['data']['config']['sortOrder']
                ?? $childData['arguments']['data']['config']['sort_order']
                ?? $this->findFirstBlockArg($childData, 'sort_order')
                ?? 1000);

            $stubs[] = [
                'type'        => 'listing_stub',
                'name'        => (string) $name,
                'label'       => $label,
                'sortOrder'   => $sortOrder,
                'visible'     => true,
                'has_fields'  => false,
                'listings'    => [],
                'block_class' => $this->extractHtmlContentBlockClass($childData),
            ];
        }

        return $stubs;
    }

    /**
     * Render a `tab_overrides` entry of `type: "listing"` — surface the
     * tab as a `ListGrid` rendering of an existing `*_grid` / `*_listing`
     * UI component, scoped to the current entity via `request_params`.
     *
     * Mirrors the `<insertListing>` primitive's render path: instantiate
     * `ListGrid`, set namespace + request_params, and render `toHtml()`.
     *
     * Returns ['visible' => false, 'html' => ''] on any failure so the
     * caller falls through to the safety-net "Unsupported" stub.
     *
     * @param array<string, mixed> $config
     * @return array{visible: bool, html: string}
     */
    private function renderTabOverrideListing(array $config): array
    {
        $namespace = (string) ($config['namespace'] ?? '');
        if ($namespace === '') {
            return ['visible' => false, 'html' => ''];
        }

        $registryRestorer = $this->seedCurrentCustomerRegistry();
        try {
            $block = $this->getLayout()->createBlock(
                \Hyva\AdminThemeNext\Block\Adminhtml\Grid\ListGrid::class
            );
            if ($block === false || $block === null) {
                return ['visible' => false, 'html' => ''];
            }

            $setDataMethod = 'setData';
            if (is_callable([$block, $setDataMethod])) {
                $block->{$setDataMethod}('namespace', $namespace);
                if (isset($config['request_params']) && is_array($config['request_params'])) {
                    $block->{$setDataMethod}('request_params', $config['request_params']);
                }
            }

            $setTemplateMethod = 'setTemplate';
            if (is_callable([$block, $setTemplateMethod])) {
                $block->{$setTemplateMethod}('Magento_Ui::listing/grid.phtml');
            }

            $html = (string) $block->toHtml();
            return ['visible' => trim($html) !== '', 'html' => $html];
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Hyva tab_override listing render failed: ' . $e->getMessage(),
                ['namespace' => $namespace, 'exception' => $e]
            );
        } finally {
            $registryRestorer();
        }

        return ['visible' => false, 'html' => ''];
    }

    /**
     * Seed `current_customer_id` in the core registry from the current
     * request's `id` param when not already registered. Returns a closure
     * that restores the prior registry state — call it on completion via
     * a `finally` block so the value never leaks across renders.
     *
     * Many legacy admin tab blocks (Cart / Orders / Newsletter\Grid …)
     * read this registry key in `_prepareCollection()` rather than from
     * request params or block data; without it inline-rendered tabs see
     * a null customer scope and produce empty grids.
     *
     * @return callable(): void
     */
    private function seedCurrentCustomerRegistry(): callable
    {
        $customerIdParam = $this->getRequest()->getParam('id');
        if ($customerIdParam === null || $customerIdParam === '') {
            return static function (): void {};
        }
        // Only seed on customer-edit-style routes (request path resolves the
        // `id` param to a customer). Keep this conservative — register only
        // when the registry key is currently empty so we never clobber a
        // controller-set value.
        if (!class_exists(RegistryConstants::class)) {
            return static function (): void {};
        }
        $key = RegistryConstants::CURRENT_CUSTOMER_ID;
        if ($this->coreRegistry->registry($key) !== null) {
            return static function (): void {};
        }
        $this->coreRegistry->register($key, (int) $customerIdParam);
        $registry = $this->coreRegistry;
        return static function () use ($registry, $key): void {
            $registry->unregister($key);
        };
    }

    /**
     * Apply a `tab_overrides` entry's `data` / `arguments` config to a
     * block via `setData()`, resolving `{paramName}` placeholders against
     * the current request first so config can carry shapes like
     * `customer_id={id}`. Used at both the top level and for `children`
     * entries.
     *
     * @param array<string, mixed> $config
     */
    private function applyHandlerData(BlockInterface $block, array $config): void
    {
        $merged = [];
        if (is_array($config['data'] ?? null)) {
            $merged = array_replace($merged, $config['data']);
        }
        if (is_array($config['arguments'] ?? null)) {
            $merged = array_replace($merged, $config['arguments']);
        }
        if ($merged === []) {
            return;
        }
        foreach ($merged as $argKey => $argValue) {
            if (!is_string($argKey) || $argKey === '') {
                continue;
            }
            if (is_string($argValue) && strpos($argValue, '{') !== false) {
                $argValue = $this->substituteHandlerPlaceholders($argValue);
            }
            if (is_callable([$block, 'setData'])) {
                $block->setData($argKey, $argValue);
            }
        }
    }

    /**
     * Resolve `{paramName}` placeholders in handler-config values against the
     * current HTTP request — mirrors `ListGrid::substituteRequestPlaceholders()`
     * so block-handler `data` entries can carry the same `{id}` shape that
     * listing-handler `request_params` uses.
     */
    private function substituteHandlerPlaceholders(string $template): string
    {
        if ($template === '' || strpos($template, '{') === false) {
            return $template;
        }
        $request = $this->getRequest();
        $result = preg_replace_callback(
            '/\{([A-Za-z0-9_]+)\}/',
            static function (array $m) use ($request): string {
                $value = $request->getParam($m[1]);
                return $value === null ? '' : (string) $value;
            },
            $template
        );
        return is_string($result) ? $result : $template;
    }

    /**
     * Render a configured `tab_overrides` entry. Dispatches on `type`:
     *
     *   - `type: "listing"` → `renderTabOverrideListing()` (UI-component
     *     listing rendered via Hyvä `ListGrid`).
     *   - `type: "block"` (default) → instantiate the configured legacy
     *     block, apply optional template / data / children, render `toHtml()`.
     *
     * Block-shape entries support `{paramName}` placeholders inside `data`
     * and `arguments` values (e.g. `customer_id={id}`); the registry is
     * seeded with `current_customer_id` from the request so legacy tab
     * blocks that read it in `_prepareCollection()` see the right scope.
     *
     * @return array{visible: bool, html: string}
     */
    private function renderTabOverride(string $tabName, array $config): array
    {
        $type = (string) ($config['type'] ?? 'block');
        if ($type === 'listing') {
            return $this->renderTabOverrideListing($config);
        }

        $blockClass = (string) ($config['block_class'] ?? '');
        if ($blockClass === '') {
            return ['visible' => false, 'html' => ''];
        }

        // Several legacy admin tab blocks (Customer\Edit\Tab\Cart,
        // Customer\Edit\Tab\Orders, Customer\Edit\Tab\Newsletter\Grid, …)
        // pull the current customer id from the core registry rather than
        // from request params or block data. The legacy AJAX entry-points
        // set this in their controllers (`initCurrentCustomer()`); inline
        // rendering bypasses the controller, so we seed the registry from
        // the current request's `id` param and unwind on completion.
        $registryRestorer = $this->seedCurrentCustomerRegistry();

        try {
            $block = $this->getLayout()->createBlock($blockClass);
            if ($block === false || $block === null) {
                return ['visible' => false, 'html' => ''];
            }

            if ($block instanceof UiTabInterface && !$block->canShowTab()) {
                return ['visible' => false, 'html' => ''];
            }
            $isHiddenMethod = 'isHidden';
            $isHidden = method_exists($block, $isHiddenMethod) ? (bool) $block->{$isHiddenMethod}() : false;
            if ($isHidden) {
                return ['visible' => false, 'html' => ''];
            }

            $template = (string) ($config['template'] ?? '');
            $setTemplateMethod = 'setTemplate';
            if ($template !== '' && is_callable([$block, $setTemplateMethod])) {
                $block->{$setTemplateMethod}($template);
            }
            $this->applyHandlerData($block, $config);

            $children = (array) ($config['children'] ?? []);
            foreach ($children as $alias => $childConfig) {
                if (!is_array($childConfig)) {
                    continue;
                }
                $childClass = (string) ($childConfig['block_class'] ?? '');
                if ($childClass === '') {
                    continue;
                }
                $childBlockInstance = $this->getLayout()->createBlock($childClass);
                if ($childBlockInstance === false || $childBlockInstance === null) {
                    continue;
                }
                if (!empty($childConfig['template']) && is_callable([$childBlockInstance, $setTemplateMethod])) {
                    $childBlockInstance->{$setTemplateMethod}((string) $childConfig['template']);
                }
                $this->applyHandlerData($childBlockInstance, $childConfig);
                $setChildMethod = 'setChild';
                if (is_callable([$block, $setChildMethod])) {
                    $block->{$setChildMethod}((string) $alias, $childBlockInstance);
                }
            }

            $html = (string) $block->toHtml();
            return ['visible' => $html !== '', 'html' => $html];
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Hyva form tab override render failed: ' . $e->getMessage(),
                ['tab' => $tabName, 'class' => $blockClass, 'exception' => $e]
            );
        } finally {
            $registryRestorer();
        }

        return ['visible' => false, 'html' => ''];
    }

    /**
     * Load the raw merged UI component XML config for the given namespace.
     *
     * Uses `DataInterfaceFactory` — the same path `UiComponentFactory::create()`
     * uses — which guarantees the merged XML tree is populated even when
     * child components (like `htmlContent`) would later fail to instantiate.
     *
     * @return array<string, array>
     */
    private function loadRawComponentData(string $namespace): array
    {
        try {
            $config = $this->uiConfigFactory->create(['componentName' => $namespace]);
            $componentData = $config->get($namespace);
            if (is_array($componentData)) {
                return [$namespace => $componentData];
            }
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Hyva form: failed to read raw UI config for htmlContent discovery',
                ['namespace' => $namespace, 'exception' => $e->getMessage()]
            );
        }
        return [];
    }

    /**
     * Resolve a human-readable tab label for an htmlContent child.
     *
     * The merged UI config rarely carries the label directly for htmlContent
     * wrappers (customer_form's `orders_content`, `newsletter_content`, etc.
     * all omit it), so we derive a label from the wrapped block name after
     * stripping the `customer_edit_tab_` prefix and `_content` suffix, with
     * a small map for names whose humanized form would be misleading
     * (e.g. `cart` → "Shopping cart", `wishlist` → "Wish List").
     */
    private function extractHtmlContentLabel(string $name, array $childData): string
    {
        $candidates = [
            $childData['arguments']['data']['config']['label'] ?? null,
            $childData['arguments']['data']['config']['tab_label'] ?? null,
            $this->findFirstBlockArg($childData, 'tab_label'),
            $this->findFirstBlockArg($childData, 'label'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return $this->escapeHtml((string) __($candidate));
            }
        }

        $blockName = (string) ($childData['arguments']['block']['name'] ?? $name);
        $base = (string) preg_replace('/^customer_edit_tab_/', '', $blockName);
        $base = (string) preg_replace('/_content$/', '', $base);

        $overrides = [
            'view'        => (string) __('Customer View'),
            'agreements'  => (string) __('Billing Agreements'),
            'cart'        => (string) __('Shopping cart'),
            'carts'       => (string) __('Shopping carts'),
            'reviews'     => (string) __('Product Reviews'),
            'wishlist'    => (string) __('Wish List'),
        ];
        if (isset($overrides[$base])) {
            return $this->escapeHtml($overrides[$base]);
        }

        return $this->escapeHtml((string) __(ucwords(str_replace('_', ' ', $base))));
    }

    /**
     * Walk a child component's `block`/`children` tree looking for an
     * argument with the given name (e.g. `tab_label`, `sort_order`).
     */
    private function findFirstBlockArg(array $childData, string $argName): mixed
    {
        $stack = [$childData];
        while ($stack !== []) {
            $node = array_pop($stack);
            if (!is_array($node)) {
                continue;
            }

            if (isset($node['arguments'][$argName])) {
                return $node['arguments'][$argName];
            }

            foreach (($node['children'] ?? []) as $nested) {
                if (is_array($nested)) {
                    $stack[] = $nested;
                }
            }
        }
        return null;
    }

    /**
     * Extract the wrapped block FQCN from an `<htmlContent>` child of the
     * merged UI config.
     *
     * The merged UI config stores the htmlContent's nested `<block>` as a
     * raw layout-XML string under `arguments.block.layout` (verified via
     * runtime probe), e.g.
     *
     *     <layout>
     *       <block class="Magento\Sales\Block\Adminhtml\CustomerOrdersTab"
     *              name="orders"/>
     *     </layout>
     *
     * The previous direct-array-access path
     * (`$childData['arguments']['block']['class']`) returns empty for that
     * shape, so we fall back to parsing the layout XML for the first
     * `<block>` element's `class` attribute. Recursive `findFirstBlockArg`
     * lookup is also attempted (covers the rare case where the merged
     * config exposes the class as a regular argument named `__class__`).
     */
    private function extractHtmlContentBlockClass(array $childData): string
    {
        $direct = $childData['arguments']['block']['class'] ?? null;
        if (is_string($direct) && $direct !== '') {
            return $direct;
        }

        $argLookup = $this->findFirstBlockArg($childData, '__class__');
        if (is_string($argLookup) && $argLookup !== '') {
            return $argLookup;
        }

        $layoutXml = $childData['arguments']['block']['layout'] ?? null;
        if (is_string($layoutXml) && $layoutXml !== '') {
            $previous = libxml_use_internal_errors(true);
            try {
                $sxe = simplexml_load_string($layoutXml);
                if ($sxe !== false) {
                    foreach ($sxe->xpath('//block[@class]') ?: [] as $blockNode) {
                        $attrs = $blockNode->attributes();
                        if ($attrs !== null && isset($attrs['class'])) {
                            $class = trim((string) $attrs['class']);
                            if ($class !== '') {
                                return $class;
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                $this->logger->debug(
                    'Hyva htmlContent block class XML parse failed: ' . $e->getMessage(),
                    ['exception' => $e]
                );
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
        }

        return '';
    }

    /**
     * Build the tab list for tabbed layouts.
     *
     * Returns every top-level fieldset (including stubs) and every content
     * block, sorted by `sortOrder`, with a consistent tab id, label, and
     * section reference so the template can render both a nav and panels.
     *
     * @return list<array{id: string, name: string, label: string, type: string, section: array}>
     */
    public function getTabs(): array
    {
        $tabs = [];
        foreach ($this->getAllSections() as $section) {
            $name = (string) ($section['name'] ?? '');
            if ($name === '') {
                continue;
            }
            if (($section['visible'] ?? true) === false) {
                continue;
            }

            $label = (string) ($section['label'] ?? '');
            if ($label === '') {
                $label = ucwords(str_replace(['_', '-'], ' ', $name));
            }

            $tabs[] = [
                'id'      => 'hyva-form-tab-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $name),
                'name'    => $name,
                'label'   => $label,
                'type'    => (string) ($section['type'] ?? 'fieldset'),
                'section' => $section,
            ];
        }

        return $tabs;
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
                $code = (string) ($field['code'] ?? '');
                if ($code === '') {
                    continue;
                }

                $value = $this->resolveInitialFieldValue($data, $field);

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
     * Resolve a field's initial value from DataProvider payload.
     *
     * Magento form fields can be scoped (e.g. `source=customer`, `dataScope=firstname`),
     * so we attempt both flat and scoped keys before falling back to defaults.
     */
    private function resolveInitialFieldValue(array $data, array $field): mixed
    {
        $code = (string) ($field['code'] ?? '');
        $dataScope = (string) ($field['dataScope'] ?? $code);
        $source = (string) ($field['source'] ?? '');

        $candidatePaths = [];
        if ($dataScope !== '') {
            $candidatePaths[] = $dataScope;
            if ($source !== '' && $dataScope !== $source && !str_starts_with($dataScope, $source . '.')) {
                $candidatePaths[] = $source . '.' . $dataScope;
            }
        }

        if ($code !== '') {
            $candidatePaths[] = $code;
            if ($source !== '' && $code !== $source && !str_starts_with($code, $source . '.')) {
                $candidatePaths[] = $source . '.' . $code;
            }
        }

        foreach (array_unique($candidatePaths) as $path) {
            $value = $this->resolveDataPathValue($data, $path);
            if ($value !== null) {
                return $value;
            }
        }

        return $field['default'] ?? null;
    }

    /**
     * Resolve a payload value from either a flat key or dot-notated path.
     */
    private function resolveDataPathValue(array $data, string $path): mixed
    {
        if ($path === '') {
            return null;
        }

        if (array_key_exists($path, $data)) {
            return $data[$path];
        }

        if (!str_contains($path, '.')) {
            return null;
        }

        $segments = explode('.', $path);
        $current = $data;
        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return null;
            }
            $current = $current[$segment];
        }

        return $current;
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
     * Render a stub card for fieldsets that are not yet fully migrated
     * (typically top-level fieldsets whose children are `insertListing`
     * or other legacy MUI components). The stub links to the legacy MUI
     * grid endpoint so admins can still reach the data.
     */
    public function renderFieldsetStub(array $fieldset): string
    {
        /** @var \Magento\Framework\View\Element\Template $templateBlock */
        $templateBlock = $this->getLayout()->createBlock(\Magento\Framework\View\Element\Template::class);

        return (string) $templateBlock
            ->setTemplate('Magento_Ui::form/fieldset-stub.phtml')
            ->setData('form_block', $this)
            ->setData('fieldset', $fieldset)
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

    /**
     * Resolve the template path for a form field based on its formElement and dataType.
     * Returns the unsupported placeholder template for unknown formElement types.
     */
    private function resolveFieldTemplate(array $field): string
    {
        $formElement = (string) ($field['formElement'] ?? 'input');
        $dataType = (string) ($field['dataType'] ?? 'text');

        if ($formElement === 'hidden') {
            return $this->getFieldTemplateByElement('hidden');
        }

        if ($dataType === 'boolean') {
            return $this->getFieldTemplateByElement('checkbox');
        }

        if ($dataType === 'date' && !$this->hasFieldTemplate($formElement)) {
            return $this->getFieldTemplateByElement('date');
        }

        if ($this->hasFieldTemplate($formElement)) {
            return $this->getFieldTemplateByElement($formElement);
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

    private function hasFieldTemplate(string $formElement): bool
    {
        return isset($this->fieldTemplateMap[$formElement]) && is_string($this->fieldTemplateMap[$formElement]);
    }

    private function getFieldTemplateByElement(string $formElement): string
    {
        $template = $this->fieldTemplateMap[$formElement] ?? '';
        return is_string($template) ? $template : '';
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

    /**
     * Extract a tagged primitive entry for a fieldset child that is not a
     * `<field>` or `<fieldset>` (e.g. `<container>`, `<component>`,
     * `<button>`, `<insertListing>`). Unsupported types return null and the
     * caller skips them silently — `<modal>` / `<insertForm>` are handled in
     * Phase 2 and intentionally produce no output here.
     *
     * @param array<string, mixed> $rawChildData merged raw config for the
     *        child component (its `arguments.data.config.componentType` is
     *        the source of truth for type discrimination).
     * @return array|null
     */
    private function extractPrimitiveEntry(UiComponentInterface $child, array $rawChildData = []): ?array
    {
        $componentType = $this->resolvePrimitiveComponentType($child, $rawChildData);
        $rawGrandChildren = is_array($rawChildData['children'] ?? null) ? $rawChildData['children'] : [];
        return match ($componentType) {
            'container'     => $this->extractContainerEntry($child, $rawGrandChildren),
            'component'     => $this->extractComponentEntry($child),
            'button'        => $this->extractButtonEntry($child),
            'insertListing' => $this->extractInsertListingEntry($child),
            'modal'         => $this->extractModalEntry($child, $rawGrandChildren),
            'insertForm'    => $this->extractInsertFormEntry($child),
            default         => null,
        };
    }

    /**
     * Discriminate the XML primitive type for a child component.
     *
     * `<container>`, `<component>`, `<button>`, `<insertListing>`, and
     * `<modal>` all instantiate as `Magento\Ui\Component\Container` at
     * runtime — `instanceof` can't tell them apart. The framework only
     * populates `componentType` in the merged config when the source XML
     * explicitly set `<settings><componentType>X</componentType></settings>`,
     * which most address-fieldset children do not. Discrimination therefore
     * combines:
     *   1. explicit `componentType` (raw config + live data)
     *   2. JS component attribute (the default class default has a
     *      distinctive path — e.g. `Magento_Ui/js/form/components/insert-listing`)
     *   3. structural cues (presence of `template`, child count, config shape)
     *
     * @param array<string, mixed> $rawChildData
     */
    private function resolvePrimitiveComponentType(UiComponentInterface $child, array $rawChildData = []): string
    {
        $explicit = (string) ($rawChildData['arguments']['data']['config']['componentType']
            ?? $rawChildData['componentType']
            ?? '');
        if ($explicit !== '') {
            return $explicit;
        }
        $config = $child->getData('config') ?? [];
        $explicit = (string) ($child->getData('componentType') ?? ($config['componentType'] ?? ''));
        if ($explicit !== '') {
            return $explicit;
        }

        $rawAttributes = (array) ($rawChildData['attributes'] ?? []);
        $jsComponent = (string) ($rawAttributes['component'] ?? ($config['component'] ?? ''));
        if ($jsComponent !== '') {
            // Default JS-component paths from `definition.xml` are the most
            // reliable element-name hint. Element-overridden custom paths
            // (e.g. `Magento_Customer/js/address/default-address` on
            // edit_billing_address) fall through to structural cues below.
            if (str_contains($jsComponent, 'insert-listing')) {
                return 'insertListing';
            }
            if (str_contains($jsComponent, 'insert-form')) {
                return 'insertForm';
            }
            if (str_contains($jsComponent, 'modal/modal')) {
                return 'modal';
            }
            if (str_ends_with($jsComponent, '/button')
                || str_contains($jsComponent, '/components/button')) {
                return 'button';
            }
        }

        $rawArgsConfig = (array) ($rawChildData['arguments']['data']['config'] ?? []);
        $hasTemplate = !empty($rawAttributes['template']) || !empty($config['template']) || !empty($rawArgsConfig['template']);
        $hasChildren = !empty($rawChildData['children']) || $child->getChildComponents() !== [];
        $hasActions = !empty($config['actions']) || !empty($rawArgsConfig['actions']);
        $hasNs = !empty($config['ns']) || !empty($rawArgsConfig['ns']);

        // `<button>`s often carry an `actions` array (declared via the
        // `<argument name="data">...<item name="actions">` shape) and never
        // have child components.
        if ($hasActions && !$hasChildren) {
            return 'button';
        }
        // `<insertListing>` always declares an `ns`. (`<insertForm>` does too,
        // but the JS-component check above already caught it.)
        if ($hasNs && !$hasChildren) {
            return 'insertListing';
        }
        // `<component template="...">` is a leaf with a KO template path.
        if ($hasTemplate && !$hasChildren) {
            return 'component';
        }
        // `<container>` wraps children; or a templated container that has
        // children (rare but possible).
        if ($hasChildren) {
            return 'container';
        }

        // Final fallback: `Container::getComponentName()` returns
        // "container.<type>" if a `type` data attribute is set.
        $name = (string) $child->getComponentName();
        if (str_contains($name, '.')) {
            $parts = explode('.', $name);
            return (string) end($parts);
        }
        return $name;
    }

    /**
     * @param array<string, array> $rawGrandChildren merged raw config keyed
     *        by child name; used to discriminate grand-children types.
     */
    private function extractContainerEntry(UiComponentInterface $child, array $rawGrandChildren = []): array
    {
        $config = $child->getData('config') ?? [];
        $children = [];
        foreach ($child->getChildComponents() as $grandChild) {
            if ($grandChild instanceof Field) {
                $fieldConfig = $this->extractFieldConfig($grandChild);
                if ($fieldConfig !== null) {
                    $children[] = ['type' => 'field', 'config' => $fieldConfig];
                }
                continue;
            }
            $rawForGrandChild = $rawGrandChildren[$grandChild->getName()] ?? [];
            $primitive = $this->extractPrimitiveEntry($grandChild, $rawForGrandChild);
            if ($primitive !== null) {
                $children[] = $primitive;
            }
        }
        return [
            'type'     => 'container',
            'name'     => (string) $child->getName(),
            'template' => (string) ($config['template'] ?? ''),
            'config'   => $config,
            'children' => $children,
        ];
    }

    private function extractComponentEntry(UiComponentInterface $child): array
    {
        $config = $child->getData('config') ?? [];
        $imports = (array) ($config['imports'] ?? []);
        $resolvedImports = $this->resolveImports($imports);
        return [
            'type'     => 'component',
            'name'     => (string) $child->getName(),
            'template' => (string) ($config['template'] ?? ''),
            'config'   => $config,
            'data'     => $resolvedImports,
        ];
    }

    private function extractButtonEntry(UiComponentInterface $child): array
    {
        $config = $child->getData('config') ?? [];
        $imports = (array) ($config['imports'] ?? []);
        $resolvedImports = $this->resolveImports($imports);
        $rawActions = (array) ($config['actions'] ?? []);
        $actions = [];
        foreach ($rawActions as $action) {
            if (!is_array($action)) {
                continue;
            }
            $actions[] = [
                'targetName' => (string) ($action['targetName'] ?? ''),
                'actionName' => (string) ($action['actionName'] ?? ''),
                'params'     => (array) ($action['params'] ?? []),
            ];
        }
        return [
            'type'    => 'button',
            'name'    => (string) $child->getName(),
            'label'   => (string) ($config['title'] ?? $config['label'] ?? ''),
            'class'   => (string) ($config['buttonClasses'] ?? ''),
            'displayAsLink' => (bool) ($config['displayAsLink'] ?? false),
            'actions' => $actions,
            'imports' => $resolvedImports,
            'config'  => $config,
        ];
    }

    /**
     * Extract a `<modal>` entry. Children (typically a single `<insertForm>`)
     * are recursed through {@see extractPrimitiveEntry()} so the modal body
     * renders inline inside the dialog.
     *
     * @param array<string, array> $rawGrandChildren
     */
    private function extractModalEntry(UiComponentInterface $child, array $rawGrandChildren = []): array
    {
        $config = $child->getData('config') ?? [];
        $title = (string) ($config['options']['title']
            ?? $config['title']
            ?? '');

        $children = [];
        foreach ($child->getChildComponents() as $grandChild) {
            $rawForGrandChild = $rawGrandChildren[$grandChild->getName()] ?? [];
            $primitive = $this->extractPrimitiveEntry($grandChild, $rawForGrandChild);
            if ($primitive !== null) {
                $children[] = $primitive;
            }
        }

        return [
            'type'     => 'modal',
            'name'     => (string) $child->getName(),
            'title'    => $title,
            'config'   => $config,
            'children' => $children,
        ];
    }

    /**
     * Extract an `<insertForm>` entry. Phase 2 renders the nested UI component
     * (e.g. `customer_address_form`) recursively through a fresh `FormRenderer`
     * block at template time — see `Magento_Ui::form/component/insert-form.phtml`.
     */
    private function extractInsertFormEntry(UiComponentInterface $child): array
    {
        $config = $child->getData('config') ?? [];
        $imports = (array) ($config['imports'] ?? []);
        $resolvedImports = $this->resolveImports($imports);

        return [
            'type'    => 'insert_form',
            'name'    => (string) $child->getName(),
            'ns'      => (string) ($config['ns'] ?? $child->getName()),
            'imports' => $resolvedImports,
            'config'  => $config,
        ];
    }

    private function extractInsertListingEntry(UiComponentInterface $child): array
    {
        $config = $child->getData('config') ?? [];
        $imports = (array) ($config['imports'] ?? []);

        // Only forward `<link>` bindings that successfully resolved against
        // the form's DataProvider — client-side hooks like `onAction` /
        // `onMassAction` use a different token shape (`ns = …`) and must not
        // become HTTP request parameters.
        $requestParams = [];
        foreach ($imports as $linkName => $sourceToken) {
            if (!is_string($linkName) || $linkName === '' || !is_string($sourceToken)) {
                continue;
            }
            $value = $this->resolveProviderToken($sourceToken);
            if ($value !== null && is_scalar($value)) {
                $requestParams[$linkName] = (string) $value;
            }
        }

        return [
            'type'           => 'insert_listing',
            'name'           => (string) $child->getName(),
            'ns'             => (string) ($config['ns'] ?? $config['dataScope'] ?? $child->getName()),
            'request_params' => $requestParams,
            'config'         => $config,
        ];
    }

    /**
     * Resolve a Magento UI `<imports>` block by walking each `<link>` value
     * through {@see resolveProviderToken()} when it references the form's
     * data provider. Tokens that point at sibling components (`${ $.ns }`,
     * `${ $.parentName }`) are stored verbatim — they're client-side concerns
     * consumed in Phase 2.
     *
     * @param array<string, mixed> $imports
     * @return array<string, mixed>
     */
    private function resolveImports(array $imports): array
    {
        $resolved = [];
        foreach ($imports as $linkName => $sourceToken) {
            if (!is_string($linkName) || $linkName === '') {
                continue;
            }
            if (!is_string($sourceToken)) {
                $resolved[$linkName] = $sourceToken;
                continue;
            }
            $value = $this->resolveProviderToken($sourceToken);
            $resolved[$linkName] = $value !== null ? $value : $sourceToken;
        }
        return $resolved;
    }

    /**
     * Resolve a `${ $.provider }:data.x.y.z` token to the underlying value
     * from the form data. Returns null when the token is not a data-provider
     * reference, when the path is empty, or when any segment is missing.
     */
    public function resolveProviderToken(string $token): mixed
    {
        if (!preg_match('/\$\{\s*\$\.provider\s*\}\s*:\s*(.+)/', $token, $m)) {
            return null;
        }
        $path = trim((string) $m[1]);
        if (str_starts_with($path, 'data.')) {
            $path = substr($path, 5);
        } elseif ($path === 'data') {
            $path = '';
        }
        $data = $this->getFormData();
        if ($path === '') {
            return $data;
        }

        $segments = explode('.', $path);
        $current = $data;
        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return null;
            }
            $current = $current[$segment];
        }
        return $current;
    }

    /**
     * Render a single primitive entry produced by {@see collectFieldsets()} /
     * {@see extractPrimitiveEntry()}. Field + component primitives have
     * dedicated render paths; everything else (container / button /
     * insertListing / modal / insertForm) is dispatched through the
     * `primitiveTemplateMap` configured in di.xml so projects can swap
     * individual templates without subclassing this block.
     */
    public function renderPrimitive(array $entry): string
    {
        $type = (string) ($entry['type'] ?? '');
        if ($type === 'field') {
            return $this->renderFormField((array) ($entry['config'] ?? []));
        }
        if ($type === 'component') {
            return $this->renderComponent($entry);
        }
        $template = $this->primitiveTemplateMap[$type] ?? '';
        if (!is_string($template) || $template === '') {
            return '';
        }
        return $this->renderPrimitiveTemplate($template, ['entry' => $entry]);
    }

    /**
     * Render the Hyvä `.phtml` mapped to the Magento KO template path on a
     * `<component>` primitive. Falls back to an empty string when the
     * template is unmapped (no `componentTemplateMap` entry).
     */
    private function renderComponent(array $entry): string
    {
        $template = (string) ($entry['template'] ?? '');
        $mapped = $template !== '' ? ($this->componentTemplateMap[$template] ?? '') : '';
        if (!is_string($mapped) || $mapped === '') {
            $this->logger->info(
                'Hyva form: unmapped ui component template',
                [
                    'template' => $template,
                    'name'     => (string) ($entry['name'] ?? ''),
                ]
            );
            return '';
        }
        return $this->renderPrimitiveTemplate($mapped, [
            'entry' => $entry,
            'data'  => (array) ($entry['data'] ?? []),
        ]);
    }

    /**
     * Shared helper: render a generic primitive template with `form_block`
     * + entry-specific data.
     *
     * @param array<string, mixed> $data
     */
    private function renderPrimitiveTemplate(string $template, array $data): string
    {
        /** @var \Magento\Framework\View\Element\Template $templateBlock */
        $templateBlock = $this->getLayout()->createBlock(\Magento\Framework\View\Element\Template::class);
        $templateBlock->setTemplate($template);
        $templateBlock->setData('form_block', $this);
        foreach ($data as $key => $value) {
            $templateBlock->setData($key, $value);
        }
        return (string) $templateBlock->toHtml();
    }
}
