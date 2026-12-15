<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Sales\Controller\Adminhtml\Transactions;
use Magento\Sales\Controller\Adminhtml\Transactions\Fetch;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Payment\Transaction\CollectionFactory as TransactionCollectionFactory;

/**
 * What the order's document tabs list (invoices, shipments, credit memos and transactions the admin may see), and,
 * for a tab with exactly one, that record's page: the tab then goes straight there instead of opening a list.
 */
class OrderDocumentLinks
{
    /** Tab ID => [ACL to list them, order collection getter, view route, ID parameter, ACL to open one]. */
    private const DOCUMENTS = [
        'order_invoices' => ['Magento_Sales::sales_invoice', 'getInvoiceCollection', 'sales/order_invoice/view',
            'invoice_id', 'Magento_Sales::sales_invoice'],
        'order_shipments' => ['Magento_Sales::shipment', 'getShipmentsCollection', 'adminhtml/order_shipment/view',
            'shipment_id', 'Magento_Sales::shipment'],
        'order_creditmemos' => ['Magento_Sales::sales_creditmemo', 'getCreditmemosCollection',
            'sales/order_creditmemo/view', 'creditmemo_id', 'Magento_Sales::sales_creditmemo'],
    ];

    /** @var array<int, array{counts: array<string, int>, links: array<string, string>}> */
    private array $read = [];

    /**
     * Order document tab counts and links, limited to what the admin user may see.
     *
     * @param AuthorizationInterface $authorization
     * @param UrlInterface $urls
     * @param TransactionCollectionFactory $transactions
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls,
        private readonly TransactionCollectionFactory $transactions
    ) {
    }

    /**
     * How many records each document tab lists for the order.
     *
     * @param Order $order
     * @return array<string, int> By tab ID: order_invoices, order_shipments, order_creditmemos, order_transactions.
     */
    public function counts(Order $order): array
    {
        return $this->read($order)['counts'];
    }

    /**
     * The record page each tab goes straight to, for tabs with exactly one record the admin may open.
     *
     * @param Order $order
     * @return array<string, string> By tab ID, for each tab with exactly one record the admin may open: its page.
     */
    public function links(Order $order): array
    {
        return $this->read($order)['links'];
    }

    /**
     * Counts and single-record links of the order's document tabs, read once per order.
     *
     * @param Order $order
     * @return array{counts: array<string, int>, links: array<string, string>}
     */
    private function read(Order $order): array
    {
        $key = (int) $order->getId();
        if (isset($this->read[$key])) {
            return $this->read[$key];
        }
        $counts = [];
        $links = [];
        foreach (self::DOCUMENTS as $tab => [$resource, $collection, $route, $parameter, $open]) {
            $records = $this->authorization->isAllowed($resource) ? $order->{$collection}() : [];
            $counts[$tab] = count($records);
            if ($counts[$tab] === 1 && $this->authorization->isAllowed($open)) {
                foreach ($records as $record) {
                    $links[$tab] = $this->urls->getUrl($route, [$parameter => (int) $record->getId()]);
                }
            }
        }
        $counts['order_transactions'] = 0;
        if ($this->authorization->isAllowed(Fetch::ADMIN_RESOURCE)) {
            $transactions = $this->transactions->create()->addOrderIdFilter($key);
            $counts['order_transactions'] = (int) $transactions->getSize();
            if ($counts['order_transactions'] === 1 && $this->authorization->isAllowed(Transactions::ADMIN_RESOURCE)) {
                foreach ($transactions as $transaction) {
                    $links['order_transactions'] = $this->urls->getUrl(
                        'sales/transactions/view',
                        ['txn_id' => (int) $transaction->getId()]
                    );
                }
            }
        }

        return $this->read[$key] = ['counts' => $counts, 'links' => $links];
    }
}
