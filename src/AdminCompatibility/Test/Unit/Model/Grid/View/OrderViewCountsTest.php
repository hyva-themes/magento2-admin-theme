<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid\View;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Hyva\AdminCompatibility\Model\Grid\View\OrderViewCounts;
use Magento\Framework\App\Cache\Type\Block;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class OrderViewCountsTest extends TestCase
{
    private array $stored = [];
    private array $where = [];

    public function testCountsWithTheViewsFiltersInTheAdministratorsStores(): void
    {
        $connection = $this->connection(['count' => '4', 'oldest' => '2026-01-04 10:00:00', 'amount' => '12.5000', 'locations' => '2']);
        $connection->expects(self::once())->method('fetchRow');
        $counts = $this->counts($connection, [5, 2]);
        $snapshot = ['filters' => ['status' => 'processing', 'shipping_information' => '50%_off']];

        self::assertSame(4, $counts->count('sales_order_grid', $snapshot));
        self::assertSame(
            ['count' => 4, 'oldest' => '2026-01-04 10:00:00', 'amount' => 12.5, 'locations' => 2],
            $counts->totals($snapshot)
        );
        self::assertSame([
            ['`shipping_information` LIKE ?', '%50\%\_off%'],
            ['`status` = ?', 'processing'],
            ['store_id IN (?)', [2, 5]],
        ], $this->where);
        self::assertCount(1, $this->stored);
    }

    public function testAStoreOutsideTheAdministratorsScopeCountsNothing(): void
    {
        $connection = $this->connection([]);
        $connection->expects(self::never())->method('fetchRow');

        self::assertSame(0, $this->counts($connection, [2])->count('sales_order_grid', ['filters' => ['status' => 'processing']], 7));
    }

    public function testViewsItCannotCountHaveNoCount(): void
    {
        $connection = $this->connection([]);
        $connection->expects(self::never())->method('fetchRow');
        $counts = $this->counts($connection, null);

        self::assertNull($counts->count('sales_order_grid', ['search' => 'jane']));
        self::assertNull($counts->count('sales_order_grid', ['filters' => ['created_at' => ['from' => '2026-01-01']]]));
        self::assertNull($counts->count('sales_order_grid', ['filters' => ['custom_column' => 'x']]));
        self::assertNull($this->counts($connection, [])->count('sales_order_grid', []));
    }

    private function counts(AdapterInterface $connection, ?array $stores): OrderViewCounts
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $scope = $this->createStub(AdminStoreScope::class);
        $scope->method('storeIds')->willReturn($stores);
        $cache = $this->createStub(Block::class);
        $cache->method('load')->willReturnCallback(fn (string $id): string|false => $this->stored[$id] ?? false);
        $cache->method('save')->willReturnCallback(function (string $data, string $id): bool {
            $this->stored[$id] = $data;
            return true;
        });

        return new OrderViewCounts($resource, $scope, $cache, new Json(), $this->createStub(LoggerInterface::class));
    }

    private function connection(array $row): AdapterInterface
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnCallback(function (string $condition, mixed $value = null) use ($select): Select {
            $this->where[] = [$condition, $value];
            return $select;
        });
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('quoteIdentifier')->willReturnCallback(static fn (string $name): string => '`' . $name . '`');
        $connection->method('tableColumnExists')->willReturn(true);
        $connection->method('fetchRow')->willReturn($row);

        return $connection;
    }
}
