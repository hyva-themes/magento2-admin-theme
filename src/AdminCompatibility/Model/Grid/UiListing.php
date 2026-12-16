<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\View\GridViews;
use Hyva\AdminCompatibility\Model\Grid\View\Snapshot;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProviderInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\Ui\Component\Bookmark;
use Magento\Ui\Component\ExportButton;
use Magento\Ui\Component\Filters;
use Magento\Ui\Component\Filters\Type\Date;
use Magento\Ui\Component\Filters\Type\Input;
use Magento\Ui\Component\Filters\Type\Range;
use Magento\Ui\Component\Filters\Type\Search;
use Magento\Ui\Component\Filters\Type\Select;
use Magento\Ui\Component\Listing;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;
use Magento\Ui\Component\Paging;
use PDOException;
use Psr\Log\LoggerInterface;
use Zend_Db_Statement_Exception;

class UiListing implements SourceInterface, RouteCapabilityInterface
{
    // Adobe Commerce sales archive: the stock provider that reads the archive grid table for an archived order.
    private const SCOPED_PROVIDERS = [DataProvider::class, \Magento\SalesArchive\Ui\ArchiveDataProvider::class];

    private array $grid = [];

    public function __construct(
        private readonly UiComponentFactory $factory,
        private readonly ContextFactory $contexts,
        private readonly LayoutFactory $layouts,
        private readonly AuthorizationInterface $authorization,
        private readonly ListingColumns $translator,
        private readonly ListingInput $input,
        private readonly LoggerInterface $logger,
        private readonly RowActions $rowActions,
        private readonly ListingEditor $editor,
        private readonly UiBookmarks $bookmarks,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly ListingExtensions $extensions,
        private readonly DiscoveredListingControls $discoveredControls,
        private readonly CustomerLinks $customerLinks,
        private readonly GridViews $gridViews,
        private readonly Snapshot $snapshots,
        private readonly ListingDataSource $dataSource,
        private readonly string $namespace,
        private readonly string $resource,
        private readonly array $legacyFilters = [],
        private readonly array $inlineEdit = [],
        private readonly array $bulk = [],
        private readonly ?UiBulkActions $bulkActions = null,
        private readonly ?UiExports $exports = null,
        private readonly array $filterAdapters = [],
        private readonly int $defaultPageSize = 20,
        private readonly bool $discover = false,
        private readonly bool $includeButtons = false
    ) {
    }

    public function prepare(RequestInterface $request, array $scope = []): bool
    {
        if ($this->grid) {
            return true;
        }
        if (!$this->authorization->isAllowed($this->resource)) {
            return false;
        }

        $original = [];
        foreach (['search', 'filters', 'sorting', 'paging', 'namespace'] as $key) {
            $original[$key] = $request->getParam($key);
        }
        try {
            try {
                return $this->prepareGrid($request, $scope);
            } catch (Zend_Db_Statement_Exception | PDOException $exception) {
                $field = $this->unavailableSortField($request, $exception);
                if ($field === null) {
                    throw $exception;
                }
                $request->setParams($original);
                return $this->prepareGrid($request, $scope, $field);
            }
        } catch (LocalizedException | \InvalidArgumentException $exception) {
            $this->logger->debug('Cannot translate UI listing ' . $this->namespace, ['exception' => $exception]);
            return $this->reject('grid.listing.preparation_error');
        } finally {
            $request->setParams($original);
        }
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared data provider scope check.
    public static function supportsScope(?DataProviderInterface $provider, array $scope): bool
    {
        $class = $provider ? preg_replace('/\\\\Interceptor\z/', '', $provider::class) : '';
        if (!$provider instanceof DataProvider || !in_array($class, self::SCOPED_PROVIDERS, true)) {
            return false;
        }
        $filters = $provider->getConfigData()['filter_url_params'] ?? [];

        if (!is_array($filters)) {
            return false;
        }
        foreach ($scope as $name => $value) {
            if (($filters[$name] ?? null) !== '*') {
                return false;
            }
        }
        return true;
    }

    private function unavailableSortField(RequestInterface $request, \Exception $exception): ?string
    {
        $sorting = $request->getParam('sorting');
        $field = is_array($sorting) ? ($sorting['field'] ?? null) : null;
        $cause = $exception instanceof PDOException ? $exception : $exception->getPrevious();
        if (!is_string($field) || $field === '' || !$cause instanceof PDOException
            || (int) ($cause->errorInfo[1] ?? 0) !== 1054
            || !preg_match("/Unknown column '(?:[^'.]+\\.)?" . preg_quote($field, '/')
                . "' in '(?:order clause|order by)'/i", $cause->getMessage())
        ) {
            return null;
        }

        return $field;
    }

    private function prepareGrid(RequestInterface $request, array $scope, ?string $unavailableSort = null): bool
    {
        $filterAdapters = $this->filterAdapters + $this->extensions->filters($this->namespace);
        $this->bookmarks->rememberListing($this->namespace, $filterAdapters, $this->defaultPageSize);
        $hasQuery = array_intersect_key($request->getParams(), array_flip(['search', 'filters', 'sorting', 'paging']));
        $params = $this->input->normalise($request, $filterAdapters, $this->defaultPageSize, allowSelections: true);
        $deniedFilters = array_filter($filterAdapters, static fn (ListingFilterAdapterInterface $filter): bool =>
            !$filter->isAllowed());
        if ($params === null || array_intersect_key($params['filters'], $deniedFilters)) {
            return $this->reject('grid.input.unsupported');
        }
        $request->setParams($params);
        $listingParts = $this->createListing($scope);
        if ($listingParts === null) {
            return false;
        }
        [$listing, $provider, $columns] = $listingParts;
        $filterGroup = $this->find($listing, Filters::class);
        $multiple = [];
        foreach ($filterGroup?->getChildComponents() ?? [] as $filter) {
            if ($filter instanceof Select
                && $filter->getData('config/component') === 'Magento_Ui/js/form/element/ui-select'
                && !empty($this->translator->getFilter($filter)['multiple'])
            ) {
                $multiple[$filter->getName()] = true;
            }
        }
        $bookmark = $this->find($listing, Bookmark::class);
        $views = [];
        if ($bookmark instanceof Bookmark) {
            $request->setParam('namespace', $this->namespace);
            $bookmark->prepare();
            $views = $this->bookmarks->read($bookmark, $request, $this->namespace);
        }
        // A bare address opens the view it names (grid_view) or the administrator's default view; an address with a
        // grid state shows that state. Without either, Magento's remembered working state still applies.
        $opening = !$hasQuery && $request->getParam(UiBookmarks::COLUMNS) === null
            && $request->getParam(UiBookmarks::VIEW) === null
            ? $this->openingView($request, $listing, $columns, $multiple) : null;
        if ($opening !== null) {
            if (isset($opening['params']['filters'])) {
                $opening['params']['filters'] = array_diff_key(
                    $opening['params']['filters'],
                    $deniedFilters,
                    array_flip($this->legacyFilters)
                );
            }
            $request->setParams($opening['params']);
        }
        $restoreView = !$hasQuery && $opening === null && !empty($views['data']);
        if ($restoreView) {
            $saved = $this->bookmarks->query(
                $views['data'],
                $views['state'] === UiBookmarks::CURRENT,
                $filterAdapters,
                $multiple
            );
            if ($saved === null || array_intersect_key($saved['filters'], $deniedFilters)) {
                return $this->reject('grid.input.bookmark_filter');
            }
            $request->setParams($saved);
        }
        $params = $this->input->normalise($request, $filterAdapters, $this->defaultPageSize, allowSelections: true);
        if ($params === null || array_intersect_key($params['filters'], array_fill_keys($this->legacyFilters, true))) {
            return $this->reject('grid.input.legacy_filter');
        }
        $request->setParams($params);
        if (($restoreView || $opening !== null) && ($params['filters'] || $params['search'] !== '')) {
            $listingParts = $this->createListing($scope);
            if ($listingParts === null) {
                return false;
            }
            [$listing, $provider, $columns] = $listingParts;
            $filterGroup = $this->find($listing, Filters::class);
            $bookmark = $this->find($listing, Bookmark::class);
            $bookmark?->prepare();
        }

        if ($unavailableSort !== null) {
            if (($params['sorting']['field'] ?? null) === $unavailableSort) {
                $params['sorting'] = [];
                $request->setParam('sorting', []);
            }
            $column = $columns->getChildComponents()[$unavailableSort] ?? null;
            if ($column) {
                $config = $column->getData('config');
                $config['sortable'] = false;
                $column->setData('config', $config);
            }
        }

        $defaultSorting = $this->defaultSorting($columns);
        if (!$params['sorting'] && $defaultSorting) {
            $request->setParams(['sorting' => $defaultSorting]);
        }

        foreach ($params['filters'] as $name => $value) {
            if (is_array($value) && array_is_list($value) && !isset($multiple[$name])) {
                return $this->reject('grid.input.filter_value', ['control' => $name]);
            }
        }
        foreach ($filterGroup?->getChildComponents() ?? [] as $filter) {
            if ($filter instanceof Input && is_array($params['filters'][$filter->getName()] ?? null)) {
                return $this->reject('grid.input.filter_value', ['control' => $filter->getName()]);
            }
        }
        $this->prepareComponent($listing, $bookmark);
        if ($this->discover && !$this->discoveredControls->supports($listing, $this->bulk['component'] ?? MassAction::class)) {
            return false;
        }
        $buttons = $this->discover || $this->includeButtons ? $this->discoveredControls->buttons($listing) : [];
        $inlineEdit = $this->discover ? $this->discoveredControls->editorContract($columns) : $this->inlineEdit;
        if ($buttons === null || $inlineEdit === null) {
            return false;
        }
        if ($this->discover && $inlineEdit) {
            // Keep provider-specific payload fields and batch validation messages.
            $inlineEdit = array_replace($this->inlineEdit, array_filter($inlineEdit, static fn ($value) => $value !== ''));
        }
        $columnControls = $this->hasColumnControls($listing);
        $selected = $columnControls ? $this->bookmarks->selectedColumns($request) : null;
        $savedColumns = $views['data']['columns'] ?? [];
        $translated = $this->translator->translate(
            $columns,
            $columnControls,
            $savedColumns,
            $selected,
            $filterAdapters,
            $filterGroup
        );
        if ($translated === null) {
            return false;
        }
        if (!array_filter($translated, static fn (array $column): bool => $column['cell'] !== 'unavailable')) {
            return $this->reject('grid.columns.empty');
        }

        // The columns a listing shows before anyone chooses: what a view's column choice is compared with.
        $defaultColumns = [];
        $components = $columns->getChildComponents();
        foreach ($translated as $name => $column) {
            if ($column['controllable'] && ($components[$name] ?? null)?->getData('config/visible') !== false) {
                $defaultColumns[] = $name;
            }
        }
        if ($views) {
            $translated = $this->bookmarks->order($translated, $views['data']);
        }
        $state = [];
        if ($views) {
            $state[UiBookmarks::VIEW] = $views['state'];
        }
        if ($selected !== null) {
            $chosen = array_intersect_key($selected, $translated);
            $state[UiBookmarks::COLUMNS] = $chosen ? implode(',', array_keys($chosen)) : '-';
        }

        $filters = [];
        foreach ($filterGroup?->getChildComponents() ?? [] as $filter) {
            $name = $filter->getName();
            if (isset($deniedFilters[$name]) || in_array($name, $this->legacyFilters, true)) {
                continue;
            }
            $adapter = $filterAdapters[$name] ?? null;
            $definition = $adapter
                ? $adapter->getFilter($filter, $params['filters'][$name] ?? '')
                : $this->translator->getFilter($filter);
            if (!$definition) {
                return $this->reject('grid.controls.filter', [
                    'control' => $name,
                    'class' => $filter::class,
                    'javascript' => $filter->getData('config/component'),
                ]);
            }
            $filters[$name] = $definition;
        }
        $columnComponents = $columns->getChildComponents();
        foreach ($translated as $name => $column) {
            if (isset($filters[$name]) || isset($deniedFilters[$name]) || in_array($name, $this->legacyFilters, true)) {
                continue;
            }
            $component = $columnComponents[$name];
            if (isset($filterAdapters[$name]) && $component->getData('config/filter')) {
                $definition = $filterAdapters[$name]->getFilter($component, $params['filters'][$name] ?? '');
                if (!$definition) {
                    return $this->reject('grid.controls.filter', ['control' => $name]);
                }
                $filters[$name] = $definition;
            } elseif ($column['filter']) {
                $filters[$name] = $column['filter'];
            }
        }

        if ($scope && $this->discover && $this->discoveredControls->hidesScopedFilters($listing)) {
            // The page address fixes these fields; the listing's declared filters component offers no filter for them.
            $filters = array_diff_key($filters, $scope);
        }
        $searchable = $this->find($listing, Search::class) !== null;
        $query = $this->input->read($request, $translated, $filters, $searchable, $defaultSorting, $filterAdapters);
        if ($query === null) {
            return $this->reject('grid.input.unsupported');
        }
        if ($scope && !$this->hasAppliedScope($provider, $scope)) {
            return $this->reject('grid.listing.data_provider_scope', ['class' => $provider::class]);
        }
        $source = $listing->getContext()->getDataSourceData($listing)[$provider->getName()]['config']['data'] ?? [];
        $items = $this->translator->normaliseRows($translated, $source['items'] ?? []);
        if ($items === null) {
            return false;
        }
        $items = $this->extensions->rows($this->namespace, $translated, $items, $this->rowActions);
        if ($items === null) {
            return $this->reject('grid.controls.row_action');
        }
        $actions = $this->rowActions->prepare($translated, $items);
        if ($actions === null) {
            return $this->reject('grid.controls.row_action');
        }
        $items = $actions['items'];
        $editor = $this->editor->translate($columns, $items, $inlineEdit);
        if ($editor === false) {
            return $this->reject('grid.controls.inline_editor', ['control' => $columns->getName()]);
        }
        $export = $this->find($listing, ExportButton::class);
        $exports = $this->exports?->translate($export, $this->namespace, $scope, $columns, $query['sorting']) ?? [];
        if ($this->discover && $export && !$export->getData('config/componentDisabled')
            && $export->getData('config/visible') !== false
        ) {
            // Magento's export controllers authorize by UI component namespace.
            if (!isset($provider->getConfigData()['aclResource'])) {
                return $this->reject('grid.controls.export_provider_acl', ['control' => $export->getName()]);
            }
            if (count($exports) !== count($export->getData('config/options') ?? [])) {
                return $this->reject('grid.controls.export', ['control' => $export->getName()]);
            }
        }
        $batchErrorPrefix = $inlineEdit['batchErrorPrefix'] ?? '';
        $massAction = $this->find($listing, $this->bulk['component'] ?? MassAction::class);
        $batchLabel = $batchErrorPrefix
            ? $this->editor->batchLabel($massAction, $columns, $this->namespace, $inlineEdit['indexField'] ?? '')
            : null;
        $contract = ['scope' => $scope, 'inlineEditLabel' => $batchLabel] + $this->bulk;
        $bulk = $this->prepareBulk($massAction, $columns, $contract, $inlineEdit, (bool) $editor);
        if ($bulk === null) {
            return $this->reject('grid.controls.mass_action', ['control' => $massAction?->getName()]);
        }
        if (!$bulk && $exports) {
            $bulk = $this->exports->getSelection($columns, $exports[0]['fields']);
        }
        if ($editor && $batchLabel !== null && (!$bulk || $bulk['id'] === $editor['indexField'])) {
            $bulk = $bulk ?: UiBulkActions::selection(
                $editor['indexField'],
                [],
                ListingInput::postFields($massAction, $this->namespace)
            );
            $bulk['inlineEdit'] = $batchLabel;
            $editor['batchErrorPrefix'] = $batchErrorPrefix;
        }
        if ($bulk) {
            foreach ($items as &$item) {
                $id = $item[$bulk['id']] ?? null;
                if ((!is_int($id) && !is_string($id)) || (string) $id === '') {
                    return $this->reject('grid.controls.mass_action_identifier', ['field' => $bulk['id']]);
                }
                $item['massaction_id'] = (string) $id;
            }
            unset($item);
        }
        $items = $this->customerLinks->apply($this->namespace, $translated, $items);
        $pagingOptions = $this->find($listing, Paging::class)?->getConfiguration()['options'] ?? [];
        $pageSizes = array_map('intval', array_column($pagingOptions, 'value'));
        $declared = $pageSizes;
        sort($declared, SORT_NUMERIC);
        if ($declared === [] || $declared === ListingInput::MAGENTO_PAGE_SIZES) {
            $pageSizes = ListingInput::PAGE_SIZES;
        }
        $pageSizes = array_unique([...$pageSizes, $query['paging']['pageSize']]);
        sort($pageSizes, SORT_NUMERIC);
        $this->grid = [
            'namespace' => $this->namespace,
            // What "All" shows; views store only what they change from it.
            'defaults' => ['sorting' => $defaultSorting, 'pageSize' => $this->defaultPageSize, 'columns' => $defaultColumns],
            'view' => $opening['ref'] ?? null,
            'buttons' => $buttons,
            'columns' => $translated,
            'columnControls' => $columnControls,
            'bookmark' => $views ? $views + [
                'snapshot' => $this->bookmarks->snapshot($views['data'], $query, $translated, $filters),
                'changed' => $this->viewChanged($views, $query, $translated, $filterAdapters, $multiple),
            ] : [],
            'state' => $state,
            'items' => $items,
            'total' => (int) ($source['totalRecords'] ?? 0),
            'filters' => $filters,
            'searchable' => $searchable,
            'pageSizes' => $pageSizes,
            'query' => $query,
            'unavailableSort' => $unavailableSort !== null ? ($translated[$unavailableSort]['label'] ?? $unavailableSort) : null,
            'inlineEdit' => $editor,
            'bulk' => $bulk,
            'exports' => $exports,
            'hasPostActions' => $actions['hasPostActions'] || array_column($buttons, 'postMessage') !== [],
            'hasConfirmedLinks' => $actions['hasConfirmedLinks'],
        ];

        return true;
    }

    private function prepareBulk(
        ?UiComponentInterface $component,
        Columns $columns,
        array $contract,
        array $editor,
        bool $canEdit
    ): ?array {
        $owner = $this->bulk ? $this->bulkActions : null;
        if ($component === null || $component->getData('config/componentDisabled') || $component->getData('config/visible') === false) {
            return [];
        }
        $expected = $this->bulk['component'] ?? MassAction::class;
        if (!$component instanceof $expected) {
            return null;
        }
        $config = $component->getConfiguration();
        $source = $config['actions'] ?? [];
        $split = $this->extensions->bulk($this->namespace, $source, $owner, $contract);
        if ($split === null) {
            return null;
        }
        [$owned, $extra] = $split;
        $bulk = [];
        if ($owner) {
            $original = $component;
            if ($owned !== $source) {
                $original = clone $component;
                $original->setData('config', ['actions' => array_values($owned)] + $config);
            }
            $bulk = $owner->translate($original, $columns, $this->namespace, $contract);
            if ($bulk === null) {
                return null;
            }
            if ($contract['scope']) {
                foreach ($bulk['actions'] ?? [] as $action) {
                    if (array_diff_assoc($contract['scope'], $action['fields'] ?? [])) {
                        return null;
                    }
                }
            }
        }
        if (!$extra) {
            return $bulk;
        }
        $additional = $this->discoveredControls->bulkActions(
            $component,
            $columns,
            $this->namespace,
            $editor,
            $canEdit,
            $extra,
            $contract['scope']
        );
        if ($additional === null || !$bulk) {
            return $additional;
        }
        if (!$additional) {
            return $bulk;
        }
        if ($bulk['id'] !== $additional['id'] || $bulk['selectionFormat'] !== $additional['selectionFormat']
            || array_intersect_key($bulk['actions'], $additional['actions'])
            || ($additional['actions'] && ($bulk['selectionScope'] ?? null) !== ($additional['selectionScope'] ?? null))
        ) {
            return null;
        }
        $actions = $bulk['actions'] + $additional['actions'];
        $ordered = [];
        foreach ($source as $action) {
            $name = $action['type'] ?? '';
            if (isset($actions[$name])) {
                $ordered[$name] = $actions[$name];
            } elseif (is_array($action['actions'] ?? null)) {
                foreach (array_column($action['actions'], 'type') as $type) {
                    if (isset($actions[$type])) {
                        $ordered[$type] = $actions[$type];
                    }
                }
            }
        }
        $bulk['actions'] = $ordered + $actions;
        return $bulk + array_intersect_key($additional, ['inlineEdit' => true]);
    }

    private function hasAppliedScope(DataProviderInterface $provider, array $scope): bool
    {
        foreach ($provider->getSearchCriteria()->getFilterGroups() as $group) {
            $filters = $group->getFilters();
            if (count($filters) !== 1) {
                continue;
            }
            $filter = reset($filters);
            $name = $filter->getField();
            if (isset($scope[$name]) && $filter->getConditionType() === 'eq' && is_scalar($filter->getValue())
                && (string) $filter->getValue() === (string) $scope[$name]
            ) {
                unset($scope[$name]);
            }
        }
        return !$scope;
    }

    private function createListing(array $scope): ?array
    {
        // UI component buttons look up the toolbar during preparation, before theme selection finishes.
        $context = $this->contexts->create([
            'namespace' => $this->namespace,
            'pageLayout' => $this->layouts->create(),
        ]);
        if ($context instanceof ListingContext) {
            $context->setBatchColumns($this->translator->getBatchColumns());
        }
        $listing = $this->factory->create($this->namespace, null, ['context' => $context]);
        if (!$listing instanceof Listing) {
            $this->reject('grid.listing.component_type', ['class' => $listing::class]);
            return null;
        }
        $providerComponent = $this->dataSource->unsupportedComponent($this->namespace);
        if ($providerComponent !== null) {
            $this->reject('grid.listing.data_source_component', ['javascript' => $providerComponent]);
            return null;
        }
        $provider = $listing->getContext()->getDataProvider();
        if (!$provider instanceof DataProviderInterface) {
            $this->reject('grid.listing.data_provider');
            return null;
        }
        $resource = $provider->getConfigData()['aclResource'] ?? null;
        // Discovery has already checked the original page controller's ACL, including for grid refreshes.
        if ($resource !== null && (!is_string($resource) || $resource === '' || !$this->authorization->isAllowed($resource))) {
            $this->reject('grid.listing.data_provider_acl', ['class' => $provider::class]);
            return null;
        }
        if ($scope && !self::supportsScope($provider, $scope)) {
            $this->reject('grid.listing.data_provider_scope', ['class' => $provider::class]);
            return null;
        }

        $columns = $this->find($listing, Columns::class);
        if (!$columns instanceof Columns) {
            $this->reject('grid.columns.configuration');
            return null;
        }

        return [$listing, $provider, $columns];
    }

    private function reject(string $code, array $context = []): bool
    {
        $this->diagnostics->record($code, $context + ['component' => $this->namespace]);
        return false;
    }

    /**
     * The view a bare address opens with, limited to the filters, sort fields and columns this listing declares.
     *
     * @return array{ref: string, params: array}|null
     */
    private function openingView(
        RequestInterface $request,
        UiComponentInterface $listing,
        Columns $columns,
        array $multiple
    ): ?array {
        $requested = $request->getParam(GridViews::PARAM);
        $view = is_string($requested) && $requested !== ''
            ? $this->gridViews->find($this->namespace, $requested)
            : $this->gridViews->defaultView($this->namespace);
        if ($view === null) {
            return null;
        }
        $shape = ['filters' => [], 'sortable' => [], 'columns' => [], 'searchable' => $this->find($listing, Search::class) !== null];
        foreach ($this->find($listing, Filters::class)?->getChildComponents() ?? [] as $filter) {
            $shape['filters'][$filter->getName()] = match (true) {
                $filter instanceof Range, $filter instanceof Date => 'dateRange',
                isset($multiple[$filter->getName()]) => 'select-multiple',
                default => 'text',
            };
        }
        foreach ($columns->getChildComponents() as $name => $column) {
            $config = (array) $column->getData('config');
            $filter = $config['filter'] ?? null;
            $filter = is_array($filter) ? ($filter['filterType'] ?? null) : $filter;
            if (is_string($filter) && $filter !== '' && !isset($shape['filters'][$name])) {
                $shape['filters'][$name] = $filter;
            }
            $shape['columns'][$name] = true;
            $shape['sortable'][$name] = (bool) ($config['sortable'] ?? true);
        }
        $snapshot = $this->snapshots->restrict($view['snapshot'], $shape);

        return [
            'ref' => $view['ref'],
            'params' => $this->snapshots->toParams($snapshot, [
                'sorting' => $this->defaultSorting($columns),
                'pageSize' => $this->defaultPageSize,
            ]),
        ];
    }

    private function defaultSorting(Columns $columns): array
    {
        foreach ($columns->getChildComponents() as $column) {
            $config = $column->getData('config');
            $direction = $config['sorting'] ?? null;
            if (in_array($direction, ['asc', 'desc'], true) && ($config['sortable'] ?? true)
                && empty($config['componentDisabled'])
            ) {
                return ['field' => $column->getName(), 'direction' => $direction];
            }
        }

        return [];
    }

    private function find(UiComponentInterface $component, string $type): ?UiComponentInterface
    {
        foreach ($component->getChildComponents() as $child) {
            $match = $child instanceof $type ? $child : $this->find($child, $type);
            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    private function hasColumnControls(UiComponentInterface $component): bool
    {
        foreach ($component->getChildComponents() as $child) {
            $config = $child->getData('config');
            if ((($config['component'] ?? null) === 'Magento_Ui/js/grid/controls/columns'
                && empty($config['componentDisabled']) && ($config['visible'] ?? true))
                || $this->hasColumnControls($child)
            ) {
                return true;
            }
        }
        return false;
    }

    private function prepareComponent(UiComponentInterface $component, ?UiComponentInterface $prepared): void
    {
        foreach ($component->getChildComponents() as $child) {
            if ($child !== $prepared) {
                $this->prepareComponent($child, $prepared);
            }
        }
        if (($this->discover || $this->includeButtons) && $component instanceof Listing) {
            $this->discoveredControls->resolveButtonProviders($component);
        }
        $component->prepare();
    }

    /**
     * Whether the grid on screen differs from the saved view it started from (filters, search, sort or columns),
     * so the views control can mark unsaved changes.
     */
    private function viewChanged(
        array $views,
        array $query,
        array $columns,
        array $filterAdapters,
        array $multiple
    ): bool {
        $data = $views['views'][$views['index']]['data'] ?? [];
        $saved = $this->bookmarks->query($data, false, $filterAdapters, $multiple);
        if ($saved === null) {
            return false;
        }
        if ($saved['filters'] != $query['filters'] || $saved['search'] !== $query['search']
            || ($saved['sorting'] !== [] && $saved['sorting'] != $query['sorting'])
        ) {
            return true;
        }
        foreach ($columns as $key => $column) {
            $visible = $data['columns'][$key]['visible'] ?? null;
            if (is_bool($visible) && $visible !== (bool) ($column['visible'] ?? true)) {
                return true;
            }
        }
        return false;
    }
}
