<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Block\Adminhtml\Form;

use Hyva\AdminThemeNext\Component\ComponentResolver;
use Hyva\AdminThemeNext\Component\ResolvedForm;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;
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
    private bool $currentProductHydrated = false;
    private ?object $fullyLoadedProduct = null;

    public function __construct(
        Context $context,
        private readonly LoggerInterface $logger,
        private readonly ComponentResolver $componentResolver,
        private readonly Registry $coreRegistry,
        private readonly array $fieldTemplateMap = [],
        private readonly array $componentTemplateMap = [],
        private readonly array $primitiveTemplateMap = [],
        private readonly array $extraValidationRules = [],
        array $data = []
    ) {
        parent::__construct($context, $data);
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
        $resolved = $this->resolveForm();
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
                        (array) ($entry['request_params'] ?? []),
                        (array) ($entry['exports'] ?? [])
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
     * The map is keyed by the IMPORT link name (e.g. `productId`), but the
     * listing's data provider reads from HTTP params keyed by the
     * corresponding EXPORT target (`params.current_product_id` =>
     * `current_product_id`). When an exports entry is present for the
     * import key, its `params.<NAME>` tail wins as the outbound HTTP param
     * name. Without a matching export the import name is used verbatim
     * (back-compat for listings that read their import key directly).
     *
     * @param  array<string, mixed> $imports
     * @param  array<string, mixed> $exports
     * @return array<string, string>
     */
    private function substituteRequestParams(array $imports, array $exports = []): array
    {
        $params = [];
        foreach ($imports as $linkName => $sourceToken) {
            if (!is_string($linkName) || $linkName === '' || !is_string($sourceToken)) {
                continue;
            }
            $value = $this->resolveProviderToken($sourceToken);
            if ($value === null || !is_scalar($value)) {
                continue;
            }
            $paramName = $this->resolveExportParamName($linkName, $exports) ?? $linkName;
            $params[$paramName] = (string) $value;
        }
        return $params;
    }

    /**
     * Translate an import link name into the HTTP request-param name the
     * listing's data provider expects by reading the matching `exports`
     * entry. Magento writes exports as `${ $.externalProvider }:params.<NAME>`
     * — the tail after `params.` is the param key the data provider reads
     * via `$request->getParam(<NAME>)`. Returns null when no usable export
     * is present for the link (caller falls back to the import name).
     *
     * @param array<string, mixed> $exports
     */
    private function resolveExportParamName(string $linkName, array $exports): ?string
    {
        $token = $exports[$linkName] ?? null;
        if (!is_string($token) || $token === '') {
            return null;
        }
        if (!preg_match('/:\s*params\.([A-Za-z0-9_]+)/', $token, $m)) {
            return null;
        }
        return $m[1] !== '' ? $m[1] : null;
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

        // Dotted dataScope (e.g. `quantity_and_stock_status.is_in_stock`) is
        // Magento's dot-notation shorthand for nested array keys — the input
        // name must bracketize each segment so the controller receives the
        // proper PHP array shape (`quantity_and_stock_status[is_in_stock]`)
        // rather than a literal dotted key. Flat keys pass through unchanged.
        if (str_contains($localKey, '.')) {
            $segments = explode('.', $localKey);
            if ($scope !== '') {
                array_unshift($segments, $scope);
            }
            $head = array_shift($segments);
            return $head . '[' . implode('][', $segments) . ']';
        }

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

        // Single-wrapped-key shape (e.g. `customer_form` returning
        // `{ customer: { firstname, …}}`): scope = the single key.
        if (count($data) === 1) {
            $key = (string) array_key_first($data);
            $value = $data[$key];
            if ($key !== '' && is_array($value) && $value !== [] && $this->isAssocArray($value)) {
                return $this->resolvedInputNameScope = $key;
            }
        }

        // Multi-key shape with a namespace-matching wrapper (e.g. product_form
        // returning `{ product: {...}, is_downloadable: '0', links: [...], …}`):
        // the entity sub-array is keyed by the form-namespace prefix. Derive
        // the scope from the namespace so input names round-trip to the
        // legacy controller's `product[<code>]` shape.
        $wrapper = $this->getDataScopeWrapperKey($data);
        if ($wrapper !== '') {
            return $this->resolvedInputNameScope = $wrapper;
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
     * Thin adapter: `ComponentResolver::resolveForm()` walks the
     * `<settings><buttons>` block (provider FQCNs, split-button buckets,
     * inline `<url>`/`<class>`/`<label>` shapes) and returns normalised
     * entries with plain URLs; this method walks them and applies the
     * request-aware `back=<route>` substitution via `resolveButtonBackParam`
     * — same layered pattern as the Slice A token-substitution pass for
     * fieldset primitives.
     *
     * @return list<array{name: string, label: string, class: string, sort_order: int, url: string, on_click: string, options: list<array<string, mixed>>, back_param: string}>
     */
    public function getToolbarButtons(): array
    {
        $resolved = $this->resolveForm();
        if ($resolved === null) {
            return [];
        }

        $buttons = [];
        foreach ($resolved->toolbarButtons as $button) {
            $options = [];
            foreach ((array) ($button['options'] ?? []) as $option) {
                if (is_array($option)) {
                    $option['back_param'] = $this->resolveButtonBackParam($option);
                    $options[] = $option;
                }
            }
            $buttons[] = [
                'name'       => (string) ($button['name'] ?? ''),
                'label'      => (string) ($button['label'] ?? ''),
                'class'      => (string) ($button['class'] ?? ''),
                'sort_order' => (int) ($button['sort_order'] ?? 0),
                'url'        => (string) ($button['url'] ?? ''),
                'on_click'   => (string) ($button['on_click'] ?? ''),
                'options'    => $options,
                'back_param' => $this->resolveButtonBackParam([
                    'data_attribute' => (array) ($button['data_attribute'] ?? []),
                ]),
            ];
        }
        return $buttons;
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
     * Load form data from the DataProvider.
     *
     * @return array<string, mixed>
     */
    public function getFormData(): array
    {
        $component = $this->resolveForm()?->component;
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
        $component = $this->resolveForm()?->component;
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
     *
     * Thin adapter: prefers data-provider `title` / `name` (request-aware
     * payload from `getFormData()`), falling back to the resolver-supplied
     * `componentLabel` for the new-entity / no-data case.
     */
    public function getFormTitle(): string
    {
        $data = $this->getFormData();
        foreach (['title', 'name'] as $field) {
            if (!empty($data[$field])) {
                return (string) $data[$field];
            }
        }

        $componentLabel = $this->resolveForm()?->componentLabel ?? '';
        if ($componentLabel !== '') {
            return $componentLabel;
        }

        return $this->isNewEntity() ? (string) __('New') : (string) __('Edit');
    }

    /**
     * Whether the UI component declares a tabbed layout (delegates to
     * ComponentResolver).
     */
    public function isTabsLayout(): bool
    {
        return $this->resolveForm()?->isTabsLayout ?? false;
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
        return $this->resolveForm()?->componentLabel ?? '';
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
     * Get all form sections (fieldsets + htmlContent stubs + content blocks).
     *
     * Thin adapter: `ComponentResolver::resolveForm()` builds the
     * fieldset/htmlContent-stub list (declared XML order, sortOrder primary,
     * declared position tie-break — all request-agnostic). This adapter
     * folds in the layout-arg-driven `tab_overrides` via `TabOverrideRenderer`
     * (request-aware: instantiates legacy blocks, seeds the customer
     * registry, substitutes request-param placeholders) and appends any
     * `content_blocks` configured on the layout — preserving the
     * post-processing seam established by ADR-0004.
     *
     * @return list<array>
     */
    public function getAllSections(): array
    {
        $resolved = $this->resolveForm();
        if ($resolved === null) {
            return [];
        }

        $sections = $this->getTabOverrideRenderer()->applyOverridesToSections(
            $resolved->allSections,
            $this->getTabOverrides(),
            $this->getAutoTabDiscoveryExcludes()
        );

        // The resolver is request-agnostic, so primitive imports / request_params
        // come back with raw provider tokens. Mirror the substitution pass
        // getFieldsets() runs so tab-rendered sections (e.g. customer Addresses)
        // resolve their tokens before reaching templates.
        $sections = $this->applyTokenSubstitution($sections);

        foreach ($this->getContentBlocks() as $block) {
            $sections[] = $block;
        }

        return $sections;
    }

    /**
     * Build the tab list for tabbed layouts.
     *
     * Thin adapter: re-derives tab metadata from the override-applied
     * section list so tab labels and visibility pick up any changes the
     * `tab_overrides` config introduced. The resolver's `$tabs` property
     * carries the same shape derived from raw `allSections` (pre-override),
     * which is the right surface for unit tests that assert against the
     * resolver in isolation.
     *
     * @return list<array{id: string, name: string, label: string, type: string, section: array}>
     */
    public function getTabs(): array
    {
        $resolved = $this->resolveForm();
        if ($resolved === null) {
            return [];
        }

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
     * Resolve the form's structural view via `ComponentResolver`. Cached
     * once per render via the resolver's per-request namespace cache.
     */
    private function resolveForm(): ?ResolvedForm
    {
        return $this->componentResolver->resolveForm(
            (string) ($this->getData('namespace') ?? '')
        );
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
        if (false && (string) $this->getData('namespace') === 'product_form') {
            // Dump the raw product-details fieldset config from the merged UI component tree.
            $rawComponent = $this->resolveForm()?->component;
            $rawDetails = null;
            if ($rawComponent) {
                foreach ($rawComponent->getChildComponents() as $child) {
                    if ($child->getName() === 'product-details') {
                        $rawDetails = $child;
                        break;
                    }
                }
            }
            $rawConfig = $rawDetails ? ($rawDetails->getData('config') ?? []) : [];
            $this->logger->info('[hyva-form-state-debug] product-details raw config', [
                'all_data_keys' => $rawDetails ? array_keys($rawDetails->getData()) : [],
                'config' => $rawConfig,
                'label_attr' => $rawDetails ? $rawDetails->getData('label') : '(no-component)',
            ]);
            // Sample interesting child components
            if ($rawDetails) {
                $allNames = [];
                foreach ($rawDetails->getChildComponents() as $c) { $allNames[] = $c->getName(); }
                $this->logger->info('[hyva-form-state-debug] product-details direct children', ['names' => $allNames]);
                foreach ($rawDetails->getChildComponents() as $c) {
                    $cn = $c->getName();
                    if (in_array($cn, ['container_weight', 'container_status', 'container_visibility', 'container_attribute_set_id', 'container_advanced_inventory_button', 'container_quantity_and_stock_status_qty', 'quantity_and_stock_status_qty'], true) || str_contains($cn, 'create_category') || str_contains($cn, 'advanced_pricing') || str_contains($cn, 'advanced_inventory') || str_contains($cn, 'attribute_set') || str_contains($cn, 'category_ids')) {
                        $cfg = $c->getData('config') ?? [];
                        $this->logger->info('[hyva-form-state-debug] container '.$cn, [
                            'class' => get_class($c),
                            'config' => array_intersect_key($cfg, ['dataScope'=>1, 'label'=>1, 'componentType'=>1, 'formElement'=>1, 'source'=>1, 'template' => 1]),
                            'children' => array_map(static fn ($gc) => [
                                'name' => $gc->getName(),
                                'class' => get_class($gc),
                                'config' => array_intersect_key($gc->getData('config') ?? [], ['dataScope'=>1, 'label'=>1, 'componentType'=>1, 'formElement'=>1, 'source'=>1, 'prefer' => 1, 'template' => 1, 'elementTmpl' => 1, 'options' => 1, 'multiple' => 1]),
                            ], $c->getChildComponents()),
                        ]);
                    }
                }
            }
        }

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
                } elseif ($field['formElement'] === 'checkbox' || $field['dataType'] === 'boolean' || $field['formElement'] === 'state') {
                    // `state` is the sentinel for `use_config_<X>` companion
                    // siblings paired into the primary field's metadata —
                    // they need a defaulted '0'/'1' state entry so the
                    // inline toggle binding renders the correct initial
                    // checked state. Same hydration as checkbox/boolean.
                    if ($value === null && $field['default'] !== null) {
                        $state[$code] = $this->normalizeStateValue($field['default']);
                    } else {
                        $state[$code] = $value === null ? '0' : $this->normalizeStateValue($value);
                    }
                } elseif (is_array($value)) {
                    // A non-multiselect field landed with an array value
                    // (notably `category_ids` on the product form, which
                    // vendor surfaces as a custom KO multiselect rather than
                    // a stock `<multiselect>` element). Pass the array
                    // through verbatim so the downstream chip-list / picker
                    // template can iterate over it. Falls back to comma-join
                    // when the consumer expects a flat scalar — Alpine handles
                    // both shapes transparently because `x-model` mirrors
                    // whatever the bound value happens to be.
                    $state[$code] = array_values(array_map(
                        static fn (mixed $item): string => is_scalar($item) ? (string) $item : '',
                        $value
                    ));
                } else {
                    $state[$code] = $value !== null ? $this->normalizeStateValue($value) : '';
                }
            }
        }

        return $state;
    }

    /**
     * Build the per-field validation rule map for Alpine evaluation.
     *
     * Walks the resolved fieldsets + tabbed sections and pulls each field's
     * `validation` array (the rule-name => params shape Magento UI components
     * carry under `<validation>`), keyed by the field's Alpine state code.
     * Rules with boolean-`false` params are dropped (matches the legacy
     * "disable a rule" convention from
     * `<rule name="X" xsi:type="boolean">false</rule>`).
     *
     * The output is what `hyvaFormEdit()` consumes to drive client-side
     * validation: `HyvaValidation.validateField(formState[code], rules[code])`.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getFormValidationRules(): array
    {
        $rules = [];
        foreach ($this->collectFieldsForState() as $field) {
            $code = (string) ($field['code'] ?? '');
            if ($code === '') {
                continue;
            }
            $fieldRules = $this->normaliseValidationRules((array) ($field['validation'] ?? []));
            if ($fieldRules !== []) {
                $rules[$code] = $fieldRules;
            }
        }

        // Merge DI-supplied extras keyed by form namespace. Lets host projects
        // patch in rules vendor declared in JS-only form components (e.g.
        // product_form's date-range pair, which vendor wires through
        // `Magento_Ui/js/form/components/group` rather than the `<validation>`
        // metadata our resolver reads). Per-namespace rules merge field-by-field
        // so an extras entry adds to (never replaces) any field already carrying
        // rules from the merged UI XML.
        $namespace = (string) ($this->getData('namespace') ?? '');
        if ($namespace !== '' && isset($this->extraValidationRules[$namespace])) {
            $extras = (array) $this->extraValidationRules[$namespace];
            foreach ($extras as $fieldCode => $extraRules) {
                if (!is_string($fieldCode) || $fieldCode === '' || !is_array($extraRules)) {
                    continue;
                }
                $normalised = $this->normaliseValidationRules($extraRules);
                if ($normalised === []) {
                    continue;
                }
                $rules[$fieldCode] = array_merge($rules[$fieldCode] ?? [], $normalised);
            }
        }

        return $rules;
    }

    /**
     * Walk every field reachable from getFieldsets() and every section
     * produced by getAllSections() so validation also covers fields rendered
     * inside tabs that aren't in the top-level fieldset list.
     *
     * @return list<array<string, mixed>>
     */
    private function collectFieldsForState(): array
    {
        $collected = [];
        foreach ($this->getFieldsets() as $fieldset) {
            foreach ((array) ($fieldset['fields'] ?? []) as $field) {
                if (is_array($field)) {
                    $collected[] = $field;
                }
            }
        }
        foreach ($this->getAllSections() as $section) {
            $this->walkSectionForFields((array) ($section['children'] ?? []), $collected);
        }
        return $collected;
    }

    /**
     * @param array<int, mixed>          $entries
     * @param list<array<string, mixed>> $collected
     */
    private function walkSectionForFields(array $entries, array &$collected): void
    {
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $type = (string) ($entry['type'] ?? '');
            if ($type === 'field') {
                $config = (array) ($entry['config'] ?? []);
                if ($config !== []) {
                    $collected[] = $config;
                }
            }
            if (isset($entry['children']) && is_array($entry['children'])) {
                $this->walkSectionForFields($entry['children'], $collected);
            }
        }
    }

    /**
     * Drop disabled rules (boolean false / string "false"). Leaves enabled
     * entries intact so the JS side sees exactly what the UI XML declared.
     *
     * @param  array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function normaliseValidationRules(array $raw): array
    {
        $out = [];
        foreach ($raw as $name => $params) {
            if (!is_string($name) || $name === '') {
                continue;
            }
            if ($params === false || $params === 'false') {
                continue;
            }
            $out[$name] = $params;
        }
        return $out;
    }

    /**
     * Resolve a field's initial value from DataProvider payload.
     *
     * Magento form fields can be scoped (e.g. `source=customer`, `dataScope=firstname`),
     * so we attempt both flat and scoped keys before falling back to defaults.
     *
     * Some data providers (notably product_form's
     * `Magento\Catalog\Ui\DataProvider\Product\Form\ProductDataProvider`) wrap
     * the entity's field map under a top-level key — for product_form that key
     * is `product`. The field config itself only knows its own dataScope
     * (`name`, `sku`, `quantity_and_stock_status.qty`, …); the wrapper key
     * lives on the parent fieldset's `dataScope` (vendor sets it to
     * `data.product` in EAV modifier). Rather than threading that fieldset
     * scope through every layer, we derive the wrapper key from the form's
     * namespace and probe both the flat path and the wrapped path. Customer-,
     * CMS-, rule-form data providers return their entity flat so the wrapper
     * candidate misses and the flat lookup wins — no change for those forms.
     */
    private function resolveInitialFieldValue(array $data, array $field): mixed
    {
        $code = (string) ($field['code'] ?? '');
        $dataScope = (string) ($field['dataScope'] ?? $code);
        $source = (string) ($field['source'] ?? '');

        $candidatePaths = [];
        $wrapperKey = $this->getDataScopeWrapperKey($data);
        if ($dataScope !== '') {
            $candidatePaths[] = $dataScope;
            if ($wrapperKey !== '' && !str_starts_with($dataScope, $wrapperKey . '.')) {
                $candidatePaths[] = $wrapperKey . '.' . $dataScope;
            }
            if ($source !== '' && $dataScope !== $source && !str_starts_with($dataScope, $source . '.')) {
                $candidatePaths[] = $source . '.' . $dataScope;
            }
        }

        if ($code !== '') {
            $candidatePaths[] = $code;
            if ($wrapperKey !== '' && !str_starts_with($code, $wrapperKey . '.')) {
                $candidatePaths[] = $wrapperKey . '.' . $code;
            }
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

        // Sub-array probe: scan one level inside `data[wrapperKey]` (e.g.
        // `data.product`) for any associative-array value that contains the
        // field's code or dataScope as a key. Resolves cases where vendor
        // declares a compound dataScope like `quantity_and_stock_status.qty`
        // in XML but the UI-component pipeline truncates it to just `qty`
        // by the time the field reaches the resolver. The `qty` field is
        // nested inside `data.product.quantity_and_stock_status.qty` —
        // probing one level of containers picks it up without needing the
        // resolver to retain the full path.
        if ($wrapperKey !== '' && is_array($data[$wrapperKey] ?? null)) {
            foreach ($data[$wrapperKey] as $subKey => $subVal) {
                if (!is_array($subVal)) {
                    continue;
                }
                foreach ([$dataScope, $code] as $needle) {
                    if ($needle !== '' && array_key_exists($needle, $subVal)) {
                        $value = $subVal[$needle];
                        if ($value !== null) {
                            return $value;
                        }
                    }
                }
            }
        }

        // Final fallback: probe the `current_product` registry directly. The
        // product form's `Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\Eav::modifyData`
        // walks only attributes returned by its attribute-set grouping pass —
        // attributes like `weight`, `tax_class_id`, `country_of_manufacture`
        // and many EAV multiselect attributes (`activity`, `material`, etc.)
        // can land in the meta tree (so the field is rendered) without being
        // emitted into the data payload (so its initial value is empty). The
        // canonical source is the registered product entity itself; use it to
        // backfill the value so the form renders with the user's actual data.
        // Customer/CMS/rule forms never set `current_product` so this is a
        // no-op for them.
        $registryValue = $this->resolveValueFromCurrentProduct($code, $dataScope);
        if ($registryValue !== null) {
            return $registryValue;
        }

        return $field['default'] ?? null;
    }

    /**
     * Resolve a fully-loaded entity for hydration. For the product form we
     * look up the product via `Magento\Catalog\Api\ProductRepositoryInterface`
     * which is the canonical "load every EAV attribute" entrypoint — the
     * `current_product` registry entry the controller sets is only partially
     * hydrated (Magento lazy-loads EAV attributes on demand), so attributes
     * like `weight`, `tax_class_id`, `country_of_manufacture` and every
     * multiselect EAV attribute (`activity`, `material`, etc.) come back
     * null off the registry directly. Repository load fixes that in one
     * pass. Cached per render so we don't repeat the heavy load.
     */
    private function getFullyLoadedCurrentProduct(): ?object
    {
        if ($this->currentProductHydrated) {
            return $this->fullyLoadedProduct;
        }
        $this->currentProductHydrated = true;

        $registered = $this->coreRegistry->registry('current_product');
        if (!is_object($registered) || !method_exists($registered, 'getId')) {
            return $this->fullyLoadedProduct = null;
        }
        $productId = (int) $registered->getId();
        if ($productId <= 0) {
            return $this->fullyLoadedProduct = $registered;
        }

        try {
            /** @var \Magento\Catalog\Api\ProductRepositoryInterface $repo */
            $repo = \Magento\Framework\App\ObjectManager::getInstance()
                ->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
            $store = (int) ($registered->getStoreId() ?? 0);
            $loaded = $repo->getById($productId, false, $store, true);
            return $this->fullyLoadedProduct = $loaded;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva form: repository load of current_product failed: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }

        return $this->fullyLoadedProduct = $registered;
    }

    /**
     * Read a field value off the registered `current_product`. Tries the
     * field's dataScope first, then the field code, then dot-walks compound
     * scopes like `quantity_and_stock_status.qty`. Returns null when the
     * registry is empty or the attribute isn't present on the product.
     */
    private function resolveValueFromCurrentProduct(string $code, string $dataScope): mixed
    {
        $product = $this->getFullyLoadedCurrentProduct();
        if (!$product || !is_object($product)) {
            return null;
        }

        foreach ([$dataScope, $code] as $key) {
            if ($key === '') {
                continue;
            }
            if (!str_contains($key, '.')) {
                if (method_exists($product, 'getData')) {
                    $value = $product->getData($key);
                    if ($value !== null && $value !== '') {
                        return $value;
                    }
                }
                // Some product fields (notably `website_ids`) are exposed only
                // through dedicated getter methods on the loaded product —
                // `getData('website_ids')` returns null because the resource
                // model populates the linkage via `getWebsiteIds()` rather
                // than as a regular data column. Camel-case the snake_case
                // key and try the matching `getXxx()` method as a fallback.
                $getter = 'get' . str_replace(' ', '', ucwords(str_replace('_', ' ', $key)));
                if (method_exists($product, $getter)) {
                    /** @var callable $callable */
                    $callable = [$product, $getter];
                    $value = $callable();
                    if ($value !== null && $value !== '' && $value !== []) {
                        return $value;
                    }
                }
                continue;
            }

            // Compound scope (e.g. `quantity_and_stock_status.qty`). Walk down
            // through getData on the head, then array access for the tail
            // since `quantity_and_stock_status` is stored as a nested array.
            $segments = explode('.', $key);
            $head = array_shift($segments);
            $cursor = method_exists($product, 'getData') ? $product->getData($head) : null;
            foreach ($segments as $seg) {
                if (!is_array($cursor) || !array_key_exists($seg, $cursor)) {
                    $cursor = null;
                    break;
                }
                $cursor = $cursor[$seg];
            }
            if ($cursor !== null && $cursor !== '') {
                return $cursor;
            }
        }

        return null;
    }

    /**
     * Derive the wrapper key under which the data provider nests the
     * entity record. For `product_form` the key is `product`. For most
     * other forms (customer, CMS page, catalog rule) the provider returns
     * the entity flat and this returns `''`.
     *
     * Rule: take the form namespace, strip a trailing `_form` suffix, and
     * use the resulting key if it appears as an associative-array sibling
     * in `$data`. Returns `''` when there is no such wrapper.
     *
     * Cached per-request via `inputNameScopeResolved` neighbour because the
     * derivation is identity-on-namespace and the data shape does not change
     * between calls in a single request.
     *
     * @param array<string, mixed> $data
     */
    private function getDataScopeWrapperKey(array $data): string
    {
        $namespace = (string) ($this->getData('namespace') ?? '');
        if ($namespace === '') {
            return '';
        }
        $candidate = preg_replace('/_form$/', '', $namespace) ?? $namespace;
        if ($candidate === '') {
            return '';
        }
        if (!array_key_exists($candidate, $data)) {
            return '';
        }
        $wrapped = $data[$candidate];
        if (!is_array($wrapped) || $wrapped === []) {
            return '';
        }
        return $candidate;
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
     * Render the reusable iframed-widget shell.
     *
     * Wraps `Magento_Ui::form/widget/iframed-widget.phtml` — the canonical
     * iframe-bridge used by heavy legacy widgets we keep on the legacy theme
     * (wysiwyg today; pagebuilder, media gallery, configurable variations,
     * custom options, downloadable links, bundle items as each lands). The
     * protocol (sessionStorage handoff key `hyva-editor-{requestId}` plus
     * `hyva-editor-save` / `hyva-editor-cancel` postMessage events) is
     * documented in `docs/iframed-widgets.md` — pass the shape described
     * there as `$widgetConfig` (`frame_url`, `field_name`, `model_expression`
     * required; `input_name`, `request_id_namespace`, `button_label`,
     * `modal_title`, `show_preview` optional).
     *
     * @param array<string, mixed> $widgetConfig
     */
    public function renderIframedWidget(array $widgetConfig): string
    {
        /** @var \Magento\Framework\View\Element\Template $templateBlock */
        $templateBlock = $this->getLayout()->createBlock(\Magento\Framework\View\Element\Template::class);

        return (string) $templateBlock
            ->setTemplate('Magento_Ui::form/widget/iframed-widget.phtml')
            ->setData('widget_config', $widgetConfig)
            ->toHtml();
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
     * Render the "Use Config Settings" companion toggle for a field that
     * carries a `use_config_companion` metadata entry (paired into the
     * primary field by `ComponentResolver::unwrapAttributeContainer()` —
     * see the `gift_message_available` / `use_config_gift_message_available`
     * shape on the product form, and the same convention vendor uses for
     * `tax_class_id`, `country_of_manufacture`, and the gift-wrapping fields
     * on Adobe Commerce).
     *
     * The toggle binds to `formState[<companion_code>]` (`'1'` = use config
     * → primary field is disabled; `'0'` = override → primary field is
     * editable). A hidden input mirrors the same state into the POST so
     * `product[use_config_<X>]=0|1` round-trips through the legacy save
     * controller exactly like the legacy admin posts it.
     *
     * Field templates render this AFTER their own input element so the
     * toggle sits to the right (or under, depending on the parent grid)
     * of the field it gates. Templates that don't call this method silently
     * degrade to two separate rows (functional but visually two rows
     * instead of one — degraded, not broken).
     */
    public function renderUseConfigCompanion(array $field): string
    {
        $companion = $field['use_config_companion'] ?? null;
        if (!is_array($companion) || empty($companion['code'])) {
            return '';
        }

        /** @var \Magento\Framework\View\Element\Template $templateBlock */
        $templateBlock = $this->getLayout()->createBlock(\Magento\Framework\View\Element\Template::class);

        // Compute the POST input name through the same scope-resolution
        // path the field templates use so multi-form parity (product_form
        // vs customer_form vs flat) holds without duplication.
        $companionField = [
            'code'      => (string) $companion['code'],
            'dataScope' => (string) ($companion['dataScope'] ?? $companion['code']),
            'source'    => (string) ($companion['source'] ?? ''),
        ];

        return (string) $templateBlock
            ->setTemplate('Magento_Ui::form/element/use-config-companion.phtml')
            ->setData('form_block', $this)
            ->setData('field', $field)
            ->setData('companion', $companion)
            ->setData('companion_input_name', $this->getFieldInputName($companionField))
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

        // `state` is a sentinel emitted by ComponentResolver for
        // form-state-only sibling entries (`use_config_<X>` companions
        // paired into the primary field's `use_config_companion` metadata).
        // The primary field's template renders the companion's checkbox +
        // hidden inline via FormRenderer::renderUseConfigCompanion(), so
        // emitting a separate field row here would duplicate the
        // `product[use_config_<X>]` POST key. Silent-degrade to a no-op.
        if ($formElement === 'state') {
            return 'Magento_Ui::form/element/unsupported.phtml';
        }

        // formElement wins when it's explicitly select/multiselect — vendor
        // sometimes ships a select with dataType=boolean (e.g. product form's
        // `product_has_weight` "This item has weight / This item has no
        // weight" dropdown). Treating dataType=boolean as a checkbox in that
        // case throws away the option labels.
        if (($formElement === 'select' || $formElement === 'multiselect')
            && $this->hasFieldTemplate($formElement)
        ) {
            return $this->getFieldTemplateByElement($formElement);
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
