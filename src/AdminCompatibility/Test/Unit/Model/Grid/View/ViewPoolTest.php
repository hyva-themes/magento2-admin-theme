<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid\View;

use Hyva\AdminCompatibility\Model\Grid\View\Snapshot;
use Hyva\AdminCompatibility\Model\Grid\View\ViewCountProviderInterface;
use Hyva\AdminCompatibility\Model\Grid\View\ViewPool;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ViewPoolTest extends TestCase
{
    public function testDeclarationsBecomeSortedViewsWithTheirSnapshotInShape(): void
    {
        $counts = $this->createStub(ViewCountProviderInterface::class);
        // As merged from di.xml: numbers are strings and arrays are keyed by item name.
        $pool = new ViewPool(new Snapshot(), $this->createStub(LoggerInterface::class), ['sales_order_grid' => [
            'all' => ['countProvider' => $counts],
            'late' => ['label' => 'Late', 'sortOrder' => '20', 'snapshot' => [
                'pageSize' => '50',
                'columns' => ['first' => 'increment_id', 'second' => 'status'],
                'sorting' => ['direction' => 'asc', 'field' => 'created_at'],
            ]],
            'to_ship' => [
                'label' => 'To ship',
                'sortOrder' => '10',
                'countProvider' => $counts,
                'snapshot' => ['filters' => ['status' => 'processing']],
            ],
        ]]);

        $views = $pool->get('sales_order_grid');

        self::assertSame(['to_ship', 'late'], array_keys($views));
        self::assertSame(['filters' => ['status' => 'processing']], $views['to_ship']['snapshot']);
        self::assertSame($counts, $views['to_ship']['countProvider']);
        self::assertSame([
            'sorting' => ['field' => 'created_at', 'direction' => 'asc'],
            'pageSize' => 50,
            'columns' => ['increment_id', 'status'],
        ], $views['late']['snapshot']);
        self::assertNull($views['late']['countProvider']);
        self::assertSame($counts, $pool->allCounts('sales_order_grid'));
        self::assertTrue($pool->has('sales_order_grid', 'late'));
        self::assertSame([], $pool->get('cms_page_listing'));
        self::assertNull($pool->allCounts('cms_page_listing'));
    }

    public function testDisabledAndInvalidDeclarationsAreLeftOut(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(4))->method('debug');
        $pool = new ViewPool(new Snapshot(), $logger, ['listing' => [
            'removed' => ['label' => 'Removed', 'disabled' => true],
            'Bad Code' => ['label' => 'Bad'],
            'nameless' => ['label' => ' '],
            'broken' => ['label' => 'Broken', 'snapshot' => ['filters' => ['status' => ['any' => 'x']]]],
            'counted' => ['label' => 'Counted', 'countProvider' => new \stdClass()],
            'kept' => ['label' => 'Kept'],
        ]]);

        self::assertSame(['kept'], array_keys($pool->get('listing')));
        self::assertSame([], $pool->get('listing')['kept']['snapshot']);
    }
}
