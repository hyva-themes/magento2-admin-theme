<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid\View;

use Hyva\AdminCompatibility\Model\Grid\View\GridViews;
use Hyva\AdminCompatibility\Model\Grid\View\SharedViews;
use Hyva\AdminCompatibility\Model\Grid\View\Snapshot;
use Hyva\AdminCompatibility\Model\Grid\View\ViewEditor;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ViewEditorTest extends TestCase
{
    private GridViews&MockObject $views;
    private SharedViews&MockObject $shared;
    private array $personal = [];
    private bool $canShare = false;

    protected function setUp(): void
    {
        $this->views = $this->createMock(GridViews::class);
        $this->views->method('canShare')->willReturnCallback(fn (): bool => $this->canShare);
        $this->views->method('personal')->willReturnCallback(fn (): array => $this->personal);
        $this->views->method('savePersonal')->willReturnCallback(function (string $namespace, array $listing): void {
            $this->personal = $listing;
        });
        $this->views->method('find')->willReturnCallback(fn (string $namespace, string $ref): ?array => $this->view($ref));
        $this->shared = $this->createMock(SharedViews::class);
        $this->shared->method('forListing')->willReturn([]);
    }

    public function testEveryoneCanKeepPersonalViews(): void
    {
        $result = $this->editor()->run('sales_order_grid', 'create', [
            'label' => '  Late   orders ',
            'snapshot' => ['filters' => ['status' => 'processing']],
        ]);

        self::assertMatchesRegularExpression('/\Au\.v[a-z0-9]{11}\z/', $result['ref']);
        self::assertSame(
            ['label' => 'Late orders', 'snapshot' => ['filters' => ['status' => 'processing']]],
            $this->personal['views'][substr($result['ref'], 2)]
        );
    }

    public function testTeamChangesNeedTheSharePermission(): void
    {
        $this->shared->expects(self::never())->method('create');
        $this->shared->expects(self::never())->method('update');
        $this->shared->expects(self::never())->method('delete');
        $attempts = [
            ['create', ['label' => 'Team', 'snapshot' => [], 'share' => true]],
            ['update', ['ref' => 'p.to_ship', 'snapshot' => []]],
            ['rename', ['ref' => 's.4', 'label' => 'Renamed']],
            ['delete', ['ref' => 's.4']],
            ['share', ['ref' => 'u.v1']],
            ['reset', ['ref' => 'p.pickup']],
            ['reorder', ['refs' => ['s.4']]],
        ];
        foreach ($attempts as [$action, $params]) {
            try {
                $this->editor()->run('sales_order_grid', $action, $params);
                self::fail($action . ' changed a team view without permission.');
            } catch (AuthorizationException) {
                self::assertTrue(true);
            }
        }
    }

    public function testChangingAPreMadeViewStoresTheTeamsVersion(): void
    {
        $this->canShare = true;
        $this->shared->expects(self::once())->method('create')
            ->with('sales_order_grid', 'to_ship', 'Ready to ship', ['filters' => ['status' => 'processing']], null)
            ->willReturn(9);

        $result = $this->editor()->run('sales_order_grid', 'rename', ['ref' => 'p.to_ship', 'label' => 'Ready to ship']);

        self::assertSame('p.to_ship', $result['ref']);
    }

    public function testMakePersonalCopiesAndHidesButNeverDeletesTheTeamView(): void
    {
        $this->canShare = true;
        $this->personal = ['default' => 's.4'];
        $this->shared->expects(self::never())->method('delete');

        $result = $this->editor()->run('sales_order_grid', 'personal', ['ref' => 's.4']);

        $id = substr($result['ref'], 2);
        self::assertSame('Team view', $this->personal['views'][$id]['label']);
        self::assertSame(['s.4'], $this->personal['hidden']);
        self::assertSame($result['ref'], $this->personal['default']);
    }

    public function testPreMadeViewsAreHiddenNotDeleted(): void
    {
        $this->canShare = true;
        $this->personal = ['default' => 'p.pickup'];

        try {
            $this->editor()->run('sales_order_grid', 'delete', ['ref' => 'p.pickup']);
            self::fail('A pre-made view was deleted.');
        } catch (LocalizedException $exception) {
            self::assertNotInstanceOf(AuthorizationException::class, $exception);
        }
        $this->editor()->run('sales_order_grid', 'hide', ['ref' => 'p.pickup']);

        self::assertSame(['hidden' => ['p.pickup']], $this->personal);
    }

    public function testRejectsUnknownActionsListingsAndSnapshots(): void
    {
        foreach ([['bad listing!', 'create'], ['sales_order_grid', 'export']] as [$namespace, $action]) {
            try {
                $this->editor()->run($namespace, $action, ['label' => 'x', 'snapshot' => []]);
                self::fail('Accepted ' . $namespace . '/' . $action);
            } catch (LocalizedException) {
                self::assertTrue(true);
            }
        }
        $this->expectException(LocalizedException::class);
        $this->editor()->run('sales_order_grid', 'create', ['label' => 'x', 'snapshot' => ['pageSize' => 'all']]);
    }

    private function editor(): ViewEditor
    {
        return new ViewEditor($this->views, $this->shared, new Snapshot(), $this->createStub(Session::class));
    }

    private function view(string $ref): ?array
    {
        $base = [
            'ref' => $ref, 'code' => null, 'id' => null, 'shared' => false, 'overridden' => false, 'hidden' => false,
            'default' => false, 'countProvider' => null, 'snapshot' => ['filters' => ['status' => 'processing']],
        ];
        return match ($ref) {
            'p.to_ship' => ['kind' => 'premade', 'label' => 'To ship', 'code' => 'to_ship', 'shared' => true] + $base,
            'p.pickup' => ['kind' => 'premade', 'label' => 'Pickup', 'code' => 'pickup', 'shared' => true, 'overridden' => true,
                'id' => 7, 'original' => ['label' => 'Pickup']] + $base,
            's.4' => ['kind' => 'shared', 'label' => 'Team view', 'id' => 4, 'shared' => true] + $base,
            'u.v1' => ['kind' => 'personal', 'label' => 'Mine', 'id' => 'v1'] + $base,
            default => null,
        };
    }
}
