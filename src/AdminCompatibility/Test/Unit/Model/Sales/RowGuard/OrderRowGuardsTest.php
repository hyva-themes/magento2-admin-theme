<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales\RowGuard;

use Hyva\AdminCompatibility\Model\Sales\RowGuard\OrderCancellable;
use Hyva\AdminCompatibility\Model\Sales\RowGuard\OrderNotCanceled;
use Hyva\AdminCompatibility\Model\Sales\RowGuard\PageOrders;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;

class OrderRowGuardsTest extends TestCase
{
    public function testCancelFollowsTheOrdersCanCancel(): void
    {
        $rows = [['massaction_id' => '1'], ['massaction_id' => '2'], ['massaction_id' => '3']];
        $guard = new OrderCancellable($this->pageOrders([
            1 => $this->order(['canCancel' => true]),
            // A processing order with nothing left to invoice: Magento's canCancel() says no.
            2 => $this->order(['canCancel' => false]),
        ]));

        self::assertTrue($guard->allows($rows[0], $rows));
        self::assertFalse($guard->allows($rows[1], $rows));
        self::assertFalse($guard->allows($rows[2], $rows), 'No order, no Cancel');
    }

    public function testEmailIsLeftOutForCancelledOrders(): void
    {
        $rows = [['massaction_id' => '1'], ['massaction_id' => '2'], ['massaction_id' => '3']];
        $guard = new OrderNotCanceled($this->pageOrders([
            1 => $this->order(['isCanceled' => false]),
            2 => $this->order(['isCanceled' => true]),
        ]));

        self::assertTrue($guard->allows($rows[0], $rows));
        self::assertFalse($guard->allows($rows[1], $rows));
        self::assertFalse($guard->allows($rows[2], $rows), 'No order, no email');
    }

    /**
     * @param array<int, Order> $orders
     */
    private function pageOrders(array $orders): PageOrders
    {
        $pageOrders = $this->createStub(PageOrders::class);
        $pageOrders->method('forRow')->willReturnCallback(
            static fn (array $row): ?Order => $orders[(int) ($row['massaction_id'] ?? 0)] ?? null
        );

        return $pageOrders;
    }

    /**
     * @param array<string, bool> $answers
     */
    private function order(array $answers): Order
    {
        $order = $this->createStub(Order::class);
        foreach ($answers as $method => $answer) {
            $order->method($method)->willReturn($answer);
        }

        return $order;
    }
}
