<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Report;

use Hyva\AdminCompatibility\Model\Report\SalesReportRoutes;
use PHPUnit\Framework\TestCase;

class SalesReportRoutesTest extends TestCase
{
    private function routes(): SalesReportRoutes
    {
        return new SalesReportRoutes([
            'vendor_report_general' => ['resource' => 'Vendor_Module::report', 'container' => 'Vendor\General', 'export' => ''],
            'vendor_report_customer' => ['resource' => 'Vendor_Module::report', 'container' => 'Vendor\Customer', 'export' => 'Customer'],
            'vendor_report_sales' => ['resource' => 'Vendor_Module::sales', 'container' => 'Vendor\Sales', 'form' => 'Vendor\Form'],
            'vendor_report_viewed' => [
                'resource' => 'Vendor_Module::viewed', 'container' => 'Vendor\Viewed', 'form' => 'Vendor\Form',
                'block' => 'product.report.grid.container',
            ],
            'vendor_report_both' => ['resource' => 'Vendor_Module::x', 'container' => 'Vendor\X', 'form' => 'Vendor\Form', 'export' => 'X'],
            'vendor_report_neither' => ['resource' => 'Vendor_Module::x', 'container' => 'Vendor\X'],
            'vendor_report_bad_export' => ['resource' => 'Vendor_Module::x', 'container' => 'Vendor\X', 'export' => '../x'],
            'vendor_report_no_resource' => ['container' => 'Vendor\X', 'export' => 'X'],
        ]);
    }

    public function testAPeriodReportExportsThroughItsDeclaredActions(): void
    {
        $routes = $this->routes();

        self::assertSame('', $routes->periodExportAction('vendor_report_general'));
        self::assertSame('Customer', $routes->periodExportAction('vendor_report_customer'));
        self::assertSame('adminhtml.report.grid.container', $routes->container('vendor_report_general'));
        self::assertSame('Vendor\Customer', $routes->get('vendor_report_customer')['container']);
    }

    public function testAFilterFormReportUsesItsFormAndContainer(): void
    {
        $routes = $this->routes();

        self::assertNull($routes->periodExportAction('vendor_report_sales'));
        self::assertSame('sales.report.grid.container', $routes->container('vendor_report_sales'));
        self::assertSame('Vendor\Form', $routes->get('vendor_report_sales')['form']);
        self::assertSame('product.report.grid.container', $routes->container('vendor_report_viewed'));
    }

    public function testAnIncompleteDeclarationIsNotARoute(): void
    {
        $routes = $this->routes();

        foreach (['vendor_report_both', 'vendor_report_neither', 'vendor_report_bad_export', 'vendor_report_no_resource', 'missing'] as $action) {
            self::assertFalse($routes->supports($action), $action);
            self::assertNull($routes->container($action), $action);
        }
    }
}
