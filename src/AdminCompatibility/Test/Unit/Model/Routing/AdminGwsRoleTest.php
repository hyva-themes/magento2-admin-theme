<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Routing;

use Hyva\AdminCompatibility\Model\Routing\AdminGwsRole;
use Magento\Authorization\Model\Role;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\System\Store as SystemStore;
use Magento\User\Model\User;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class AdminGwsRoleTest extends TestCase
{
    public function testDoesNothingWithoutTheModule(): void
    {
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects($this->never())->method('get');

        $this->initializer(false, $objects, $this->createMock(SystemStore::class))->beforeRoutePreparation();

        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects($this->never())->method('get');

        $this->assertFalse($this->initializer(false, $objects, $this->createMock(SystemStore::class))->isRestricted());
    }

    public function testAppliesALimitedRoleAsMagentosPredispatchDoes(): void
    {
        $gws = $this->gws(false);
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects($this->once())->method('get')->with('Magento\AdminGws\Model\Role')->willReturn($gws);
        $systemStore = $this->createMock(SystemStore::class);
        $systemStore->expects($this->once())->method('setIsAdminScopeAllowed')->with(false);
        $systemStore->expects($this->once())->method('reload');

        $this->initializer(true, $objects, $systemStore)->beforeRoutePreparation();

        $this->assertInstanceOf(Role::class, $gws->role);
    }

    public function testLeavesTheStoreListsOfAnUnlimitedRole(): void
    {
        $gws = $this->gws(true);
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->method('get')->willReturn($gws);
        $systemStore = $this->createMock(SystemStore::class);
        $systemStore->expects($this->never())->method('setIsAdminScopeAllowed');

        $this->initializer(true, $objects, $systemStore)->beforeRoutePreparation();

        $this->assertInstanceOf(Role::class, $gws->role);
    }

    public function testIsRestrictedForARoleLimitedToWebsites(): void
    {
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->method('get')->willReturnOnConsecutiveCalls($this->gws(false), $this->gws(true));
        $initializer = $this->initializer(true, $objects, $this->createMock(SystemStore::class));

        $this->assertTrue($initializer->isRestricted());
        $this->assertFalse($initializer->isRestricted());
    }

    public function testARestrictedRoleOpensOnlyItsStoresAndExplicitWebsitesNeverTheDefault(): void
    {
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->method('get')->willReturn($this->gws(false, [2], [3]));
        $role = $this->initializer(true, $objects, $this->createMock(SystemStore::class));

        $this->assertTrue($role->allowsScope('stores', 3));
        $this->assertFalse($role->allowsScope('stores', 4));
        $this->assertTrue($role->allowsScope('websites', 2));
        $this->assertFalse($role->allowsScope('websites', 1));
        $this->assertFalse($role->allowsScope('default'));
        $this->assertFalse($role->allowsScope('websites', 0));
    }

    public function testAnUnrestrictedRoleOrMagentoOpenSourceOpensEveryScope(): void
    {
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->method('get')->willReturn($this->gws(true));
        $this->assertTrue($this->initializer(true, $objects, $this->createMock(SystemStore::class))->allowsScope('default'));

        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects($this->never())->method('get');
        $open = $this->initializer(false, $objects, $this->createMock(SystemStore::class));
        $this->assertTrue($open->allowsScope('default'));
        $this->assertTrue($open->allowsScope('websites', 9));
    }

    private function initializer(bool $enabled, ObjectManagerInterface $objects, SystemStore $systemStore): AdminGwsRole
    {
        $modules = $this->createMock(Manager::class);
        $modules->method('isEnabled')->with('Magento_AdminGws')->willReturn($enabled);
        $role = $this->createMock(Role::class);
        $role->method('__call')->willReturnMap([['getGwsDataIsset', [], true]]);
        $user = $this->createMock(User::class);
        $user->method('getRole')->willReturn($role);
        $session = $this->createMock(Session::class);
        $session->method('isLoggedIn')->willReturn(true);
        $session->method('__call')->willReturnCallback(static fn (string $method) => $method === 'getUser' ? $user : null);

        return new AdminGwsRole($modules, $session, $objects, $this->createMock(StoreManagerInterface::class), $systemStore);
    }

    /** Magento_AdminGws's role: explicit websites and store views, compared loosely as Magento does. */
    private function gws(bool $all, array $websites = [], array $stores = []): object
    {
        return new class ($all, $websites, $stores) {
            public ?object $role = null;

            public function __construct(private readonly bool $all, private readonly array $websites, private readonly array $stores)
            {
            }

            public function hasWebsiteAccess($id, $explicit = false): bool
            {
                return $explicit && in_array($id, $this->websites);
            }

            public function hasStoreAccess($id): bool
            {
                return in_array($id, $this->stores);
            }

            public function setAdminRole(object $role): void
            {
                $this->role = $role;
            }

            public function getIsAll(): bool
            {
                return $this->all;
            }
        };
    }
}
