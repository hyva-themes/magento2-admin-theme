<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid\View;

use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;
use Hyva\AdminCompatibility\Model\Grid\View\Snapshot;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SnapshotTest extends TestCase
{
    private const DEFAULTS = [
        'sorting' => ['field' => 'created_at', 'direction' => 'desc'],
        'pageSize' => 20,
        'columns' => ['created_at', 'billing_name', 'status'],
    ];

    public function testNormaliseKeepsTheStrictShapeAndDropsEmptyParts(): void
    {
        self::assertSame([
            'filters' => ['status' => 'processing', 'created_at' => ['from' => '2026-01-01']],
            'search' => 'jane',
            'sorting' => ['field' => 'created_at', 'direction' => 'asc'],
            'pageSize' => 50,
            'columns' => ['status', 'billing_name'],
        ], (new Snapshot())->normalise([
            'filters' => ['status' => 'processing', 'created_at' => ['from' => '2026-01-01', 'to' => ''], 'store_id' => ''],
            'search' => ' jane ',
            'sorting' => ['field' => 'created_at', 'direction' => 'asc'],
            'pageSize' => 50,
            'columns' => ['status', 'billing_name', 'status'],
        ]));
        self::assertSame([], (new Snapshot())->normalise(['search' => '  ']));
    }

    public static function invalidSnapshots(): array
    {
        return [
            'unknown key' => [['grid' => []]],
            'filter key' => [['filters' => ['a b' => 'x']]],
            'filter value' => [['filters' => ['status' => 5]]],
            'range bound' => [['filters' => ['created_at' => ['since' => '2026-01-01']]]],
            'long value' => [['filters' => ['status' => str_repeat('x', 201)]]],
            'too many filters' => [['filters' => array_fill_keys(array_map(static fn (int $i): string => 'f' . $i, range(1, 21)), 'x')]],
            'sort direction' => [['sorting' => ['field' => 'status', 'direction' => 'up']]],
            'sort shape' => [['sorting' => ['field' => 'status']]],
            'page size' => [['pageSize' => 1000]],
            'page size type' => [['pageSize' => '20']],
            'columns map' => [['columns' => ['a' => 'status']]],
            'column name' => [['columns' => ['status;drop']]],
            'not an array' => ['status'],
        ];
    }

    #[DataProvider('invalidSnapshots')]
    public function testNormaliseRejectsAnythingElse(mixed $raw): void
    {
        self::assertNull((new Snapshot())->normalise($raw));
    }

    public function testFromStateKeepsOnlyWhatDiffersFromTheDefaults(): void
    {
        $snapshots = new Snapshot();
        $query = [
            'filters' => ['status' => 'pending'],
            'search' => '',
            'sorting' => self::DEFAULTS['sorting'],
            'paging' => ['current' => 3, 'pageSize' => 20],
        ];

        self::assertSame(['filters' => ['status' => 'pending']], $snapshots->fromState($query, null, self::DEFAULTS));
        self::assertSame(
            ['filters' => ['status' => 'pending']],
            $snapshots->fromState($query, self::DEFAULTS['columns'], self::DEFAULTS)
        );
        self::assertSame([
            'filters' => ['status' => 'pending'],
            'sorting' => ['field' => 'grand_total', 'direction' => 'asc'],
            'pageSize' => 50,
            'columns' => ['status', 'created_at'],
        ], $snapshots->fromState(
            ['sorting' => ['field' => 'grand_total', 'direction' => 'asc'], 'paging' => ['pageSize' => 50]] + $query,
            ['status', 'created_at'],
            self::DEFAULTS
        ));
    }

    public function testMatchesFillsWhatASnapshotLeavesOutWithTheDefaults(): void
    {
        $snapshots = new Snapshot();

        self::assertTrue($snapshots->matches(['sorting' => self::DEFAULTS['sorting']], [], self::DEFAULTS));
        self::assertTrue($snapshots->matches(['columns' => self::DEFAULTS['columns']], [], self::DEFAULTS));
        self::assertTrue($snapshots->matches(
            ['filters' => ['a' => '1', 'b' => ['to' => '5', 'from' => '2']]],
            ['filters' => ['b' => ['from' => '2', 'to' => '5'], 'a' => '1']],
            self::DEFAULTS
        ));
        self::assertFalse($snapshots->matches(['filters' => ['status' => 'pending']], [], self::DEFAULTS));
        self::assertFalse($snapshots->matches([], ['columns' => ['status', 'created_at', 'billing_name']], self::DEFAULTS));
        self::assertFalse($snapshots->matches(['pageSize' => 50], [], self::DEFAULTS));
    }

    public function testRestrictDropsWhatTheListingDoesNotDeclare(): void
    {
        $snapshot = [
            'filters' => ['status' => 'processing', 'gone' => 'x', 'created_at' => 'today', 'grand_total' => ['from' => '5']],
            'search' => 'jane',
            'sorting' => ['field' => 'billing_name', 'direction' => 'asc'],
            'columns' => ['status', 'gone', 'billing_name'],
        ];
        $listing = [
            'filters' => ['status' => 'select', 'created_at' => 'dateRange', 'grand_total' => 'textRange'],
            'sortable' => ['billing_name' => false, 'status' => true],
            'columns' => ['status' => true, 'billing_name' => true],
            'searchable' => false,
        ];

        self::assertSame([
            'filters' => ['status' => 'processing', 'grand_total' => ['from' => '5']],
            'columns' => ['status', 'billing_name'],
        ], (new Snapshot())->restrict($snapshot, $listing));
    }

    public function testToParamsNamesTheWholeState(): void
    {
        $snapshots = new Snapshot();

        self::assertSame([
            'sorting' => self::DEFAULTS['sorting'],
            'paging' => ['current' => 1, 'pageSize' => 20],
        ], $snapshots->toParams([], self::DEFAULTS));
        self::assertSame([
            'filters' => ['status' => 'processing'],
            'search' => 'jane',
            'sorting' => ['field' => 'created_at', 'direction' => 'asc'],
            'paging' => ['current' => 1, 'pageSize' => 50],
            UiBookmarks::COLUMNS => 'status,created_at',
        ], $snapshots->toParams([
            'filters' => ['status' => 'processing'],
            'search' => 'jane',
            'sorting' => ['field' => 'created_at', 'direction' => 'asc'],
            'pageSize' => 50,
            'columns' => ['status', 'created_at'],
        ], self::DEFAULTS));
        self::assertSame('-', $snapshots->toParams(['columns' => []], self::DEFAULTS)[UiBookmarks::COLUMNS]);
    }
}
