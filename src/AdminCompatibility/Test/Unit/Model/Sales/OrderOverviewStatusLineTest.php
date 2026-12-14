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

class OrderOverviewStatusLineTest extends TestCase
{
    public function testTheLineSaysWhereTheOrderStands(): void
    {
        self::assertSame(
            ['compatibility/clock', 'Not paid yet', ['$480.00 due'], false],
            $this->line(Order::STATE_NEW, 0.0, 0.0, 480.0, 2, 2)
        );
        self::assertSame(
            ['records/truck', 'Paid', ['not shipped yet'], false],
            $this->line(Order::STATE_PROCESSING, 480.0, 0.0, 0.0, 2, 2)
        );
        self::assertSame(
            ['records/truck', 'Paid', ['1 item left to ship'], false],
            $this->line(Order::STATE_PROCESSING, 480.0, 0.0, 0.0, 2, 1)
        );
        self::assertSame(
            ['scope/rotate-ccw', 'Partly refunded', ['$80.00 refunded'], false],
            $this->line(Order::STATE_COMPLETE, 480.0, 80.0, 0.0, 2, 0)
        );
        self::assertSame(
            ['scope/rotate-ccw', 'Refunded in full', ['$480.00'], false],
            $this->line(Order::STATE_CLOSED, 480.0, 480.0, 0.0, 2, 0)
        );
    }

    public function testOnHoldOffersTheReleaseAndCanceledSaysWhatWasPaid(): void
    {
        self::assertSame(
            ['compatibility/pause', 'On hold', ['nothing can be invoiced or shipped until you release it'], true],
            $this->line(Order::STATE_HOLDED, 0.0, 0.0, 480.0, 2, 2)
        );
        self::assertSame(
            ['menu/ban', 'Canceled', ['nothing more can be invoiced or shipped'], false],
            $this->line(Order::STATE_CANCELED, 0.0, 0.0, 0.0, 2, 2)
        );
        self::assertSame(
            ['menu/ban', 'Canceled', ['$100.00 was paid'], false],
            $this->line(Order::STATE_CANCELED, 100.0, 0.0, 0.0, 2, 2)
        );
    }

    private function line(string $state, float $paid, float $refunded, float $due, int $shippable, int $toShip): array
    {
        $order = $this->createStub(Order::class);
        $order->method('getState')->willReturn($state);
        $order->method('getTotalPaid')->willReturn($paid);
        $order->method('getTotalRefunded')->willReturn($refunded);
        $order->method('getTotalDue')->willReturn($due);
        $order->method('formatPriceTxt')->willReturnCallback(static fn ($price): string => '$' . number_format((float) $price, 2));
        $overview = (new \ReflectionClass(OrderOverview::class))->newInstanceWithoutConstructor();
        $line = (fn (Order $order): array => $this->statusLine($order, $shippable, $toShip, []))->call($overview, $order);

        return [$line['icon'], $line['label'], $line['parts'], $line['release']];
    }
}
