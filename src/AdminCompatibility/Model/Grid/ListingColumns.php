<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\Column\BatchDataSourceInterface;
use Hyva\AdminCompatibility\Model\Grid\Column\TextAdapterInterface;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Filters;
use Magento\Ui\Component\Filters\Type\Date;
use Magento\Ui\Component\Filters\Type\DateRange;
use Magento\Ui\Component\Filters\Type\Input;
use Magento\Ui\Component\Filters\Type\Range;
use Magento\Ui\Component\Filters\Type\Select;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction\Columns\Column as Selection;

class ListingColumns
{
    private const UI_SELECT_PRESET = [
        'component' => 'Magento_Ui/js/form/element/ui-select',
        'template' => 'ui/grid/filters/elements/ui-select',
    ];
    private const FILTERS = ['text', 'select', 'textRange', 'dateRange'];
    private const CELLS = [
        'Magento_Ui/js/grid/columns/column' => 'text',
        'Magento_Ui/js/grid/columns/select' => 'text',
        'Magento_Ui/js/grid/columns/date' => 'text',
        'Magento_Ui/js/grid/columns/thumbnail' => 'image',
        'Magento_Ui/js/grid/columns/actions' => 'actions',
        'Magento_InventoryCatalogAdminUi/js/product/grid/cell/quantity-per-source' => 'source_quantity',
        'Magento_InventorySalesAdminUi/js/product/grid/cell/salable-quantity' => 'stock',
    ];

    // Magento's price columns (catalog prices, order totals and purchased prices); a module's subclass counts too.
    private const MONEY_COLUMNS = [
        \Magento\Catalog\Ui\Component\Listing\Columns\Price::class,
        \Magento\Sales\Ui\Component\Listing\Column\Price::class,
        \Magento\Sales\Ui\Component\Listing\Column\PurchasedPrice::class,
    ];

    private const BODY_TEMPLATES = [
        'ui/grid/cells/text',
        'ui/grid/cells/actions',
        'ui/grid/cells/thumbnail',
        'Magento_Catalog/grid/cells/preserved',
        'Magento_InventoryCatalogAdminUi/product/grid/cell/source-items.html',
        'Magento_InventorySalesAdminUi/grid/cells/salable-quantity',
        'Magento_InventorySalesAdminUi/product/grid/cell/salable-quantity.html',
    ];

    public function __construct(
        private readonly PreparedHtml $html,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly CellTemplates $cellTemplates,
        private readonly array $cells = [],
        private readonly array $bodyTemplates = [],
        private readonly array $textAdapters = [],
        private readonly array $batchColumns = []
    ) {
    }

    public function translate(
        Columns $component,
        bool $includeHidden = false,
        array $saved = [],
        ?array $selected = null,
        array $filterAdapters = [],
        ?Filters $filterGroup = null
    ): ?array {
        $columns = [];
        $renderers = [];
        $bindings = [];
        $knownBodies = [...self::BODY_TEMPLATES, ...$this->bodyTemplates];
        $dedicatedFilters = $filterGroup?->getChildComponents() ?? [];
        $selectPreset = $filterGroup && !$filterGroup->getData('config/componentDisabled')
            && $filterGroup->getData('config/visible') !== false
            ? $filterGroup->getData('config/templates/filters/select') ?? [] : [];
        foreach ($component->getChildComponents() as $column) {
            $config = $column->getData('config');
            $visible = (bool) ($config['visible'] ?? true);
            $controllable = (bool) ($config['controlVisibility'] ?? true);
            if ($column instanceof Selection || !empty($config['componentDisabled'])) {
                continue;
            }
            $js = $config['component'] ?? '';
            $adapter = $this->getTextAdapter($column);
            $cell = $adapter !== null ? 'text' : ($this->cells[$js] ?? self::CELLS[$js] ?? null);
            $body = $config['bodyTmpl'] ?? null;
            if ($adapter === null && $cell === 'text' && $body === 'ui/grid/cells/html') {
                $cell = 'html';
            }
            $name = $column->getName();
            $controllable = $controllable && $cell !== 'actions';
            if ($controllable) {
                $visible = $selected !== null ? isset($selected[$name]) : ($saved[$name]['visible'] ?? $visible) === true;
            }
            if (!$visible && (!$includeHidden || !$controllable)) {
                continue;
            }
            if (is_string($body) && !array_key_exists($body, $renderers)) {
                $renderers[$body] = $this->cellTemplates->resolve($body);
            }
            $renderer = is_string($body) ? $renderers[$body] : null;
            if (is_array($renderer) && !$renderer['decorate']) {
                $cell = 'custom';
            }
            $unknownBody = $adapter === null && !$renderer && $cell !== 'html' && $body !== null
                && !in_array($body, $knownBodies, true);
            $binding = null;
            if ($unknownBody && $cell === 'text' && is_string($body)) {
                if (!array_key_exists($body, $bindings)) {
                    $bindings[$body] = $this->cellTemplates->simpleBinding($body);
                }
                $binding = $bindings[$body];
                $cell = $binding['cell'] ?? $cell;
            }
            $filter = isset($filterAdapters[$name]) || isset($dedicatedFilters[$name])
                ? null : $this->getFilter($column, $selectPreset);
            if ($renderer === false || ($renderer && $renderer['decorate'] && $cell !== 'text')
                || $cell === null || (!isset($config['label']) && $cell !== 'actions')
                || ($adapter !== null && !empty($config['editor'])) || $filter === false
                || ($unknownBody && !$binding)
            ) {
                if (!$visible) {
                    if ($includeHidden && $controllable && isset($config['label'])) {
                        $columns[$name] = [
                            'key' => $name, 'label' => (string) $config['label'], 'cell' => 'unavailable',
                            'sortOrder' => (int) ($config['sortOrder'] ?? 0), 'visible' => false, 'controllable' => true,
                            'filter' => null, 'sortable' => false,
                        ];
                    }
                    continue;
                }
                $field = $config['filter'] ?? null;
                $select = $filter === false && (is_array($field) ? ($field['filterType'] ?? null) : $field) === 'select'
                    ? array_replace((array) $selectPreset, is_array($field) ? $field : []) : [];
                $this->diagnostics->record('grid.columns.configuration', [
                    'component' => $component->getContext()->getNamespace(),
                    'column' => $column->getName(),
                    'class' => $column::class,
                    'javascript' => $select['component'] ?? $js,
                    'template' => $select['template'] ?? $body,
                    'control' => $filter === false ? 'filter' : '',
                ]);
                return null;
            }
            $choices = $cell === 'html' ? [] : (array) ($config['options'] ?? []);
            $columns[$name] = [
                'key' => $name,
                'visible' => $visible,
                'controllable' => $controllable,
                'label' => (string) ($config['label'] ?? __('Actions')),
                'cell' => $cell,
                'imagePreview' => $cell === 'image' && !empty($config['has_preview']),
                'choices' => $choices,
                'labels' => $this->getOptionLabels($choices),
                'filter' => $filter,
                'sortOrder' => (int) ($config['sortOrder'] ?? 0),
                'sortable' => (bool) ($config['sortable'] ?? in_array($cell, ['text', 'html'], true)),
                'sorting' => $config['sorting'] ?? null,
                'cellTemplate' => $renderer['template'] ?? null,
                'textClasses' => $binding['classes'] ?? '',
                'textAdapter' => $adapter,
                // Date cells show a short localised date (with the time unless the column's format has none).
                'date' => $adapter === null && $cell === 'text' && $js === 'Magento_Ui/js/grid/columns/date'
                    ? (preg_match('/[HhKkm]/', (string) ($config['dateFormat'] ?? 'H')) ? 'datetime' : 'date') : null,
                'actionTemplates' => $cell === 'actions' ? ($config['templates']['actions'] ?? []) : [],
                // Money lines up on the end edge with tabular figures (DataGrid cell types): Magento's price columns
                // and the columns modules build on them.
                'numeric' => $cell === 'text' && $this->isMoney($column),
            ];
        }
        uasort($columns, static fn (array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);

        return $columns;
    }

    private function isMoney(UiComponentInterface $column): bool
    {
        foreach (self::MONEY_COLUMNS as $class) {
            if (is_a($column, $class)) {
                return true;
            }
        }

        return false;
    }

    public function getBatchColumns(): array
    {
        return array_filter($this->batchColumns, static fn ($adapter): bool => $adapter instanceof BatchDataSourceInterface);
    }

    public function getFilter(UiComponentInterface $component, mixed $selectPreset = []): array|false|null
    {
        $config = $component->getData('config');
        $type = match (true) {
            $component instanceof Select => 'select',
            $component instanceof Input && ($config['component'] ?? null) === 'Magento_Ui/js/form/element/abstract' => 'text',
            $component instanceof Date, $component instanceof Range => $this->getRangeType($component, $config),
            default => $config['filter'] ?? null,
        };
        $overrides = is_array($type) ? $type : [];
        if (is_array($type)) {
            if (!isset($type['filterType'])) {
                return false;
            }
            $type = $type['filterType'];
        }
        if (!$type || $type === 'false') {
            return null;
        }
        if (!in_array($type, self::FILTERS, true)) {
            return false;
        }
        $multiple = false;
        if ($type === 'select') {
            $selectPreset = $component instanceof Select ? [] : $selectPreset;
            if (!is_array($selectPreset)) {
                return false;
            }
            $settings = $component instanceof Select ? $config : array_replace_recursive($selectPreset, $overrides);
            if ($selectPreset && array_diff(array_keys($settings), [
                'filterType', 'component', 'template', 'elementTmpl', 'multiple', 'options', 'caption', 'label',
                'dataScope', 'imports', 'searchOptions', 'searchUrl', 'validationUrl', 'filterBy', 'filterOptions',
            ])) {
                return false;
            }
            if (($settings['options'] ?? null) === '${ JSON.stringify($.$data.column.options) }') {
                unset($settings['options']);
            }
            $js = $settings['component'] ?? 'Magento_Ui/js/form/element/select';
            $uiSelect = $js === self::UI_SELECT_PRESET['component'];
            $stockPreset = $uiSelect && $selectPreset == self::UI_SELECT_PRESET;
            $element = $settings['elementTmpl'] ?? 'ui/form/element/select';
            $wrapped = $uiSelect && $component instanceof Select && $element === self::UI_SELECT_PRESET['template'];
            $template = $uiSelect && !$wrapped ? self::UI_SELECT_PRESET['template'] : 'ui/grid/filters/field';
            $multiple = (bool) ($settings['multiple'] ?? ($uiSelect && !$stockPreset));
            $localPicker = $uiSelect && $component instanceof Select
                && ($wrapped || ($settings['template'] ?? null) === self::UI_SELECT_PRESET['template']);
            if ((!$uiSelect && $js !== 'Magento_Ui/js/form/element/select')
                || ($settings['template'] ?? $template) !== $template
                || (!$wrapped && $element !== 'ui/form/element/select')
                || ($multiple && !$localPicker) || !empty($settings['searchOptions'])
                || !empty($settings['searchUrl']) || !empty($settings['validationUrl'])
                || !empty($settings['filterBy']) || (!$uiSelect && !empty($settings['filterOptions']))
                || ($settings['dataScope'] ?? $component->getName()) !== $component->getName()
                || array_diff_key((array) ($settings['imports'] ?? []), ['visible' => true])
                || !is_array($settings['options'] ?? $config['options'] ?? [])
            ) {
                return false;
            }
            $config = $settings + $config;
        }

        $options = (array) ($config['options'] ?? []);
        $captionValue = $config['captionValue'] ?? null;
        if ($component instanceof Select && is_string($captionValue) && $captionValue !== '') {
            $options = array_filter($options, static fn ($option): bool => !is_array($option)
                || ($option['value'] ?? null) !== $captionValue || ($option['label'] ?? null) !== $captionValue);
        }

        return [
            'key' => $component->getName(),
            'label' => (string) ($config['label'] ?? $component->getName()),
            'type' => $type,
            'multiple' => $multiple,
            'options' => $options,
            'caption' => (string) ($config['caption'] ?? __('Any')),
        ];
    }

    public function normaliseRows(array $columns, array $rows): ?array
    {
        foreach ($columns as $name => $column) {
            $adapter = $this->textAdapters[$column['textAdapter'] ?? ''] ?? null;
            if ($adapter === null && $column['cell'] !== 'html') {
                continue;
            }
            foreach ($rows as &$row) {
                $value = ($adapter ?? $this->html)->normalise($row[$name] ?? null);
                if ($value === null) {
                    $this->diagnostics->record('grid.columns.cell_content', ['column' => $name]);
                    return null;
                }
                $row[$name] = $value;
            }
            unset($row);
        }

        return $rows;
    }

    private function getOptionLabels(array $choices): array
    {
        $labels = [];
        foreach ($choices as $option) {
            if (is_scalar($option['value'] ?? null)) {
                $labels[(string) $option['value']] = (string) $option['label'];
            }
        }

        return $labels;
    }

    private function getRangeType(Date|Range $component, array $config): string|false
    {
        if (($config['component'] ?? null) !== 'Magento_Ui/js/grid/filters/range'
            || !in_array($config['template'] ?? '', ['', 'ui/grid/filters/elements/group'], true)
            || ($config['dataScope'] ?? $component->getName()) !== $component->getName()
            || !($config['visible'] ?? true) || !empty($config['required']) || $component->getChildComponents()
            || !empty($config['templates']) || !empty($config['fieldTemplate'])
            || !empty($config['options']['showsTime'])
        ) {
            return false;
        }
        $isDate = $component instanceof Date || $component instanceof DateRange;

        return match ($config['rangeType'] ?? 'text') {
            'date' => $isDate ? 'dateRange' : false,
            'text' => $isDate ? false : 'textRange',
            default => false,
        };
    }

    private function getTextAdapter(UiComponentInterface $column): ?string
    {
        foreach ($this->textAdapters as $key => $adapter) {
            if ($adapter instanceof TextAdapterInterface && $adapter->supports($column)) {
                return (string) $key;
            }
        }

        return null;
    }
}
