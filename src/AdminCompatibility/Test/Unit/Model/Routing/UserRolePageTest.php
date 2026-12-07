<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Form\PermissionScope;
use Hyva\AdminCompatibility\Model\Form\RoleGwsScope;
use Hyva\AdminCompatibility\Model\Form\UserRoleDraft;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Routing\UserRolePage;
use Magento\Authorization\Model\Role;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Layout\ProcessorInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class UserRolePageTest extends TestCase
{
    public function testDeclinedTranslationLeavesTheRoleIdFreeForTheOriginalUsersGrid(): void
    {
        $registry = new Registry();
        $page = $this->page($registry);

        $this->assertFalse($page->prepareForTheme($this->request(), $this->createStub(ThemeInterface::class)));
        $this->assertNull($registry->registry('RID'));
    }

    public function testKeepsARoleIdRegisteredBeforeTranslation(): void
    {
        $registry = new Registry();
        $registry->register('RID', '7');
        $page = $this->page($registry, false);

        $this->assertFalse($page->prepareForTheme($this->request(), $this->createStub(ThemeInterface::class)));
        $this->assertSame('7', $registry->registry('RID'));
    }

    private function page(Registry $registry, bool $gridRegisters = true): UserRolePage
    {
        $role = new class extends Role {
            public function __construct()
            {
            }

            public function getId()
            {
                return '7';
            }

            public function getRoleType(): string
            {
                return 'G';
            }

            public function getUserType(): string
            {
                return '2';
            }
        };
        $registry->register('current_role', $role);

        $updates = $this->createStub(ProcessorFactory::class);
        $updates->method('create')->willReturn($this->createStub(ProcessorInterface::class));
        $layout = $this->createStub(LegacyLayout::class);
        // Rendering the role tabs builds Magento's users grid, which registers the role id.
        $layout->method('prepare')->willReturnCallback(static function () use ($registry, $gridRegisters): void {
            if ($gridRegisters) {
                $registry->register('RID', '7');
            }
        });
        $layout->method('getChildNames')->willReturn([]);
        $layouts = $this->createStub(LegacyLayoutFactory::class);
        $layouts->method('create')->willReturn($layout);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);

        return new UserRolePage(
            $this->request(),
            $authorization,
            $registry,
            $this->createStub(DesignInterface::class),
            $updates,
            $layouts,
            $this->createStub(LegacyFields::class),
            $this->createStub(PermissionScope::class),
            $this->createStub(LoggerInterface::class),
            $this->createStub(UserRoleDraft::class),
            new RoleGwsScope()
        );
    }

    private function request(): Http
    {
        $request = $this->createStub(Http::class);
        $request->method('isGet')->willReturn(true);
        $request->method('isAjax')->willReturn(false);
        $request->method('getFullActionName')->willReturn('adminhtml_user_role_editrole');
        $request->method('getParam')->willReturnMap([['rid', null, '7']]);

        return $request;
    }
}
