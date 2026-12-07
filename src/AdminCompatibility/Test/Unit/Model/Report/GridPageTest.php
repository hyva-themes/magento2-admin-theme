<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Report;

use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Report\GridPage;
use Hyva\AdminCompatibility\Model\Report\SalesReport;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class GridPageTest extends TestCase
{
    private Http&Stub $request;

    private function page(array $routes, ?DesignInterface $design = null): GridPage
    {
        $this->request = $this->createStub(Http::class);

        return new GridPage(
            $this->request,
            $this->createStub(AuthorizationInterface::class),
            $this->createStub(ProcessorFactory::class),
            $this->createStub(LegacyLayoutFactory::class),
            $this->createStub(LegacyGrid::class),
            $this->createStub(SalesReport::class),
            $this->createStub(OriginalPage::class),
            $this->createStub(LoggerInterface::class),
            $design ?? $this->createStub(DesignInterface::class),
            $routes
        );
    }

    private function route(GridPage $page, string $action): ?array
    {
        return (new \ReflectionMethod(GridPage::class, 'route'))->invoke($page, $action);
    }

    public function testDeclaredRoutesAddToTheStockReports(): void
    {
        $page = $this->page([
            'vendor_report_wishlist' => [
                'resource' => 'Vendor_Module::wishlist', 'path' => 'vendor/report/wishlist', 'container' => 'Vendor\Wishlist',
                'block' => 'vendor.wishlist.container', 'scope' => 'store.switcher', 'store_var' => 'store_ids',
            ],
            'vendor_report_plain' => ['resource' => 'Vendor_Module::plain', 'path' => 'vendor/report/plain', 'container' => 'Vendor\Plain'],
            'vendor_report_no_path' => ['resource' => 'Vendor_Module::x', 'container' => 'Vendor\X'],
            'vendor_report_bad_scope' => ['resource' => 'Vendor_Module::x', 'path' => 'x', 'container' => 'Vendor\X', 'scope' => ''],
        ]);

        self::assertSame([
            'resource' => 'Vendor_Module::wishlist', 'path' => 'vendor/report/wishlist', 'container' => 'Vendor\Wishlist',
            'scope' => 'store.switcher', 'store_var' => 'store_ids', 'block' => 'vendor.wishlist.container',
        ], $this->route($page, 'vendor_report_wishlist'));
        self::assertSame(
            ['scope' => null, 'store_var' => 'store', 'block' => null],
            array_intersect_key($this->route($page, 'vendor_report_plain'), ['scope' => 1, 'store_var' => 1, 'block' => 1])
        );
        self::assertNull($this->route($page, 'vendor_report_no_path'));
        self::assertNull($this->route($page, 'vendor_report_bad_scope'));
        self::assertSame('Magento_Reports::abandoned', $this->route($page, 'reports_report_shopcart_abandoned')['resource']);
    }

    public function testAForwardedReportChoosesItsThemeAgain(): void
    {
        $design = $this->createMock(DesignInterface::class);
        $page = $this->page([
            'vendor_report_wishlist' => ['resource' => 'Vendor_Module::wishlist', 'path' => 'p', 'container' => 'Vendor\Wishlist'],
        ], $design);
        $this->request->method('getFullActionName')->willReturn('vendor_report_wishlist');
        $this->request->method('getBeforeForwardInfo')->willReturn(['action_name' => 'index']);
        $design->expects(self::once())->method('setDesignTheme');

        self::assertNull($page->beforeCreate($this->createStub(ResultFactory::class), ResultFactory::TYPE_PAGE));
    }

    public function testADirectRequestKeepsItsTheme(): void
    {
        $design = $this->createMock(DesignInterface::class);
        $page = $this->page([], $design);
        $this->request->method('getFullActionName')->willReturn('reports_report_shopcart_abandoned');
        $this->request->method('getBeforeForwardInfo')->willReturn(null);
        $design->expects(self::never())->method('setDesignTheme');

        self::assertNull($page->beforeCreate($this->createStub(ResultFactory::class), ResultFactory::TYPE_PAGE));
    }
}
