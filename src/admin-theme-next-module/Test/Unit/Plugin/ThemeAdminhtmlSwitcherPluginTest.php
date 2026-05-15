<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Test\Unit\Plugin;

use Hyva\AdminThemeNext\Plugin\ThemeAdminhtmlSwitcherPlugin;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Theme\Model\View\Design;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see ThemeAdminhtmlSwitcherPlugin}'s legacy-route allow-list.
 *
 * Asserts the public observable contract:
 *   - Routes listed in `forcedLegacyRoutes` ALWAYS render under
 *     `Magento/backend` (irrespective of auth state). This is the
 *     iframed-widget allow-list.
 *   - Routes listed in `fallbackRoutes` render under `Magento/backend` only
 *     when the admin is authenticated (matches the historical behaviour).
 *   - Unrelated routes pass through to the configured active theme.
 *   - Tests fake the request rather than booting Magento, per the issue brief.
 */
class ThemeAdminhtmlSwitcherPluginTest extends TestCase
{
    private const HYVA_THEME = 'Hyva/theme-admin-next';
    private const LEGACY_THEME = 'Magento/backend';

    public function testForcedLegacyRouteSwitchesToLegacyThemeForAuthenticatedAdmin(): void
    {
        $plugin = $this->buildPlugin(
            fullActionName: 'hyva_admin_next_editor_index',
            isAuthenticated: true,
            activeThemeConfig: self::HYVA_THEME,
            fallbackRoutes: [],
            forcedLegacyRoutes: ['hyva_admin_next_editor_index']
        );

        $result = $plugin->beforeSetDesignTheme($this->makeAdminhtmlDesign(), 'fallbackId', Area::AREA_ADMINHTML);

        $this->assertSame([self::LEGACY_THEME, Area::AREA_ADMINHTML], $result);
    }

    public function testForcedLegacyRouteSwitchesToLegacyThemeWhenAreaIsNull(): void
    {
        // Some callers (notably the legacy switcher chain) pass `area=null`.
        // The plugin must still apply when the Design subject reports adminhtml.
        $plugin = $this->buildPlugin(
            fullActionName: 'hyva_admin_next_editor_index',
            isAuthenticated: true,
            activeThemeConfig: self::HYVA_THEME,
            fallbackRoutes: [],
            forcedLegacyRoutes: ['hyva_admin_next_editor_index']
        );

        $result = $plugin->beforeSetDesignTheme($this->makeAdminhtmlDesign(), 'fallbackId', null);

        $this->assertSame([self::LEGACY_THEME, Area::AREA_ADMINHTML], $result);
    }

    public function testForcedLegacyRouteSwitchesToLegacyThemeEvenWithoutAuthSession(): void
    {
        // Iframed-widget controllers may be hit before the auth session is
        // fully primed (e.g. cross-iframe handoff). The forced allow-list
        // must beat the auth check.
        $plugin = $this->buildPlugin(
            fullActionName: 'hyva_admin_next_editor_index',
            isAuthenticated: false,
            activeThemeConfig: self::HYVA_THEME,
            fallbackRoutes: [],
            forcedLegacyRoutes: ['hyva_admin_next_editor_index']
        );

        $result = $plugin->beforeSetDesignTheme($this->makeAdminhtmlDesign(), 'fallbackId', Area::AREA_ADMINHTML);

        $this->assertSame([self::LEGACY_THEME, Area::AREA_ADMINHTML], $result);
    }

    public function testDownstreamModuleCanRegisterAdditionalForcedLegacyRoute(): void
    {
        // Simulates a downstream module appending its iframed-widget route to
        // the allow-list via DI merge. The route the downstream module just
        // registered must force the legacy theme without any plugin code edit.
        $plugin = $this->buildPlugin(
            fullActionName: 'my_module_widget_index',
            isAuthenticated: true,
            activeThemeConfig: self::HYVA_THEME,
            fallbackRoutes: [],
            forcedLegacyRoutes: ['hyva_admin_next_editor_index', 'my_module_widget_index']
        );

        $result = $plugin->beforeSetDesignTheme($this->makeAdminhtmlDesign(), 'fallbackId', Area::AREA_ADMINHTML);

        $this->assertSame([self::LEGACY_THEME, Area::AREA_ADMINHTML], $result);
    }

    public function testRouteNotInAllowListStaysOnActiveHyvaTheme(): void
    {
        // Dashboard, customer index, sales orders etc. must NOT be diverted to
        // the legacy theme just because the allow-list exists.
        $plugin = $this->buildPlugin(
            fullActionName: 'adminhtml_dashboard_index',
            isAuthenticated: true,
            activeThemeConfig: self::HYVA_THEME,
            fallbackRoutes: [],
            forcedLegacyRoutes: ['hyva_admin_next_editor_index']
        );

        $result = $plugin->beforeSetDesignTheme($this->makeAdminhtmlDesign(), 'fallbackId', Area::AREA_ADMINHTML);

        $this->assertSame([self::HYVA_THEME, Area::AREA_ADMINHTML], $result);
    }

    public function testFallbackRouteDivertsToLegacyForAuthenticatedAdmin(): void
    {
        // The existing fallbackRoutes path must keep working — it's the gate
        // for in-flight Hyvä parity work (e.g. catalog_product_edit).
        $plugin = $this->buildPlugin(
            fullActionName: 'catalog_product_edit',
            isAuthenticated: true,
            activeThemeConfig: self::HYVA_THEME,
            fallbackRoutes: ['catalog_product_edit'],
            forcedLegacyRoutes: []
        );

        $result = $plugin->beforeSetDesignTheme($this->makeAdminhtmlDesign(), 'fallbackId', Area::AREA_ADMINHTML);

        $this->assertSame([self::LEGACY_THEME, Area::AREA_ADMINHTML], $result);
    }

    public function testUnauthenticatedRequestFallsBackToLegacyTheme(): void
    {
        $plugin = $this->buildPlugin(
            fullActionName: 'adminhtml_auth_login',
            isAuthenticated: false,
            activeThemeConfig: self::HYVA_THEME,
            fallbackRoutes: [],
            forcedLegacyRoutes: []
        );

        $result = $plugin->beforeSetDesignTheme($this->makeAdminhtmlDesign(), 'fallbackId', Area::AREA_ADMINHTML);

        $this->assertSame([self::LEGACY_THEME, Area::AREA_ADMINHTML], $result);
    }

    public function testEmptyForcedLegacyRoutesArrayDoesNotMatchAnything(): void
    {
        // Defensive: empty allow-list must never accidentally divert a route.
        $plugin = $this->buildPlugin(
            fullActionName: '',
            isAuthenticated: true,
            activeThemeConfig: self::HYVA_THEME,
            fallbackRoutes: [],
            forcedLegacyRoutes: []
        );

        $result = $plugin->beforeSetDesignTheme($this->makeAdminhtmlDesign(), 'fallbackId', Area::AREA_ADMINHTML);

        $this->assertSame([self::HYVA_THEME, Area::AREA_ADMINHTML], $result);
    }

    public function testNonAdminhtmlAreaBypassesPluginEntirely(): void
    {
        // The plugin only acts on the adminhtml area. Frontend/webapi must
        // pass through unchanged regardless of allow-list contents.
        $plugin = $this->buildPlugin(
            fullActionName: 'hyva_admin_next_editor_index',
            isAuthenticated: true,
            activeThemeConfig: self::HYVA_THEME,
            fallbackRoutes: [],
            forcedLegacyRoutes: ['hyva_admin_next_editor_index']
        );

        $design = $this->createMock(Design::class);
        $design->method('getArea')->willReturn(Area::AREA_FRONTEND);

        $result = $plugin->beforeSetDesignTheme($design, 'fallbackId', Area::AREA_FRONTEND);

        $this->assertSame(['fallbackId', Area::AREA_FRONTEND], $result);
    }

    /**
     * @param string[] $fallbackRoutes
     * @param string[] $forcedLegacyRoutes
     */
    private function buildPlugin(
        string $fullActionName,
        bool $isAuthenticated,
        string $activeThemeConfig,
        array $fallbackRoutes,
        array $forcedLegacyRoutes
    ): ThemeAdminhtmlSwitcherPlugin {
        // RequestInterface itself doesn't declare getFullActionName(); the
        // method lives on the HTTP request implementation Magento injects in
        // adminhtml. Mock the concrete class so PHPUnit can stub it.
        $request = $this->createMock(HttpRequest::class);
        $request->method('getFullActionName')->willReturn($fullActionName);

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static function (string $path) use ($activeThemeConfig): string {
                return $path === 'admin/system_admin_design/active_theme' ? $activeThemeConfig : '';
            }
        );

        // AuthSession::getUser() is a magic accessor (no declared method on
        // the class), so PHPUnit can't stub it through ::createMock().
        // Use addMethods() to declare it for the mock.
        $authSession = $this->getMockBuilder(AuthSession::class)
            ->disableOriginalConstructor()
            ->addMethods(['getUser'])
            ->getMock();
        if ($isAuthenticated) {
            $user = $this->getMockBuilder(User::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['getId'])
                ->getMock();
            $user->method('getId')->willReturn(1);
            $authSession->method('getUser')->willReturn($user);
        } else {
            $authSession->method('getUser')->willReturn(null);
        }

        return new ThemeAdminhtmlSwitcherPlugin(
            $scopeConfig,
            $request,
            $authSession,
            $fallbackRoutes,
            $forcedLegacyRoutes
        );
    }

    private function makeAdminhtmlDesign(): Design
    {
        $design = $this->createMock(Design::class);
        $design->method('getArea')->willReturn(Area::AREA_ADMINHTML);
        return $design;
    }
}
