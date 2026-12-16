<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminHyvaGrid\Model;

use Hyva\Admin\ViewModel\HyvaGrid\NavigationInterface;
use Hyva\AdminCompatibility\Model\Grid\ListingInput;
use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;
use Hyva\AdminCompatibility\Model\Grid\View\GridViews;
use Hyva\AdminCompatibility\Model\Grid\View\Snapshot;
use Magento\Framework\App\Request\Http;

class GridInput
{
    public function __construct(
        private readonly Http $request,
        private readonly ListingInput $input,
        private readonly UiBookmarks $bookmarks,
        private readonly GridViews $views,
        private readonly Snapshot $snapshots
    ) {
    }

    public function read(
        string $name,
        NavigationInterface $navigation,
        array &$columns,
        array $filters,
        ?string $defaultSort
    ): array {
        $namespace = 'hyva_grid_' . substr(hash('sha256', $name), 0, 32);
        $upstream = $this->request->getParam($name);
        $field = $upstream['sortBy'] ?? $defaultSort;
        $field = is_string($field) && !empty($columns[$field]['sortable']) ? $field : null;
        $sorting = $field ? ['field' => $field, 'direction' => $navigation->getSortDirection()] : [];
        $size = max(1, $navigation->getPageSize());
        $sizes = $navigation->isPagerEnabled() ? array_unique([...$navigation->getPageSizes(), $size]) : [];
        $defaults = [
            'sorting' => $sorting, 'pageSize' => $size,
            'columns' => array_keys(array_filter($columns, static fn (array $column) => $column['visible'])),
        ];
        $request = clone $this->request;
        $ref = $request->getParam(GridViews::PARAM);
        if (!$request->getParam('paging') && !$request->getParam('sorting') && !$request->getParam('filters')
            && $request->getParam(UiBookmarks::COLUMNS) === null
        ) {
            $view = is_string($ref) && $ref !== ''
                ? $this->views->find($namespace, $ref)
                : $this->views->defaultView($namespace);
            if ($view) {
                $snapshot = $this->snapshots->restrict($view['snapshot'], [
                    'filters' => array_column($filters, 'type', 'key'),
                    'sortable' => array_column($columns, 'sortable', 'key'),
                    'columns' => array_column($columns, 'controllable', 'key'),
                    'searchable' => false,
                ]);
                $request->setParams($this->snapshots->toParams($snapshot, $defaults));
                $ref = $view['ref'];
            } elseif (is_array($upstream)) {
                $request->setParams([
                    'filters' => $upstream['_filter'] ?? [],
                    'paging' => ['current' => $upstream['p'] ?? 1, 'pageSize' => $size],
                ]);
            }
        }

        $selected = $this->bookmarks->selectedColumns($request);
        $state = [];
        if ($selected !== null) {
            $selected = array_intersect_key($selected, $columns);
            $state[UiBookmarks::COLUMNS] = $selected ? implode(',', array_keys($selected)) : '-';
            foreach ($columns as $key => $column) {
                $columns[$key]['visible'] = isset($selected[$key]);
            }
        }
        $paging = (array) $request->getParam('paging', []);
        $requestedSize = filter_var($paging['pageSize'] ?? $size, FILTER_VALIDATE_INT);
        $pageSize = in_array($requestedSize, $sizes, true) ? $requestedSize : $size;
        // Upstream grids can explicitly offer larger sizes than the Magento listing limit.
        $request->setParam('paging', ['current' => $sizes ? ($paging['current'] ?? 1) : 1]);
        $query = $this->input->read($request, $columns, $filters, false, $sorting)
            ?? ['filters' => [], 'sorting' => [], 'search' => '', 'paging' => ['current' => 1]];
        $query['paging']['pageSize'] = $pageSize;
        $query['sorting'] = $query['sorting'] ?: $sorting;
        $reserved = array_flip([
            'key', 'form_key', 'paging', 'sorting', 'filters', 'search', GridViews::PARAM, UiBookmarks::COLUMNS, $name,
        ]);
        $routeParams = array_filter(
            array_diff_key($this->request->getUserParams(), $reserved),
            static fn ($value, $key) => is_scalar($value) && !str_starts_with((string) $key, '_'),
            ARRAY_FILTER_USE_BOTH
        );
        $scopeQuery = array_diff_key($this->request->getQuery()->toArray(), $reserved);
        return [
            'namespace' => $namespace, 'defaults' => $defaults, 'view' => is_string($ref) ? $ref : '',
            'pageSizes' => $sizes, 'query' => $query, 'state' => $state,
            'routeParams' => $routeParams, 'scopeQuery' => $scopeQuery,
        ];
    }
}
