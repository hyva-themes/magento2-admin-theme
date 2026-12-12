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
 * An order row Magento's order page offers Cancel for: the order model's canCancel() (not on hold, not in payment
 * review, not cancelled, complete or closed, and something left to invoice). The ACL (Magento_Sales::cancel) is the
 * bulk action's own. The page's orders are read once (PageOrders).
 */
class OrderCancellable implements RowGuardInterface
{
    /**
     * @param PageOrders $orders
     */
    public function __construct(private readonly PageOrders $orders)
    {
    }

    /**
     * Allow Cancel when the row's order can be cancelled.
     *
     * @param array $row
     * @param array $rows
     * @return bool
     */
    public function allows(array $row, array $rows): bool
    {
        return (bool) $this->orders->forRow($row, $rows)?->canCancel();
    }
}
