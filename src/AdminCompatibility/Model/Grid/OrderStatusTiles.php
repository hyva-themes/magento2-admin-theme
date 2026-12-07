<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\View\OrderViewCounts;
use Magento\Directory\Model\Currency;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;

/**
 * The work waiting in the Orders list, as tiles above it: one per pre-made Orders view (to ship, awaiting payment,
 * pickup and failed payments). A tile counts its view with the view's own filters, a team redefinition included, and
 * opens that view. Counts follow the administrator's store restrictions and the list's store view filter.
 */
class OrderStatusTiles implements ArgumentInterface
{
    /** View code => what the tile's second line says and its tone when there is work. */
    private const TILES = [
        'to_ship' => ['note' => 'oldest', 'tone' => 'warning'],
        'awaiting_payment' => ['note' => 'amount', 'tone' => 'neutral'],
        'pickup' => ['note' => 'locations', 'tone' => 'neutral'],
        'failed_payments' => ['note' => 'amount', 'tone' => 'danger'],
    ];

    public function __construct(
        private readonly OrderViewCounts $counts,
        private readonly PriceCurrencyInterface $price,
        private readonly TimezoneInterface $timezone,
        private readonly LoggerInterface $logger,
        private readonly ScopeConfigInterface $config
    ) {
    }

    /**
     * @param array<string, array{ref: string, label: string, snapshot: array}> $views The listing's views by reference.
     * @return list<array{ref: string, label: string, count: int, note: string, tone: string}>
     */
    public function getTiles(array $views, ?int $storeId = null): array
    {
        $tiles = [];
        try {
            foreach (self::TILES as $code => $tile) {
                $view = $views['p.' . $code] ?? null;
                $totals = $view ? $this->counts->totals($view['snapshot'], $storeId) : null;
                if ($totals === null) {
                    continue;
                }
                $count = $totals['count'];
                $note = match ($tile['note']) {
                    'oldest' => $this->age($totals['oldest'], $count),
                    'amount' => $count ? $this->amount($totals['amount']) : (string) __('None'),
                    default => $count ? $this->locations($totals['locations']) : (string) __('None'),
                };
                $tone = $tile['tone'];
                if ($code === 'to_ship') {
                    $tone = $count && $this->days($totals['oldest']) >= 5 ? 'warning' : 'neutral';
                }
                $tiles[] = [
                    'ref' => $view['ref'],
                    'label' => $view['label'],
                    'count' => $count,
                    'note' => $note,
                    'tone' => $count ? $tone : 'neutral',
                ];
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot summarise orders for the Orders list.', ['exception' => $error]);
            return [];
        }

        return $tiles;
    }

    /** How long the oldest order in the view has waited. */
    private function age(?string $oldest, int $count): string
    {
        $days = $this->days($oldest);

        return match (true) {
            $count === 0 => (string) __('All caught up'),
            $days === 0 => (string) __('oldest from today'),
            $days === 1 => (string) __('oldest 1 day'),
            default => (string) __('oldest %1 days', $days),
        };
    }

    private function days(?string $oldest): int
    {
        return $oldest
            ? (int) $this->timezone->date(new \DateTime($oldest, new \DateTimeZone('UTC')))
                ->setTime(0, 0)->diff($this->timezone->date()->setTime(0, 0))->format('%a')
            : 0;
    }

    private function amount(float $amount): string
    {
        return $this->price->format($amount, false, PriceCurrencyInterface::DEFAULT_PRECISION, null, $this->baseCurrency());
    }

    private function locations(int $locations): string
    {
        return match ($locations) {
            0 => (string) __('In store'),
            1 => (string) __('1 store'),
            default => (string) __('%1 stores', $locations),
        };
    }

    private function baseCurrency(): ?string
    {
        return $this->config->getValue(Currency::XML_PATH_CURRENCY_BASE) ?: null;
    }
}
