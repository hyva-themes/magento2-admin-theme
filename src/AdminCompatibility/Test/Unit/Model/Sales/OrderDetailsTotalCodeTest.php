<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\OrderDetails;
use Magento\Framework\DataObject;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use PHPUnit\Framework\TestCase;

class OrderDetailsTotalCodeTest extends TestCase
{
    public function testCanceledOrderReportsItsCanceledTotalInsteadOfDue(): void
    {
        self::assertSame('canceled', $this->code('due', $this->order(485.0)));
    }

    public function testOpenOrderKeepsDue(): void
    {
        self::assertSame('due', $this->code('due', $this->order(0.0)));
        self::assertSame('paid', $this->code('paid', $this->order(485.0)));
    }

    public function testDocumentsKeepTheirCodes(): void
    {
        self::assertSame('due', $this->code('due', $this->createStub(Invoice::class)));
    }

    private function order(float $canceled): Order
    {
        return $this->createConfiguredStub(Order::class, [
            'getTotalCanceled' => $canceled,
            'getBaseTotalCanceled' => $canceled,
        ]);
    }

    private function code(string $code, mixed $source): string
    {
        $details = (new \ReflectionClass(OrderDetails::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(OrderDetails::class, 'totalCode');

        return $method->invoke($details, new DataObject(['code' => $code]), $source);
    }
}
