<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Block\Adminhtml\Grid;

use Hyva\AdminThemeNext\Component\ComponentResolver;
use Hyva\AdminThemeNext\Component\ResolvedListing;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Psr\Log\LoggerInterface;

/**
 * Block for the Alpine/Tailwind grid list template.
 * Provides initial grid data by running the same UI component + DataProvider
 * flow as mui/index/render, so the first page loads without an AJAX call.
 */
class ListGrid extends Template
{
    private ?string $resolvedPrimaryField = null;
    private bool $primaryFieldResolved = false;
    private ?ResolvedListing $resolved = null;
    private bool $resolvedAttempted = false;

    public function __construct(
        Context $context,
        private readonly LoggerInterface $logger,
        private readonly ComponentResolver $componentResolver,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Resolve the listing once per request via `ComponentResolver` and cache.
     */
    private function getResolved(): ?ResolvedListing
    {
        if ($this->resolvedAttempted) {
            return $this->resolved;
        }
        $this->resolvedAttempted = true;

        $layoutArg = $this->getData('primary_field');
        $override = is_string($layoutArg) && $layoutArg !== '' ? $layoutArg : null;

        return $this->resolved = $this->componentResolver->resolveListing(
            (string) ($this->getData('namespace') ?? ''),
            $override
        );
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
        $override = is_string($layoutArg) && $layoutArg !== '' ? $layoutArg : null;

        return $this->resolvedPrimaryField = $this->getResolved()?->primaryField ?? ($override ?? 'id');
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
            $resolved = $this->getResolved();
            if ($resolved === null) {
                return ['items' => [], 'totalRecords' => 0];
            }

            $context = $resolved->component->getContext();
            $dataProvider = $context->getDataProvider();
            if (!$dataProvider) {
                return ['items' => [], 'totalRecords' => 0];
            }

            // Use getDataSourceData() so column prepareDataSource (e.g. actions) is applied, same as mui/index/render
            $dataSourceResult = $context->getDataSourceData($resolved->component);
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
     * Get toolbar buttons from the UI component (resolved with URLs already
     * routed; delegates to ComponentResolver).
     *
     * @return list<array{name: string, label: string, url: string, class: string, sort_order: int}>
     */
    public function getToolbarButtons(): array
    {
        return $this->getResolved()?->toolbarButtons ?? [];
    }

    /**
     * Get columns from the UI component (delegates to ComponentResolver).
     *
     * @return array<string, array{label: string, display?: string, value_map?: array<string, string>, sortable?: bool, bodyTmpl?: string, isHtmlFormatted?: bool}>
     */
    public function getColumns(): array
    {
        return $this->getResolved()?->columns ?? [];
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
     * Get filters derived from the UI component columns (delegates to
     * ComponentResolver).
     *
     * @return list<array{key: string, label: string, type: string, options?: list<array{value: string, label: string}>}>
     */
    public function getFilters(): array
    {
        return $this->getResolved()?->filters ?? [];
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
     * Get mass actions from the UI component (delegates to ComponentResolver).
     *
     * @return list<array{type: string, label: string, url: string, confirm?: array}>
     */
    public function getMassActions(): array
    {
        return $this->getResolved()?->massActions ?? [];
    }
}
