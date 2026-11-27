<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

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
use Magento\Ui\Component\Filters\Type\Input;
use Magento\Ui\Component\Filters\Type\Search;
use Magento\Ui\Component\Listing;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;
use Magento\Ui\Component\Paging;
use PDOException;
use Psr\Log\LoggerInterface;
use Zend_Db_Statement_Exception;

class UiListing implements SourceInterface, RouteCapabilityInterface
{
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
        private readonly string $namespace,
        private readonly string $resource,
        private readonly array $legacyFilters = [],
        private readonly array $inlineEdit = [],
        private readonly array $bulk = [],
        private readonly ?UiBulkActions $bulkActions = null,
        private readonly ?UiExports $exports = null,
        private readonly ?ListingColumnProjectionInterface $columnProjection = null,
        private readonly array $filterAdapters = [],
        private readonly int $defaultPageSize = 20,
        private readonly bool $discover = false,
        private readonly ?DiscoveredListingControls $discoveredControls = null,
        private readonly ?PreparedAdminAction $preparedAction = null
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
        if (!$provider instanceof DataProvider
            || !in_array($provider::class, [DataProvider::class, DataProvider::class . '\\Interceptor'], true)
        ) {
            return false;
        }
        $filters = $provider->getConfigData()['filter_url_params'] ?? [];

        return is_array($filters) && array_intersect_key($filters, $scope) === array_fill_keys(array_keys($scope), '*');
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
        $hasQuery = array_intersect_key($request->getParams(), array_flip(['search', 'filters', 'sorting', 'paging']));
        $params = $this->input->normalise($request, $this->filterAdapters, $this->defaultPageSize);
        $deniedFilters = array_filter($this->filterAdapters, static fn (ListingFilterAdapterInterface $filter): bool =>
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
        $bookmark = $this->find($listing, Bookmark::class);
        $views = [];
        if ($bookmark instanceof Bookmark) {
            $request->setParam('namespace', $this->namespace);
            $bookmark->prepare();
            $views = $this->bookmarks->read($bookmark, $request, $this->namespace);
        }
        $restoreView = !$hasQuery && !empty($views['data']);
        if ($restoreView) {
            $saved = $this->bookmarks->query($views['data'], $views['state'] === UiBookmarks::CURRENT, $this->filterAdapters);
            $saved['filters'] = array_diff_key($saved['filters'], $deniedFilters);
            $request->setParams($saved);
        }
        $params = $this->input->normalise($request, $this->filterAdapters, $this->defaultPageSize);
        if ($params === null || array_intersect_key($params['filters'], array_fill_keys($this->legacyFilters, true))) {
            return $this->reject('grid.input.legacy_filter');
        }
        $request->setParams($params);
        if ($restoreView && $params['filters']) {
            $listingParts = $this->createListing($scope);
            if ($listingParts === null) {
                return false;
            }
            [$listing, $provider, $columns] = $listingParts;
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

        $filterGroup = $this->find($listing, Filters::class);
        foreach ($filterGroup?->getChildComponents() ?? [] as $filter) {
            if ($filter instanceof Input && is_array($params['filters'][$filter->getName()] ?? null)) {
                return $this->reject('grid.input.filter_value', ['control' => $filter->getName()]);
            }
        }
        $this->prepareComponent($listing, $bookmark);
        if ($this->discover && (!$this->discoveredControls?->supports($listing) || !$this->preparedAction)) {
            return false;
        }
        $buttons = $this->discover ? $this->discoveredControls->buttons($listing) : [];
        $inlineEdit = $this->discover ? $this->discoveredControls->editorContract($columns) : $this->inlineEdit;
        if ($buttons === null || $inlineEdit === null) {
            return false;
        }
        $columnControls = $this->hasColumnControls($listing);
        $translated = $this->translator->translate($columns, $columnControls);
        if ($translated === null) {
            return false;
        }
        if (!$translated) {
            return $this->reject('grid.columns.empty');
        }

        if ($views) {
            $translated = $this->bookmarks->order($translated, $views['data']);
        }
        $columnSelection = $request->getParam(UiBookmarks::COLUMNS);
        $state = [];
        if ($views) {
            $state[UiBookmarks::VIEW] = $views['state'];
        }
        $selected = null;
        if ($columnControls && is_string($columnSelection) && strlen($columnSelection) <= 6000) {
            $selected = array_intersect_key(array_fill_keys(explode(',', $columnSelection), true), $translated);
            $state[UiBookmarks::COLUMNS] = $selected ? implode(',', array_keys($selected)) : '-';
        }
        foreach ($translated as $key => &$column) {
            if (!$columnControls || !$column['controllable']) {
                continue;
            }
            $saved = $views['data']['columns'][$key]['visible'] ?? $column['visible'];
            $column['visible'] = $selected === null ? $saved === true : isset($selected[$key]);
        }
        unset($column);

        $filters = [];
        foreach ($filterGroup?->getChildComponents() ?? [] as $filter) {
            $name = $filter->getName();
            if (isset($deniedFilters[$name]) || in_array($name, $this->legacyFilters, true)) {
                continue;
            }
            $adapter = $this->filterAdapters[$name] ?? null;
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
        foreach ($translated as $column) {
            if ($column['filter']) {
                $filters[$column['key']] = $column['filter'];
            }
        }

        $searchable = $this->find($listing, Search::class) !== null;
        $query = $this->input->read($request, $translated, $filters, $searchable, $defaultSorting, $this->filterAdapters);
        if ($query === null) {
            return $this->reject('grid.input.unsupported');
        }
        $source = $listing->getContext()->getDataSourceData($listing)[$provider->getName()]['config']['data'] ?? [];
        $items = $this->translator->normaliseRows($translated, $source['items'] ?? []);
        if ($items === null) {
            return false;
        }
        $actions = $this->discover
            ? $this->rowActions->prepareDiscovered($translated, $items, $this->preparedAction)
            : $this->rowActions->prepare($translated, $items);
        if ($actions === null) {
            return $this->reject('grid.controls.row_action');
        }
        $items = $actions['items'];
        $editor = $this->editor->translate($columns, $items, $inlineEdit);
        if ($editor === false) {
            return $this->reject('grid.controls.inline_editor', ['control' => $columns->getName()]);
        }
        $export = $this->find($listing, ExportButton::class);
        $exports = $this->exports?->translate($export, $this->namespace, $scope, $columns) ?? [];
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
        $bulk = [];
        $batchErrorPrefix = $this->inlineEdit['batchErrorPrefix'] ?? '';
        $massAction = $this->discover || $this->bulk || ($editor && $batchErrorPrefix)
            ? $this->find($listing, $this->bulk['component'] ?? MassAction::class) : null;
        $batchLabel = $batchErrorPrefix
            ? $this->editor->batchLabel($massAction, $columns, $this->namespace, $inlineEdit['indexField'] ?? '')
            : null;
        if ($this->discover) {
            $bulk = $this->discoveredControls->bulkActions($massAction, $columns, $this->namespace, $inlineEdit, (bool) $editor);
            if ($bulk === null) {
                return false;
            }
        } elseif ($this->bulk) {
            $bulk = $this->bulkActions?->translate($massAction, $columns, $this->namespace, [
                'scope' => $scope,
                'inlineEditLabel' => $batchLabel,
            ] + $this->bulk);
            if ($bulk === null) {
                return $this->reject('grid.controls.mass_action', ['control' => $massAction?->getName()]);
            }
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
        $pagingOptions = $this->find($listing, Paging::class)?->getConfiguration()['options'] ?? [];
        $pageSizes = array_column($pagingOptions, 'value') ?: ListingInput::PAGE_SIZES;
        $pageSizes = array_unique([...$pageSizes, $query['paging']['pageSize']]);
        sort($pageSizes, SORT_NUMERIC);
        $this->grid = [
            'buttons' => $buttons,
            'columns' => $translated,
            'columnControls' => $columnControls,
            'bookmark' => $views ? $views + [
                'snapshot' => $this->bookmarks->snapshot($views['data'], $query, $translated, $filters),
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
            'hasPostActions' => $actions['hasPostActions'],
            'hasConfirmedLinks' => $actions['hasConfirmedLinks'],
        ];

        return true;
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
        if (!$columns instanceof Columns || ($this->columnProjection && !$this->columnProjection->apply($columns))) {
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
        if ($this->discover && $component instanceof Listing) {
            $this->discoveredControls?->resolveButtonProviders($component);
        }
        $component->prepare();
    }
}
