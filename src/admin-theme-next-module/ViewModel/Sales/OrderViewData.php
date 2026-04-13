<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes 2020-present. All rights reserved.
 * This product is licensed per Magento install
 * See https://hyva.io/license
 */
declare(strict_types=1);

namespace Hyva\AdminThemeNext\ViewModel\Sales;

use Magento\Framework\Registry;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Shipment;
use Magento\Sales\Model\Order\Payment\Transaction;
use Magento\Sales\Model\ResourceModel\Order\Payment\Transaction\CollectionFactory as TransactionCollectionFactory;

class OrderViewData implements ArgumentInterface
{
    public function __construct(
        private readonly Registry $registry,
        private readonly TransactionCollectionFactory $transactionCollectionFactory
    ) {
    }

    public function getOrder(): ?Order
    {
        $order = $this->registry->registry('current_order');
        if ($order instanceof Order) {
            return $order;
        }

        $order = $this->registry->registry('sales_order');
        return $order instanceof Order ? $order : null;
    }

    /**
     * @return Invoice[]
     */
    public function getInvoices(): array
    {
        $order = $this->getOrder();
        if (!$order) {
            return [];
        }

        $collection = $order->getInvoiceCollection();
        $collection->setOrder('created_at', 'desc');

        return $collection->getItems();
    }

    /**
     * @return Creditmemo[]
     */
    public function getCreditmemos(): array
    {
        $order = $this->getOrder();
        if (!$order) {
            return [];
        }

        $collection = $order->getCreditmemosCollection();
        $collection->setOrder('created_at', 'desc');

        return $collection->getItems();
    }

    /**
     * @return Shipment[]
     */
    public function getShipments(): array
    {
        $order = $this->getOrder();
        if (!$order) {
            return [];
        }

        $collection = $order->getShipmentsCollection();
        $collection->setOrder('created_at', 'desc');

        return $collection->getItems();
    }

    /**
     * @return Transaction[]
     */
    public function getTransactions(): array
    {
        $order = $this->getOrder();
        if (!$order) {
            return [];
        }

        $collection = $this->transactionCollectionFactory->create();
        $collection->addOrderIdFilter((int)$order->getId());
        $collection->setOrder('created_at', 'desc');

        return $collection->getItems();
    }
}
