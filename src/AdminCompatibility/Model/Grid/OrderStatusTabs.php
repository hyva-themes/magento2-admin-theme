<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Magento\Framework\App\Cache\Type\Block;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Psr\Log\LoggerInterface;

/**
 * Quick status views above the Orders list: every configured order status, with the number of orders in each.
 */
class OrderStatusTabs implements ArgumentInterface
{
    private const CACHE_ID = 'HYVA_ADMIN_ORDER_STATUS_COUNTS';
    private const CACHE_LIFETIME = 30;
    private const PREFERRED = ['processing', 'pending', 'pending_payment', 'payment_review', 'holded', 'complete', 'canceled', 'closed'];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly OrderConfig $orderConfig,
        private readonly LoggerInterface $logger,
        private readonly Block $cache,
        private readonly Json $json,
        private readonly AdminStoreScope $scope
    ) {
    }

    /**
     * @return array{total: int, statuses: list<array{status: string, label: string, count: int}>}|null
     */
    public function getTabs(): ?array
    {
        try {
            if ($this->scope->storeIds() !== null) {
                return null;
            }
            $counts = $this->getCounts();
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot count orders by status.', ['exception' => $error]);
            return null;
        }
        $labels = array_map('strval', $this->orderConfig->getStatuses());
        $order = array_flip(self::PREFERRED);
        // Configured statuses appear even before any order uses them; unknown ones in the grid still get a tab.
        $statuses = array_values(array_filter(
            array_unique(array_map('strval', [...array_keys($labels), ...array_keys($counts)])),
            static fn (string $status): bool => $status !== ''
        ));
        usort($statuses, static fn (string $a, string $b): int =>
            [$order[$a] ?? PHP_INT_MAX, -($counts[$a] ?? 0), $labels[$a] ?? $a]
            <=> [$order[$b] ?? PHP_INT_MAX, -($counts[$b] ?? 0), $labels[$b] ?? $b]);

        return [
            'total' => array_sum($counts),
            'statuses' => array_map(static fn (string $status): array => [
                'status' => $status,
                'label' => $labels[$status] ?? $status,
                'count' => $counts[$status] ?? 0,
            ], $statuses),
        ];
    }

    private function getCounts(): array
    {
        try {
            $cached = $this->cache->load(self::CACHE_ID);
            if ($cached !== false) {
                $counts = $this->json->unserialize($cached);
                if (is_array($counts)) {
                    return array_map('intval', $counts);
                }
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot read cached order status counts.', ['exception' => $error]);
        }

        $connection = $this->resource->getConnection('sales');
        $counts = array_map('intval', $connection->fetchPairs($connection->select()
            ->from($this->resource->getTableName('sales_order_grid', 'sales'), ['status', 'COUNT(*)'])
            ->group('status')));

        try {
            $this->cache->save($this->json->serialize($counts), self::CACHE_ID, [], self::CACHE_LIFETIME);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot cache order status counts.', ['exception' => $error]);
        }

        return $counts;
    }
}
