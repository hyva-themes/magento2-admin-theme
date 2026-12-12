<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\OrderOverview;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;

class OrderOverviewPaymentTest extends TestCase
{
    public function testACanceledOrderWithNothingPaidLeavesThePaymentPillOutOfTheHeader(): void
    {
        $status = $this->payment(Order::STATE_CANCELED, 0.0, 0.0, 480.0);

        self::assertSame('Not paid', $status['label']);
        self::assertFalse($status['header']);
    }

    public function testOtherOrdersKeepThePaymentPillInTheHeader(): void
    {
        self::assertTrue($this->payment(Order::STATE_NEW, 0.0, 0.0, 480.0)['header']);
        self::assertTrue($this->payment(Order::STATE_CANCELED, 100.0, 0.0, 380.0)['header']);
        self::assertSame('Partially paid', $this->payment(Order::STATE_CANCELED, 100.0, 0.0, 380.0)['label']);
    }

    private function payment(string $state, float $paid, float $refunded, float $due): array
    {
        $order = $this->createStub(Order::class);
        $order->method('getState')->willReturn($state);
        $order->method('getTotalPaid')->willReturn($paid);
        $order->method('getTotalRefunded')->willReturn($refunded);
        $order->method('getTotalDue')->willReturn($due);
        $overview = (new \ReflectionClass(OrderOverview::class))->newInstanceWithoutConstructor();

        return (fn (Order $order): array => $this->payment($order))->call($overview, $order);
    }
}
