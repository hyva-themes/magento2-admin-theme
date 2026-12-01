<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Report;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Hyva\AdminCompatibility\Model\Grid\LegacyColumns;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\AdminAnalytics\Model\Condition\CanViewNotification as CanViewUsageNotice;
use Magento\Backend\Block\Dashboard\Grid;
use Magento\Backend\Block\Dashboard\Orders\Grid as Orders;
use Magento\Backend\Block\Dashboard\Sales;
use Magento\Backend\Block\Dashboard\Tab\Customers\Most;
use Magento\Backend\Block\Dashboard\Tab\Customers\Newest;
use Magento\Backend\Block\Dashboard\Tab\Products\Ordered;
use Magento\Backend\Block\Dashboard\Tab\Products\Viewed;
use Magento\Backend\Block\Dashboard\Totals;
use Magento\Backend\Block\Store\Switcher;
use Magento\Backend\Block\Template;
use Magento\Backend\Controller\Adminhtml\Dashboard;
use Magento\Backend\Model\Dashboard\Chart;
use Magento\Backend\Model\Dashboard\Period;
use Magento\Backend\Model\UrlInterface;
use Magento\Backend\ViewModel\ChartDisabled;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\ReleaseNotification\Model\Condition\CanViewNotification;
use Magento\Search\Block\Adminhtml\Dashboard\Last;
use Magento\Search\Block\Adminhtml\Dashboard\Top;
use Psr\Log\LoggerInterface;
use SimpleXMLElement;

class DashboardPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'adminhtml_dashboard_index';
    private const ROUTE = 'adminhtml/dashboard/index';
    public const SUMMARY_HEADER = 'X-Hyva-Admin-Dashboard';
    public const SUMMARY_BLOCK = 'hyva.admin.dashboard.summary';
    private const STOCK_BLOCKS = [
        'dashboard', 'dashboard.sales', 'dashboard.totals', 'dashboard.totals.script', 'dashboard.lastOrders',
        'dashboard.grids', 'dashboard.chart.disabled', 'dashboard.diagrams', 'dashboard.diagrams.period',
        'dashboard.chart.orders', 'dashboard.chart.amounts', 'dashboard.lastSearches', 'dashboard.topSearches',
        'store_switcher', 'refresh_statistics', 'admin_usage_notification', 'tracking_notification', 'release_notification',
    ];

    private ?array $prepared = null;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ScopeConfigInterface $config,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyColumns $columns,
        private readonly Period $periods,
        private readonly Chart $chart,
        private readonly UrlInterface $urls,
        private readonly LoggerInterface $logger,
        private readonly DashboardUsageNotice $usageNotice,
        private readonly DashboardReleaseNotice $releaseNotice,
        private readonly AdminStoreScope $storeScope
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if ($this->storeScope->storeIds() !== null) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }
        $periods = $this->periods->getDatePeriods();
        $period = $request->getParam('period', array_key_first($periods));
        $scope = $this->scope($request);
        $metric = $request->getParam('dashboard_chart', 'orders');
        $view = $request->getParam('dashboard_view', 'ordered');
        $tabs = [
            'ordered' => [__('Bestsellers'), Ordered::class, 'Magento_Catalog::products'],
            'viewed' => [__('Most Viewed Products'), Viewed::class, 'Magento_Catalog::products'],
            'newest' => [__('New Customers'), Newest::class, 'Magento_Customer::manage'],
            'most' => [__('Customers'), Most::class, 'Magento_Customer::manage'],
        ];
        if (!$request instanceof Http || $request->isAjax() || !$this->authorization->isAllowed(Dashboard::ADMIN_RESOURCE)
            || $scope === null || !is_string($period) || !isset($periods[$period])
            || !is_string($view) || !isset($tabs[$view]) || !in_array($metric, ['orders', 'amounts'], true)
            || array_intersect_key($request->getParams(), array_fill_keys(['limit', 'page', 'filter', 'sort', 'dir'], true))
        ) {
            return false;
        }

        $charts = $this->config->isSetFlag('admin/dashboard/enable_charts');
        $fragment = self::isSummaryRequest($request);
        if ($fragment && !$charts) {
            return false;
        }

        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_dashboard']);
            $update->load(['admin-1column', self::ACTION]);
            $hasRelease = false;
            foreach ($update->asSimplexml()->xpath('//block|//uiComponent') ?: [] as $node) {
                $name = (string) $node['name'];
                if (!in_array($name, self::STOCK_BLOCKS, true)) {
                    if (!$this->isDashboardPanel($node)) {
                        return false;
                    }
                    $update->addUpdate('<referenceBlock name="' . $name . '" remove="true"/>');
                    continue;
                }
                if (($name === DashboardReleaseNotice::COMPONENT
                        && (string) $node->visibilityCondition['className'] !== CanViewNotification::class)
                    || ($name === DashboardUsageNotice::COMPONENT
                        && (string) $node->visibilityCondition['className'] !== CanViewUsageNotice::class)
                ) {
                    return false;
                }
                $hasRelease = $hasRelease || $name === DashboardReleaseNotice::COMPONENT;
            }
            $update->addUpdate('<referenceBlock name="dashboard.grids" remove="true"/>');
            $update->addUpdate('<referenceBlock name="release_notification" remove="true"/>');
            if ($fragment) {
                foreach (['dashboard.lastOrders', 'dashboard.lastSearches', 'dashboard.topSearches',
                    DashboardUsageNotice::COMPONENT] as $name) {
                    $update->addUpdate('<referenceBlock name="' . $name . '" remove="true"/>');
                }
            }
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $switcher = $layout->getBlock('store_switcher');
            $sales = $layout->getBlock('dashboard.sales');
            $totals = $layout->getBlock('dashboard.totals');
            $dashboard = $layout->getBlock('dashboard');
            if (!$dashboard || $dashboard->getTemplate() !== 'Magento_Backend::dashboard/index.phtml'
                || !$this->matches($switcher, Switcher::class) || !$this->matches($sales, Sales::class)
                || !$this->matches($totals, Totals::class)
            ) {
                return false;
            }
            $query = ['period' => $period, 'dashboard_view' => $view, 'dashboard_chart' => $metric];
            $url = fn (array $overrides = []): string => $this->url($overrides + $query + $scope);
            $scopes = $this->scopeOptions($switcher);
            $key = $scope ? array_key_first($scope) . ':' . reset($scope) : '';
            if (!isset($scopes[$key])) {
                return false;
            }
            $chartConfigUrl = '';
            if (!$charts && $this->authorization->isAllowed('Magento_Config::config_admin')) {
                $notice = $layout->getBlock('dashboard.chart.disabled');
                $chartConfig = $notice ? $notice->getViewModel() : null;
                if (!$chartConfig instanceof ChartDisabled
                    || $notice->getTemplate() !== 'Magento_Backend::dashboard/chart/disabled.phtml'
                ) {
                    return false;
                }
                $chartConfigUrl = $chartConfig->getConfigUrl();
            }
            $chart = $charts ? $this->chart->getByPeriod(
                $period,
                $metric === 'orders' ? 'quantity' : 'revenue',
                $scope['store'] ?? null,
                $scope['website'] ?? null,
                $scope['group'] ?? null
            ) : [];
            $summary = [
                'period' => $period, 'metric' => $metric, 'charts' => $charts, 'chart' => $chart,
                'metrics' => [...$totals->getTotals(), ...$sales->getTotals()],
                'chartConfigUrl' => $chartConfigUrl,
                'metricLabel' => $metric === 'orders' ? __('Orders') : __('Revenue'),
                'format' => $sales->getCurrency(),
                'chartUrls' => ['orders' => $url(['dashboard_chart' => 'orders']), 'amounts' => $url(['dashboard_chart' => 'amounts'])],
                'summaryFragment' => $fragment,
            ];
            if ($fragment) {
                $this->prepared = $summary;
                return true;
            }

            $usage = $layout->getBlock(DashboardUsageNotice::COMPONENT) ? $this->usageNotice->prepare() : [];
            if ($usage === null) {
                return false;
            }
            $reports = [
                'orders' => [__('Latest Orders'), $layout->getBlock('dashboard.lastOrders'), Orders::class, 'Magento_Sales::actions_view'],
                'activity' => [$tabs[$view][0], $layout->createBlock($tabs[$view][1]), $tabs[$view][1], $tabs[$view][2]],
            ];
            foreach (['lastSearches' => [__('Last Search Terms'), Last::class], 'topSearches' => [__('Top Search Terms'), Top::class]] as $name => [$label, $class]) {
                if ($block = $layout->getBlock('dashboard.' . $name)) {
                    $reports[$name] = [$label, $block, $class, 'Magento_Search::search'];
                }
            }
            foreach ($reports as &$report) {
                [$label, $block, $class, $resource] = $report;
                $data = $this->matches($block, $class)
                    ? $this->table($block, $this->authorization->isAllowed($resource)) : null;
                if ($data === null) {
                    return false;
                }
                $report = ['label' => $label] + $data;
            }
            unset($report);
            foreach ($scopes as &$option) {
                $option += ['url' => $this->url($query + $option['params'])];
            }
            unset($option);
            $release = $hasRelease ? $this->releaseNotice->prepare() : [];
            if ($release === null) {
                return false;
            }
            $this->prepared = $summary + [
                'periods' => array_map(static fn ($id, $label) =>
                    ['label' => $label, 'url' => $url(['period' => $id]), 'active' => $id === $period], array_keys($periods), $periods),
                'scope' => $key, 'scopes' => $scopes,
                'views' => array_map(static fn ($id, $tab) =>
                    ['label' => $tab[0], 'url' => $url(['dashboard_view' => $id]), 'active' => $id === $view], array_keys($tabs), $tabs),
                'reports' => $reports,
                'usage' => $usage,
                'release' => $release,
                'refresh' => $this->authorization->isAllowed('Magento_Reports::statistics_refresh')
                    ? $this->urls->getUrl('adminhtml/dashboard/refreshStatistics') : '',
            ];
            if ($release) {
                $this->releaseNotice->consume($release);
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento dashboard.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- The output plugin checks the request without preparing the page.
    public static function isSummaryRequest(Http $request): bool
    {
        return $request->getFullActionName() === self::ACTION && $request->isGet()
            && $request->getHeader(self::SUMMARY_HEADER) === 'fragment';
    }

    private function isDashboardPanel(SimpleXMLElement $block): bool
    {
        return $block->getName() === 'block'
            && preg_match('/\A[\w.-]+\z/', (string) $block['name'])
            && (string) $block['class'] === Template::class
            && (string) $block['template'] !== ''
            && (bool) $block->xpath('parent::referenceContainer[@name="content"]')
            && !$block->xpath('./*[not(self::arguments)]|./arguments/argument[@name="jsLayout"]');
    }

    private function url(array $query): string
    {
        return $this->urls->getUrl(self::ROUTE, ['_query' => $query]);
    }

    private function scope(RequestInterface $request): ?array
    {
        $scope = [];
        foreach (['website', 'group', 'store'] as $name) {
            $id = $request->getParam($name);
            if ($id === null || $id === '' || in_array($id, ['0', 0], true)) {
                continue;
            }
            if ((!is_int($id) && !is_string($id)) || !preg_match('/\A[1-9][0-9]{0,8}\z/', (string) $id)) {
                return null;
            }
            $scope[$name] = (string) $id;
        }

        return count($scope) > 1 ? null : $scope;
    }

    private function scopeOptions(Switcher $switcher): array
    {
        $options = $switcher->hasDefaultOption()
            ? ['' => ['label' => $switcher->getDefaultSelectionName(), 'group' => '', 'params' => []]] : [];
        foreach ($switcher->getWebsites() as $website) {
            $stores = [];
            foreach ($website->getGroups() as $group) {
                $views = [];
                foreach ($switcher->getStores($group) as $store) {
                    if ($switcher->isStoreSwitchEnabled()) {
                        $views['store:' . $store->getId()] = ['label' => $store->getName(),
                            'group' => $website->getName() . ' / ' . $group->getName(), 'params' => ['store' => $store->getId()]];
                    }
                }
                if ($switcher->isStoreGroupSwitchEnabled() && $switcher->getStores($group)) {
                    $stores['group:' . $group->getId()] = ['label' => $group->getName(), 'group' => '',
                        'params' => ['group' => $group->getId()]];
                }
                $stores += $views;
            }
            if ($switcher->isWebsiteSwitchEnabled() && $stores) {
                $options['website:' . $website->getId()] = ['label' => $website->getName(),
                    'group' => '', 'params' => ['website' => $website->getId()]];
            }
            $options += $stores;
        }

        return $options;
    }

    private function table(Grid $grid, bool $links): ?array
    {
        if ($grid->getTemplate() !== 'Magento_Backend::dashboard/grid.phtml') {
            return null;
        }
        $grid->setTemplate('')->toHtml();
        $columns = $this->columns->translate($grid);
        if (!$columns || $columns['actions'] || $columns['filters'] || $grid->getPagerVisibility()
            || $grid->getMassactionBlock()->getItems() || !$grid->getCollection()
        ) {
            return null;
        }
        $rows = [];
        foreach ($grid->getCollection()->getItems() as $item) {
            $cells = [];
            foreach ($columns['columns'] as $id => $column) {
                $value = $this->columns->value($grid->getColumn($id), $item, $column);
                if (!is_string($value)) {
                    return null;
                }
                $cells[] = $value;
            }
            $rows[] = ['cells' => $cells, 'url' => $links ? (string) $grid->getRowUrl($item) : ''];
        }

        return ['headings' => array_column($columns['columns'], 'label'), 'rows' => $rows];
    }

    private function matches(mixed $block, string $class): bool
    {
        return $block instanceof $class && in_array($block::class, [$class, $class . '\\Interceptor'], true);
    }
}
