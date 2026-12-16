<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\Column\PreparedHtmlColumn;
use Hyva\AdminCompatibility\Model\Grid\Column\PreparedTextColumn;
use Hyva\AdminCompatibility\Model\Grid\LegacyColumns;
use Hyva\AdminCompatibility\Model\Grid\LegacyFilterTypes;
use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Filter;
use Magento\Backend\Block\Widget\Grid\Column\Renderer;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory as CountryCollectionFactory;
use Magento\Store\Model\System\Store as SystemStore;
use PHPUnit\Framework\TestCase;

class LegacyColumnsTest extends TestCase
{
    public function testStockColumnsTranslateWithoutDeprecations(): void
    {
        $grid = $this->grid([
            'name' => $this->column(Renderer\Text::class, null, ['index' => 'name', 'header' => 'Name']),
            'email' => $this->column(Renderer\Text::class, Filter\Text::class, ['index' => 'email', 'header' => 'Email']),
        ]);

        $legacyColumns = $this->legacyColumns();
        $source = dirname((new \ReflectionClass(LegacyColumns::class))->getFileName(), 4);

        // PHPUnit only records deprecations, but developer mode turns them into exceptions (PHP 8.5 deprecates null
        // array offsets). Magento's own deprecations are not ours to fail on.
        set_error_handler(static function (int $errno, string $message, string $file, int $line) use ($source): bool {
            if (!str_starts_with($file, $source . DIRECTORY_SEPARATOR)) {
                return false;
            }
            throw new \ErrorException($message, 0, $errno, $file, $line);
        }, E_DEPRECATED | E_USER_DEPRECATED);
        try {
            $result = $legacyColumns->translate($grid);
        } finally {
            restore_error_handler();
        }

        self::assertNotNull($result);
        self::assertSame('text', $result['columns']['name']['cell']);
        self::assertNull($result['columns']['name']['rendererAdapter']);
        self::assertSame('text', $result['columns']['email']['cell']);
        self::assertSame('text', $result['filters']['email']['type']);
    }

    private function legacyColumns(): LegacyColumns
    {
        // PHP 8.6 deprecates the return statement in Magento's store constructor at compile time.
        set_error_handler(static fn (int $level, string $message): bool =>
            $message === 'Returning a value from a constructor is deprecated', E_DEPRECATED);
        try {
            class_exists(SystemStore::class);
        } finally {
            restore_error_handler();
        }

        return new LegacyColumns(
            $this->createStub(SystemStore::class),
            $this->createStub(CountryCollectionFactory::class),
            $this->createStub(PreparedTextColumn::class),
            $this->createStub(PreparedHtmlColumn::class),
            new LegacyFilterTypes()
        );
    }

    private function grid(array $columns): Grid
    {
        $columnSet = $this->createStub(Grid\ColumnSet::class);
        $columnSet->method('isFilterVisible')->willReturn(true);
        $grid = $this->createStub(Grid::class);
        $grid->method('getColumns')->willReturn($columns);
        $grid->method('getColumnSet')->willReturn($columnSet);

        return $grid;
    }

    private function column(string $renderer, ?string $filter, array $data): Column
    {
        $column = (new \ReflectionClass(Column::class))->newInstanceWithoutConstructor();
        $column->setData($data + ['filter' => $filter ?? false]);
        (new \ReflectionProperty(Column::class, '_renderer'))
            ->setValue($column, (new \ReflectionClass($renderer))->newInstanceWithoutConstructor());
        if ($filter !== null) {
            (new \ReflectionProperty(Column::class, '_filter'))
                ->setValue($column, (new \ReflectionClass($filter))->newInstanceWithoutConstructor());
        }

        return $column;
    }
}
