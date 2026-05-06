<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Block\Adminhtml\Form;

use Hyva\AdminThemeNext\Component\ComponentResolver;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Config\DataInterfaceFactory;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Framework\View\Element\UiComponentInterface;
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
    private ?string $resolvedPrimaryField = null;
    private bool $primaryFieldResolved = false;
    private string $resolvedInputNameScope = '';
    private bool $inputNameScopeResolved = false;
    private ?TabOverrideRenderer $tabOverrideRenderer = null;

    public function __construct(
        Context $context,
        private readonly ButtonProviderFactory $buttonProviderFactory,
        private readonly LoggerInterface $logger,
        private readonly DataInterfaceFactory $uiConfigFactory,
        private readonly ComponentResolver $componentResolver,
        private readonly array $fieldTemplateMap = [],
        private readonly array $componentTemplateMap = [],
        private readonly array $primitiveTemplateMap = [],
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    private function getFormComponent(): ?UiComponentInterface
    {
        return $this->componentResolver->resolveUiComponent(
            (string) ($this->getData('namespace') ?? '')
        );
    }

    private function getTabOverrideRenderer(): TabOverrideRenderer
    {
        if ($this->tabOverrideRenderer === null) {
            /** @var TabOverrideRenderer $renderer */
            $renderer = $this->getLayout()->createBlock(TabOverrideRenderer::class);
            $this->tabOverrideRenderer = $renderer;
        }
        return $this->tabOverrideRenderer;
    }

    /**
     * Return the resolved fieldset structure with provider tokens substituted
     * against form data.
     *
     * `ComponentResolver` walks the merged UI config request-agnostically and
     * carries raw provider tokens (`${ $.provider }:data.x.y.z`) inside
     * `imports` / `request_params` entries on primitives; this method runs
     * the substitution pass that resolves those tokens against the live
     * `getFormData()` payload before the template consumes them.
     *
     * @return list<array<string, mixed>>
     */
    public function getFieldsets(): array
    {
        $resolved = $this->componentResolver->resolveForm(
            (string) ($this->getData('namespace') ?? '')
        );
        if ($resolved === null) {
            return [];
        }

        try {
            return $this->applyTokenSubstitution($resolved->fieldsets);
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva form token substitution failed: ' . $e->getMessage(),
                [
                'namespace' => (string) ($this->getData('namespace') ?? ''),
                'exception' => $e,
                ]
            );
            return $resolved->fieldsets;
        }
    }

    /**
     * Walk the resolved fieldset structure and substitute raw provider
     * tokens in primitive `imports` / `request_params` entries against
     * `getFormData()`. Tokens that don't resolve to a value remain
     * verbatim for `imports` (sibling-component bindings — client-side
     * concerns) and are dropped from `request_params` (only scalar form-data
     * values may become HTTP request parameters).
     *
     * @param  list<array<string, mixed>> $fieldsets
     * @return list<array<string, mixed>>
     */
    private function applyTokenSubstitution(array $fieldsets): array
    {
        foreach ($fieldsets as &$fieldset) {
            if (isset($fieldset['children']) && is_array($fieldset['children'])) {
                $fieldset['children'] = $this->substituteTokensInChildren($fieldset['children']);
            }
        }
        return $fieldsets;
    }

    /**
     * @param  list<array<string, mixed>> $children
     * @return list<array<string, mixed>>
     */
    private function substituteTokensInChildren(array $children): array
    {
        foreach ($children as &$entry) {
            $type = (string) ($entry['type'] ?? '');
            switch ($type) {
                case 'container':
                case 'modal':
                    if (isset($entry['children']) && is_array($entry['children'])) {
                        $entry['children'] = $this->substituteTokensInChildren($entry['children']);
                    }
                    break;
                case 'component':
                    $entry['data'] = $this->substituteImportsKeepingRaw((array) ($entry['data'] ?? []));
                    break;
                case 'button':
                case 'insert_form':
                    $entry['imports'] = $this->substituteImportsKeepingRaw((array) ($entry['imports'] ?? []));
                    break;
                case 'insert_listing':
                    $entry['request_params'] = $this->substituteRequestParams(
                        (array) ($entry['request_params'] ?? [])
                    );
                    break;
            }
        }
        return $children;
    }

    /**
     * Substitute provider tokens in an imports map. Non-string values pass
     * through; string tokens that resolve to a value via
     * {@see resolveProviderToken()} are replaced; tokens that don't resolve
     * (sibling-component bindings, malformed tokens) remain verbatim — they
     * are client-side concerns the template forwards to the JS layer.
     *
     * @param  array<string, mixed> $imports
     * @return array<string, mixed>
     */
    private function substituteImportsKeepingRaw(array $imports): array
    {
        $resolved = [];
        foreach ($imports as $linkName => $sourceToken) {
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
     * Substitute provider tokens in an `<insertListing>` request-params map.
     * Only entries that resolve to a scalar form-data value survive — sibling
     * component bindings (`onAction` / `onMassAction` style tokens) and
     * unresolved paths must not become HTTP request parameters.
     *
     * @param  array<string, mixed> $imports
     * @return array<string, string>
     */
    private function substituteRequestParams(array $imports): array
    {
        $params = [];
        foreach ($imports as $linkName => $sourceToken) {
            if (!is_string($linkName) || $linkName === '' || !is_string($sourceToken)) {
                continue;
            }
            $value = $this->resolveProviderToken($sourceToken);
            if ($value !== null && is_scalar($value)) {
                $params[$linkName] = (string) $value;
            }
        }
        return $params;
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
                $hadProviderClass = false;
                foreach ($buttonData as $subKey => $subValue) {
                    if (is_string($subValue) && str_contains($subValue, '\\')) {
                        $hadProviderClass = true;
                        $resolved = $this->resolveButtonProvider($subValue);
                        if ($resolved !== []) {
                            $buttons[] = $this->normalizeFormButton(is_string($subKey) ? $subKey : '', $resolved);
                        }
                    }
                }
                // Inline button definitions (e.g. catalog_rule_form's `back`
                // button — declared as `<url>`/`<class>`/`<label>` rather than
                // a `ButtonProviderInterface` FQCN). The button data already
                // looks like a normalised provider response; pass it straight
                // to `normalizeFormButton()` when the entry has a label.
                if (!$hadProviderClass && (string) ($buttonData['label'] ?? '') !== '') {
                    $buttons[] = $this->normalizeFormButton(
                        is_string($name) ? $name : '',
                        $buttonData
                    );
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
        // Inline button definitions (e.g. catalog_rule_form's back button)
        // declare their target as `<url path="*/*/"/>` rather than via a
        // location.href on_click. Resolve the path through the backend URL
        // builder so the rendered link points at the right admin route.
        if ($url === '' && !empty($buttonData['url'])) {
            $rawUrl = $buttonData['url'];
            $path = is_string($rawUrl) ? $rawUrl : (string) ($rawUrl['path'] ?? '');
            if ($path !== '') {
                $url = $this->getUrl($path);
            }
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
            //
            // When the data provider declares a requestFieldName but the
            // request carries no matching id (the `/new/` route), this is a
            // new-entity form: return an empty payload so the form renders
            // blank rather than prefilling with the first existing record
            // (or with the persisted-on-failure data left over by
            // dataPersistor->set() in the legacy save controllers).
            $requestFieldName = '';
            if (method_exists($dataProvider, 'getRequestFieldName')) {
                $requestFieldName = (string) $dataProvider->getRequestFieldName();
            }
            if ($requestFieldName !== '') {
                $requestedId = $this->getRequest()->getParam($requestFieldName);
                if ($requestedId === null || $requestedId === '') {
                    return [];
                }
                if (isset($allData[$requestedId])) {
                    return (array) $allData[$requestedId];
                }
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
        $override = is_string($layoutArg) && $layoutArg !== '' ? $layoutArg : null;

        $resolved = $this->componentResolver->resolveForm(
            (string) ($this->getData('namespace') ?? ''),
            $override
        );

        return $this->resolvedPrimaryField = $resolved?->primaryField ?? ($override ?? 'id');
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
     * Whether the UI component declares a tabbed layout (delegates to
     * ComponentResolver).
     */
    public function isTabsLayout(): bool
    {
        $resolved = $this->componentResolver->resolveForm(
            (string) ($this->getData('namespace') ?? '')
        );
        return $resolved?->isTabsLayout ?? false;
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
        $resolved = $this->componentResolver->resolveForm(
            (string) ($this->getData('namespace') ?? '')
        );
        return $resolved?->componentLabel ?? '';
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
     * Stub names a host project has opted out of auto-derivation via the
     * `auto_tab_discovery_excludes` block argument. Empty by default.
     *
     * @return list<string>
     */
    public function getAutoTabDiscoveryExcludes(): array
    {
        $raw = $this->getData('auto_tab_discovery_excludes');
        if (!is_array($raw)) {
            return [];
        }
        $excludes = [];
        foreach ($raw as $value) {
            if (is_string($value) && $value !== '') {
                $excludes[] = $value;
            }
        }
        return $excludes;
    }

    /**
     * Render content blocks configured in layout XML (legacy Magento blocks
     * rendered as form sections alongside regular fieldsets — e.g. conditions
     * editors). Delegates to TabOverrideRenderer.
     *
     * @return list<array{type: string, name: string, label: string, sortOrder: int, collapsible: bool, opened: bool, visible: bool, column: string, html: string}>
     */
    public function getContentBlocks(): array
    {
        $contentBlocks = $this->getData('content_blocks');
        if (!is_array($contentBlocks)) {
            return [];
        }
        return $this->getTabOverrideRenderer()->renderContentBlocks($contentBlocks);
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

        $ordered = $this->getTabOverrideRenderer()->applyOverridesToSections(
            $ordered,
            $this->getTabOverrides(),
            $this->getAutoTabDiscoveryExcludes()
        );

        // Sort: sortOrder first (legacy admin's explicit ordering signal),
        // then declared XML position as tie-break. Forms that declare no
        // sortOrder (e.g. customer_form's tabs all default to 0) end up
        // ordered by their XML declaration as before.
        usort(
            $ordered,
            static function (array $a, array $b): int {
                $orderCmp = ((int) ($a['sortOrder'] ?? 0)) <=> ((int) ($b['sortOrder'] ?? 0));
                if ($orderCmp !== 0) {
                    return $orderCmp;
                }
                return ($a['_declaredIndex'] ?? 0) <=> ($b['_declaredIndex'] ?? 0);
            }
        );

        foreach ($ordered as &$section) {
            unset($section['_declaredIndex']);
        }
        return $ordered;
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
        $resolved = $this->componentResolver->resolveForm(
            (string) ($this->getData('namespace') ?? '')
        );
        return $resolved?->htmlContentStubs ?? [];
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
        return $this->getUrl('hyva_admin_next/editor/index', ['field' => $fieldCode]);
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
