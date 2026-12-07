<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Report;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Hyva\AdminCompatibility\Model\Report\DashboardOperations;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Cache\Type\Block;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class DashboardOperationsTest extends TestCase
{
    private array $stored = [];

    public function testCountsAreReusedPerStoreScopeWhileAccessIsCheckedEveryTime(): void
    {
        $select = $this->createStub(Select::class);
        foreach (['from', 'where', 'group'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->expects(self::exactly(2))->method('fetchAll')
            ->willReturn([['status' => 'holded', 'count' => '2', 'oldest' => '2026-01-01 00:00:00']]);
        $connection->expects(self::once())->method('fetchOne')->willReturn('4');
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $cache = $this->createStub(Block::class);
        $cache->method('load')->willReturnCallback(fn (string $id): string|false => $this->stored[$id] ?? false);
        $cache->method('save')->willReturnCallback(function (string $data, string $id): bool {
            $this->stored[$id] = $data;
            return true;
        });
        $allowed = true;
        $acl = $this->createStub(AuthorizationInterface::class);
        $acl->method('isAllowed')->willReturnCallback(static function () use (&$allowed): bool {
            return $allowed;
        });
        $scope = $this->createStub(AdminStoreScope::class);
        $scope->method('storeIds')->willReturn(null);
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('date')->willReturn(new \DateTime('2026-01-01 12:00:00'));
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(3);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStores')->willReturn([$store]);
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getUrl')->willReturn('https://example.test/admin/');
        $model = (new ObjectManager($this))->getObject(DashboardOperations::class, [
            'authorization' => $acl, 'resource' => $resource, 'storeScope' => $scope, 'timezone' => $timezone,
            'cache' => $cache, 'json' => new Json(), 'stores' => $stores, 'urls' => $urls,
        ]);

        $first = $model->prepare('');
        self::assertEquals($first, $model->prepare(''));
        $model->prepare('store:3');
        self::assertSame([
            'HYVA_ADMIN_DASHBOARD_OPERATIONS_orders_all', 'HYVA_ADMIN_DASHBOARD_OPERATIONS_stock',
            'HYVA_ADMIN_DASHBOARD_OPERATIONS_orders_3',
        ], array_keys($this->stored));
        self::assertSame([0, 0, 4], array_column($first['cards'], 'value'));
        self::assertSame(['warning', 'info'], array_column($first['attention'], 'tone'));

        $allowed = false;
        self::assertSame([], $model->prepare('')['cards']);
    }
}
