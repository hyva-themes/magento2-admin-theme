<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Plugin;

use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\Routing\NativeHandles;
use Hyva\AdminFoundation\Model\Routing\PostPageCapabilityInterface;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Hyva\AdminFoundation\Model\Routing\RoutePreparationInitializerInterface;
use Hyva\AdminFoundation\Model\Routing\RouteRegistry;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\Initial;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Model\Layout\Merge;
use Magento\Theme\Model\View\Design;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SelectThemeTest extends TestCase
{
    public static function handlePages(): array
    {
        return [
            'merchant handle on first line' => ['adminhtml_reports_index', [], null, true],
            'merchant handle after comma' => ['adminhtml_tools_list', [], null, true],
            'merchant handle after newline' => ['adminhtml_tools_help', [], null, true],
            'unlisted page' => ['vendor_docs_help_index', [], null, false],
            'untranslated grid alongside PHTML' => [
                'adminhtml_reports_index', [], null, false, '<uiComponent name="listing"/>',
            ],
            'another action of the same controller' => ['adminhtml_reports_edit', [], null, false],
            'original page requested' => ['adminhtml_reports_index', [], '1', false],
            'registered route denied' => ['adminhtml_reports_index', ['resource' => 'Vendor_Reports::reports'], null, false],
            'controller selects layout' => ['adminhtml_reports_index', ['replacementLayout' => 'reports'], null, false],
        ];
    }

    /** @dataProvider handlePages */
    #[DataProvider('handlePages')]
    public function testHandleCanSelectNativeForUnregisteredPages(
        string $action,
        array $route,
        ?string $original,
        bool $expectedNative,
        string $extraContent = ''
    ): void {
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($action);
        $request->method('isGet')->willReturn(true);
        $request->method('isDispatched')->willReturn(true);
        $request->method('getParam')->willReturn($original);
        $session = $this->createStub(Session::class);
        $session->method('isLoggedIn')->willReturn(true);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn(true);
        $config->method('getValue')->willReturnCallback(static fn (string $path) => match ($path) {
            SelectTheme::XML_PATH_NATIVE_HANDLES => "adminhtml_reports_index, adminhtml_tools_list\r\n adminhtml_tools_help",
            SelectTheme::XML_PATH_THEME => 'Hyva/admin',
            default => null,
        });
        $native = $this->createStub(ThemeInterface::class);
        $native->method('getArea')->willReturn(Area::AREA_ADMINHTML);
        $native->method('getId')->willReturn(1);
        $native->method('getFullPath')->willReturn(SelectTheme::SHELL_THEME);
        $themes = $this->createStub(ThemeProviderInterface::class);
        $themes->method('getThemeByFullPath')->willReturnCallback(
            static fn (string $path) => $path === SelectTheme::SHELL_THEME ? $native : null
        );
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(false);
        $registry = new RouteRegistry($this->createStub(ObjectManagerInterface::class), [$action => $route]);
        $update = $this->createStub(Merge::class);
        $update->method('asSimplexml')->willReturn(simplexml_load_string(
            '<layout><referenceContainer name="content"><block template="Vendor_Reports::intro.phtml"/>'
            . $extraContent . '</referenceContainer></layout>'
        ));
        $updates = $this->createStub(ProcessorFactory::class);
        $updates->method('create')->willReturn($update);
        $selector = new SelectTheme(
            $config,
            $request,
            $session,
            $authorization,
            $themes,
            new ResetTheme(),
            $this->createStub(Initial::class),
            $this->createStub(FallbackDiagnostics::class),
            $registry,
            new NativeHandles($config, $updates, new HyvaHandles())
        );
        $design = $this->createStub(Design::class);
        $selector->aroundSetDesignTheme($design, static function ($theme) use ($expectedNative, $native, $design) {
            self::assertSame($expectedNative ? $native : 'Magento/backend', $theme);
            return $design;
        }, 'Magento/backend', Area::AREA_ADMINHTML);
    }

    public static function sessionStates(): array
    {
        return [
            'signed out' => [false, 0],
            'signed in' => [true, 1],
        ];
    }

    /** @dataProvider sessionStates */
    #[DataProvider('sessionStates')]
    public function testRouteCapabilityRunsOnlyForSignedInRequests(bool $signedIn, int $expectedChecks): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('vendor_page_edit');
        $request->method('isGet')->willReturn(false);
        $request->method('isPost')->willReturn(true);
        $request->method('isDispatched')->willReturn(true);
        $session = $this->createStub(Session::class);
        $session->method('isLoggedIn')->willReturn($signedIn);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn(true);
        $capability = $this->createMock(PostPageCapabilityInterface::class);
        $capability->expects(self::exactly($expectedChecks))->method('acceptsPostPage')->willReturn(false);
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects(self::exactly($expectedChecks))->method('get')->willReturn($capability);
        $selector = new SelectTheme(
            $config,
            $request,
            $session,
            $this->createStub(AuthorizationInterface::class),
            $this->createStub(ThemeProviderInterface::class),
            new ResetTheme(),
            $this->createStub(Initial::class),
            $this->createStub(FallbackDiagnostics::class),
            new RouteRegistry($objects, ['vendor_page_edit' => ['capability' => 'Vendor\\Page\\Capability']]),
            new NativeHandles($config, $this->createStub(ProcessorFactory::class), new HyvaHandles())
        );
        $design = $this->createStub(Design::class);
        $selector->aroundSetDesignTheme($design, static function ($theme) use ($design) {
            self::assertSame('Magento/backend', $theme);
            return $design;
        }, 'Magento/backend', Area::AREA_ADMINHTML);
    }

    public function testInitializersRunOnceBeforeTheFirstRouteIsPrepared(): void
    {
        // Adobe Commerce applies an admin's website permissions on predispatch, after the design is chosen.
        $calls = [];
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('vendor_page_edit');
        $request->method('isGet')->willReturn(true);
        $request->method('isDispatched')->willReturn(true);
        $request->method('getParam')->willReturn(null);
        $session = $this->createStub(Session::class);
        $session->method('isLoggedIn')->willReturn(true);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn(true);
        $config->method('getValue')->willReturnCallback(
            static fn (string $path) => $path === SelectTheme::XML_PATH_THEME ? 'Hyva/admin' : null
        );
        $native = $this->createStub(ThemeInterface::class);
        $native->method('getArea')->willReturn(Area::AREA_ADMINHTML);
        $native->method('getId')->willReturn(1);
        $native->method('getFullPath')->willReturn(SelectTheme::SHELL_THEME);
        $themes = $this->createStub(ThemeProviderInterface::class);
        $themes->method('getThemeByFullPath')->willReturnCallback(
            static fn (string $path) => $path === SelectTheme::SHELL_THEME ? $native : null
        );
        $route = $this->createStub(RouteCapabilityInterface::class);
        $route->method('prepare')->willReturnCallback(static function () use (&$calls): bool {
            $calls[] = 'prepare';
            return true;
        });
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturn($route);
        $initializer = $this->createStub(RoutePreparationInitializerInterface::class);
        $initializer->method('beforeRoutePreparation')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'initialize';
        });
        $selector = new SelectTheme(
            $config,
            $request,
            $session,
            $this->createStub(AuthorizationInterface::class),
            $themes,
            new ResetTheme(),
            $this->createStub(Initial::class),
            $this->createStub(FallbackDiagnostics::class),
            new RouteRegistry($objects, ['vendor_page_edit' => ['capability' => 'Vendor\\Page\\Capability']]),
            new NativeHandles($config, $this->createStub(ProcessorFactory::class), new HyvaHandles()),
            [],
            [$initializer]
        );
        $design = $this->createStub(Design::class);
        $design->method('getDesignTheme')->willReturn($native);
        for ($i = 0; $i < 2; $i++) {
            $selector->aroundSetDesignTheme($design, static function ($theme) use ($native, $design) {
                self::assertSame($native, $theme);
                return $design;
            }, 'Magento/backend', Area::AREA_ADMINHTML);
        }

        self::assertSame(['initialize', 'prepare', 'prepare'], $calls);
    }
}
