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
use Magento\Ui\Component\Filters\Type\Date;
use Magento\Ui\Component\Filters\Type\DateRange;
use Magento\Ui\Component\Filters\Type\Input;
use Magento\Ui\Component\Filters\Type\Range;
use Magento\Ui\Component\Filters\Type\Select;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction\Columns\Column as Selection;

class ListingColumns
{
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
    private const BODY_TEMPLATES = [
        'ui/grid/cells/text',
        'ui/grid/cells/actions',
        'ui/grid/cells/thumbnail',
        'Magento_Catalog/grid/cells/preserved',
        'Magento_InventoryCatalogAdminUi/product/grid/cell/source-items.html',
        'Magento_InventorySalesAdminUi/grid/cells/salable-quantity',
        'Magento_InventorySalesAdminUi/product/grid/cell/salable-quantity.html',
        'AvS_ScopeHint/ui/grid/cells/scopehint',
    ];

    public function __construct(
        private readonly PreparedHtml $html,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly array $cells = [],
        private readonly array $bodyTemplates = [],
        private readonly array $textAdapters = [],
        private readonly array $batchColumns = []
    ) {
    }

    public function translate(Columns $component, bool $includeHidden = false): ?array
    {
        $columns = [];
        foreach ($component->getChildComponents() as $column) {
            $config = $column->getData('config');
            $visible = (bool) ($config['visible'] ?? true);
            $controllable = (bool) ($config['controlVisibility'] ?? true);
            if ($column instanceof Selection || !empty($config['componentDisabled'])
                || (!$visible && (!$includeHidden || !$controllable))
            ) {
                continue;
            }
            $js = $config['component'] ?? '';
            $adapter = $this->getTextAdapter($column);
            $cell = $adapter !== null ? 'text' : ($this->cells[$js] ?? self::CELLS[$js] ?? null);
            $body = $config['bodyTmpl'] ?? null;
            if ($adapter === null && $cell === 'text' && $body === 'ui/grid/cells/html') {
                $cell = 'html';
            }
            $filter = $this->getFilter($column);
            if ($cell === null || (!isset($config['label']) && $cell !== 'actions')
                || ($adapter !== null && !empty($config['editor'])) || $filter === false
                || ($adapter === null && $cell !== 'html' && $body !== null
                    && !in_array($body, [...self::BODY_TEMPLATES, ...$this->bodyTemplates], true))
            ) {
                if (!$visible) {
                    continue;
                }
                $this->diagnostics->record('grid.columns.configuration', [
                    'component' => $component->getContext()->getNamespace(),
                    'column' => $column->getName(),
                    'class' => $column::class,
                    'javascript' => $js,
                    'template' => $body,
                    'control' => $filter === false ? 'filter' : '',
                ]);
                return null;
            }
            $name = $column->getName();
            $columns[$name] = [
                'key' => $name,
                'visible' => $visible,
                'controllable' => $controllable && $cell !== 'actions',
                'label' => (string) ($config['label'] ?? __('Actions')),
                'cell' => $cell,
                'imagePreview' => $cell === 'image' && !empty($config['has_preview']),
                'choices' => $cell === 'html' ? [] : (array) ($config['options'] ?? []),
                'filter' => $filter,
                'sortOrder' => (int) ($config['sortOrder'] ?? 0),
                'sortable' => (bool) ($config['sortable'] ?? in_array($cell, ['text', 'html'], true)),
                'sorting' => $config['sorting'] ?? null,
                'scopeHint' => $body === 'AvS_ScopeHint/ui/grid/cells/scopehint',
                'textAdapter' => $adapter,
            ];
        }
        uasort($columns, static fn (array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);

        return $columns;
    }

    public function getBatchColumns(): array
    {
        return array_filter($this->batchColumns, static fn ($adapter): bool => $adapter instanceof BatchDataSourceInterface);
    }

    public function getFilter(UiComponentInterface $component): array|false|null
    {
        $config = $component->getData('config');
        $type = match (true) {
            $component instanceof Select => 'select',
            $component instanceof Input && ($config['component'] ?? null) === 'Magento_Ui/js/form/element/abstract' => 'text',
            $component instanceof Date, $component instanceof Range => $this->getRangeType($component, $config),
            default => $config['filter'] ?? null,
        };
        if (is_array($type)) {
            $type = $type['filterType'] ?? false;
        }
        if (!$type || $type === 'false') {
            return null;
        }
        if (!in_array($type, self::FILTERS, true)) {
            return false;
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
