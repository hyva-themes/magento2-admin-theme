<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales\RowGuard;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Item\CollectionFactory as ItemCollectionFactory;

/**
 * The orders of an orders grid page, with their items, for row guards that ask the order model what Magento's order
 * page asks it (canCancel(), isCanceled()…). The grid row lacks the state and the items those answers need, so the
 * page's orders are read in one orders query and one items query, not one order per row.
 */
class PageOrders
{
    /** @var array<int, Order|null> */
    private array $orders = [];

    /**
     * @param OrderCollectionFactory $orderCollections
     * @param ItemCollectionFactory $itemCollections
     */
    public function __construct(
        private readonly OrderCollectionFactory $orderCollections,
        private readonly ItemCollectionFactory $itemCollections
    ) {
    }

    /**
     * The row's order, reading this page's orders the first time one of them is asked for.
     *
     * @param array $row The row as the grid prints it (massaction_id is the order ID).
     * @param list<array> $rows Every row on the page.
     * @return Order|null Null when the row has no valid order ID or the order does not exist.
     */
    public function forRow(array $row, array $rows): ?Order
    {
        $id = $this->id($row);
        if ($id === null) {
            return null;
        }
        if (!array_key_exists($id, $this->orders)) {
            $ids = [$id => $id];
            foreach ($rows as $other) {
                $otherId = is_array($other) ? $this->id($other) : null;
                if ($otherId !== null && !array_key_exists($otherId, $this->orders)) {
                    $ids[$otherId] = $otherId;
                }
            }
            $this->load(array_values($ids));
        }

        return $this->orders[$id];
    }

    /**
     * Read the orders and their items, and give each order its items as Magento's getItems() keeps them.
     *
     * @param int[] $ids
     * @return void
     */
    private function load(array $ids): void
    {
        foreach ($ids as $id) {
            $this->orders[$id] = null;
        }
        $orders = $this->orderCollections->create()->addFieldToFilter('entity_id', ['in' => $ids]);
        // One query; the collection links child items to their parents, which getQtyToInvoice() reads.
        $items = $this->itemCollections->create()->addFieldToFilter('order_id', ['in' => $ids]);
        $byOrder = [];
        foreach ($items as $item) {
            $byOrder[(int) $item->getOrderId()][] = $item;
        }
        foreach ($orders as $order) {
            $id = (int) $order->getId();
            foreach ($byOrder[$id] ?? [] as $item) {
                $item->setOrder($order);
            }
            if (isset($byOrder[$id])) {
                $order->setData(OrderInterface::ITEMS, $byOrder[$id]);
            }
            $this->orders[$id] = $order;
        }
    }

    /**
     * The order ID of a grid row, or null when it is not a positive integer.
     *
     * @param array $row
     * @return int|null
     */
    private function id(array $row): ?int
    {
        $id = $row['massaction_id'] ?? null;

        return is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0 ? (int) $id : null;
    }
}
