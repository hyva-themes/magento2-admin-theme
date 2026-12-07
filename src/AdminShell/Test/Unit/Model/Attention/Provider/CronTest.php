<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\Attention\Provider;

use Hyva\AdminShell\Model\Attention\Item;
use Hyva\AdminShell\Model\Attention\Provider\Cron;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;

class CronTest extends TestCase
{
    private const NOW = 1796385600;

    public function testCachedRecentActivityShowsNothingWithoutQuerying(): void
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->expects(self::never())->method('getConnection');

        self::assertSame([], $this->cron($resource, (string) (self::NOW - 120))->getItems());
    }

    public function testCachedNeverRanShowsTheItem(): void
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->expects(self::never())->method('getConnection');

        [$item] = $this->cron($resource, 'none')->getItems();

        self::assertSame('magento_cron.stopped', $item->id);
        self::assertSame(Item::SEVERITY_CRITICAL, $item->severity);
        self::assertStringContainsString('isn’t running', (string) $item->title);
    }

    public function testReadsOnlyTheNewestRowAndCachesTheAnswer(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->with('cron_schedule', ['created_at', 'executed_at'])->willReturnSelf();
        $select->expects(self::once())->method('order')->with('schedule_id DESC')->willReturnSelf();
        $select->expects(self::once())->method('limit')->with(1)->willReturnSelf();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchRow')->willReturn([
            'created_at' => gmdate('Y-m-d H:i:s', self::NOW - 3 * 3600),
            'executed_at' => null,
        ]);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn(false);
        $cache->expects(self::once())->method('save')
            ->with((string) (self::NOW - 3 * 3600), self::anything(), [], self::greaterThan(0));

        [$item] = (new Cron($resource, $this->clock(), $cache))->getItems();

        self::assertSame('Cron hasn’t run for 3 hours', (string) $item->title);
    }

    private function cron(ResourceConnection $resource, string $cached): Cron
    {
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturn($cached);
        return new Cron($resource, $this->clock(), $cache);
    }

    private function clock(): DateTime
    {
        $clock = $this->createStub(DateTime::class);
        $clock->method('gmtTimestamp')->willReturn(self::NOW);
        return $clock;
    }
}
