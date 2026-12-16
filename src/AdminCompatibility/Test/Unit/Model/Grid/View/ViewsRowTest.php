<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid\View;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;
use Hyva\AdminCompatibility\Model\Grid\View\GridViews;
use Hyva\AdminCompatibility\Model\Grid\View\OrderViewCounts;
use Hyva\AdminCompatibility\Model\Grid\View\Snapshot;
use Hyva\AdminCompatibility\Model\Grid\View\ViewCountProviderInterface;
use Hyva\AdminCompatibility\Model\Grid\View\ViewsRow;
use Magento\Framework\App\Cache\Type\Block;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class ViewsRowTest extends TestCase
{
    public function testAllOrdersReusesTheUnfilteredGridTotal(): void
    {
        self::assertSame(42, $this->allCount($this->orders()));
    }

    public function testFilteredOrdersStillCountAllOrdersInScope(): void
    {
        $provider = $this->orders();

        self::assertSame(75, $this->allCount($provider, ['filters' => ['status' => 'processing']]));
        self::assertSame(75, $this->allCount($provider, ['search' => '0']));
        self::assertSame(75, $this->allCount($provider, [], 2));
        self::assertSame(0, $this->allCount($provider, [], 4));
    }

    public function testCustomCountProviderKeepsItsOwnTotal(): void
    {
        $provider = $this->createStub(ViewCountProviderInterface::class);
        $provider->method('count')->willReturn(81);

        self::assertSame(81, $this->allCount($provider));
    }

    private function orders(): OrderViewCounts
    {
        $scope = $this->createStub(AdminStoreScope::class);
        $scope->method('storeIds')->willReturn([2, 3]);
        $cache = $this->createStub(Block::class);
        $cache->method('load')->willReturn('{"count":75}');

        return new OrderViewCounts($this->createStub(ResourceConnection::class), $scope, $cache, new Json(), new NullLogger());
    }

    private function allCount(ViewCountProviderInterface $provider, array $query = [], ?int $storeId = null): ?int
    {
        $views = $this->createStub(GridViews::class);
        $views->method('all')->willReturn(['all' => [
            'ref' => 'all', 'kind' => 'all', 'label' => 'All', 'countProvider' => $provider, 'snapshot' => [],
            'shared' => false, 'overridden' => false, 'hidden' => false, 'default' => true,
        ]]);
        $row = new ViewsRow($views, new Snapshot(), $this->createStub(UiBookmarks::class), new NullLogger());
        $grid = ['namespace' => 'sales_order_grid', 'query' => $query, 'defaults' => [], 'total' => 42];

        return $row->prepare($grid, 'all', ['storeId' => $storeId])['active']['count'];
    }
}
