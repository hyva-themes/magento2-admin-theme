<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\Column\PreparedHtmlColumn;
use Hyva\AdminCompatibility\Model\Grid\Column\PreparedTextColumn;
use Hyva\AdminCompatibility\Model\Grid\LegacyColumns;
use Hyva\AdminCompatibility\Model\Grid\LegacyFilterTypes;
use Magento\Backend\Block\Context;
use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Renderer\Text;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory;
use Magento\Framework\DataObject;
use Magento\Framework\Escaper;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Store\Model\System\Store;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class LegacyColumnsGetterTest extends TestCase
{
    private ObjectManager $objects;

    protected function setUp(): void
    {
        $this->objects = new ObjectManager($this);
    }

    public function testDeclaredGetterColumnReadsItsDisplayValue(): void
    {
        $grid = $this->grid($this->column(['getter' => 'getFormattedAmount', 'sortable' => false]));
        $columns = $this->columns([$grid::class => ['amount' => 'getFormattedAmount']])->translate($grid);

        self::assertNotNull($columns);
        self::assertFalse($columns['columns']['amount']['sortable']);
        self::assertSame([], $columns['filters']);
        $item = new class (['amount' => '5']) extends DataObject {
            public function getFormattedAmount(): string
            {
                return '$5.00';
            }
        };
        self::assertSame('$5.00', $this->columns([])->value($grid->getColumns()['amount'], $item, $columns['columns']['amount']));
    }

    public function testUndeclaredOrDifferentGetterKeepsTheOriginalGrid(): void
    {
        $column = ['getter' => 'getFormattedAmount', 'sortable' => false];
        $grid = $this->grid($this->column($column));
        self::assertNull($this->columns([])->translate($grid));
        self::assertNull($this->columns([$grid::class => ['amount' => 'getOther']])->translate($grid));
        self::assertNull($this->columns(['Other\\Grid' => ['amount' => 'getFormattedAmount']])->translate($grid));
    }

    public function testDeclaredGetterColumnThatSortsKeepsTheOriginalGrid(): void
    {
        $grid = $this->grid($this->column(['getter' => 'getFormattedAmount']));

        self::assertNull($this->columns([$grid::class => ['amount' => 'getFormattedAmount']])->translate($grid));
    }

    private function columns(array $getters): LegacyColumns
    {
        return new LegacyColumns(
            $this->createMock(Store::class),
            $this->createMock(CollectionFactory::class),
            $this->createMock(PreparedTextColumn::class),
            $this->createMock(PreparedHtmlColumn::class),
            $this->createMock(LegacyFilterTypes::class),
            [],
            $getters
        );
    }

    private function column(array $data): Column
    {
        /** @var Column $column */
        $column = $this->objects->getObject(Column::class);
        $column->setData($data + ['header' => 'Amount', 'filter' => false]);
        $context = $this->objects->getObject(Context::class, ['escaper' => $this->objects->getObject(Escaper::class)]);
        $renderer = $this->objects->getObject(Text::class, ['context' => $context]);
        $renderer->setColumn($column);
        $column->setRenderer($renderer);

        return $column;
    }

    private function grid(Column $column): Grid\Extended
    {
        $grid = $this->createMock(Grid\Extended::class);
        $grid->method('getColumns')->willReturn(['amount' => $column]);
        $grid->method('getFilterVisibility')->willReturn(false);

        return $grid;
    }
}
