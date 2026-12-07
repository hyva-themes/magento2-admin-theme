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
use Magento\Reports\Block\Adminhtml\Grid as PeriodGrid;
use Psr\Log\LoggerInterface;

class SalesPage implements ThemeRouteCapabilityInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly SalesReport $report,
        private readonly LoggerInterface $logger,
        private readonly SalesReportRoutes $routes
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $route = $request instanceof Http ? $this->routes->get($request->getFullActionName()) : null;
        if ($route === null || ($request->getParam('filter') !== null && !is_string($request->getParam('filter')))) {
            return false;
        }
        ['resource' => $resource, 'container' => $containerClass, 'form' => $formClass] = $route;
        if (!$this->authorization->isAllowed($resource)) {
            return false;
        }

        try {
            $action = $request->getFullActionName();
            $period = $route['export'] !== null;
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_sales_report']);
            $update->load(['admin-1column', 'default', $action]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $container = $layout->getBlock($route['block']);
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
