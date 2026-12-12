<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales\RowGuard;

use Hyva\AdminCompatibility\Model\Sales\RowGuard\PageOrders;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Collection as OrderCollection;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Item\Collection as ItemCollection;
use Magento\Sales\Model\ResourceModel\Order\Item\CollectionFactory as ItemCollectionFactory;
use PHPUnit\Framework\TestCase;

class PageOrdersTest extends TestCase
{
    public function testThePagesOrdersAndItemsAreReadOnceAndLinked(): void
    {
        $first = $this->createMock(Order::class);
        $first->method('getId')->willReturn(7);
        $second = $this->createMock(Order::class);
        $second->method('getId')->willReturn(8);
        $item = $this->createMock(Order\Item::class);
        $item->method('getOrderId')->willReturn('7');
        $item->expects(self::once())->method('setOrder')->with($first);
        $first->expects(self::once())->method('setData')->with(OrderInterface::ITEMS, [$item]);
        $second->expects(self::never())->method('setData');

        $orders = $this->createMock(OrderCollection::class);
        $orders->expects(self::once())->method('addFieldToFilter')->with('entity_id', ['in' => [7, 8, 9]])
            ->willReturnSelf();
        $orders->method('getIterator')->willReturn(new \ArrayIterator([$first, $second]));
        $orderFactory = $this->createMock(OrderCollectionFactory::class);
        $orderFactory->expects(self::once())->method('create')->willReturn($orders);
        $items = $this->createMock(ItemCollection::class);
        $items->expects(self::once())->method('addFieldToFilter')->with('order_id', ['in' => [7, 8, 9]])
            ->willReturnSelf();
        $items->method('getIterator')->willReturn(new \ArrayIterator([$item]));
        $itemFactory = $this->createMock(ItemCollectionFactory::class);
        $itemFactory->expects(self::once())->method('create')->willReturn($items);

        $pageOrders = new PageOrders($orderFactory, $itemFactory);
        $rows = [['massaction_id' => '7'], ['massaction_id' => 8], ['massaction_id' => '9'], ['massaction_id' => 'x']];

        self::assertSame($first, $pageOrders->forRow($rows[0], $rows));
        self::assertSame($second, $pageOrders->forRow($rows[1], $rows));
        self::assertNull($pageOrders->forRow($rows[2], $rows), 'An order that no longer exists');
        self::assertNull($pageOrders->forRow($rows[3], $rows), 'Not an order ID');
        self::assertNull($pageOrders->forRow([], $rows));
    }
}
