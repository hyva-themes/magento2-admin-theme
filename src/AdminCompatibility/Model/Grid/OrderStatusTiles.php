<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Magento\Directory\Model\Currency;
use Magento\Framework\App\Cache\Type\Block;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;

/**
 * The work waiting in the Orders list, as tiles above it: orders to ship, awaiting payment, in payment review and on
 * hold. Each tile opens the list filtered to its status. Counts follow the administrator's store restrictions and
 * the list's own store view filter.
 */
class OrderStatusTiles implements ArgumentInterface
{
    private const CACHE_ID = 'HYVA_ADMIN_ORDER_STATUS_TILES';
    private const CACHE_LIFETIME = 30;
    private const STATES = ['pending_payment', 'payment_review', 'holded'];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly AdminStoreScope $scope,
        private readonly PriceCurrencyInterface $price,
        private readonly TimezoneInterface $timezone,
        private readonly LoggerInterface $logger,
        private readonly ScopeConfigInterface $config,
        private readonly Block $cache,
        private readonly Json $json,
    ) {
    }

    /**
     * @return list<array{key: string, status: string, label: string, count: int, note: string, tone: string}>
     */
    public function getTiles(?int $storeId = null): array
    {
        try {
            $stores = $this->scope->storeIds();
            if ($stores === []) {
                return [];
            }
            if ($storeId !== null && $storeId > 0) {
                if ($stores !== null && !in_array($storeId, $stores, true)) {
                    return [];
                }
                $stores = [$storeId];
            }

            $totals = $this->getTotals($stores);

            return [
                $this->toShip($totals['to_ship']),
                $this->byState('awaiting_payment', 'pending_payment', $totals['states'], (string) __('Awaiting payment'), 'neutral'),
                $this->byState('payment_review', 'payment_review', $totals['states'], (string) __('Payment review'), 'danger'),
                $this->byState('on_hold', 'holded', $totals['states'], (string) __('On hold'), 'warning'),
            ];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot summarise orders for the Orders list.', ['exception' => $error]);
            return [];
        }
    }

    /**
     * Raw counts and amounts for the given stores, cached briefly under a key that names exactly those stores.
     *
     * @param int[]|null $stores
     * @return array{to_ship: array{count: int|string, oldest: ?string}, states: array<string, array{count: int|string, amount: string}>}
     */
    private function getTotals(?array $stores): array
    {
        $scope = $stores;
        if ($scope !== null) {
            sort($scope);
        }
        $cacheId = self::CACHE_ID . '_' . ($scope === null ? 'all' : implode('_', $scope));
        try {
            $cached = $this->cache->load($cacheId);
            $totals = $cached === false ? null : $this->json->unserialize($cached);
            if (is_array($totals) && is_array($totals['to_ship'] ?? null) && is_array($totals['states'] ?? null)) {
                return $totals;
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot read cached order summaries.', ['exception' => $error]);
        }

        $totals = ['to_ship' => $this->countToShip($stores), 'states' => $this->sumByState($stores)];
        try {
            $this->cache->save($this->json->serialize($totals), $cacheId, [], self::CACHE_LIFETIME);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot cache order summaries.', ['exception' => $error]);
        }

        return $totals;
    }

    /** Paid orders with something still to ship, and when the oldest was placed. */
    private function countToShip(?array $stores): array
    {
        $db = $this->resource->getConnection('sales');
        $select = $db->select()
            ->from(['o' => $this->resource->getTableName('sales_order', 'sales')], ['count' => 'COUNT(*)', 'oldest' => 'MIN(o.created_at)'])
            ->where('o.state = ?', 'processing')
            ->where('o.is_virtual = 0')
            ->where('NOT EXISTS (SELECT 1 FROM ' . $this->resource->getTableName('sales_shipment', 'sales')
                . ' s WHERE s.order_id = o.entity_id)');
        if ($stores !== null) {
            $select->where('o.store_id IN (?)', $stores);
        }
        $row = $db->fetchRow($select);

        return ['count' => $row['count'], 'oldest' => $row['oldest']];
    }

    private function sumByState(?array $stores): array
    {
        $db = $this->resource->getConnection('sales');
        $select = $db->select()
            ->from(['o' => $this->resource->getTableName('sales_order', 'sales')], [
                'state', 'count' => 'COUNT(*)', 'amount' => 'COALESCE(SUM(o.base_grand_total), 0)',
            ])
            ->where('o.state IN (?)', self::STATES)
            ->group('o.state');
        if ($stores !== null) {
            $select->where('o.store_id IN (?)', $stores);
        }
        $states = [];
        foreach ($db->fetchAll($select) as $row) {
            $states[(string) $row['state']] = ['count' => $row['count'], 'amount' => $row['amount']];
        }

        return $states;
    }

    /** How many paid orders still wait for shipping, and how long the oldest has waited. */
    private function toShip(array $row): array
    {
        $count = (int) $row['count'];
        $days = $row['oldest']
            ? (int) $this->timezone->date(new \DateTime((string) $row['oldest'], new \DateTimeZone('UTC')))
                ->setTime(0, 0)->diff($this->timezone->date()->setTime(0, 0))->format('%a')
            : 0;

        return [
            'key' => 'to_ship',
            'status' => 'processing',
            'label' => (string) __('To ship'),
            'count' => $count,
            'note' => match (true) {
                $count === 0 => (string) __('All caught up'),
                $days === 0 => (string) __('oldest from today'),
                $days === 1 => (string) __('oldest 1 day'),
                default => (string) __('oldest %1 days', $days),
            },
            'tone' => $count && $days >= 5 ? 'warning' : 'neutral',
        ];
    }

    private function byState(string $key, string $status, array $states, string $label, string $tone): array
    {
        $row = $states[$status] ?? ['count' => 0, 'amount' => 0];
        $count = (int) $row['count'];

        return [
            'key' => $key,
            'status' => $status,
            'label' => $label,
            'count' => $count,
            'note' => $count ? $this->price->format((float) $row['amount'], false, PriceCurrencyInterface::DEFAULT_PRECISION, null, $this->baseCurrency())
                : (string) __('None'),
            'tone' => $count ? $tone : 'neutral',
        ];
    }

    private function baseCurrency(): ?string
    {
        return $this->config->getValue(Currency::XML_PATH_CURRENCY_BASE) ?: null;
    }
}
