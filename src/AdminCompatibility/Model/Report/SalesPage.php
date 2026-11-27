<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Report;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Block\Store\Switcher;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Reports\Block\Adminhtml\Customer;
use Magento\Reports\Block\Adminhtml\Filter\Form as ReportForm;
use Magento\Reports\Block\Adminhtml\Grid as PeriodGrid;
use Magento\Reports\Block\Adminhtml\Product;
use Magento\Reports\Block\Adminhtml\Sales;
use Magento\Sales\Block\Adminhtml\Report\Filter\Form;
use Psr\Log\LoggerInterface;

class SalesPage implements ThemeRouteCapabilityInterface
{
    private const ROUTES = [
        'reports_report_sales_sales' => ['Magento_Reports::salesroot_sales', Sales\Sales::class, Form\Order::class],
        'reports_report_sales_invoiced' => ['Magento_Reports::invoiced', Sales\Invoiced::class, Form::class],
        'reports_report_sales_refunded' => ['Magento_Reports::refunded', Sales\Refunded::class, Form::class],
        'reports_report_sales_shipping' => ['Magento_Reports::shipping', Sales\Shipping::class, Form::class],
        'reports_report_sales_coupons' => ['Magento_Reports::coupons', Sales\Coupons::class, Form\Coupon::class],
        'reports_report_sales_tax' => ['Magento_Reports::tax', Sales\Tax::class, Form::class],
        'reports_report_sales_bestsellers' => ['Magento_Reports::bestsellers', Sales\Bestsellers::class, Form::class],
        'reports_report_product_viewed' => ['Magento_Reports::viewed', Product\Viewed::class, ReportForm::class],
        'reports_report_product_sold' => ['Magento_Reports::sold', Product\Sold::class, null, 'Sold'],
        'reports_report_customer_accounts' => ['Magento_Reports::accounts', Customer\Accounts::class, null, 'Accounts'],
        'reports_report_customer_orders' => ['Magento_Reports::customers_orders', Customer\Orders::class, null, 'Orders'],
        'reports_report_customer_totals' => ['Magento_Reports::totals', Customer\Totals::class, null, 'Totals'],
    ];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly SalesReport $report,
        private readonly LoggerInterface $logger
    ) {
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Report observers and plugins share this route map.
    public static function supports(string $action): bool
    {
        return isset(self::ROUTES[$action]);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Looks up an action without constructing a report page.
    public static function periodExportAction(string $action): ?string
    {
        return self::ROUTES[$action][3] ?? null;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- The report output plugin resolves the container from the route map.
    public static function container(string $action): string
    {
        return match (true) {
            self::periodExportAction($action) !== null => 'adminhtml.report.grid.container',
            $action === 'reports_report_product_viewed' => 'product.report.grid.container',
            default => 'sales.report.grid.container',
        };
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || !self::supports($request->getFullActionName())
            || ($request->getParam('filter') !== null && !is_string($request->getParam('filter')))
        ) {
            return false;
        }
        [$resource, $containerClass, $formClass] = self::ROUTES[$request->getFullActionName()];
        if (!$this->authorization->isAllowed($resource)) {
            return false;
        }

        try {
            $action = $request->getFullActionName();
            $period = self::periodExportAction($action) !== null;
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_sales_report']);
            $update->load(['admin-1column', 'default', $action]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $container = $layout->getBlock(self::container($action));
            $filter = $layout->getBlock('grid.filter.form');
            $scope = $layout->getBlock($period ? 'adminhtml.report.grid.store_switcher' : 'store.switcher');
            $grid = is_object($container) ? $container->getChildBlock('grid') : null;

            if (!$this->matches($container, $containerClass) || !$this->matches($scope, Switcher::class)
                || !$this->matches($grid, $period ? PeriodGrid::class : $containerClass . '\\Grid')
            ) {
                return false;
            }

            $children = $layout->getChildNames($container->getNameInLayout());
            if ($period) {
                return $children === [$grid->getNameInLayout()] && $this->report->periodColumns($grid) !== null;
            }

            return $this->matches($filter, $formClass)
                && !array_diff($children, [$grid->getNameInLayout(), $filter->getNameInLayout()])
                && $this->report->fields($filter) !== null;
        } catch (LocalizedException | \InvalidArgumentException $exception) {
            $this->logger->debug('Cannot translate report ' . $request->getFullActionName(), ['exception' => $exception]);
            return false;
        }
    }

    private function matches(mixed $block, string $expected): bool
    {
        return is_object($block) && ($block::class === $expected
            || ($block::class === $expected . '\\Interceptor' && get_parent_class($block) === $expected));
    }
}
