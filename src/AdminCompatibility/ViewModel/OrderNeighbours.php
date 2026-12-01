<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The orders placed just before and after one order, so its page can step through orders without the grid.
 */
class OrderNeighbours implements ArgumentInterface
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly UrlInterface $url,
        private readonly AdminStoreScope $scope
    ) {
    }

    /**
     * @return array{previous: ?string, next: ?string}
     */
    public function get(int $orderId): array
    {
        $stores = $this->scope->storeIds();
        if ($orderId <= 0 || $stores === []) {
            return ['previous' => null, 'next' => null];
        }
        $connection = $this->resource->getConnection('sales');
        $table = $this->resource->getTableName('sales_order', 'sales');
        $find = function (string $operator, string $direction) use ($connection, $table, $orderId, $stores): ?string {
            $select = $connection->select()
                ->from($table, ['entity_id'])
                ->where("entity_id {$operator} ?", $orderId)
                ->order("entity_id {$direction}")
                ->limit(1);
            if ($stores !== null) {
                $select->where('store_id IN (?)', $stores);
            }
            $id = $connection->fetchOne($select);

            return $id ? $this->url->getUrl('sales/order/view', ['order_id' => (int) $id]) : null;
        };

        return ['previous' => $find('<', 'DESC'), 'next' => $find('>', 'ASC')];
    }
}
