<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Psr\Log\LoggerInterface;

/**
 * Quick status views above the Orders list, with the number of orders in each status.
 */
class OrderStatusTabs implements ArgumentInterface
{
    private const PREFERRED = ['processing', 'pending', 'pending_payment', 'payment_review', 'holded', 'complete', 'canceled', 'closed'];
    private const LIMIT = 6;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly OrderConfig $orderConfig,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return array{total: int, statuses: list<array{status: string, label: string, count: int}>}|null
     */
    public function getTabs(): ?array
    {
        try {
            $connection = $this->resource->getConnection('sales');
            $counts = array_map('intval', $connection->fetchPairs($connection->select()
                ->from($this->resource->getTableName('sales_order_grid', 'sales'), ['status', 'COUNT(*)'])
                ->group('status')));
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot count orders by status.', ['exception' => $error]);
            return null;
        }
        $labels = $this->orderConfig->getStatuses();
        $order = array_flip(self::PREFERRED);
        $statuses = array_filter(array_keys($counts), static fn ($status): bool => (string) $status !== '' && $counts[$status] > 0);
        usort($statuses, static fn ($a, $b): int =>
            [$order[$a] ?? PHP_INT_MAX, -$counts[$a]] <=> [$order[$b] ?? PHP_INT_MAX, -$counts[$b]]);

        return [
            'total' => array_sum($counts),
            'statuses' => array_map(static fn ($status): array => [
                'status' => (string) $status,
                'label' => (string) ($labels[$status] ?? $status),
                'count' => $counts[$status],
            ], array_slice($statuses, 0, self::LIMIT)),
        ];
    }
}
