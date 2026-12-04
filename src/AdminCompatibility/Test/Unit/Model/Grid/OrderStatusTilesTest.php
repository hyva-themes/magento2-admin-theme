<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Hyva\AdminCompatibility\Model\Grid\OrderStatusTiles;
use Magento\Framework\App\Cache\Type\Block;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderStatusTilesTest extends TestCase
{
    private array $stored = [];

    public function testTotalsComeFromTwoQueriesAndAreReusedForTheSameStores(): void
    {
        $connection = $this->connection(['count' => '2', 'oldest' => '2026-01-04 10:00:00'], [
            ['state' => 'holded', 'count' => '1', 'amount' => '25.5000'],
            ['state' => 'pending_payment', 'count' => '3', 'amount' => '90.0000'],
        ]);
        $connection->expects(self::once())->method('fetchRow');
        $connection->expects(self::once())->method('fetchAll');
        $tiles = $this->tiles($connection, null);

        $first = $tiles->getTiles();
        self::assertSame(['HYVA_ADMIN_ORDER_STATUS_TILES_all'], array_keys($this->stored));
        self::assertSame($first, $tiles->getTiles());
        self::assertSame([2, 3, 0, 1], array_column($first, 'count'));
        self::assertSame(['oldest 6 days', '90.00', 'None', '25.50'], array_column($first, 'note'));
        self::assertSame(['warning', 'neutral', 'neutral', 'warning'], array_column($first, 'tone'));
    }

    public function testCacheKeyNamesTheResolvedStores(): void
    {
        $connection = $this->connection(['count' => '0', 'oldest' => null], []);
        $this->tiles($connection, [5, 2])->getTiles();
        $this->tiles($connection, [5, 2])->getTiles(5);

        self::assertSame(['HYVA_ADMIN_ORDER_STATUS_TILES_2_5', 'HYVA_ADMIN_ORDER_STATUS_TILES_5'], array_keys($this->stored));
    }

    public function testStoreOutsideTheAdministratorsScopeReadsNothing(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects(self::never())->method('select');
        $cache = $this->createMock(Block::class);
        $cache->expects(self::never())->method('load');
        $tiles = (new ObjectManager($this))->getObject(OrderStatusTiles::class, [
            'scope' => $this->scope([2]), 'cache' => $cache,
        ]);

        self::assertSame([], $tiles->getTiles(7));
    }

    private function tiles(AdapterInterface $connection, ?array $stores): OrderStatusTiles
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $cache = $this->createStub(Block::class);
        $cache->method('load')->willReturnCallback(fn (string $id): string|false => $this->stored[$id] ?? false);
        $cache->method('save')->willReturnCallback(function (string $data, string $id): bool {
            $this->stored[$id] = $data;
            return true;
        });
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('date')->willReturnCallback(
            static fn ($date = null): \DateTime => $date instanceof \DateTime ? clone $date : new \DateTime('2026-01-10 08:00:00')
        );
        $price = $this->createStub(PriceCurrencyInterface::class);
        $price->method('format')->willReturnCallback(static fn (float $amount): string => number_format($amount, 2));

        return (new ObjectManager($this))->getObject(OrderStatusTiles::class, [
            'resource' => $resource, 'scope' => $this->scope($stores), 'cache' => $cache, 'json' => new Json(),
            'timezone' => $timezone, 'price' => $price,
        ]);
    }

    private function connection(array $toShip, array $states): AdapterInterface
    {
        $select = $this->createStub(Select::class);
        foreach (['from', 'where', 'group'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchRow')->willReturn($toShip);
        $connection->method('fetchAll')->willReturn($states);

        return $connection;
    }

    private function scope(?array $stores): AdminStoreScope
    {
        $scope = $this->createStub(AdminStoreScope::class);
        $scope->method('storeIds')->willReturn($stores);

        return $scope;
    }
}
