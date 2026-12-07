<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Report;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Cache\Type\Block;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Operational counts for the admin home: what needs doing now, independent of the sales period.
 */
class DashboardOperations implements ArgumentInterface
{
    private const ORDERS = 'Magento_Sales::sales_order';
    private const PRODUCTS = 'Magento_Catalog::products';
    private const STALE_DAYS = 2;
    private const CACHE_ID = 'HYVA_ADMIN_DASHBOARD_OPERATIONS';
    private const CACHE_LIFETIME = 60;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $stores,
        private readonly OrderConfig $orderConfig,
        private readonly Session $session,
        private readonly TimezoneInterface $timezone,
        private readonly UrlInterface $urls,
        private readonly LoggerInterface $logger,
        private readonly AdminStoreScope $storeScope,
        private readonly Block $cache,
        private readonly Json $json
    ) {
    }

    /**
     * @param string $scope Dashboard scope key: '', 'website:1', 'group:1' or 'store:1'.
     */
    public function prepare(string $scope): array
    {
        $now = $this->timezone->date();
        $hour = (int) $now->format('G');
        $name = trim((string) $this->session->getUser()?->getFirstName());
        $greeting = match (true) {
            $hour < 12 => $name !== '' ? __('Good morning, %1', $name) : __('Good morning'),
            $hour < 18 => $name !== '' ? __('Good afternoon, %1', $name) : __('Good afternoon'),
            default => $name !== '' ? __('Good evening, %1', $name) : __('Good evening'),
        };
        $result = [
            'greeting' => (string) $greeting,
            'today' => $this->timezone->formatDateTime($now, \IntlDateFormatter::FULL, \IntlDateFormatter::NONE),
            'cards' => [],
            'attention' => [],
        ];

        try {
            if ($this->storeScope->storeIds() !== null) {
                return $result;
            }
            if ($this->authorization->isAllowed(self::ORDERS)) {
                $this->addOrders($result, $this->storeIds($scope));
            }
            if ($this->authorization->isAllowed(self::PRODUCTS)) {
                $this->addStock($result);
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot prepare admin home operations.', ['exception' => $error]);
            $result['cards'] = $result['attention'] = [];
        }

        return $result;
    }

    private function addOrders(array &$result, ?array $storeIds): void
    {
        $scope = $storeIds;
        if ($scope !== null) {
            sort($scope);
        }
        $key = 'orders_' . ($scope === null ? 'all' : ($scope ? implode('_', $scope) : 'none'));
        $rows = $this->cached($key, function () use ($storeIds): array {
            $connection = $this->resource->getConnection('sales');
            $select = $connection->select()
                ->from($this->resource->getTableName('sales_order', 'sales'), [
                    'status', 'count' => 'COUNT(*)', 'oldest' => 'MIN(created_at)',
                ])
                ->where('status IN (?)', ['processing', 'pending', 'pending_payment', 'payment_review', 'holded'])
                ->group('status');
            if ($storeIds !== null) {
                $select->where('store_id IN (?)', $storeIds ?: [-1]);
            }
            $rows = [];
            foreach ($connection->fetchAll($select) as $row) {
                $rows[$row['status']] = ['count' => (int) $row['count'], 'oldest' => (string) $row['oldest']];
            }
            return $rows;
        });
        $count = static fn (string ...$statuses): int => array_sum(array_map(
            static fn (string $status): int => $rows[$status]['count'] ?? 0,
            $statuses
        ));
        $url = fn (?string $status = null): string => $this->urls->getUrl(
            'sales/order/index',
            $status ? ['_query' => ['filters' => ['status' => $status]]] : []
        );
        $labels = $this->orderConfig->getStatuses();

        $toShip = $count('processing');
        $oldest = $rows['processing']['oldest'] ?? '';
        $age = $oldest !== '' ? $this->daysSince($oldest) : 0;
        $result['cards'][] = [
            'label' => __('Orders to ship'), 'value' => $toShip, 'url' => $url('processing'),
            'note' => $toShip ? ($age ? __('Oldest %1 days', $age) : __('Oldest placed today')) : __('All caught up'),
        ];
        $awaiting = $count('pending', 'pending_payment', 'payment_review');
        $result['cards'][] = [
            'label' => __('Awaiting payment'), 'value' => $awaiting, 'url' => $url('pending'),
            'note' => __('Pending and in payment review'),
        ];

        if ($review = $count('payment_review')) {
            $result['attention'][] = ['tone' => 'danger', 'icon' => 'alert', 'url' => $url('payment_review'),
                'title' => __('%1 in payment review', $this->orders($review)),
                'note' => (string) ($labels['payment_review'] ?? __('Payment Review'))];
        }
        if ($held = $count('holded')) {
            $result['attention'][] = ['tone' => 'warning', 'icon' => 'pause', 'url' => $url('holded'),
                'title' => __('%1 on hold', $this->orders($held)), 'note' => __('Release or cancel them to continue')];
        }
        if ($toShip && $age >= self::STALE_DAYS) {
            $result['attention'][] = ['tone' => 'warning', 'icon' => 'clock', 'url' => $url('processing'),
                'title' => __('Oldest unshipped order is %1 days old', $age), 'note' => __('%1 waiting to ship', $this->orders($toShip))];
        }
    }

    private function addStock(array &$result): void
    {
        $outOfStock = (int) ($this->cached('stock', function (): array {
            $connection = $this->resource->getConnection();
            return ['count' => (int) $connection->fetchOne($connection->select()
                ->from($this->resource->getTableName('cataloginventory_stock_status'), ['COUNT(*)'])
                ->where('website_id = ?', 0)
                ->where('stock_status = ?', 0))];
        })['count'] ?? 0);
        $url = $this->urls->getUrl('catalog/product/index');
        $result['cards'][] = [
            'label' => __('Out of stock'), 'value' => $outOfStock, 'url' => $url, 'tone' => $outOfStock ? 'danger' : null,
            'note' => $outOfStock ? __('Products that cannot be sold') : __('Everything is in stock'),
        ];
        if ($outOfStock) {
            $result['attention'][] = ['tone' => 'info', 'icon' => 'box', 'url' => $url,
                'title' => __('%1 out of stock', $outOfStock === 1 ? __('1 product') : __('%1 products', $outOfStock)),
                'note' => __('Restock or hide them from the storefront')];
        }
    }

    /**
     * Counts change constantly but the home page is opened often, so they are reused for a minute.
     */
    private function cached(string $key, callable $load): array
    {
        $cacheId = self::CACHE_ID . '_' . $key;
        try {
            $cached = $this->cache->load($cacheId);
            $value = $cached === false ? null : $this->json->unserialize($cached);
            if (is_array($value)) {
                return $value;
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot read cached admin home operations.', ['exception' => $error]);
        }

        $value = $load();
        try {
            $this->cache->save($this->json->serialize($value), $cacheId, [], self::CACHE_LIFETIME);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot cache admin home operations.', ['exception' => $error]);
        }

        return $value;
    }

    /**
     * @return int[]|null Store IDs in scope, or null for all stores.
     */
    private function storeIds(string $scope): ?array
    {
        if ($scope === '' || !str_contains($scope, ':')) {
            return null;
        }
        [$type, $id] = explode(':', $scope, 2);
        $ids = [];
        foreach ($this->stores->getStores() as $store) {
            $match = match ($type) {
                'store' => (int) $store->getId() === (int) $id,
                'group' => (int) $store->getStoreGroupId() === (int) $id,
                'website' => (int) $store->getWebsiteId() === (int) $id,
                default => false,
            };
            if ($match) {
                $ids[] = (int) $store->getId();
            }
        }

        return $ids;
    }

    private function daysSince(string $date): int
    {
        $created = new \DateTimeImmutable($date, new \DateTimeZone('UTC'));

        return max(0, (int) $created->diff(new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->days);
    }

    private function orders(int $count): string
    {
        return (string) ($count === 1 ? __('1 order') : __('%1 orders', $count));
    }
}
