<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales\RowGuard;

use Hyva\AdminCompatibility\Model\Grid\RowMenu\RowGuardInterface;
use Magento\Framework\App\ResourceConnection;

/**
 * An order row (its id is the row's massaction_id) that has at least one shipment, so there is a packing slip to
 * print. The page's orders are looked up in one query.
 */
class OrderHasShipment implements RowGuardInterface
{
    /** @var array<string, true> */
    private array $shipped = [];

    /** @var array<string, true> */
    private array $checked = [];

    /**
     * Takes the database connection the shipments are read from.
     *
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * True for an order row that has at least one shipment.
     *
     * @param array $row The row as the grid prints it (column values, massaction_id).
     * @param list<array> $rows Every row on the page.
     * @return bool
     */
    public function allows(array $row, array $rows): bool
    {
        $id = $row['massaction_id'] ?? null;
        if (!is_scalar($id) || !ctype_digit((string) $id)) {
            return false;
        }
        if (!isset($this->checked[(string) $id])) {
            $this->load($rows, (string) $id);
        }

        return isset($this->shipped[(string) $id]);
    }

    /**
     * Looks up which of the page's orders, and this one, have a shipment, in one query.
     *
     * @param list<array> $rows
     * @param string $id
     * @return void
     */
    private function load(array $rows, string $id): void
    {
        $ids = [$id => (int) $id];
        foreach ($rows as $other) {
            $value = $other['massaction_id'] ?? null;
            if (is_scalar($value) && ctype_digit((string) $value)) {
                $ids[(string) $value] = (int) $value;
            }
        }
        $connection = $this->resource->getConnection('sales');
        $select = $connection->select()->distinct()
            ->from($this->resource->getTableName('sales_shipment', 'sales'), ['order_id'])
            ->where('order_id IN (?)', array_values($ids));
        foreach ($connection->fetchCol($select) as $orderId) {
            $this->shipped[(string) $orderId] = true;
        }
        $this->checked += array_fill_keys(array_map('strval', array_keys($ids)), true);
    }
}
