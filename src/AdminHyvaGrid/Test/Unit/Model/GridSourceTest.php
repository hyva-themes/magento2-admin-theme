<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminHyvaGrid\Test\Unit\Model;

use Hyva\Admin\Block\Adminhtml\HyvaGrid;
use Hyva\Admin\Model\Config\HyvaGridConfigReaderInterface;
use Hyva\Admin\Model\GridFilter\TextFilter;
use Hyva\Admin\ViewModel\HyvaGrid\CellInterface;
use Hyva\Admin\ViewModel\HyvaGrid\ColumnDefinitionInterface;
use Hyva\Admin\ViewModel\HyvaGrid\GridActionInterface;
use Hyva\Admin\ViewModel\HyvaGrid\GridButtonInterface;
use Hyva\Admin\ViewModel\HyvaGrid\GridExportInterface;
use Hyva\Admin\ViewModel\HyvaGrid\GridFilterInterface;
use Hyva\Admin\ViewModel\HyvaGrid\MassActionInterface;
use Hyva\Admin\ViewModel\HyvaGrid\NavigationInterface;
use Hyva\Admin\ViewModel\HyvaGrid\RowInterface;
use Hyva\Admin\ViewModel\HyvaGridInterface;
use Hyva\Admin\ViewModel\Shared\JsEventInterface;
use Hyva\AdminCompatibility\Model\Grid\ListingInput;
use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;
use Hyva\AdminCompatibility\Model\Grid\View\GridViews;
use Hyva\AdminCompatibility\Model\Grid\View\Snapshot;
use Hyva\AdminHyvaGrid\Model\GridInput;
use Hyva\AdminHyvaGrid\Model\GridSource;
use Magento\Framework\App\Request\Http;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Page\Config;
use Magento\Framework\View\Page\Title;
use PHPUnit\Framework\TestCase;

class GridSourceTest extends TestCase
{
    private Http $request;
    private HyvaGrid $block;
    private HyvaGridInterface $grid;

    protected function setUp(): void
    {
        if (!class_exists(HyvaGrid::class) || !method_exists(ColumnDefinitionInterface::class, 'isInitiallyHidden')) {
            self::markTestSkipped('Requires Hyvä Admin 2.x');
        }
        $this->request = $this->getMockBuilder(Http::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $this->grid = $this->createStub(HyvaGridInterface::class);
        $this->grid->method('getGridName')->willReturn('record-grid');
        $this->block = $this->createStub(HyvaGrid::class);
        $this->block->method('getTemplate')->willReturn('Hyva_Admin::grid.phtml');
        $this->block->method('getNameInLayout')->willReturn('record-grid');
        $this->block->method('getGrid')->willReturn($this->grid);
        $this->block->method('getUrl')->willReturnCallback(
            static fn ($route, $params = []) => $route . '?' . http_build_query($params['_query'] ?? [])
        );
    }

    public function testKeepsCustomControlsOnTheUpstreamRenderer(): void
    {
        self::assertFalse($this->source([], [['events' => ['click.prevent' => []]]])->supports($this->block));
        self::assertFalse($this->source(['buttons' => [['onclick' => 'openDialog']]])->supports($this->block));
        self::assertFalse($this->source(['filters' => [['template' => 'Vendor_Record::filter.phtml']]])
            ->supports($this->block));
    }

    public function testPreservesTemplateButtonsAndClickEventsInTheSharedGrid(): void
    {
        $button = $this->createStub(GridButtonInterface::class);
        $button->method('getId')->willReturn('add');
        $button->method('getHtml')->willReturn('<button>Add</button>');
        $navigation = $this->createStub(NavigationInterface::class);
        $navigation->method('getButtons')->willReturn([$button]);
        $navigation->method('getPageSize')->willReturn(20);
        $navigation->method('isAjaxEnabled')->willReturn(true);
        $this->grid->method('getNavigation')->willReturn($navigation);
        $event = $this->createStub(JsEventInterface::class);
        $event->method('getEventName')->willReturn('hyva-grid-record-action-view-click');
        $event->method('getParamsJson')->willReturn('{"action":"view","params":{"id":"1"}}');
        $action = $this->createStub(GridActionInterface::class);
        $action->method('getEvents')->willReturn([$event]);
        $this->grid->method('getActions')->willReturn(['view' => $action]);
        $this->grid->method('getRows')->willReturn([$this->createStub(RowInterface::class)]);

        $source = $this->source(
            ['buttons' => [['id' => 'add', 'template' => 'Vendor_Record::button.phtml']]],
            [['events' => ['click' => []]]]
        );
        self::assertTrue($source->supports($this->block));
        $source->prepare($this->block);
        $listing = $source->getGrid();
        self::assertTrue($listing['pageNavigation']);
        self::assertSame(['<button>Add</button>'], $listing['customButtons']);
        self::assertSame([], $listing['buttons']);
        self::assertSame('1', $listing['items'][0]['actions']['view']['clickEvent']['detail']['params']['id']);
    }

    public function testAdaptsTheGridAndPassesTheSameFiltersToRowsAndExports(): void
    {
        $this->request->getQuery()->fromArray([
            'paging' => ['current' => '2', 'pageSize' => '10000'],
            'sorting' => ['field' => 'name', 'direction' => 'desc'],
            'filters' => ['name' => 'example'],
            UiBookmarks::COLUMNS => 'name,unknown',
        ]);
        $column = $this->createStub(ColumnDefinitionInterface::class);
        $column->method('getKey')->willReturn('name');
        $column->method('getTemplate')->willReturn('Vendor_Record::name.phtml');
        $column->method('isSortable')->willReturn(true);
        $column->method('getType')->willReturn('string');
        $this->grid->method('getColumnDefinitions')->willReturn([$column]);
        $filter = $this->createStub(GridFilterInterface::class);
        $filter->method('getColumnDefinition')->willReturn($column);
        $export = $this->createStub(GridExportInterface::class);
        $export->method('getType')->willReturn('csv');
        $navigation = $this->createStub(NavigationInterface::class);
        $navigation->method('getPageSize')->willReturn(50);
        $navigation->method('isPagerEnabled')->willReturn(true);
        $navigation->method('getPageSizes')->willReturn([50, 10000]);
        $navigation->method('getFilter')->willReturn($filter);
        $navigation->method('getExports')->willReturn([$export]);
        $navigation->method('getTotalRowsCount')->willReturn(10001);
        $this->grid->method('getNavigation')->willReturn($navigation);
        $cell = $this->createStub(CellInterface::class);
        $cell->method('getColumnDefinition')->willReturn($column);
        $cell->method('getRawValue')->willReturn('example.test');
        $id = $this->createStub(CellInterface::class);
        $id->method('getRawValue')->willReturn(42);
        $row = $this->createStub(RowInterface::class);
        $row->method('getCells')->willReturn([$cell]);
        $row->method('getCell')->willReturnMap([['id', $id]]);
        $mass = $this->createStub(MassActionInterface::class);
        $mass->method('requireConfirmation')->willReturn(true);
        $this->grid->method('getMassActions')->willReturn([$mass]);
        $this->grid->method('getMassActionIdsParam')->willReturn('record_ids');
        $this->grid->method('getMassActionIdColumn')->willReturn('id');
        $params = ['sortBy' => 'name', 'sortDirection' => 'desc', '_filter' => ['name' => 'example']];
        $this->grid->method('getRows')->willReturnCallback(function () use ($params, $row) {
            self::assertSame($params + ['p' => 2, 'pageSize' => 10000], $this->request->getParam('record-grid'));
            return [$row];
        });

        $source = $this->source(['filters' => [
            ['key' => 'name', 'filterType' => TextFilter::class],
            ['key' => 'disabled', 'enabled' => 'false', 'template' => 'Vendor_Record::custom.phtml'],
        ]]);
        self::assertTrue($source->supports($this->block));
        $source->prepare($this->block);
        $listing = $source->getGrid();

        self::assertNull($this->request->getParam('record-grid'));
        self::assertSame('name', $listing['state'][UiBookmarks::COLUMNS]);
        self::assertSame('text', $listing['filters']['name']['type']);
        self::assertSame('custom', $listing['columns']['name']['cell']);
        self::assertSame($cell, $listing['items'][0]['name']['cell']);
        self::assertSame('42', $listing['items'][0]['massaction_id']);
        self::assertSame('record_ids', $listing['bulk']['field']);
        self::assertFalse($listing['bulk']['actions'][0]['direct']);
        self::assertSame(10001, $listing['total']);
        parse_str(parse_url($listing['exports'][0]['url'], PHP_URL_QUERY), $query);
        self::assertSame(['record-grid' => $params], $query);
    }

    private function source(array $navigation, array $actions = []): GridSource
    {
        $reader = $this->createStub(HyvaGridConfigReaderInterface::class);
        $reader->method('getGridConfiguration')->willReturn([
            'navigation' => $navigation, 'actions' => ['actions' => $actions],
        ]);
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturn($reader);
        $bookmarks = $this->getMockBuilder(UiBookmarks::class)
            ->disableOriginalConstructor()->onlyMethods([])->getMock();
        $input = new GridInput(
            $this->request,
            new ListingInput(),
            $bookmarks,
            $this->createStub(GridViews::class),
            new Snapshot()
        );
        $page = $this->createStub(Config::class);
        $title = $this->createStub(Title::class);
        $title->method('getShortHeading')->willReturn('Records');
        $page->method('getTitle')->willReturn($title);

        return new GridSource($this->request, $page, $input, $objects);
    }
}
