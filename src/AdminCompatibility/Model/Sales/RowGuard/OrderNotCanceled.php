<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales\RowGuard;

use Hyva\AdminCompatibility\Model\Grid\RowMenu\RowGuardInterface;

/**
 * An order row that is not cancelled, as Magento's order page requires for its Send Email button. The page's orders
 * are read once (PageOrders): the grid row has the status, not the state.
 */
class OrderNotCanceled implements RowGuardInterface
{
    /**
     * @param PageOrders $orders
     */
    public function __construct(private readonly PageOrders $orders)
    {
    }

    /**
     * Allow the item when the row's order exists and is not cancelled.
     *
     * @param array $row
     * @param array $rows
     * @return bool
     */
    public function allows(array $row, array $rows): bool
    {
        $order = $this->orders->forRow($row, $rows);

        return $order !== null && !$order->isCanceled();
    }
}
