<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use ArrayIterator;
use Hyva\AdminCompatibility\Model\Product\LinkedProductDetails;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Adapter\AdapterInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class LinkedProductDetailsTest extends TestCase
{
    public function testRowsWithoutProductIdsAreReturnedUnchangedWithoutAQuery(): void
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects($this->never())->method('create');
        $details = new LinkedProductDetails($factory, $this->createMock(UrlInterface::class));

        $rows = [['id' => 'abc'], ['name' => 'No id'], 'not a row', ['id' => '0']];

        $this->assertSame($rows, $details->apply($rows));
    }

    public function testAddsUrlStatusStockAndPriceWithoutReplacingRowValues(): void
    {
        $products = [
            new DataObject(['id' => 5, 'status' => '1', 'hyva_in_stock' => '0', 'price' => '30.0000']),
            new DataObject(['id' => 7, 'status' => '2', 'hyva_in_stock' => null, 'price' => null]),
        ];
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('isTableExists')->willReturn(true);
        $collection = $this->createMock(Collection::class);
        $collection->method('setStoreId')->willReturnSelf();
        $collection->method('addIdFilter')->with([5, 7, 9])->willReturnSelf();
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('getConnection')->willReturn($connection);
        $collection->method('getTable')->willReturnArgument(0);
        $collection->expects($this->once())->method('joinField')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new ArrayIterator($products));
        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $urls = $this->createMock(UrlInterface::class);
        $urls->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => 'https://admin.test/' . $route . '/id/' . $params['id']
        );

        $rows = (new LinkedProductDetails($factory, $urls))->apply([
            ['id' => '5', 'position' => '1', 'url' => 'kept'],
            ['id' => '7', 'position' => '2'],
            ['id' => '9', 'position' => '3'],
        ]);

        $this->assertSame(['id' => '5', 'position' => '1', 'url' => 'kept', 'enabled' => true, 'inStock' => false,
            'priceValue' => 30.0], $rows[0]);
        $this->assertSame(['id' => '7', 'position' => '2', 'url' => 'https://admin.test/catalog/product/edit/id/7',
            'enabled' => false, 'inStock' => null, 'priceValue' => null], $rows[1]);
        $this->assertSame(['id' => '9', 'position' => '3'], $rows[2]);
    }
}
