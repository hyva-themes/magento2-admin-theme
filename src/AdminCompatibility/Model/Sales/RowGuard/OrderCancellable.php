<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales\RowGuard;

use Hyva\AdminCompatibility\Model\Grid\RowMenu\RowGuardInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory;

/**
 * An order row whose status belongs to a state Magento can still cancel (new, pending payment, processing). Orders on
 * hold, in payment review, complete, closed or cancelled are refused by Magento's cancel, so they are not offered it.
 * A processing order that is fully invoiced is still offered: Magento's own message then says it cannot be cancelled.
 */
class OrderCancellable implements RowGuardInterface
{
    private const STATES = [Order::STATE_NEW, Order::STATE_PENDING_PAYMENT, Order::STATE_PROCESSING];

    /** @var array<string, list<string>>|null status => its states */
    private ?array $states = null;

    /**
     * @param CollectionFactory $statuses
     */
    public function __construct(private readonly CollectionFactory $statuses)
    {
    }

    /**
     * Allow cancelling an order whose status belongs to the new, pending payment or processing state.
     *
     * @param array $row
     * @param array $rows
     * @return bool
     */
    public function allows(array $row, array $rows): bool
    {
        $status = $row['status'] ?? null;
        $status = is_array($status) ? ($status['value'] ?? null) : $status;
        if (!is_scalar($status) || (string) $status === '') {
            return false;
        }

        return (bool) array_intersect($this->states()[(string) $status] ?? [], self::STATES);
    }

    /**
     * Map each order status to the states it is assigned to, loaded once.
     *
     * @return array
     */
    private function states(): array
    {
        if ($this->states === null) {
            $this->states = [];
            foreach ($this->statuses->create()->joinStates() as $status) {
                $this->states[(string) $status->getStatus()][] = (string) $status->getState();
            }
        }

        return $this->states;
    }
}
