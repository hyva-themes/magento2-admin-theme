<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Collection;
use Magento\Framework\DataObject;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Interception\InterceptorInterface;

class LegacyGrid
{
    /**
     * Wire the legacy grid's column, input, action and export translators and the grids' DI declarations.
     *
     * @param LegacyColumns $columns
     * @param LegacyGridInput $input
     * @param RowActions $rowActions
     * @param LegacyMassActions $massActions
     * @param ManagerInterface $events
     * @param Session $session
     * @param CustomerLinks $customerLinks
     * @param LegacyExports|null $exports
     * @param array<string,string[]> $additionalChildren Child blocks a grid class may add, by class.
     * @param array<string,string> $rowClickCallbacks The row click callback each grid class uses, by class.
     * @param array<string,array> $rowDeletes Row Delete declarations, by layout name or class.
     */
    public function __construct(
        private readonly LegacyColumns $columns,
        private readonly LegacyGridInput $input,
        private readonly RowActions $rowActions,
        private readonly LegacyMassActions $massActions,
        private readonly ManagerInterface $events,
        private readonly Session $session,
        private readonly CustomerLinks $customerLinks,
        private readonly ?LegacyExports $exports = null,
        private readonly array $additionalChildren = [],
        private readonly array $rowClickCallbacks = [],
        private readonly array $rowDeletes = []
    ) {
    }

    /**
     * Read a legacy widget grid for the native listing, with the request's filters, sort and page applied.
     *
     * Returns null when the grid uses a feature the listing cannot show; the remembered session state is then restored.
     *
     * @param Grid $grid
     * @param Http $request
     * @param array $routeParams Route parameters for the export links.
     * @return array|null
     */
    public function prepare(Grid $grid, Http $request, array $routeParams = []): ?array
    {
        $extended = $grid instanceof Grid\Extended;
        $saved = $this->sessionParams($grid);
        $prepared = null;
        $original = [];
        // The first render of an extended grid loads its collection with the state Magento remembered (session); a
        // grid that keeps that collection would otherwise answer the translated request with the previous state.
        $pristine = $extended && $grid->getCollection() instanceof Collection ? clone $grid->getCollection() : null;
        try {
            if ($extended && !$this->prepareExtended($grid)) {
                return null;
            }
            $metadata = $this->metadata($grid);
            $exports = $this->exports
                ? $this->exports->prepare($grid) : ($extended && $grid->getExportTypes() ? null : []);
            if ($metadata === null || $exports === null) {
                return null;
            }
            $changes = $this->input->requestParams($grid, $request, $metadata['columns'], $metadata['filters']);
            if ($changes === null) {
                return null;
            }
            $original = array_intersect_key($request->getUserParams(), $changes)
                + array_fill_keys(array_keys($changes), null);
            $request->setParams($changes);
            $loaded = $extended && $changes === [];
            if ($extended && !$loaded && $grid->getCollection()?->isLoaded()) {
                $grid->setCollection($pristine);
            }
            if ($extended && array_key_exists($grid->getVarNameFilter(), $changes)) {
                foreach (array_keys($metadata['filters']) as $name) {
                    $grid->getColumn($name)->getFilter()->setValue(null);
                }
            }
            if (!$extended) {
                $this->events->dispatch(
                    'backend_block_widget_grid_prepare_grid_before',
                    ['grid' => $grid, 'collection' => $grid->getCollection()]
                );
                $metadata = $this->metadata($grid);
            }
            if ($metadata !== null) {
                $prepared = $this->readGrid($grid, $metadata + ['exports' => $exports], $loaded, $routeParams);
            }
        } finally {
            $request->setParams($original);
            if ($prepared === null) {
                foreach ($saved as $name => $value) {
                    if ($value === null) {
                        $this->session->unsetData($name);
                    } else {
                        $this->session->setData($name, $value);
                    }
                }
            }
        }

        return $prepared;
    }

    /**
     * Prepare an extended grid's columns and collection without rendering it.
     *
     * @param Grid\Extended $grid
     * @return bool False when the grid uses Ajax, totals or a custom template.
     */
    private function prepareExtended(Grid\Extended $grid): bool
    {
        $template = $grid->getTemplate();
        if ($template !== 'Magento_Backend::widget/grid/extended.phtml' || $grid->getUseAjax()
            || $grid->getCountSubTotals() || $grid->getCountTotals()
        ) {
            return false;
        }
        try {
            $grid->setTemplate('')->toHtml();
        } finally {
            $grid->setTemplate($template);
        }
        $grid->sortColumnsByOrder();

        return (bool) $grid->getMassactionBlock();
    }

    /**
     * The grid's columns, filters, row actions and mass actions, or null when it has unsupported parts.
     *
     * @param Grid $grid
     * @return array|null
     */
    private function metadata(Grid $grid): ?array
    {
        $extended = $grid instanceof Grid\Extended;
        $columnSet = $grid->getColumnSet();
        $class = $grid instanceof InterceptorInterface ? get_parent_class($grid) : $grid::class;
        if (!$columnSet instanceof Grid\ColumnSet || !$grid->getCollection() instanceof Collection
            || (!$extended && $grid->getTemplate() !== 'Magento_Backend::widget/grid.phtml')
            || $grid->getCountTotals() || $columnSet->getCountSubTotals()
            || $grid->getRowClickCallback() !== ($this->rowClickCallbacks[$class] ?? 'openGridRow')
            || $grid->hasColumnRenderers() || $grid->hasColumnFilters()
        ) {
            return null;
        }

        $expected = [$columnSet->getNameInLayout()];
        $bulk = $this->massActions->prepare($grid);
        if ($bulk === null) {
            return null;
        }
        if ($extended) {
            foreach (['export_button', 'reset_filter_button', 'search_button', 'massaction'] as $alias) {
                if ($child = $grid->getChildBlock($alias)) {
                    $expected[] = $child->getNameInLayout();
                }
            }
        } elseif ($massaction = $grid->getMassactionBlock()) {
            $expected[] = $massaction->getNameInLayout();
        }
        if ($export = $grid->getChildBlock('grid.export')) {
            $expected[] = $export->getNameInLayout();
        }
        foreach ($this->additionalChildren[$class] ?? [] as $child) {
            $expected[] = $grid->getLayout()->getChildName($grid->getNameInLayout(), $child) ?: $child;
        }
        if (array_diff($grid->getLayout()->getChildNames($grid->getNameInLayout()), $expected)) {
            return null;
        }

        $columns = $this->columns->translate($grid, $extended && (bool) $grid->getMassactionBlock()->getItems());

        return $columns === null ? null : $columns + ['bulk' => $bulk];
    }

    /**
     * The listing data for the grid's loaded rows: columns, items, totals, query state, mass actions and exports.
     *
     * @param Grid $grid
     * @param array $metadata From metadata(), with exports.
     * @param bool $loaded Whether the grid's collection is already loaded with the current state.
     * @param array $routeParams
     * @return array|null
     */
    private function readGrid(Grid $grid, array $metadata, bool $loaded, array $routeParams): ?array
    {
        $collection = $loaded ? $grid->getCollection() : $grid->getPreparedCollection();
        if (!$collection instanceof Collection) {
            return null;
        }
        $columns = $metadata['columns'];
        $actions = $metadata['actions'];
        $bulk = $metadata['bulk'];
        $items = $collection->getItems();
        $total = (int) $collection->getSize();
        $paged = (bool) $grid->getPagerVisibility();
        if (!$paged && $total !== count($items)) {
            return null;
        }
        $extended = $grid instanceof Grid\Extended;
        $rowLinks = !$actions && !$metadata['rowLinkHandled']
            && ($extended || $grid->getColumnSet()->getData('rowUrl'));
        $hasRowLinks = false;
        $rowLinkLabel = $grid->getData('row_link_label') ?: __('Edit');
        $mapRowUrl = $grid->getData('row_url_mapper');
        $rows = [];
        $sources = [];
        foreach ($items as $item) {
            $row = [];
            foreach ($columns as $key => $column) {
                $block = $grid->getColumn($key);
                $value = isset($actions[$key])
                    ? $this->columns->rowActions($block, $item, $actions[$key])
                    : $this->columns->value($block, $item, $column);
                if ($value === null) {
                    return null;
                }
                $row[$key] = $value;
            }
            $url = $rowLinks ? ($extended ? $grid->getRowUrl($item) : $grid->getColumnSet()->getRowUrl($item)) : null;
            if ($url && $url !== '#' && $mapRowUrl instanceof \Closure) {
                $url = $mapRowUrl($url, $item);
            }
            if ($url && $url !== '#') {
                $row['native_actions'] = ['edit' => ['href' => $url, 'label' => $rowLinkLabel]];
                $delete = $this->rowDelete($grid, $item, $items);
                if ($delete !== null) {
                    $row['native_actions']['delete'] = $delete;
                }
                $hasRowLinks = true;
            }
            if ($bulk) {
                $id = $item->getData($bulk['id']);
                if (!$this->validMassId($id)) {
                    return null;
                }
                $row['massaction_id'] = (string) $id;
            }
            $rows[] = $row;
            $sources[] = array_intersect_key((array) $item->getData(), array_flip(CustomerLinks::SOURCE_FIELDS));
        }
        if ($rowLinks && (!$extended || $hasRowLinks)) {
            $columns['native_actions'] = [
                'key' => 'native_actions',
                'label' => (string) __('Actions'),
                'cell' => 'actions',
                'sortable' => false,
            ];
        }
        $prepared = $this->rowActions->prepare($columns, $rows);
        if ($prepared === null) {
            return null;
        }
        $prepared['items'] = $this->customerLinks->apply(
            (string) $grid->getId(),
            $columns,
            $prepared['items'],
            $sources
        );

        if ($bulk && $bulk['selectAll'] && count($rows) < $total) {
            $ids = explode(',', (string) $grid->getMassactionBlock()->getGridIdsJson());
            if (count($ids) !== $total || array_filter($ids, fn (mixed $id): bool => !$this->validMassId($id))) {
                return null;
            }
            $bulk['allIds'] = implode(',', $ids);
        }
        $query = $this->input->getState($grid, $columns, $metadata['filters']);
        if (!$paged) {
            $query['paging'] = ['current' => 1, 'pageSize' => max(1, $total)];
        }

        return [
            'columns' => $columns,
            'items' => $prepared['items'],
            'total' => $total,
            'filters' => $metadata['filters'],
            'searchable' => false,
            'pageSizes' => $paged ? $this->pageSizes((int) ($query['paging']['pageSize'] ?? 0)) : [],
            'clearQuery' => ['grid_reset' => 1],
            'query' => $query,
            'bulk' => $bulk,
            'hasPostActions' => $prepared['hasPostActions'],
            'hasConfirmedLinks' => $prepared['hasConfirmedLinks'],
            'exports' => $this->exports?->withLinks($grid, $metadata['exports'], $routeParams) ?? [],
        ];
    }

    /**
     * The Delete of a grid whose rows only link to their edit page, where that page's Delete posts the record's id to
     * a delete controller (rowDeletes in di.xml, keyed by the grid's layout name, or its class for a grid a container
     * creates): route, param (the request parameter), id (the row field), name (the row field that names it) and
     * optionally when (row field => required value) and guard (a RowMenu\RowGuardInterface, given the record's data,
     * that rules out records Magento always refuses to delete). The route also needs its ACL resource in RowActions'
     * postResources, or the action is dropped.
     *
     * @param Grid $grid
     * @param DataObject $item
     * @param DataObject[] $items The page's rows, for the guard.
     * @return array|null
     */
    private function rowDelete(Grid $grid, DataObject $item, array $items): ?array
    {
        $declared = $this->rowDeletes[(string) $grid->getNameInLayout()]
            ?? $this->rowDeletes[$grid instanceof InterceptorInterface ? get_parent_class($grid) : $grid::class]
            ?? null;
        $id = is_array($declared) ? $item->getData((string) $declared['id']) : null;
        if (!is_array($declared) || !is_scalar($id) || (string) $id === '') {
            return null;
        }
        $guard = $declared['guard'] ?? null;
        if ($guard instanceof RowMenu\RowGuardInterface && !$guard->allows(
            $item->getData(),
            array_map(static fn (DataObject $pageItem): array => $pageItem->getData(), array_values($items))
        )) {
            return null;
        }
        foreach ((array) ($declared['when'] ?? []) as $field => $value) {
            if ((string) $item->getData((string) $field) !== (string) $value) {
                return null;
            }
        }
        $name = $item->getData((string) ($declared['name'] ?? ''));
        $name = is_scalar($name) ? trim((string) $name) : '';

        return [
            'href' => $grid->getUrl((string) $declared['route'], [(string) $declared['param'] => (string) $id]),
            'label' => (string) __('Delete'),
            'post' => true,
            'confirm' => [
                'title' => $name === '' ? (string) __('Delete this record?') : (string) __('Delete %1?', $name),
                'message' => (string) __('This can’t be undone.'),
            ],
        ];
    }

    /**
     * Whether a row id is safe to post in a mass action's id list.
     *
     * @param mixed $id
     * @return bool
     */
    private function validMassId(mixed $id): bool
    {
        return (is_int($id) || is_string($id)) && preg_match('/\A[a-zA-Z0-9_-]+\z/', (string) $id);
    }

    /**
     * The grid's filter, sort, direction, page and limit values remembered in the admin session.
     *
     * @param Grid $grid
     * @return array<string,mixed> Values by session key.
     */
    private function sessionParams(Grid $grid): array
    {
        $values = [];
        foreach ([
            $grid->getVarNameFilter(),
            $grid->getVarNameSort(),
            $grid->getVarNameDir(),
            $grid->getVarNamePage(),
            $grid->getVarNameLimit(),
        ] as $param) {
            $key = $grid->getId() . $param;
            $values[$key] = $this->session->getData($key);
        }

        return $values;
    }

    /**
     * The listing's page size choices, including the grid's current size.
     *
     * @param int $current
     * @return int[]
     */
    private function pageSizes(int $current): array
    {
        $sizes = ListingInput::PAGE_SIZES;
        if ($current > 0 && !in_array($current, $sizes, true)) {
            $sizes[] = $current;
            sort($sizes, SORT_NUMERIC);
        }
        return $sizes;
    }
}
