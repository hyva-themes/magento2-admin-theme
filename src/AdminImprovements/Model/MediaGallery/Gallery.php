<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\MediaGallery;

use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\UrlInterface as FrameworkUrl;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\MediaContentApi\Model\Config;
use Magento\MediaGalleryUi\Controller\Adminhtml\Media\Index;
use Magento\MediaGalleryUi\Model\Directories\GetDirectoryTree;
use Magento\MediaGalleryUi\Model\Listing\DataProvider;
use Magento\MediaGalleryUi\Ui\Component\Listing\Columns\Url;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Ui\Component\Listing;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\Paging;
use Psr\Log\LoggerInterface;

class Gallery implements RouteCapabilityInterface, ArgumentInterface
{
    private const LISTING = 'standalone_media_gallery_listing';
    private const RECURSIVE_PREFERENCE = 'hyva_admin_media_gallery_recursive';
    private const VIEW_PREFERENCE = 'hyva_admin_media_gallery_view';
    private const ROUTE = 'media_gallery/media/index';
    private const SUB_FOLDER_LIMIT = 500;

    private array $gallery = [];

    public function __construct(
        private readonly UiComponentFactory $factory,
        private readonly ContextFactory $contexts,
        private readonly LayoutFactory $layouts,
        private readonly AuthorizationInterface $authorization,
        private readonly Manager $modules,
        private readonly Config $config,
        private readonly GetDirectoryTree $directories,
        private readonly GalleryQuery $query,
        private readonly FilterBuilder $filterBuilder,
        private readonly StoreManagerInterface $stores,
        private readonly UrlInterface $urls,
        private readonly LoggerInterface $logger,
        private readonly FolderCounts $folderCounts,
        private readonly Session $session,
        private readonly ListingControls $controls,
        private readonly string $resource = Index::ADMIN_RESOURCE,
        private readonly array $libraries = []
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        if ($this->gallery) {
            return true;
        }
        if (!$request instanceof Http || !$request->isGet()
            || !$this->modules->isEnabled('Hyva_AdminImprovements')
            || ($this->resource === Index::ADMIN_RESOURCE && !$this->config->isEnabled())
            || !$this->authorization->isAllowed($this->resource)
        ) {
            return false;
        }

        $original = [];
        $input = [];
        foreach (['search', 'filters', 'sorting', 'paging', 'library', 'recursive', 'view'] as $name) {
            $original[$name] = $request->getUserParam($request->getAlias($name) ?? $name);
            $input[$name] = $request->getParam($name);
        }
        try {
            $params = $this->query->normalise($input, array_keys($this->libraries));
            return $params !== null && !$request->getParam('filters_modifier') && $this->load($request, $params);
        } catch (\Exception $exception) {
            $this->logger->debug('Cannot translate the standalone media gallery', ['exception' => $exception]);
            return false;
        } finally {
            $request->setParams($original);
        }
    }

    public function getGallery(): array
    {
        return $this->gallery;
    }

    private function load(Http $request, array $params): bool
    {
        $folder = $params['filters']['path'] ?? '';
        $library = $params['library'] ?? '';
        $roots = $this->directories->execute(null, false);
        $folders = $this->expandFolders($roots, $folder);
        if ($folders === null) {
            return false;
        }
        // A folder shows its sub-folders' images too unless this admin chose "This folder only"; an explicit choice in
        // the URL is remembered for the admin session.
        if (isset($params['recursive'])) {
            $this->session->setData(self::RECURSIVE_PREFERENCE, $params['recursive'] === '1');
        }
        $recursive = $this->session->getData(self::RECURSIVE_PREFERENCE) ?? true;
        $params['recursive'] = $recursive ? '1' : '0';
        // Grid or list, remembered the same way. The layout switches in the browser at once, so the choice is not
        // carried in the gallery's links.
        if (isset($params['view'])) {
            $this->session->setData(self::VIEW_PREFERENCE, $params['view']);
        }
        $view = $this->session->getData(self::VIEW_PREFERENCE) === 'list' ? 'list' : 'grid';
        unset($params['view']);
        $treeView = $recursive && $folder !== '' && $library === '';

        $filters = $params['filters'];
        unset($filters['path']);
        $request->setParams(array_replace($params, ['filters' => $filters]));

        $context = $this->contexts->create(['namespace' => self::LISTING, 'pageLayout' => $this->layouts->create()]);
        $listing = $this->factory->create(self::LISTING, null, ['context' => $context]);
        $dataProvider = $listing->getContext()->getDataProvider();
        $resource = $dataProvider?->getConfigData()['aclResource'] ?? Index::ADMIN_RESOURCE;
        if ($resource === Index::ADMIN_RESOURCE) {
            $resource = $this->resource;
        }
        if (!$listing instanceof Listing || !$dataProvider instanceof DataProvider
            || !$this->authorization->isAllowed($resource)
        ) {
            return false;
        }

        $children = $listing->getChildComponents();
        $toolbar = ($children['listing_top'] ?? null)?->getChildComponents() ?? [];
        $paging = $toolbar['listing_paging'] ?? null;
        $columns = $children['media_gallery_columns'] ?? null;
        $handOffs = $this->controls->handOffButtons((array) $listing->getData('buttons'));
        $overlays = $columns instanceof Columns ? $this->overlayColumns($columns) : null;
        if (!$paging instanceof Paging || !$columns instanceof Columns || $handOffs === null || $overlays === null
            || !$this->supports($children, $toolbar, $columns)
        ) {
            return false;
        }
        $filterComponents = $toolbar['listing_filters']->getChildComponents();
        if (!$this->query->supportsInput($filters, $filterComponents)) {
            return false;
        }

        $sortOptions = $this->query->sortOptions($columns);
        $pageSizes = array_map('intval', array_column((array) $paging->getData('config/options'), 'value'));
        if (!$sortOptions || !$pageSizes) {
            return false;
        }
        $defaultSort = array_intersect_key($sortOptions[0], ['field' => true, 'direction' => true]);
        $sort = $params['sorting'] ?: $defaultSort;
        $collection = $this->libraries[$library] ?? null;
        $defaultOrder = $collection?->getOrderLabel($library);
        $useDefaultOrder = $defaultOrder && !$params['sorting'];
        $params['sorting'] = $useDefaultOrder ? [] : $sort;
        $params['paging']['pageSize'] ??= (int) $paging->getData('config/pageSize');
        if (!$this->query->supportsSort($sort, $sortOptions)
            || !in_array($params['paging']['pageSize'], $pageSizes, true)
        ) {
            return false;
        }
        $listingPage = $useDefaultOrder ? ['current' => 1, 'pageSize' => max($pageSizes)] : $params['paging'];
        $request->setParams(['sorting' => $sort, 'paging' => $listingPage]);
        if ($treeView) {
            $dataProvider->addFilter($this->filterBuilder->setField(FolderTreeFilter::FIELD)
                ->setConditionType('eq')
                ->setValue($folder)
                ->create());
        } elseif ($folder !== '') {
            $dataProvider->addFilter($this->filterBuilder->setField('path')
                ->setConditionType('like')
                ->setValue(str_replace('%', '\\x{25}', preg_quote($folder)))
                ->create());
        }

        $ids = $collection?->getAssetIds($library) ?? [];
        if ($collection) {
            $dataProvider->addFilter($this->filterBuilder->setField('main_table.id')
                ->setConditionType('in')->setValue($ids ?: [0])->create());
        }

        $this->prepareComponent($listing);
        $filters = $this->query->filters($toolbar['listing_filters']->getChildComponents());
        if ($filters === null || !$this->query->supportsFilters($params['filters'], $filters)) {
            return false;
        }
        $thumbnail = $columns->getChildComponents()['thumbnail_url'];
        $dataSource = $thumbnail->prepareDataSource($listing->getDataSourceData());
        foreach ($overlays as $overlay) {
            $dataSource = $columns->getChildComponents()[$overlay]->prepareDataSource($dataSource);
        }
        $data = $dataSource['data'] ?? [];
        if (!isset($data['items'], $data['totalRecords']) || isset($data['errorMessage'])
            || !$this->controls->supportsImages((string) $thumbnail->getData('config/component'), $data['items'])
        ) {
            return false;
        }

        $items = $this->prepareItems($data['items'], $overlays);
        if ($useDefaultOrder) {
            $positions = array_flip($ids);
            usort($items, static fn (array $a, array $b): int => $positions[$a['id']] <=> $positions[$b['id']]);
            $pageSize = $params['paging']['pageSize'];
            $items = array_slice($items, ($params['paging']['current'] - 1) * $pageSize, $pageSize);
        }

        $this->gallery = [
            'items' => $items,
            'defaultOrder' => $defaultOrder,
            'total' => (int) $data['totalRecords'],
            'query' => $params,
            'filters' => $this->query->withSelectedOptions($filters, $params['filters']),
            'sortOptions' => $sortOptions,
            'pageSizes' => $pageSizes,
            'folder' => $folder,
            'folders' => $folders,
            'recursive' => $treeView,
            'view' => $view,
            'subFolderCount' => $treeView ? $this->countSubFolders($folder) : null,
            'childFolders' => $this->childFolders($folders, $folder, $params, $library),
            'folderRoots' => array_column($roots, 'path'),
            'pageUrl' => $this->urls->getUrl(self::ROUTE),
            'originalButtons' => $this->originalButtons($handOffs),
        ];
        return true;
    }

    private function supports(array $children, array $toolbar, Columns $columns): bool
    {
        if (array_diff(array_keys($children), [
            'listing_top', 'media_gallery_listing_data_source', 'messages', 'media_gallery_directories',
            'media_gallery_columns', 'media_gallery_image_uploader',
        ]) || array_diff(array_keys($toolbar), [
            'listing_filters', 'bookmarks', 'fulltext', 'listing_paging', 'sorting', 'media_gallery_massactions',
        ]) || !isset($toolbar['listing_filters'], $toolbar['fulltext'])) {
            return false;
        }

        return ($columns->getChildComponents()['thumbnail_url'] ?? null) instanceof Url;
    }

    private function overlayColumns(Columns $columns): ?array
    {
        $config = array_map(static fn (UiComponentInterface $column): array => [
            'visible' => $column->getData('config/visible'),
            'component' => $column->getData('config/component'),
        ], $columns->getChildComponents());

        return $this->controls->overlayColumns($config);
    }

    /**
     * Buttons offered by the original page only: each opens it in the compatibility shell, which presses the button.
     */
    private function originalButtons(array $handOffs): array
    {
        $buttons = [];
        foreach ($handOffs as $name => $label) {
            $buttons[] = ['name' => $name, 'label' => $label, 'url' => $this->urls->getUrl(self::ROUTE, ['_query' => [
                SelectTheme::COMPATIBILITY_PARAM => 1,
                ListingControls::PRESS_PARAM => $name,
            ]])];
        }

        return $buttons;
    }

    private function prepareComponent(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }

    private function expandFolders(array $nodes, string $folder): ?array
    {
        $items = [];
        $found = $folder === '';
        foreach ($nodes as $node) {
            $path = $node['path'];
            $item = ['text' => $node['text'], 'path' => $path, 'hasChildren' => (bool) $node['children']];
            if ($path === $folder || str_starts_with($folder, $path . '/')) {
                $item['children'] = $this->expandFolders(
                    $node['children'] ? $this->directories->execute($path, false) : [],
                    $path === $folder ? '' : $folder
                );
                $found = $found || $item['children'] !== null;
            }
            $items[] = $item;
        }
        return $found ? $items : null;
    }

    /**
     * The open folder's immediate sub-folders, shown as tiles above the first page of an unfiltered folder.
     */
    private function childFolders(array $folders, string $folder, array $params, string $library): array
    {
        $filters = $params['filters'];
        unset($filters['path']);
        if ($library !== '' || $filters || $params['search'] !== '' || $params['paging']['current'] > 1) {
            return [];
        }
        $nodes = $folder === '' ? $folders : $this->findChildren($folders, $folder);
        $children = array_map(static fn (array $node): array => [
            'path' => $node['path'], 'text' => $node['text'], 'hasChildren' => $node['hasChildren'],
        ], $nodes);
        if (!$children) {
            return [];
        }
        try {
            $counts = $this->folderCounts->count($folder, array_column($children, 'path'));
        } catch (\Exception $exception) {
            $this->logger->debug('Cannot count media folder contents', ['exception' => $exception]);
            $counts = [];
        }
        foreach ($children as &$child) {
            $child['count'] = $counts[$child['path']] ?? null;
        }

        return $children;
    }

    /**
     * How many folders sit anywhere beneath the open folder, for the summary of the recursive view. Null when the
     * tree is too large to walk for a summary or cannot be read.
     */
    private function countSubFolders(string $folder): ?int
    {
        $count = 0;
        $queue = [$folder];
        try {
            while ($queue) {
                foreach ($this->directories->execute(array_shift($queue), false) as $node) {
                    if (++$count > self::SUB_FOLDER_LIMIT) {
                        return null;
                    }
                    if ($node['children']) {
                        $queue[] = $node['path'];
                    }
                }
            }
        } catch (\Exception $exception) {
            $this->logger->debug('Cannot count media sub-folders', ['exception' => $exception]);
            return null;
        }

        return $count;
    }

    private function findChildren(array $nodes, string $folder): array
    {
        foreach ($nodes as $node) {
            if ($node['path'] === $folder) {
                return $node['children'] ?? [];
            }
            if (str_starts_with($folder, $node['path'] . '/') && isset($node['children'])) {
                return $this->findChildren($node['children'], $folder);
            }
        }

        return [];
    }

    private function prepareItems(array $items, array $overlays): array
    {
        $mediaUrl = $this->stores->getStore()->getBaseUrl(FrameworkUrl::URL_TYPE_MEDIA);
        $keys = array_fill_keys([
            'id', 'path', 'title', 'description', 'source', 'content_type', 'width', 'height', 'size',
            'created_at', 'updated_at', 'keywords', 'thumbnail_url', 'preview_url', 'encoded_id',
        ], true);
        foreach ($items as &$item) {
            $labels = array_values(array_filter(
                array_map(static fn (string $column): string => (string) ($item[$column] ?? ''), $overlays),
                'strlen'
            ));
            $item = array_intersect_key($item, $keys) + ['overlays' => $labels];
            $item['media_url'] = $mediaUrl . implode('/', array_map('rawurlencode', explode('/', $item['path'])));
        }
        return $items;
    }
}
