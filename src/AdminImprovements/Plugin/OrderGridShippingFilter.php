<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Plugin;

use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Grid\Collection;
use Magento\Ui\Component\Filters;

/**
 * The Orders listing XML declares the Shipping filter for every admin; outside Hyvä Admin it is hidden and ignored.
 */
class OrderGridShippingFilter
{
    public const FIELD = 'hyva_to_ship';
    private const LISTING = 'sales_order_grid';

    public function __construct(private readonly CurrentTheme $currentTheme)
    {
    }

    public function afterGetChildComponents(Filters $filters, array $children): array
    {
        if (isset($children[self::FIELD]) && $filters->getContext()->getNamespace() === self::LISTING
            && !$this->currentTheme->isEnabled()
        ) {
            unset($children[self::FIELD]);
        }

        return $children;
    }

    public function aroundAddFieldToFilter(
        Collection $collection,
        callable $proceed,
        mixed $field,
        mixed $condition = null
    ): Collection {
        if ($field !== self::FIELD) {
            return $proceed($field, $condition);
        }
        if (!is_array($condition) || !in_array($condition['eq'] ?? null, ['1', 1], true)
            || !$this->currentTheme->isEnabled()
        ) {
            return $collection;
        }

        $items = $collection->getTable('sales_order_item');
        $connection = $collection->getConnection();
        $unshipped = $connection->select()
            ->from(['sales_order' => $collection->getTable('sales_order')], [new \Zend_Db_Expr('1')])
            ->joinInner(['item' => $items], 'item.order_id = sales_order.entity_id', [])
            ->joinLeft(['parent' => $items], 'parent.item_id = item.parent_item_id', [])
            ->where('sales_order.entity_id = main_table.entity_id')
            ->where('sales_order.state = ?', Order::STATE_PROCESSING)
            ->where('COALESCE(sales_order.is_virtual, 0) = 0')
            ->where('COALESCE(item.is_virtual, 0) = 0 AND COALESCE(item.locked_do_ship, 0) = 0')
            ->where('item.qty_ordered > COALESCE(item.qty_shipped, 0) + COALESCE(item.qty_refunded, 0) + COALESCE(item.qty_canceled, 0)')
            ->where("(parent.item_id IS NULL AND " . $this->shipsTogether('item') . ")
                OR (parent.product_type = 'bundle' AND NOT (" . $this->shipsTogether('parent') . '))');

        $collection->getSelect()->where('EXISTS (' . $unshipped . ')');

        return $collection;
    }

    private function shipsTogether(string $alias): string
    {
        return "COALESCE(CASE WHEN JSON_VALID($alias.product_options)
            THEN JSON_UNQUOTE(JSON_EXTRACT($alias.product_options, '$.shipment_type')) END, '0') <> '1'";
    }
}
