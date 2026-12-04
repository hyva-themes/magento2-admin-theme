<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\Attention;

use Hyva\AdminShell\Model\Attention\Action;
use Hyva\AdminShell\Model\Attention\Action\Link;
use Hyva\AdminShell\Model\Attention\Action\Post;
use Hyva\AdminShell\Model\Attention\Dismissals;
use Hyva\AdminShell\Model\Attention\Item;
use Hyva\AdminShell\Model\Attention\ItemPool;
use Hyva\AdminShell\Model\Attention\ProviderInterface;
use Magento\Framework\AuthorizationInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ItemPoolTest extends TestCase
{
    public function testOrdersBySeverityThenProviderOrder(): void
    {
        $pool = $this->pool([
            'first' => $this->provider([$this->item('a.notice', Item::SEVERITY_NOTICE), $this->item('a.major')]),
            'second' => $this->provider([$this->item('b.critical', Item::SEVERITY_CRITICAL), $this->item('b.major')]),
        ]);

        self::assertSame(['b.critical', 'a.major', 'b.major', 'a.notice'], $this->ids($pool->getItems()));
        self::assertSame(3, $pool->countUrgent());
    }

    public function testLeavesOutItemsAndActionsTheAdminMayNotUse(): void
    {
        $allowed = ['Magento_Backend::cache' => true, 'Magento_Backend::refresh_cache_type' => false, 'Acme::secret' => false];
        $item = new Item('cache.invalid', 'Cache', actions: [
            new Action('refresh', 'Refresh', new Post(), aclResource: 'Magento_Backend::refresh_cache_type'),
            new Action('manage', 'Manage', new Link('adminhtml/cache')),
        ], aclResource: 'Magento_Backend::cache');
        $pool = $this->pool(
            ['cache' => $this->provider([$item, new Item('acme.hidden', 'Hidden', aclResource: 'Acme::secret')])],
            $allowed
        );

        self::assertSame(['cache.invalid'], $this->ids($pool->getItems()));
        self::assertSame(['manage'], array_map(static fn (Action $action): string => $action->id, $pool->getItem('cache.invalid')->actions));
        self::assertNull($pool->getItem('acme.hidden'));
    }

    public function testHidesDismissedItemsOnlyWhenTheyAreDismissible(): void
    {
        $dismissals = $this->createStub(Dismissals::class);
        $dismissals->method('isDismissed')->willReturn(true);
        $pool = $this->pool(['acme' => $this->provider([
            new Item('acme.tip', 'Tip', dismissible: true),
            new Item('acme.problem', 'Problem'),
        ])], [], $dismissals);

        self::assertSame(['acme.problem'], $this->ids($pool->getItems()));
    }

    public function testSkipsAProviderThatFailsAndRepeatedIds(): void
    {
        $broken = $this->createStub(ProviderInterface::class);
        $broken->method('getItems')->willThrowException(new \RuntimeException('Database is down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(2))->method('warning');
        $good = $this->provider([$this->item('acme.one')]);

        $pool = new ItemPool($this->authorization([]), $this->createStub(Dismissals::class), $logger, [
            'broken' => $broken,
            'good' => $good,
            'copy' => $this->provider([$this->item('acme.one')]),
        ]);

        self::assertSame(['acme.one'], $this->ids($pool->getItems()));
        self::assertSame($good, $pool->getProvider('acme.one'));
    }

    public function testProvidersFollowTheirSortOrderNotTheirMergeOrder(): void
    {
        $pool = $this->pool([
            'system_messages' => ['provider' => $this->provider([$this->item('core.message')]), 'sortOrder' => 1000],
            'bare' => $this->provider([$this->item('acme.bare')]),
            'cron' => ['provider' => $this->provider([$this->item('magento.cron')]), 'sortOrder' => '10'],
        ]);

        self::assertSame(['cron', 'bare', 'system_messages'], $pool->getProviderCodes());
        self::assertSame(['magento.cron', 'acme.bare', 'core.message'], $this->ids($pool->getItems()));
    }

    public function testANullEntryRemovesAProviderSilently(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method(self::anything());

        $pool = new ItemPool($this->authorization([]), $this->createStub(Dismissals::class), $logger, [
            'cron' => null,
            'cache' => ['provider' => null, 'sortOrder' => 20],
            'acme' => $this->provider([$this->item('acme.one')]),
        ]);

        self::assertSame(['acme'], $pool->getProviderCodes());
    }

    public function testAFallbackShowsOnlyWhileItsReplacementIsHidden(): void
    {
        $core = new Item('system_message.abc', 'Indexers are invalid', supersededBy: 'magento_indexer.invalid');
        $replacement = new Item('magento_indexer.invalid', 'Reindex', aclResource: 'Magento_Indexer::index');
        $providers = [
            'indexers' => $this->provider([$replacement]),
            'system_messages' => $this->provider([$core]),
        ];

        self::assertSame(['magento_indexer.invalid'], $this->ids($this->pool($providers)->getItems()));
        self::assertSame(
            ['system_message.abc'],
            $this->ids($this->pool($providers, ['Magento_Indexer::index' => false])->getItems())
        );
    }

    public function testCollectsOnceUntilReset(): void
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->expects(self::exactly(2))->method('getItems')->willReturn([$this->item('acme.one')]);
        $pool = $this->pool(['acme' => $provider]);

        $pool->getItems();
        $pool->getItem('acme.one');
        $pool->reset();
        $pool->getItems();
    }

    private function pool(array $providers, array $allowed = [], ?Dismissals $dismissals = null): ItemPool
    {
        return new ItemPool(
            $this->authorization($allowed),
            $dismissals ?? $this->createStub(Dismissals::class),
            $this->createStub(LoggerInterface::class),
            $providers
        );
    }

    private function authorization(array $allowed): AuthorizationInterface
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(static fn (string $resource): bool => $allowed[$resource] ?? true);
        return $authorization;
    }

    private function provider(array $items): ProviderInterface
    {
        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('getItems')->willReturn($items);
        return $provider;
    }

    private function item(string $id, int $severity = Item::SEVERITY_MAJOR): Item
    {
        return new Item($id, 'Title ' . $id, severity: $severity);
    }

    private function ids(array $items): array
    {
        return array_map(static fn (Item $item): string => $item->id, $items);
    }
}
