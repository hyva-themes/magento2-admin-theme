<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\ListingExtensions;
use Hyva\AdminCompatibility\Model\Grid\ListingFilterAdapterInterface;
use Hyva\AdminCompatibility\Model\Grid\ListingInput;
use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;
use Hyva\AdminCompatibility\Plugin\OriginalListingState;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Ui\Component\Bookmark;
use Magento\Ui\Component\Filters;
use Magento\Ui\Component\Filters\Type\Search;
use Magento\Ui\Component\Listing;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\Listing\Columns\Column;
use Magento\Ui\Component\Paging;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class BookmarkSelectionTest extends TestCase
{
    private const GRID_NAME = 'vendor_listing';
    private ContextInterface $context;
    private UiBookmarks $bookmarks;
    private ObjectManager $objects;
    private Columns $columns;
    private Filters $filters;
    private Search $search;
    private Paging $paging;
    private ListingFilterAdapterInterface $remote;

    protected function setUp(): void
    {
        $this->context = $this->createStub(ContextInterface::class);
        $this->context->method('getNamespace')->willReturn(self::GRID_NAME);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getParentName')->willReturnCallback(static fn ($name) => $name === self::GRID_NAME ? 'content' : false);
        $this->context->method('getPageLayout')->willReturn($layout);
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getUrl')->willReturnArgument(0);
        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_GB');
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('getDateFormat')->willReturn('dd/MM/yyyy');
        $this->bookmarks = new UiBookmarks($urls, $locale, $timezone);
        $this->objects = new ObjectManager($this);
        $fields = [];
        foreach (['id' => [], 'special' => ['visible' => false], 'date' => ['filter' => 'dateRange'],
                     'fixed' => ['controlVisibility' => false]] as $name => $config) {
            $fields[$name] = $this->component(Column::class, $name, $config);
        }
        $this->columns = $this->component(Columns::class, 'columns', [], $fields);
        $this->filters = $this->component(Filters::class, 'filters', [], ['asset' => $this->component(Column::class, 'asset')]);
        $this->search = $this->component(Search::class, 'fulltext');
        $this->paging = $this->component(Paging::class, 'paging');
        $this->remote = $this->createStub(ListingFilterAdapterInterface::class);
        $this->remote->method('isAllowed')->willReturn(true);
        $this->remote->method('normalise')->willReturnCallback(static fn ($value) => is_array($value) ? implode(',', $value) : $value);
        $this->remote->method('getFilter')->willReturnCallback(static fn ($field, $value) => [
            'type' => 'remoteSelect', 'selected' => explode(',', $value),
        ]);
    }

    public function testPlainRequestResumesWorkingStateOrTheActiveSavedView(): void
    {
        $bookmark = $this->bookmark();
        $working = $this->read($bookmark);
        self::assertSame('team', $working['index']);
        self::assertSame('current', $working['state']);
        self::assertSame('working', $working['data']['search']['value']);
        self::assertSame($working, $this->read($bookmark, 'current'));
        self::assertSame('stored', $this->read($bookmark, 'team')['data']['search']['value']);
        self::assertSame('baseline', $this->read($bookmark, 'default')['data']['search']['value']);

        $config = $bookmark->getConfiguration();
        unset($config['current']);
        $bookmark->setData('config', $config);
        self::assertSame('stored', $this->read($bookmark)['data']['search']['value']);
        self::assertSame('default', $this->read($bookmark, 'missing')['index']);
    }

    public function testFallbackSetsOneOffColumnsAndStockFilterValuesWithoutChangingTheNamedView(): void
    {
        $bookmark = $this->bookmark();
        $saved = $bookmark->getConfiguration()['views'];
        $this->bookmarks->rememberListing(self::GRID_NAME, ['asset' => $this->remote], 20);
        $request = $this->request([
            UiBookmarks::VIEW => 'team', UiBookmarks::COLUMNS => 'special,date',
            'search' => 'needle', 'filters' => ['asset' => '12,14', 'date' => ['from' => '2026-10-17']],
            'sorting' => ['field' => 'date', 'direction' => 'desc'], 'paging' => ['current' => '3', 'pageSize' => '50'],
        ]);
        $this->plugin($request)->beforeRender($this->listing($bookmark));
        $config = $bookmark->getConfiguration();
        self::assertSame($saved, $config['views']);
        self::assertSame('team', $config['activeIndex']);
        $current = $config['current'];
        self::assertTrue($current['columns']['special']['visible']);
        self::assertFalse($current['columns']['id']['visible']);
        self::assertArrayNotHasKey('visible', $current['columns']['fixed']);
        self::assertSame('desc', $current['columns']['date']['sorting']);
        self::assertFalse($current['columns']['id']['sorting']);
        self::assertSame(['placeholder' => true, 'asset' => ['12', '14'], 'date' => ['from' => '17/10/2026']], $current['filters']['applied']);
        self::assertSame('needle', $current['search']['value']);
        self::assertSame(3, $current['paging']['current']);
        self::assertSame(50, $current['paging']['pageSize']);
        $restored = $this->bookmarks->query($current, true, ['asset' => $this->remote]);
        self::assertSame(['asset' => '12,14', 'date' => ['from' => '2026-10-17']], $restored['filters']);
    }

    public function testUnsupportedActiveBookmarkFiltersArePreservedForTheOriginalGrid(): void
    {
        $adapter = $this->createStub(ListingFilterAdapterInterface::class);
        $adapter->method('normalise')->willReturn(null);
        $this->bookmarks->rememberListing(self::GRID_NAME, ['asset' => $adapter], 20);
        foreach ([
            ['colour' => ['red', 'blue']],
            ['asset' => ['unknown' => '42']],
            ['date' => ['from' => '17/10/2026', 'timezone' => 'Europe/London']],
        ] as $filters) {
            $bookmark = $this->bookmark();
            $config = $bookmark->getConfiguration();
            $data = $config['views']['team']['data'];
            $data['filters']['applied'] = $filters + ['placeholder' => true];
            $config['views']['team']['data'] = $data;
            $bookmark->setData('config', $config);
            $view = $this->read($bookmark, 'team');
            self::assertNull($this->bookmarks->query($view['data'], false, ['asset' => $adapter]));
            $this->plugin($this->request([UiBookmarks::VIEW => 'team']))->beforeRender($this->listing($bookmark));
            self::assertSame($data, $bookmark->getData('config/current'));
            self::assertSame($config['views'], $bookmark->getData('config/views'));
        }
    }

    public function testExplicitOriginalPageClearsPreviousSearchFiltersAndSorting(): void
    {
        $bookmark = $this->bookmark();
        $plugin = $this->plugin($this->request(['hyva_admin_legacy' => '1', UiBookmarks::VIEW => 'team',
            'search' => '', 'filters' => ['placeholder' => 'true'], 'sorting' => []]));
        $plugin->beforeRender($this->listing($bookmark));
        $data = $bookmark->getConfiguration()['current'];
        self::assertSame('', $data['search']['value']);
        self::assertSame(['placeholder' => true], $data['filters']['applied']);
        self::assertFalse($data['columns']['id']['sorting']);
        self::assertTrue($data['columns']['special']['visible']);
    }

    public function testWithoutBookmarksOneOffValuesInitializeOriginalControls(): void
    {
        $this->bookmarks->rememberListing(self::GRID_NAME, ['asset' => $this->remote], 20);
        $listing = $this->listing();
        $this->plugin($this->request(['search' => 'match', UiBookmarks::COLUMNS => 'special',
            'filters' => ['asset' => '3,5', 'date' => ['to' => '2026-10-17']],
            'sorting' => ['field' => 'id', 'direction' => 'asc'], 'paging' => ['pageSize' => '30', 'current' => '2'],
        ]))->beforeRender($listing);
        $columns = $this->columns->getChildComponents();
        self::assertTrue($columns['special']->getData('config/visible'));
        self::assertFalse($columns['id']->getData('config/visible'));
        self::assertSame('asc', $columns['id']->getData('config/sorting'));
        self::assertSame('match', $this->search->getData('config/value'));
        self::assertSame(['placeholder' => true, 'asset' => ['3', '5'], 'date' => ['to' => '17/10/2026']], $this->filters->getData('config/applied'));
        self::assertTrue($this->filters->getData('config/hyvaRequestApplied'));
        self::assertTrue($this->search->getData('config/hyvaRequestApplied'));
        self::assertSame(2, $this->paging->getData('config/current'));
        self::assertSame(30, $this->paging->getData('config/sizesConfig/value'));
    }

    private function bookmark(): Bookmark
    {
        $saved = ['search' => ['value' => 'stored'], 'filters' => ['applied' => ['id' => '6']],
            'columns' => ['id' => ['sorting' => 'asc'], 'special' => ['visible' => true]]];
        return $this->component(Bookmark::class, 'bookmarks', [
            'component' => 'Magento_Ui/js/grid/controls/bookmarks/bookmarks',
            'storageConfig' => ['namespace' => '${ $.ns }', 'saveUrl' => 'mui/bookmark/save', 'deleteUrl' => 'mui/bookmark/delete'],
            'activeIndex' => 'team', 'current' => ['search' => ['value' => 'working']],
            'views' => ['default' => ['label' => 'Default', 'data' => ['search' => ['value' => 'baseline']]],
                'team' => ['label' => 'Team', 'data' => $saved]],
        ]);
    }

    private function read(Bookmark $bookmark, ?string $view = null): array
    {
        return $this->bookmarks->read($bookmark, $this->request($view === null ? [] : [UiBookmarks::VIEW => $view]), self::GRID_NAME);
    }

    private function listing(?Bookmark $bookmark = null): Listing
    {
        $listing = $this->createStub(Listing::class);
        $listing->method('getContext')->willReturn($this->context);
        $listing->method('getChildComponents')->willReturn(array_filter([$this->columns, $this->filters, $this->search, $this->paging, $bookmark]));
        return $listing;
    }

    private function plugin(RequestInterface $request): OriginalListingState
    {
        $currentTheme = $this->createStub(CurrentTheme::class);
        $currentTheme->method('isSwitchedOn')->willReturn(true);
        return new OriginalListingState($this->bookmarks, new ListingExtensions(), new ListingInput(), $request, $currentTheme);
    }

    private function request(array $params): RequestInterface
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(static fn ($key, $default = null) => $params[$key] ?? $default);
        $request->method('getParams')->willReturn($params);
        return $request;
    }

    private function component(string $type, string $name, array $config = [], array $children = []): object
    {
        return $this->objects->getObject($type, ['context' => $this->context, 'components' => $children, 'data' => ['name' => $name, 'config' => $config]]);
    }
}
