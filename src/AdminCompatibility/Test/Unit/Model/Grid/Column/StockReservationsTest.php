<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid\Column;

use Hyva\AdminCompatibility\Model\Grid\Column\StockReservations;
use Magento\Framework\Interception\PluginListInterface;
use Magento\Framework\ObjectManager\ConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\InventoryReservations\Model\ResourceModel\GetReservationsQuantity;
use Magento\InventoryReservations\Model\ResourceModel\GetReservationsQuantityBySkuList;
use Magento\InventoryReservationsApi\Model\GetReservationsQuantityBySkuListInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class StockReservationsTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(GetReservationsQuantity::class) || !interface_exists(GetReservationsQuantityBySkuListInterface::class)) {
            self::markTestSkipped('Inventory reservations are not installed.');
        }
    }

    public function testOutsideTheGridBatchEveryLookupReachesMagento(): void
    {
        $list = $this->createMock(GetReservationsQuantityBySkuListInterface::class);
        $list->expects(self::never())->method('execute');
        $reservations = $this->reservations($list);
        $proceed = static fn (string $sku, int $stockId): float => $stockId === 2 ? -4.0 : 0.0;

        self::assertSame(-4.0, $reservations->aroundExecute($this->subject(), $proceed, 'A', 2));
        $reservations->collect(['A', 'B'], static fn (): bool => true);
        self::assertSame(-4.0, $reservations->aroundExecute($this->subject(), $proceed, 'A', 2));
    }

    public function testPageSkusShareOneLookupPerStock(): void
    {
        $list = $this->createMock(GetReservationsQuantityBySkuListInterface::class);
        $list->expects(self::exactly(2))->method('execute')->willReturnCallback(
            static fn (array $skus, int $stockId): array => $stockId === 1
                ? ['A' => -2.0, 'B' => 0.0, '100' => 1.5] : ['A' => 0.0, 'B' => -1.0, '100' => 0.0]
        );
        $reservations = $this->reservations($list);
        $calls = [];
        $proceed = static function (string $sku, int $stockId) use (&$calls): float {
            $calls[] = $sku;
            return 9.0;
        };

        $values = $reservations->collect(['A', 'B', 'A', '100'], fn (): array => [
            $reservations->aroundExecute($this->subject(), $proceed, 'A', 1),
            $reservations->aroundExecute($this->subject(), $proceed, 'B', 1),
            $reservations->aroundExecute($this->subject(), $proceed, '100', 1),
            $reservations->aroundExecute($this->subject(), $proceed, 'B', 2),
            $reservations->aroundExecute($this->subject(), $proceed, 'C', 1),
        ]);

        self::assertSame([-2.0, 0.0, 1.5, -1.0, 9.0], $values);
        self::assertSame(['C'], $calls);
    }

    public function testRowsUnderAnotherSpellingLeaveTheStockToMagento(): void
    {
        $list = $this->createMock(GetReservationsQuantityBySkuListInterface::class);
        $list->expects(self::once())->method('execute')->willReturn(['A' => 0.0, 'B' => 0.0, 'a' => -3.0]);
        $reservations = $this->reservations($list);
        $proceed = static fn (string $sku, int $stockId): float => -3.0;

        $values = $reservations->collect(['A', 'B'], fn (): array => [
            $reservations->aroundExecute($this->subject(), $proceed, 'A', 1),
            $reservations->aroundExecute($this->subject(), $proceed, 'B', 1),
        ]);

        self::assertSame([-3.0, -3.0], $values);
    }

    public function testReplacedListServiceKeepsMagentoLookups(): void
    {
        $list = $this->createMock(GetReservationsQuantityBySkuListInterface::class);
        $list->expects(self::never())->method('execute');
        $reservations = $this->reservations($list, 'Vendor\Inventory\Reservations');
        $proceed = static fn (string $sku, int $stockId): float => -1.0;

        self::assertSame(-1.0, $reservations->collect(['A', 'B'], fn (): float =>
            $reservations->aroundExecute($this->subject(), $proceed, 'A', 1)));
    }

    private function reservations(
        GetReservationsQuantityBySkuListInterface $list,
        string $preference = GetReservationsQuantityBySkuList::class
    ): StockReservations {
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturn($list);
        $config = $this->createStub(ConfigInterface::class);
        $config->method('getPreference')->willReturn($preference);
        $plugins = $this->createStub(PluginListInterface::class);
        $plugins->method('getNext')->willReturn(null);

        return new StockReservations($objects, $config, $plugins);
    }

    private function subject(): GetReservationsQuantity
    {
        return $this->createStub(GetReservationsQuantity::class);
    }
}
