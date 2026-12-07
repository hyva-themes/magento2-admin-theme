<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model;

use Hyva\AdminShell\Block\Menu;
use Hyva\AdminShell\Model\CurrentAdminRole;
use Hyva\AdminShell\Model\RecentPagePermissions;
use Hyva\AdminShell\ViewModel\RecentPages;
use Magento\Authorization\Model\Role;
use Magento\Authorization\Model\RoleFactory;
use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Acl\Data\CacheInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\DataObject;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Page\Config;
use Magento\Framework\View\Page\Title;
use Magento\User\Model\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class RecentPagesTest extends TestCase
{
    public static function histories(): array
    {
        $entry = ['route' => 'sales/order/view', 'params' => ['id' => 21], 'label' => 'Order 21', 'context' => 'Orders'];
        return [
            'legacy history' => [['page:21' => $entry], 'new', false],
            'narrowed permissions' => [['permissions' => 'old', 'entries' => ['page:21' => $entry]], 'new', false],
            'unverified role' => [['permissions' => 'old', 'entries' => ['page:21' => $entry]], null, false],
            'unchanged permissions' => [['permissions' => 'same', 'entries' => ['page:21' => $entry]], 'same', true],
        ];
    }

    #[DataProvider('histories')]
    public function testHistoryOnlyReplaysEntriesForCurrentPermissions(array $history, ?string $permissions, bool $allowed): void
    {
        $scope = $this->createStub(RecentPagePermissions::class);
        $scope->method('fingerprint')->willReturn($permissions);
        $session = $this->createStub(Session::class);
        $session->method('isLoggedIn')->willReturn(true);
        $session->method('getData')->willReturn($history);
        $user = $this->createStub(User::class);
        $saved = null;
        $session->method('__call')->willReturnCallback(static function ($method, $args) use ($user, &$saved) {
            if ($method === 'getUser') {
                return $user;
            }
            $saved = $method === 'setData' ? $args[1] : [];
            return null;
        });
        $urls = $this->createMock(UrlInterface::class);
        $urls->expects($allowed ? self::once() : self::never())->method('getUrl')->willReturn('signed-url');
        $view = new RecentPages($this->createStub(Http::class), $session, $urls, $this->createStub(Config::class), $scope);
        $entries = $view->getHistory($this->createStub(Menu::class))['entries'];
        self::assertSame($allowed ? ['Order 21'] : [], array_column($entries, 'label'));
        self::assertSame($allowed, !empty($saved['entries']));
    }

    public function testThePageNotFoundIsNotRecorded(): void
    {
        $scope = $this->createStub(RecentPagePermissions::class);
        $scope->method('fingerprint')->willReturn('same');
        $session = $this->createStub(Session::class);
        $session->method('isLoggedIn')->willReturn(true);
        $session->method('getData')->willReturn(null);
        $user = $this->createStub(User::class);
        $session->method('__call')->willReturnCallback(static fn ($method) => $method === 'getUser' ? $user : null);
        $request = $this->createStub(Http::class);
        $request->method('isGet')->willReturn(true);
        $request->method('getRouteName')->willReturn('adminhtml');
        $request->method('getControllerName')->willReturn('noroute');
        $request->method('getActionName')->willReturn('index');
        $request->method('getUserParams')->willReturn([]);
        $request->method('getQueryValue')->willReturn([]);
        $title = $this->createStub(Title::class);
        $title->method('getShortHeading')->willReturn('Page not found');
        $page = $this->createStub(Config::class);
        $page->method('getTitle')->willReturn($title);
        $view = new RecentPages($request, $session, $this->createStub(UrlInterface::class), $page, $scope);

        self::assertSame(['current' => null, 'entries' => []], $view->getHistory($this->createStub(Menu::class)));
    }

    public function testFingerprintUsesCurrentRulesAndReusesCachedDigestAcrossSessions(): void
    {
        $modules = $this->createStub(Manager::class);
        $db = $this->createStub(AdapterInterface::class);
        $revision = 10;
        $permission = 'allow';
        $ruleReads = 0;
        $revisionSelect = false;
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnCallback(static function ($table) use (&$revisionSelect, $select) {
            $revisionSelect = is_array($table);
            return $select;
        });
        foreach (['where', 'joinLeft', 'group', 'order'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $db->method('select')->willReturn($select);
        $db->method('fetchAll')->willReturnCallback(static function () use (&$revisionSelect, &$permission, &$revision, &$ruleReads) {
            if ($revisionSelect) {
                return [['role_id' => 2, 'parent_id' => 0, 'revision' => $revision]];
            }
            ++$ruleReads;
            return [['role_id' => 2, 'resource_id' => 'example', 'privileges' => '', 'permission' => $permission]];
        });
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($db);
        $resource->method('getTableName')->willReturnArgument(0);
        $cache = $this->createStub(CacheInterface::class);
        $digests = [];
        $cache->method('load')->willReturnCallback(static function ($key) use (&$digests) {
            return $digests[$key] ?? false;
        });
        $cache->method('save')->willReturnCallback(static function ($value, $key) use (&$digests) {
            $digests[$key] = $value;
            return true;
        });
        $user = $this->createStub(User::class);
        $user->method('getAclRole')->willReturn(2);
        $user->method('getRoles')->willReturn([2]);
        $scope = new RecentPagePermissions(
            $modules,
            $this->createStub(CurrentAdminRole::class),
            $resource,
            $cache,
            $this->createStub(ObjectManagerInterface::class),
            new NullLogger()
        );
        $first = $scope->fingerprint($user);
        self::assertNotNull($first);
        self::assertSame($first, $scope->fingerprint(clone $user));
        self::assertSame(1, $ruleReads);
        ++$revision;
        self::assertSame($first, $scope->fingerprint($user));
        ++$revision;
        $permission = 'deny';
        $new = $scope->fingerprint(clone $user);
        self::assertNotNull($new);
        self::assertNotSame($first, $new);
        self::assertSame($new, $scope->fingerprint($user));
    }

    public function testStoreRestrictionsAndActiveNegativeRolesAffectHistory(): void
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturnCallback(static fn (string $module) => str_starts_with($module, 'Hyva_'));
        $scopes = new class (['website_ids' => [1], 'store_ids' => [3, 4]]) extends DataObject {
            public function isRestricted(): bool
            {
                return true;
            }
        };
        $roles = new class (['held_role_ids' => [2, 3], 'active' => [2, 3]]) extends DataObject {
            public function getGrantingRoleIds(array $denies): array
            {
                return array_diff($this->getActive(), $denies);
            }
        };
        $negative = new DataObject(['restrictive_role_ids' => []]);
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturnMap([
            [\Hyva\AdvancedAdminPermissionsScope\Model\AdminScopeResolver::class, new DataObject(['allowed_scopes' => $scopes])],
            [\Hyva\AdvancedAdminPermissions\Model\Authorization\RoleSetPool::class, new DataObject(['role_set' => $roles])],
            [\Hyva\AdvancedAdminPermissions\Model\RestrictiveRoleRegistry::class, $negative],
        ]);
        $select = $this->createStub(Select::class);
        foreach (['from', 'joinLeft', 'group'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $ids = [];
        $select->method('where')->willReturnCallback(static function ($condition, $values) use (&$ids, $select) {
            $ids = $values;
            return $select;
        });
        $db = $this->createStub(AdapterInterface::class);
        $db->method('select')->willReturn($select);
        $db->method('fetchAll')->willReturnCallback(static function () use (&$ids) {
            return array_map(static fn ($id) => ['role_id' => $id, 'parent_id' => 0, 'revision' => 1], $ids);
        });
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($db);
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturn(str_repeat('a', 64));
        $scope = new RecentPagePermissions($modules, $this->createStub(CurrentAdminRole::class), $resource, $cache, $objects, new NullLogger());
        $user = $this->createStub(User::class);
        $initial = $scope->fingerprint($user);
        self::assertNotNull($initial);
        $scopes->setStoreIds([4, 3]);
        self::assertSame($initial, $scope->fingerprint($user));
        $scopes->setWebsiteIds([8]);
        self::assertNotSame($initial, $scope->fingerprint($user));
        $scopes->setWebsiteIds([1])->setStoreIds([3]);
        self::assertNotSame($initial, $scope->fingerprint($user));
        $scopes->setStoreIds([3, 4]);
        $roles->setActive([2]);
        $expired = $scope->fingerprint($user);
        self::assertNotNull($expired);
        self::assertNotSame($initial, $expired);
        $negative->setRestrictiveRoleIds([3]);
        self::assertNotSame($expired, $scope->fingerprint($user));
    }

    public function testFreshAdobeRoleIsSharedWithinOneRequest(): void
    {
        $role = $this->createStub(Role::class);
        $role->method('getId')->willReturn(4);
        $role->method('load')->willReturnSelf();
        $factory = $this->createMock(RoleFactory::class);
        $factory->expects(self::exactly(2))->method('create')->willReturn($role);
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(7);
        $user->method('getRoles')->willReturn([4]);
        $current = new CurrentAdminRole($factory);
        self::assertSame($role, $current->get($user));
        self::assertSame($role, $current->get($user));
        $current->_resetState();
        self::assertSame($role, $current->get($user));
    }
}
