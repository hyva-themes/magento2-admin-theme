<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\OrderStatusTiles;
use Hyva\AdminCompatibility\Model\Grid\View\OrderViewCounts;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OrderStatusTilesTest extends TestCase
{
    public function testEachTileCountsItsViewWithTheViewsOwnFilters(): void
    {
        $views = [
            'p.to_ship' => ['ref' => 'p.to_ship', 'label' => 'To ship', 'snapshot' => ['filters' => ['status' => 'processing']]],
            'p.awaiting_payment' => ['ref' => 'p.awaiting_payment', 'label' => 'Awaiting payment', 'snapshot' => ['filters' => ['status' => 'pending_payment']]],
            // A team redefinition: the tile follows it.
            'p.pickup' => ['ref' => 'p.pickup', 'label' => 'Collect', 'snapshot' => ['filters' => ['status' => 'complete']]],
            'p.failed_payments' => ['ref' => 'p.failed_payments', 'label' => 'Failed payments', 'snapshot' => ['filters' => ['status' => 'payment_review']]],
        ];
        $totals = [
            'processing' => ['count' => 2, 'oldest' => '2026-01-04 10:00:00', 'amount' => 0.0, 'locations' => 0],
            'pending_payment' => ['count' => 3, 'oldest' => null, 'amount' => 90.0, 'locations' => 0],
            'complete' => ['count' => 4, 'oldest' => null, 'amount' => 0.0, 'locations' => 2],
            'payment_review' => ['count' => 0, 'oldest' => null, 'amount' => 0.0, 'locations' => 0],
        ];
        $counts = $this->createMock(OrderViewCounts::class);
        $counts->expects(self::exactly(4))->method('totals')->willReturnCallback(
            static function (array $snapshot, ?int $storeId) use ($totals): array {
                self::assertSame(3, $storeId);
                return $totals[$snapshot['filters']['status']];
            }
        );

        $tiles = $this->tiles($counts)->getTiles($views, 3);

        self::assertSame(['p.to_ship', 'p.awaiting_payment', 'p.pickup', 'p.failed_payments'], array_column($tiles, 'ref'));
        self::assertSame(['To ship', 'Awaiting payment', 'Collect', 'Failed payments'], array_column($tiles, 'label'));
        self::assertSame([2, 3, 4, 0], array_column($tiles, 'count'));
        self::assertSame(['oldest 6 days', '90.00', '2 stores', 'None'], array_column($tiles, 'note'));
        self::assertSame(['warning', 'neutral', 'neutral', 'neutral'], array_column($tiles, 'tone'));
    }

    public function testViewsThatCannotBeCountedHaveNoTile(): void
    {
        $counts = $this->createStub(OrderViewCounts::class);
        $counts->method('totals')->willReturn(null);

        self::assertSame([], $this->tiles($counts)->getTiles([
            'p.to_ship' => ['ref' => 'p.to_ship', 'label' => 'To ship', 'snapshot' => ['search' => 'x']],
        ]));
    }

    private function tiles(OrderViewCounts $counts): OrderStatusTiles
    {
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('date')->willReturnCallback(
            static fn ($date = null): \DateTime => $date instanceof \DateTime ? clone $date : new \DateTime('2026-01-10 08:00:00')
        );
        $price = $this->createStub(PriceCurrencyInterface::class);
        $price->method('format')->willReturnCallback(static fn (float $amount): string => number_format($amount, 2));

        return (new ObjectManager($this))->getObject(OrderStatusTiles::class, [
            'counts' => $counts, 'timezone' => $timezone, 'price' => $price,
        ]);
    }
}
