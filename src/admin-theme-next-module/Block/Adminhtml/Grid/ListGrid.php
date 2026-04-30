<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Block\Adminhtml\Grid;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns as ListingColumns;
use Psr\Log\LoggerInterface;

/**
 * Block for the Alpine/Tailwind grid list template.
 * Provides initial grid data by running the same UI component + DataProvider
 * flow as mui/index/render, so the first page loads without an AJAX call.
 */
class ListGrid extends Template
{
    private ?UiComponentInterface $listingComponent = null;
    private ?string $resolvedPrimaryField = null;
    private bool $primaryFieldResolved = false;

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
     * Resolve the listing's primary field — the column whose value uniquely
     * identifies a row (e.g. `entity_id` for products, `page_id` for CMS
     * pages, `block_id` for CMS blocks). The grid template uses this as the
     * Alpine `x-for :key` so all rows are uniquely keyed; without it,
     * multiple rows can share an undefined key and Alpine collapses them.
     *
     * Resolution order:
     *   1. Explicit `primary_field` layout argument (legacy / override).
     *   2. The data provider's `getPrimaryFieldName()` — every standard
     *      DataProvider exposes this from its `<dataProvider><settings>`.
     *   3. Fallback `'id'`.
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

        $component = $this->getListingComponent();
        if ($component !== null) {
            try {
                $dataProvider = $component->getContext()->getDataProvider();
                if ($dataProvider !== null && method_exists($dataProvider, 'getPrimaryFieldName')) {
                    $name = (string) $dataProvider->getPrimaryFieldName();
                    if ($name !== '') {
                        return $this->resolvedPrimaryField = $name;
                    }
                }
            } catch (\Throwable $e) {
                $this->logger->warning(
                    'Hyva grid primary field resolution failed: ' . $e->getMessage(),
                    [
                    'namespace' => (string) ($this->getData('namespace') ?? ''),
                    'exception' => $e,
                    ]
                );
            }
        }

        return 'id';
    }

    /**
     * Get or create the listing UI component (cached for the request).
     * Returns null if the namespace is not set.
     */
    private function getListingComponent(): ?UiComponentInterface
    {
        if ($this->listingComponent !== null) {
            return $this->listingComponent;
        }

        $namespace = (string) ($this->getData('namespace') ?? '');
        if ($namespace === '') {
            return null;
        }

        try {
            $component = $this->uiComponentFactory->create($namespace);
            $this->prepareComponent($component);
            $this->listingComponent = $component;
            return $component;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva grid component creation failed: ' . $e->getMessage(),
                [
                'namespace' => $namespace,
                'exception' => $e,
                ]
            );
            return null;
        }
    }

    /**
     * Load initial grid data using the same logic as mui/index/render:
     * create UI component by namespace, prepare it (filters/paging/sorting),
     * then return items and totalRecords from the DataProvider.
     *
     * @return array{items: array, totalRecords: int}
     */
    public function getInitialGridData(): array
    {
        $backup = $this->applyRequestParams();
        try {
            $component = $this->getListingComponent();
            if ($component === null) {
                return ['items' => [], 'totalRecords' => 0];
            }

            $context = $component->getContext();
            $dataProvider = $context->getDataProvider();
            if (!$dataProvider) {
                return ['items' => [], 'totalRecords' => 0];
            }

            // Use getDataSourceData() so column prepareDataSource (e.g. actions) is applied, same as mui/index/render
            $dataSourceResult = $context->getDataSourceData($component);
            $data = $dataSourceResult[$dataProvider->getName()]['config']['data'] ?? [];
            $items = isset($data['items']) && is_array($data['items']) ? $data['items'] : [];
            $totalRecords = (int) ($data['totalRecords'] ?? 0);

            return ['items' => $items, 'totalRecords' => $totalRecords];
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva grid initial data failed: ' . $e->getMessage(),
                [
                'namespace' => (string) ($this->getData('namespace') ?? ''),
                'exception' => $e,
                ]
            );
            return ['items' => [], 'totalRecords' => 0];
        } finally {
            $this->restoreRequestParams($backup);
        }
    }

    /**
     * Return resolved request_params (after placeholder substitution) so the
     * grid template can forward them to the AJAX fetch URL. Placeholders like
     * `{id}` are resolved from the current request.
     *
     * @return array<string, string>
     */
    public function getResolvedRequestParams(): array
    {
        $params = $this->getData('request_params');
        if (!is_array($params) || $params === []) {
            return [];
        }
        $resolved = [];
        foreach ($params as $key => $value) {
            if (!is_string($key) || $key === '') {
                continue;
            }
            if (is_array($value) || is_object($value)) {
                continue;
            }
            $resolved[$key] = $this->substituteRequestPlaceholders((string) $value);
        }
        return $resolved;
    }

    /**
     * Apply configured request_params to the HTTP request so the DataProvider
     * sees them during initial server-side render. Returns a backup of prior
     * values keyed by param name so they can be restored afterwards.
     *
     * @return array<string, mixed>
     */
    private function applyRequestParams(): array
    {
        $params = $this->getResolvedRequestParams();
        if ($params === []) {
            return [];
        }
        /** @var \Magento\Framework\HTTP\PhpEnvironment\Request $request */
        $request = $this->getRequest();
        $backup = [];
        foreach ($params as $key => $value) {
            $backup[$key] = $request->getParam($key);
            $request->setParam($key, $value);
        }
        return $backup;
    }

    /**
     * Restore request params saved by {@see applyRequestParams()}.
     *
     * @param array<string, mixed> $backup
     */
    private function restoreRequestParams(array $backup): void
    {
        if ($backup === []) {
            return;
        }
        /** @var \Magento\Framework\HTTP\PhpEnvironment\Request $request */
        $request = $this->getRequest();
        foreach ($backup as $key => $value) {
            $request->setParam($key, $value);
        }
    }

    /**
     * Substitute `{param_name}` placeholders with values from the current
     * request. Missing params resolve to an empty string.
     */
    private function substituteRequestPlaceholders(string $template): string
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
     * Get toolbar buttons from the UI component.
     * Resolves button provider class references (FQCN) via getButtonData().
     * Returns an array of button configs with name, label, url, and optional class.
     *
     * @return array<int, array{name: string, label: string, url: string, class?: string}>
     */
    public function getToolbarButtons(): array
    {
        $component = $this->getListingComponent();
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
                if (($resolved['label'] ?? '') !== '') {
                    $url = $this->resolveButtonUrl($resolved);
                    if ($url !== '') {
                        $buttons[] = $this->normalizeButtonEntry(is_string($name) ? $name : '', $resolved, $url);
                    }
                }
                continue;
            }
            if (!is_array($buttonData)) {
                continue;
            }
            // Resolve any nested FQCN keys (e.g. add_liveview_page => FQCN) as separate buttons
            foreach ($buttonData as $subKey => $subValue) {
                if (is_string($subValue) && str_contains($subValue, '\\')) {
                    $resolved = $this->resolveButtonProvider($subValue);
                    if (($resolved['label'] ?? '') !== '') {
                        $url = $this->resolveButtonUrl($resolved);
                        if ($url !== '') {
                            $buttons[] = $this->normalizeButtonEntry(is_string($subKey) ? $subKey : '', $resolved, $url);
                        }
                    }
                }
            }
            // Main button entry (skip if it's only FQCN placeholders)
            if (($buttonData['label'] ?? '') === '') {
                continue;
            }
            $url = $this->resolveButtonUrl($buttonData);
            if ($url === '') {
                continue;
            }
            $buttons[] = $this->normalizeButtonEntry(is_string($name) ? $name : '', $buttonData, $url);
        }

        usort($buttons, fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
        return array_values($buttons);
    }

    /**
     * Build a single toolbar button array for the template.
     */
    private function normalizeButtonEntry(string $name, array $buttonData, string $url): array
    {
        return [
            'name' => $name,
            'label' => (string) $buttonData['label'],
            'url' => $url,
            'class' => $buttonData['class'] ?? 'secondary',
            'sort_order' => (int) ($buttonData['sort_order'] ?? 0),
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
                'Hyva grid button provider failed: ' . $e->getMessage(),
                [
                'provider' => $providerClass,
                'exception' => $e,
                ]
            );
            return [];
        }
    }

    /**
     * Resolve button URL from button data (path or from on_click location.href).
     */
    private function resolveButtonUrl(array $buttonData): string
    {
        if (!empty($buttonData['url'])) {
            $path = is_string($buttonData['url']) ? $buttonData['url'] : ($buttonData['url']['path'] ?? '');
            return $path !== '' ? $this->getUrl($path) : '';
        }
        if (!empty($buttonData['on_click']) && is_string($buttonData['on_click'])) {
            if (preg_match('/location\.href\s*=\s*[\'"]([^\'"]+)[\'"]/', $buttonData['on_click'], $m)) {
                return $m[1];
            }
        }
        return '';
    }

    /**
     * Get the columns container from the listing UI component (child with component name "columns").
     */
    private function getColumnsContainer(): ?UiComponentInterface
    {
        $component = $this->getListingComponent();
        if ($component === null) {
            return null;
        }
        foreach ($component->getChildComponents() as $child) {
            if ($child->getComponentName() === ListingColumns::NAME) {
                return $child;
            }
        }
        return null;
    }

    /**
     * Get columns from the UI component.
     * Returns the same shape as layout: column key => ['label' => ..., 'display' => ..., 'value_map' => ...]
     * Layout can override by passing columns in block arguments; template prefers this when non-empty.
     *
     * @return array<string, array{label: string, display?: string, value_map?: array<string, string>}>
     */
    public function getColumns(): array
    {
        $columnsContainer = $this->getColumnsContainer();
        if ($columnsContainer === null) {
            return [];
        }

        try {
            $result = [];
            foreach ($columnsContainer->getChildComponents() as $name => $column) {
                if ($name === 'ids' || $name === 'actions') {
                    continue;
                }
                $config = $column->getData('config') ?? [];
                if (!is_array($config)) {
                    continue;
                }
                $label = (string) ($config['label'] ?? $name);
                $visible = $config['visible'] ?? true;
                if ($visible === false || $visible === 'false') {
                    continue;
                }
                $entry = ['label' => $label];
                $dataType = $config['dataType'] ?? null;
                if ($dataType === 'select') {
                    $options = $this->resolveColumnOptions($column);
                    if ($options !== []) {
                        $entry['value_map'] = $options;
                    }
                }
                if ($name === 'is_active') {
                    $entry['display'] = 'status_pill';
                }

                if ($config['component'] === 'Magento_Ui/js/grid/columns/thumbnail') {
                    $entry['display'] = 'thumbnail';
                }

                if (isset($config['sortable'])) {
                    $entry['sortable'] = $config['sortable'] === false ? false : true;
                }

                if (isset($config['bodyTmpl'])) {
                    $entry['bodyTmpl'] = $config['bodyTmpl'];
                    $entry['isHtmlFormatted'] = $config['bodyTmpl'] === 'ui/grid/cells/html';
                }

                $result[$name] = $entry;
            }
            return $result;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva grid getColumns failed: ' . $e->getMessage(),
                [
                'namespace' => (string) ($this->getData('namespace') ?? ''),
                'exception' => $e,
                ]
            );
            return [];
        }
    }

    /**
     * Get columns in the format expected by the grid list template: list of
     * ['key' => ..., 'label' => ..., 'valueMap' => ..., 'display' => ..., etc.].
     * Prefers UI component columns when available, otherwise layout columns.
     *
     * @return list<array{key: string, label: string, valueMap?: array<string, string>, display?: string, sortable?: bool, bodyTmpl?: string, isHtmlFormatted?: bool}>
     */
    public function getVisibleColumnsConfig(): array
    {
        $columnsFromBlock = $this->getColumns();
        $columnsData = $columnsFromBlock !== [] ? $columnsFromBlock : ($this->getData('columns') ?? $this->getData('visible_columns') ?? []);
        if (!is_array($columnsData)) {
            return [];
        }
        $visibleColumnsConfig = [];
        foreach ($columnsData as $columnKey => $value) {
            if (is_array($value) && isset($value['label'])) {
                $col = ['key' => (string) $columnKey, 'label' => (string) $value['label']];
                if (!empty($value['value_map']) && is_array($value['value_map'])) {
                    $col['valueMap'] = $value['value_map'];
                }
                if (!empty($value['display'])) {
                    $col['display'] = (string) $value['display'];
                }
                if (isset($value['sortable'])) {
                    $col['sortable'] = (bool) $value['sortable'];
                }
                if (!empty($value['bodyTmpl'])) {
                    $col['bodyTmpl'] = (string) $value['bodyTmpl'];
                }
                if (!empty($value['isHtmlFormatted'])) {
                    $col['isHtmlFormatted'] = (bool) $value['isHtmlFormatted'];
                }
                $visibleColumnsConfig[] = $col;
            } elseif (!is_array($value)) {
                $visibleColumnsConfig[] = ['key' => (string) $columnKey, 'label' => (string) $value];
            }
        }
        return $visibleColumnsConfig;
    }

    /**
     * Resolve options for a select column to value_map format (value => label).
     *
     * @return array<string, string>
     */
    private function resolveColumnOptions(UiComponentInterface $column): array
    {
        $config = $column->getData('config');
        if (is_array($config) && isset($config['options'])) {
            $optionsSource = $config['options'];
            $optionsArray = $this->resolveOptionsSource($optionsSource, $column);
            if (!empty($optionsArray)) {
                return $this->convertOptionsToMap($optionsArray);
            }
        }
        
        return [];
    }
    
    /**
     * Convert options array to value => label map.
     *
     * @param  array $options
     * @return array<string, string>
     */
    private function convertOptionsToMap(array $options): array
    {
        $map = [];
        foreach ($options as $opt) {
            if (is_array($opt) && array_key_exists('label', $opt)) {
                $value = isset($opt['value']) ? (string) $opt['value'] : '';
                $map[$value] = (string) $opt['label'];
            }
        }
        return $map;
    }

    /**
     * Get filters derived from the UI component columns (filter setting per column).
     * Returns the same shape as layout: list of ['key' => ..., 'label' => ..., 'type' => ..., 'options' => [...]]
     *
     * @return array<int, array{key: string, label: string, type: string, options?: array<int, array{value: string, label: string}>}>
     */
    public function getFilters(): array
    {
        $columnsContainer = $this->getColumnsContainer();
        if ($columnsContainer === null) {
            $this->logger->warning(
                'Hyva grid: columns container not found',
                [
                'namespace' => (string) ($this->getData('namespace') ?? ''),
                ]
            );
            return [];
        }

        try {
            $filters = [];
            foreach ($columnsContainer->getChildComponents() as $name => $column) {
                if ($name === 'ids' || $name === 'actions') {
                    continue;
                }
                $config = $column->getData('config') ?? [];
                if (!is_array($config)) {
                    continue;
                }
                
                $filterType = $config['filter'] ?? null;
                if ($filterType === null || $filterType === '') {
                    continue;
                }
                $label = (string) ($config['label'] ?? $name);

                if ($filterType === 'text') {
                    $filters[] = ['key' => $name, 'label' => $label, 'type' => 'text'];
                    continue;
                }
                if ($filterType === 'textRange') {
                    $filters[] = ['key' => $name . '_from', 'label' => $label . ' (From)', 'type' => 'text'];
                    $filters[] = ['key' => $name . '_to', 'label' => $label . ' (To)', 'type' => 'text'];
                    continue;
                }
                if ($filterType === 'dateRange') {
                    $filters[] = ['key' => $name . '_from', 'label' => $label . ' (From)', 'type' => 'date'];
                    $filters[] = ['key' => $name . '_to', 'label' => $label . ' (To)', 'type' => 'date'];
                    continue;
                }
                if ($filterType === 'select') {
                    $options = $this->resolveFilterOptions($column);
                    $this->logger->info(
                        'Hyva grid filter options resolved',
                        [
                        'column' => $name,
                        'options_count' => count($options),
                        'has_config_options' => !empty($column->getData('config/options')),
                        'config_options_type' => is_object($column->getData('config/options'))
                            ? get_class($column->getData('config/options'))
                            : get_debug_type($column->getData('config/options')),
                        ]
                    );
                    $filters[] = ['key' => $name, 'label' => $label, 'type' => 'select', 'options' => $options];
                }
            }
            return $filters;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva grid getFilters failed: ' . $e->getMessage(),
                [
                'namespace' => (string) ($this->getData('namespace') ?? ''),
                'exception' => $e,
                ]
            );
            return [];
        }
    }

    /**
     * Get filters in the format expected by the grid list template: list of
     * ['key' => ..., 'label' => ..., 'type' => ..., 'options' => [...]].
     * Prefers UI component filters when available, otherwise layout filters.
     *
     * @return list<array{key: string, label: string, type: string, options?: list<array{value: string, label: string}>}>
     */
    public function getFilterDefinitions(): array
    {
        $filtersFromBlock = $this->getFilters();
        $filtersData = $filtersFromBlock !== [] ? $filtersFromBlock : ($this->getData('filters') ?? []);
        if (!is_array($filtersData)) {
            return [];
        }
        $filterDefinitions = [];
        foreach ($filtersData as $filterKey => $value) {
            if (is_array($value) && isset($value['key'])) {
                $def = [
                    'key' => (string) $value['key'],
                    'label' => (string) ($value['label'] ?? ''),
                    'type' => (string) ($value['type'] ?? 'text'),
                ];
                if (!empty($value['options']) && is_array($value['options'])) {
                    $def['options'] = $this->normalizeFilterOptions($value['options']);
                    $this->prependSelectPlaceholder($def);
                }
                $filterDefinitions[] = $def;
                continue;
            }
            if (is_array($value)) {
                $def = [
                    'key' => (string) $filterKey,
                    'label' => (string) ($value['label'] ?? ''),
                    'type' => (string) ($value['type'] ?? 'text'),
                ];
                if (!empty($value['options']) && is_array($value['options'])) {
                    $def['options'] = $this->normalizeFilterOptions($value['options']);
                    $this->prependSelectPlaceholder($def);
                }
                $filterDefinitions[] = $def;
            } else {
                $filterDefinitions[] = [
                    'key' => (string) $filterKey,
                    'label' => (string) $value,
                    'type' => 'text',
                ];
            }
        }
        return $filterDefinitions;
    }

    /**
     * Prepend a "Select" placeholder option (empty value) to a filter def that has options.
     *
     * @param array{options?: list<array{value: string, label: string}>} $def
     */
    private function prependSelectPlaceholder(array &$def): void
    {
        if (isset($def['options']) && $def['options'] !== []) {
            array_unshift($def['options'], ['value' => '', 'label' => (string) __('Select...')]);
        }
    }

    /**
     * Normalize options to list of {value, label} for template.
     *
     * @param  array<int, array{value?: mixed, label?: mixed}> $options
     * @return list<array{value: string, label: string}>
     */
    private function normalizeFilterOptions(array $options): array
    {
        $list = [];
        foreach ($options as $opt) {
            if (is_array($opt) && array_key_exists('label', $opt)) {
                $list[] = [
                    'value' => isset($opt['value']) ? (string) $opt['value'] : '',
                    'label' => (string) $opt['label'],
                ];
            }
        }
        return $list;
    }

    /**
     * Resolve options for a select filter to list of {value, label}.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function resolveFilterOptions(UiComponentInterface $column): array
    {
        $config = $column->getData('config');
        if (is_array($config)) {
            if (isset($config['options'])) {
                $optionsSource = $config['options'];
                $result = $this->resolveOptionsSource($optionsSource, $column);
                if (!empty($result)) {
                    return $result;
                }
            }
        }
        
        return [];
    }
    
    /**
     * Resolve an options source (object, class name, or array).
     *
     * @param  mixed                $optionsSource
     * @param  UiComponentInterface $column
     * @return array<int, array{value: string, label: string}>
     */
    private function resolveOptionsSource($optionsSource, UiComponentInterface $column): array
    {
        // Already an array
        if (is_array($optionsSource)) {
            return $this->convertOptionsToArray($optionsSource);
        }
        
        // Options might be an already-instantiated object
        if (is_object($optionsSource)) {
            try {
                if ($optionsSource instanceof OptionSourceInterface) {
                    return $this->convertOptionsToArray($optionsSource->toOptionArray());
                }
                if (method_exists($optionsSource, 'toOptionArray')) {
                    return $this->convertOptionsToArray($optionsSource->toOptionArray());
                }
            } catch (\Throwable $e) {
                $this->logger->debug('Filter options from object failed: ' . $e->getMessage(), ['column' => $column->getName()]);
            }
        }
        
        // Options might be a class name string
        if (is_string($optionsSource) && $optionsSource !== '') {
            try {
                $source = $this->objectManager->get($optionsSource);
                if ($source instanceof OptionSourceInterface) {
                    $result = $this->convertOptionsToArray($source->toOptionArray());
                    $this->logger->info(
                        'Hyva grid: resolved options from OptionSourceInterface',
                        [
                        'column' => $column->getName(),
                        'class' => $optionsSource,
                        'count' => count($result),
                        ]
                    );
                    return $result;
                }
                if (method_exists($source, 'toOptionArray')) {
                    $result = $this->convertOptionsToArray($source->toOptionArray());
                    $this->logger->info(
                        'Hyva grid: resolved options via toOptionArray method',
                        [
                        'column' => $column->getName(),
                        'class' => $optionsSource,
                        'count' => count($result),
                        ]
                    );
                    return $result;
                }
                $this->logger->warning(
                    'Hyva grid: options source has no toOptionArray method',
                    [
                    'column' => $column->getName(),
                    'class' => $optionsSource,
                    'methods' => get_class_methods($source),
                    ]
                );
            } catch (\Throwable $e) {
                $this->logger->warning(
                    'Filter options resolution failed: ' . $e->getMessage(),
                    [
                    'column' => $column->getName(),
                    'class' => $optionsSource,
                    'exception' => get_class($e),
                    ]
                );
            }
        }
        
        $this->logger->warning(
            'Hyva grid: no options found for filter',
            [
            'column' => $column->getName(),
            'optionsSourceType' => is_object($optionsSource) ? get_class($optionsSource) : get_debug_type($optionsSource),
            ]
        );
        
        return [];
    }
    
    /**
     * Convert options array to normalized format.
     *
     * @param  array $options
     * @return array<int, array{value: string, label: string}>
     */
    private function convertOptionsToArray(array $options): array
    {
        $list = [];
        foreach ($options as $opt) {
            if (is_array($opt) && array_key_exists('label', $opt)) {
                $list[] = [
                    'value' => isset($opt['value']) ? (string) $opt['value'] : '',
                    'label' => (string) $opt['label'],
                ];
            }
        }
        return $list;
    }

    /**
     * Get mass actions from the UI component.
     * Returns an array of action configs with type, label, url, and optional confirm.
     *
     * @return array<int, array{type: string, label: string, url: string, confirm?: array}>
     */
    public function getMassActions(): array
    {
        $component = $this->getListingComponent();
        if ($component === null) {
            return [];
        }

        try {
            $listingTop = $component->getComponent('listing_top');
            if ($listingTop === null) {
                return [];
            }

            $massAction = $listingTop->getComponent('listing_massaction');
            if ($massAction === null) {
                return [];
            }

            $config = $massAction->getData('config');
            if (!is_array($config) || !isset($config['actions']) || !is_array($config['actions'])) {
                return [];
            }

            $actions = [];
            foreach ($config['actions'] as $actionConfig) {
                if (!is_array($actionConfig)) {
                    continue;
                }

                $type = $actionConfig['type'] ?? '';
                $label = $actionConfig['label'] ?? '';

                // Skip actions without a URL (e.g., callback-only actions like Edit)
                $urlData = $actionConfig['url'] ?? null;
                if ($urlData === null) {
                    continue;
                }

                // Extract URL path from the url config
                $urlPath = '';
                if (is_string($urlData)) {
                    $urlPath = $urlData;
                } elseif (is_array($urlData)) {
                    $urlPath = $urlData['path'] ?? '';
                }

                if ($type === '' || $label === '' || $urlPath === '') {
                    continue;
                }

                $action = [
                    'type' => $type,
                    'label' => $label,
                    'url' => $this->getUrl($urlPath),
                ];

                // Add confirm config if present
                if (isset($actionConfig['confirm']) && is_array($actionConfig['confirm'])) {
                    $action['confirm'] = $actionConfig['confirm'];
                }

                $actions[] = $action;
            }

            return $actions;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Failed to get mass actions: ' . $e->getMessage(),
                [
                'namespace' => (string) ($this->getData('namespace') ?? ''),
                'exception' => $e,
                ]
            );
            return [];
        }
    }

    /**
     * Recursively prepare the UI component (same as \Magento\Ui\Controller\Index\Render).
     */
    private function prepareComponent(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }
}
