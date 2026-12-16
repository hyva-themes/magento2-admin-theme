<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\View;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Magento\Framework\App\Cache\Type\Block;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;

/**
 * Counts Orders views straight from sales_order_grid, with the same filters the view applies to the list, so a tab,
 * its summary tile and the list itself agree. Only plain filters are counted (select filters as equal, text filters
 * as contains); a view with a search or a range filter has no count. Follows the administrator's store
 * restrictions and caches each answer for half a minute.
 */
class OrderViewCounts implements ViewCountProviderInterface
{
    private const CACHE_ID = 'HYVA_ADMIN_ORDER_VIEW_TOTALS_';
    private const CACHE_LIFETIME = 30;
    private const EQUAL = ['status', 'store_id', 'customer_group', 'payment_method'];
    private const CONTAINS = [
        'increment_id', 'billing_name', 'shipping_name', 'shipping_information', 'customer_email', 'customer_name',
        'billing_address', 'shipping_address',
    ];

    private array $totals = [];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly AdminStoreScope $scope,
        private readonly Block $cache,
        private readonly Json $json,
        private readonly LoggerInterface $logger
    ) {
    }

    public function count(string $namespace, array $snapshot, ?int $storeId = null): ?int
    {
        // The All tab needs only a count. Filtered tabs share their query with the summary tiles.
        return $this->aggregate($snapshot, $storeId, empty($snapshot['filters']))['count'] ?? null;
    }

    /**
     * @return array{count: int, oldest: ?string, amount: float, locations: int}|null
     */
    public function totals(array $snapshot, ?int $storeId = null): ?array
    {
        return $this->aggregate($snapshot, $storeId, false);
    }

    private function aggregate(array $snapshot, ?int $storeId, bool $countOnly): ?array
    {
        if (isset($snapshot['search']) || !$this->supports($snapshot['filters'] ?? [])) {
            return null;
        }
        try {
            $stores = $this->scope->storeIds();
            if ($stores === []) {
                return null;
            }
            $filters = $snapshot['filters'] ?? [];
            $chosen = $filters['store_id'] ?? null;
            if ($chosen === null && $storeId !== null && $storeId > 0) {
                $chosen = (string) $storeId;
            }
            unset($filters['store_id']);
            if ($chosen !== null) {
                if ($stores !== null && !in_array((int) $chosen, $stores, true)) {
                    return ['count' => 0, 'oldest' => null, 'amount' => 0.0, 'locations' => 0];
                }
                $stores = [(int) $chosen];
            }
            if ($stores !== null) {
                sort($stores);
            }
            ksort($filters);
            $key = hash('sha256', $this->json->serialize([$filters, $stores, $countOnly]));

            return $this->totals[$key] ??= $this->load($key, $filters, $stores, $countOnly);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot count an Orders view.', ['exception' => $error]);
            return null;
        }
    }

    private function supports(array $filters): bool
    {
        foreach ($filters as $key => $value) {
            if (!is_string($value) || !in_array($key, [...self::EQUAL, ...self::CONTAINS], true)) {
                return false;
            }
        }
        return true;
    }

    private function load(string $key, array $filters, ?array $stores, bool $countOnly): array
    {
        $cached = $this->cache->load(self::CACHE_ID . $key);
        $totals = $cached === false ? null : $this->json->unserialize($cached);
        if (is_array($totals) && isset($totals['count'])) {
            return $totals;
        }

        $db = $this->resource->getConnection('sales');
        $table = $this->resource->getTableName('sales_order_grid', 'sales');
        $columns = ['count' => 'COUNT(*)'];
        if (!$countOnly) {
            $columns['oldest'] = 'MIN(created_at)';
            $columns['amount'] = 'COALESCE(SUM(base_grand_total), 0)';
            if ($db->tableColumnExists($table, 'pickup_location_code')) {
                $columns['locations'] = 'COUNT(DISTINCT pickup_location_code)';
            }
        }
        $select = $db->select()->from($table, $columns);
        foreach ($filters as $field => $value) {
            if (in_array($field, self::EQUAL, true)) {
                $select->where($db->quoteIdentifier($field) . ' = ?', $value);
            } else {
                $select->where($db->quoteIdentifier($field) . ' LIKE ?', '%' . strtr($value, ['\\' => '\\\\', '%' => '\%', '_' => '\_']) . '%');
            }
        }
        if ($stores !== null) {
            $select->where('store_id IN (?)', $stores ?: [0]);
        }
        $row = $db->fetchRow($select) ?: [];
        $totals = [
            'count' => (int) ($row['count'] ?? 0),
            'oldest' => isset($row['oldest']) ? (string) $row['oldest'] : null,
            'amount' => (float) ($row['amount'] ?? 0),
            'locations' => (int) ($row['locations'] ?? 0),
        ];
        try {
            $this->cache->save($this->json->serialize($totals), self::CACHE_ID . $key, [], self::CACHE_LIFETIME);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot cache an Orders view count.', ['exception' => $error]);
        }

        return $totals;
    }
}
