<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminHyvaGrid\Model;

use Hyva\Admin\Block\Adminhtml\HyvaGrid;
use Hyva\Admin\Model\Config\HyvaGridConfigReaderInterface;
use Hyva\Admin\Model\GridFilter\BooleanFilter;
use Hyva\Admin\Model\GridFilter\DateRangeFilter;
use Hyva\Admin\Model\GridFilter\SelectFilter;
use Hyva\Admin\Model\GridFilter\TextFilter;
use Hyva\Admin\Model\GridFilter\ValueRangeFilter;
use Hyva\Admin\ViewModel\HyvaGrid\GridFilterInterface;
use Hyva\Admin\ViewModel\HyvaGrid\NavigationInterface;
use Hyva\Admin\ViewModel\HyvaGridInterface;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Page\Config;

class GridSource implements SourceInterface
{
    private const FILTER_TYPES = [
        BooleanFilter::class => 'bool',
        DateRangeFilter::class => 'dateRange',
        SelectFilter::class => 'select',
        TextFilter::class => 'text',
        ValueRangeFilter::class => 'textRange',
    ];

    private array $grid = [];
    private array $filterTypes = [];
    private array $disabledButtons = [];
    private array $templateButtons = [];
    private ?string $defaultSort = null;

    public function __construct(
        private readonly Http $request,
        private readonly Config $page,
        private readonly GridInput $input,
        private readonly ObjectManagerInterface $objects
    ) {
    }

    public function supports(HyvaGrid $block): bool
    {
        if ($block->getTemplate() !== 'Hyva_Admin::grid.phtml') {
            return false;
        }
        $name = $block->getData('grid_name') ?? $block->getNameInLayout();
        $name = is_string($name) ? str_replace(['/', '\\', '.'], '', $name) : '';
        if ($name === '') {
            return false;
        }
        // The upstream package is optional, including during DI compilation.
        $config = $this->objects->get(HyvaGridConfigReaderInterface::class)->getGridConfiguration($name);
        $this->defaultSort = $config['navigation']['sorting']['defaultSortByColumn'] ?? null;
        $this->disabledButtons = [];
        $this->templateButtons = [];
        foreach ($config['actions']['actions'] ?? [] as $action) {
            if (array_diff_key($action['events'] ?? [], ['click' => true])) {
                return false;
            }
        }
        foreach ($config['navigation']['buttons'] ?? [] as $button) {
            if (($button['enabled'] ?? '') === 'false') {
                $this->disabledButtons[$button['id']] = true;
            } elseif (!empty($button['template'])) {
                $this->templateButtons[$button['id']] = true;
            } elseif (!empty($button['onclick'])) {
                return false;
            }
        }
        $this->filterTypes = [];
        foreach ($config['navigation']['filters'] ?? [] as $filter) {
            if (($filter['enabled'] ?? '') === 'false') {
                continue;
            }
            $type = ltrim($filter['filterType'] ?? '', '\\');
            if (!empty($filter['template']) || ($type !== '' && !isset(self::FILTER_TYPES[$type]))) {
                return false;
            }
            if ($type !== '') {
                $this->filterTypes[$filter['key']] = self::FILTER_TYPES[$type];
            }
        }
        return true;
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    public function prepare(HyvaGrid $block): void
    {
        $grid = $block->getGrid();
        $navigation = $grid->getNavigation();
        $name = $grid->getGridName();
        $columns = [];
        $filters = [];
        foreach ($grid->getColumnDefinitions() as $column) {
            $key = $column->getKey();
            $custom = $column->getTemplate() || $column->getRendererBlockName() || $column->getRenderAsUnsecureHtml();
            $columns[$key] = [
                'key' => $key,
                'label' => (string) __($column->getLabel()),
                'cell' => $custom ? 'custom' : 'text',
                'cellTemplate' => $custom ? 'Hyva_AdminHyvaGrid::cell.phtml' : null,
                'sortable' => $column->isSortable(),
                'controllable' => true,
                'visible' => !$column->isInitiallyHidden(),
            ];
            if ($filter = $navigation->getFilter($key)) {
                $filters[$key] = $this->filter($filter, $columns[$key]);
                $columns[$key]['filter'] = $filters[$key];
            }
        }
        $primary = $this->primary($columns);
        $state = $this->input->read($name, $navigation, $columns, $filters, $this->defaultSort);
        $params = $state['query'];
        $original = $this->request->getUserParam($name);
        $upstream = [
            'sortBy' => $params['sorting']['field'] ?? null,
            'sortDirection' => $params['sorting']['direction'] ?? null,
            '_filter' => $params['filters'],
        ];
        // Hyvä builds its search criteria from the grid's namespaced request parameters.
        $this->request->setParam($name, $upstream + [
            'p' => $params['paging']['current'],
            'pageSize' => $params['paging']['pageSize'],
        ]);
        try {
            $bulk = $this->bulk($block, $grid);
            $items = $this->items($block, $grid, $columns, $bulk ? $grid->getMassActionIdColumn() : null);
            $total = $navigation->getTotalRowsCount();
        } finally {
            $this->request->setParam($name, $original);
        }
        $buttons = [];
        $customButtons = [];
        foreach ($navigation->getButtons() as $button) {
            if (isset($this->templateButtons[$button->getId()])) {
                $customButtons[] = $button->getHtml();
            } elseif (!isset($this->disabledButtons[$button->getId()])) {
                $buttons[] = [
                    'label' => (string) __($button->getLabel()),
                    'url' => $button->getUrl(),
                    'primary' => !$buttons,
                ];
            }
        }
        $this->grid = $state + [
            'listingLabel' => (string) ($this->page->getTitle()->getShortHeading()
                ?: $grid->getEntityDefinition()->getLabelPlural()),
            'primaryColumn' => $primary,
            'columns' => $columns,
            'columnControls' => true,
            'filters' => $filters,
            'searchable' => false,
            'items' => $items,
            'total' => $total,
            'buttons' => $buttons,
            'customButtons' => $customButtons,
            'pageNavigation' => $customButtons || !$navigation->isAjaxEnabled(),
            'exports' => $this->exports($block, $navigation, $name, $upstream, $state),
            'bulk' => $bulk,
        ];
    }

    private function primary(array $columns): ?string
    {
        $visible = array_filter($columns, static fn (array $column) => $column['visible']);
        foreach (['name', 'title', 'domain', 'email'] as $key) {
            if (isset($visible[$key])) {
                return $key;
            }
        }
        return array_key_first($visible) ?? array_key_first($columns);
    }

    private function filter(GridFilterInterface $filter, array $column): array
    {
        $options = [];
        $type = $this->filterTypes[$column['key']] ?? null;
        $dataType = $filter->getColumnDefinition()->getType();
        if ($type === 'bool' || ($type === null && $dataType === 'bool')) {
            $type = 'select';
            $options = [['value' => '1', 'label' => (string) __('Yes')], ['value' => '0', 'label' => (string) __('No')]];
        } elseif ($type === 'select' || $type === null) {
            foreach ($filter->getOptions() ?? [] as $option) {
                $options[] = ['value' => $option->getValueId(), 'label' => $option->getLabel()];
            }
        }
        return [
            'key' => $column['key'],
            'label' => $column['label'],
            'type' => $type ?? match (true) {
                in_array($dataType, ['date', 'datetime'], true) => 'dateRange',
                (bool) $options => 'select',
                $dataType === 'int' => 'textRange',
                default => 'text',
            },
            'options' => $options,
            'caption' => (string) __('Any'),
        ];
    }

    private function items(HyvaGrid $block, HyvaGridInterface $grid, array &$columns, ?string $id): array
    {
        $actions = $grid->getActions();
        $key = 'actions';
        while (isset($columns[$key])) {
            $key = '_' . $key;
        }
        if ($actions) {
            $columns[$key] = [
                'key' => $key, 'label' => (string) __('Actions'), 'cell' => 'actions',
                'rowAction' => $grid->getRowActionId(),
                'sortable' => false, 'controllable' => false, 'visible' => true,
            ];
        }
        $items = [];
        foreach ($grid->getRows() as $row) {
            $item = [];
            foreach ($row->getCells() as $cell) {
                $field = $cell->getColumnDefinition()->getKey();
                if (!isset($columns[$field])) {
                    continue;
                }
                $item[$field] = $columns[$field]['cell'] === 'custom'
                    ? ['cell' => $cell, 'label' => is_scalar($cell->getRawValue()) ? (string) $cell->getRawValue() : '']
                    : $cell->getTextValue();
            }
            foreach ($actions as $code => $action) {
                $item[$key][$code] = [
                    'label' => (string) __($action->getLabel()),
                    'href' => $block->getUrl($action->getUrl(), $action->getParams($row)),
                ];
                foreach ($action->getEvents() as $event) {
                    $item[$key][$code]['clickEvent'] = [
                        'name' => $event->getEventName(),
                        'detail' => json_decode($event->getParamsJson($action, $row), true, flags: JSON_THROW_ON_ERROR),
                    ];
                }
            }
            if ($id !== null) {
                $item['massaction_id'] = (string) $row->getCell($id)->getRawValue();
            }
            $items[] = $item;
        }
        return $items;
    }

    private function bulk(HyvaGrid $block, HyvaGridInterface $grid): ?array
    {
        $actions = [];
        foreach ($grid->getMassActions() as $action) {
            $actions[] = [
                'label' => (string) __($action->getLabel()),
                'url' => $block->getUrl($action->getUrl()),
                'direct' => !$action->requireConfirmation(),
                'option' => null,
            ];
        }
        return $actions ? [
            'field' => $grid->getMassActionIdsParam(),
            'selectionFormat' => 'array',
            'actions' => $actions,
        ] : null;
    }

    private function exports(
        HyvaGrid $block,
        NavigationInterface $navigation,
        string $name,
        array $upstream,
        array $state
    ): array {
        $exports = [];
        foreach ($navigation->getExports() as $export) {
            $exports[] = [
                'label' => (string) __($export->getLabel()),
                'url' => $block->getUrl('hyva_admin/export/download', [
                    'gridName' => $name,
                    'exportType' => $export->getType(),
                    '_query' => [$name => $upstream] + $state['scopeQuery'],
                ] + $state['routeParams']),
            ];
        }
        return $exports;
    }
}
