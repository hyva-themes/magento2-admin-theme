<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\OrderDocumentLinks;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Payment\Transaction\Collection;
use Magento\Sales\Model\ResourceModel\Order\Payment\Transaction\CollectionFactory;
use PHPUnit\Framework\TestCase;

class OrderDocumentLinksTest extends TestCase
{
    public function testOneRecordLinksToItsPageSeveralOrForbiddenDoNot(): void
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => $resource !== 'Magento_Sales::sales_creditmemo'
        );
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => $route . '?' . http_build_query($params)
        );
        $transactions = $this->createStub(Collection::class);
        $transactions->method('addOrderIdFilter')->willReturnSelf();
        $transactions->method('getSize')->willReturn(1);
        $transactions->method('getIterator')->willReturn(new \ArrayIterator([new DataObject(['id' => 12])]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($transactions);
        $order = $this->createStub(Order::class);
        $order->method('getId')->willReturn(9);
        $order->method('getInvoiceCollection')->willReturn([new DataObject(['id' => 4])]);
        $order->method('getShipmentsCollection')->willReturn(
            [new DataObject(['id' => 5]), new DataObject(['id' => 6])]
        );
        $order->method('getCreditmemosCollection')->willReturn([new DataObject(['id' => 7])]);

        $links = new OrderDocumentLinks($authorization, $urls, $factory);

        self::assertSame(
            ['order_invoices' => 1, 'order_shipments' => 2, 'order_creditmemos' => 0, 'order_transactions' => 1],
            $links->counts($order)
        );
        self::assertSame([
            'order_invoices' => 'sales/order_invoice/view?invoice_id=4',
            'order_transactions' => 'sales/transactions/view?txn_id=12',
        ], $links->links($order));
    }
}
