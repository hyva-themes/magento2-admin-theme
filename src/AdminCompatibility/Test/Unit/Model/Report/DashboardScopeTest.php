<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Report;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Hyva\AdminCompatibility\Model\Report\DashboardPage;
use Hyva\AdminShell\Model\CurrentAdminRole;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Design\ThemeInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * A role restricted to some stores keeps Magento's dashboard, whose report collections the scope modules filter.
 */
class DashboardScopeTest extends TestCase
{
    public function testARoleRestrictedByAdvancedAdminPermissionsKeepsTheOriginalDashboard(): void
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturnCallback(
            static fn (string $name): bool => $name === 'Hyva_AdvancedAdminPermissionsScope'
        );
        $resolver = new class {
            public function getAllowedScopes(): object
            {
                return new class {
                    public function isRestricted(): bool
                    {
                        return true;
                    }

                    public function getStoreIds(): array
                    {
                        return [1];
                    }
                };
            }
        };
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturn($resolver);
        $scope = new AdminStoreScope(
            $modules,
            $this->createStub(Session::class),
            $objects,
            $this->createStub(CurrentAdminRole::class)
        );
        $this->assertSame([1], $scope->storeIds());

        $arguments = [];
        foreach ((new ReflectionClass(DashboardPage::class))->getConstructor()->getParameters() as $parameter) {
            $type = $parameter->getType()->getName();
            $arguments[] = $type === AdminStoreScope::class ? $scope : $this->createStub($type);
        }
        $page = new DashboardPage(...$arguments);
        // The scope decides before the request is read, so no report is prepared for a restricted role.
        $request = $this->createMock(Http::class);
        $request->expects($this->never())->method('getParam');

        $this->assertFalse($page->prepareForTheme($request, $this->createStub(ThemeInterface::class)));
    }
}
