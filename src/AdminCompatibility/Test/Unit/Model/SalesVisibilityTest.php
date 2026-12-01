<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Hyva\AdminCompatibility\Model\Sales\TrackingDetails;
use Hyva\AdminShell\Model\CurrentAdminRole;
use Magento\Authorization\Model\Role;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Sales\Api\ShipmentTrackRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Shipment;
use Magento\Sales\Model\Order\Shipment\Track;
use Magento\Shipping\Model\Info;
use Magento\Shipping\Model\InfoFactory;
use Magento\User\Model\User;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class SalesVisibilityTest extends TestCase
{
    public static function scopes(): array
    {
        return [
            'open source' => [null, null, null],
            'unrestricted Commerce' => [['gws_is_all' => true, 'gws_data_isset' => true], null, null],
            'unresolved Commerce role' => [[], null, []],
            'Commerce role' => [['gws_is_all' => false, 'gws_data_isset' => true, 'gws_stores' => ['2', '3']], null, [2, 3]],
            'Hyva role' => [null, [1, 2], [1, 2]],
            'both roles' => [['gws_is_all' => false, 'gws_data_isset' => true, 'gws_stores' => [2, 3]], [1, 2], [2]],
            'no granted stores' => [null, [], []],
        ];
    }

    #[DataProvider('scopes')]
    public function testEffectiveStores(?array $commerce, ?array $hyva, ?array $expected): void
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturnMap([
            ['Magento_AdminGws', $commerce !== null], ['Hyva_AdvancedAdminPermissionsScope', $hyva !== null],
        ]);
        $user = $this->createMock(User::class);
        $user->method('getAclRole')->willReturn(12);
        $user->expects(self::never())->method('getRole');
        $session = $this->createStub(Session::class);
        $session->method('__call')->willReturn($user);
        $roles = $this->createMock(CurrentAdminRole::class);
        $role = $this->createStub(Role::class);
        $role->method('getId')->willReturn(12);
        $scopeData = new DataObject($commerce ?? []);
        $role->method('__call')->willReturnCallback($scopeData->__call(...));
        $roles->expects($commerce !== null ? self::once() : self::never())->method('get')->with($user)->willReturn($role);
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturn(new DataObject(['allowed_scopes' => new class (['store_ids' => $hyva]) extends DataObject {
            public function isRestricted(): bool
            {
                return $this->getStoreIds() !== null;
            }
        }]));

        self::assertSame($expected, (new AdminStoreScope($modules, $session, $objects, $roles))->storeIds());
    }

    #[DataProvider('reassignedRoles')]
    public function testChangedCommerceAssignmentCannotUseSessionGrants(?int $assignedId): void
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(true);
        $user = $this->createMock(User::class);
        $user->expects(self::never())->method('getRole');
        $session = $this->createStub(Session::class);
        $session->method('__call')->willReturn($user);
        $roles = $this->createStub(CurrentAdminRole::class);
        $role = $this->createStub(Role::class);
        $role->method('getId')->willReturn($assignedId);
        $user->method('getAclRole')->willReturn(12);
        $roles->method('get')->willReturn($assignedId === null ? null : $role);
        $scope = new AdminStoreScope($modules, $session, $this->createStub(ObjectManagerInterface::class), $roles);
        self::assertSame([], $scope->storeIds());
    }

    public static function reassignedRoles(): array
    {
        return ['removed' => [null], 'reassigned' => [15]];
    }

    public static function trackingScopes(): array
    {
        return [
            'visible shipment and order' => [3, 3, [3], true],
            'hidden shipment and order' => [2, 2, [3], false],
            'hidden parent order' => [3, 2, [3], false],
            'unrestricted' => [2, 2, null, true],
        ];
    }

    #[DataProvider('trackingScopes')]
    public function testTrackRequiresAccessToItsShipmentAndOrder(
        int $shipmentStore,
        int $orderStore,
        ?array $stores,
        bool $allowed
    ): void {
        $request = $this->createStub(Http::class);
        $request->method('isGet')->willReturn(true);
        $request->method('getParam')->willReturnMap([['kind', null, 'track'], ['id', null, '1'], ['shipment_id', null, '2']]);
        $acl = $this->createStub(AuthorizationInterface::class);
        $acl->method('isAllowed')->willReturn(true);
        $scope = $this->createStub(AdminStoreScope::class);
        $scope->method('storeIds')->willReturn($stores);
        $order = $this->createStub(Order::class);
        $order->method('getEntityId')->willReturn(3);
        $order->method('getStoreId')->willReturn($orderStore);
        $shipment = $this->createStub(Shipment::class);
        $shipment->method('getEntityId')->willReturn(2);
        $shipment->method('getStoreId')->willReturn($shipmentStore);
        $shipment->method('getOrderId')->willReturn(3);
        $shipment->method('getOrder')->willReturn($order);
        $track = $this->createStub(Track::class);
        $track->method('getEntityId')->willReturn(1);
        $track->method('getParentId')->willReturn(2);
        $track->method('getOrderId')->willReturn(3);
        $track->method('getShipment')->willReturn($shipment);
        $tracks = $this->createStub(ShipmentTrackRepositoryInterface::class);
        $tracks->method('get')->willReturn($track);
        $info = $this->createStub(Info::class);
        $info->method('__call')->willReturnSelf();
        $info->method('getTrackingInfoByTrackId')->willReturn([]);
        $factory = $this->createMock(InfoFactory::class);
        $factory->expects($allowed ? self::once() : self::never())->method('create')->willReturn($info);

        $service = (new ObjectManager($this))->getObject(TrackingDetails::class, [
            'authorization' => $acl, 'tracks' => $tracks, 'info' => $factory, 'scope' => $scope,
        ]);
        self::assertSame($allowed, $service->getDetails($request) !== null);
    }
}
