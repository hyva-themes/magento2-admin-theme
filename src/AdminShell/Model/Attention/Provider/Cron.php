<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention\Provider;

use Hyva\AdminShell\Model\Attention\Action;
use Hyva\AdminShell\Model\Attention\Action\Link;
use Hyva\AdminShell\Model\Attention\Item;
use Hyva\AdminShell\Model\Attention\ProviderInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Phrase;
use Magento\Framework\Stdlib\DateTime\DateTime;

/**
 * Warns when Magento's cron has stopped: the newest cron_schedule row is older than the threshold.
 *
 * Every cron run writes schedules ahead of time, so the newest row (by primary key, which is cheap) tells when
 * cron last ran; an empty table means it never did. The answer is cached for a few minutes because this runs on
 * every admin page. Order emails, indexers, queues and scheduled imports all wait for cron.
 */
class Cron implements ProviderInterface
{
    public const GUIDE = 'https://experienceleague.adobe.com/en/docs/commerce-operations/configuration-guide/cli/configure-cron-jobs';
    private const CACHE_KEY = 'hyva_admin_attention_cron_last_activity';
    private const CACHE_LIFETIME = 300;

    /**
     * @param int $threshold Minutes without cron activity before the item shows.
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly DateTime $dateTime,
        private readonly CacheInterface $cache,
        private readonly int $threshold = 60,
        private readonly string $guide = self::GUIDE
    ) {
    }

    public function getItems(): array
    {
        $last = $this->getLastActivity();
        $minutes = $last === null ? null : (int) floor(($this->dateTime->gmtTimestamp() - $last) / 60);
        if ($minutes !== null && $minutes < $this->threshold) {
            return [];
        }

        return [new Item(
            'magento_cron.stopped',
            $minutes === null ? __('Cron isn’t running') : __('Cron hasn’t run for %1', $this->duration($minutes)),
            __('Order emails, indexers and scheduled imports are paused.'),
            Item::SEVERITY_CRITICAL,
            [new Action('fix', __('Fix'), new Link(url: $this->guide, newTab: true))],
            'Magento_Backend::system'
        )];
    }

    /**
     * @return int|null Unix time of the latest schedule created or job started, in UTC.
     */
    private function getLastActivity(): ?int
    {
        $cached = $this->cache->load(self::CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached === 'none' ? null : (int) $cached;
        }

        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName('cron_schedule'), ['created_at', 'executed_at'])
            ->order('schedule_id DESC')
            ->limit(1);
        $row = $connection->fetchRow($select) ?: [];
        $times = array_filter(array_map(
            static fn ($value): int => $value ? (int) strtotime($value . ' UTC') : 0,
            [$row['created_at'] ?? null, $row['executed_at'] ?? null]
        ));
        $last = $times ? max($times) : null;

        $this->cache->save($last === null ? 'none' : (string) $last, self::CACHE_KEY, [], self::CACHE_LIFETIME);
        return $last;
    }

    private function duration(int $minutes): Phrase
    {
        return match (true) {
            $minutes < 120 => __('%1 minutes', $minutes),
            $minutes < 2880 => __('%1 hours', intdiv($minutes, 60)),
            default => __('%1 days', intdiv($minutes, 1440)),
        };
    }
}
