<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Report;

use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\Store\Switcher;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Grid\Container;
use Magento\Customer\Controller\Adminhtml\Index\Cart;
use Magento\Customer\Controller\Adminhtml\Index\Edit as CustomerEdit;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\InventoryLowQuantityNotificationAdminUi\Block\Adminhtml\Product\Lowstock\Grid as InventoryGrid;
use Magento\Quote\Model\Quote;
use Magento\Reports\Block\Adminhtml\Product\Downloads;
use Magento\Reports\Block\Adminhtml\Product\Lowstock;
use Magento\Reports\Block\Adminhtml\Review\Detail as ReviewDetail;
use Magento\Reports\Block\Adminhtml\Shopcart;
use Magento\Reports\Controller\Adminhtml\Report\Shopcart\Customer as CustomerCarts;
use Psr\Log\LoggerInterface;

/**
 * Report grids with Magento's grid container: product, cart and review reports here, more declared in di.xml.
 */
class GridPage implements SourceInterface, ThemeRouteCapabilityInterface
{
    /** Full action name => [ACL resource, page path, container class, store switcher block or null]. */
    private const ROUTES = [
        'reports_report_product_lowstock' => [
            'Magento_Reports::lowstock', 'reports/report_product/lowstock', Lowstock::class,
            'adminhtml.report.product.lowstock.store_switcher',
        ],
        'reports_report_product_downloads' => [
            'Magento_Reports::downloads', 'reports/report_product/downloads', Downloads::class,
            'adminhtml.report.product.downloads.store_switcher',
        ],
        'reports_report_shopcart_product' => [
            'Magento_Reports::product', 'reports/report_shopcart/product', Shopcart\Product::class, null,
        ],
        'reports_report_shopcart_customer' => [
            CustomerCarts::ADMIN_RESOURCE, 'reports/report_shopcart/customer', Shopcart\Customer::class, null,
        ],
        'reports_report_shopcart_abandoned' => [
            'Magento_Reports::abandoned', 'reports/report_shopcart/abandoned', Shopcart\Abandoned::class,
            'adminhtml.report.shopcart.abandoned.store_switcher',
        ],
        'reports_report_review_productdetail' => [
            'Magento_Reports::review_product', 'reports/report_review/productDetail', ReviewDetail::class, null,
        ],
    ];

    private const CONTAINER_TEMPLATES = ['Magento_Backend::widget/grid/container.phtml', 'Magento_Reports::report/grid/container.phtml'];

    private array $grid = [];
    private array $scope = [];
    private array $actions = [];

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $translator,
        private readonly SalesReport $report,
        private readonly OriginalPage $originalPage,
        private readonly LoggerInterface $logger,
        private readonly DesignInterface $design,
        private readonly array $routes = []
    ) {
    }

    /**
     * A report whose index action forwards to the report action chose its theme for the index action: choose again
     * for the report once its controller creates the page.
     */
    public function beforeCreate(ResultFactory $factory, $type, array $arguments = []): ?array
    {
        $action = strtolower($this->request->getFullActionName());
        if ($type !== ResultFactory::TYPE_PAGE || !$this->request->getBeforeForwardInfo() || !$this->route($action)) {
            return null;
        }

        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return $this->grid ? [$type, ['isIsolated' => true] + $arguments] : null;
    }

    /**
     * The stock routes, then the declared ones. A declared route names its `resource`, `path`, `container` class and,
     * optionally, the `scope` store switcher block, the switcher's `store_var` (default `store`) and the `block` the
     * layout places the container as (a container the controller does not place is created like the cart reports).
     *
     * @return array{resource: string, path: string, container: string, scope: ?string, store_var: string, block: ?string}|null
     */
    private function route(string $action): ?array
    {
        if (isset(self::ROUTES[$action])) {
            [$resource, $path, $container, $scope] = self::ROUTES[$action];
            return [
                'resource' => $resource, 'path' => $path, 'container' => $container, 'scope' => $scope,
                'store_var' => 'store', 'block' => null,
            ];
        }
        $route = $this->routes[$action] ?? null;
        foreach (['resource', 'path', 'container'] as $key) {
            if (!is_string($route[$key] ?? null) || $route[$key] === '') {
                return null;
            }
        }
        foreach (['scope', 'store_var', 'block'] as $key) {
            if (isset($route[$key]) && (!is_string($route[$key]) || $route[$key] === '')) {
                return null;
            }
        }

        return [
            'resource' => $route['resource'], 'path' => $route['path'], 'container' => $route['container'],
            'scope' => $route['scope'] ?? null, 'store_var' => $route['store_var'] ?? 'store',
            'block' => $route['block'] ?? null,
        ];
    }

    /**
     * Whether the controller's page holds a container created from the report's class (not placed by the layout).
     */
    private function isDynamic(array $route): bool
    {
        return $route['block'] === null && $route['container'] !== Lowstock::class;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $action = strtolower($request->getFullActionName());
        $route = $this->route($action);
        if (!$request instanceof Http || !$route || $request->getParam('ajax')
            || !$this->authorization->isAllowed($route['resource'])
        ) {
            return false;
        }
        if ($this->grid) {
            return true;
        }

        ['path' => $path, 'container' => $containerClass, 'scope' => $scopeBlock] = $route;
        $dynamic = $this->isDynamic($route);
        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_report_grid']);
            $update->load(['admin-1column', 'default', $action]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $scopeData = $scopeBlock
                ? $this->scopeFrom($request, $layout->getBlock($scopeBlock), $route['store_var'])
                : [[], []];
            if ($scopeData === null) {
                return false;
            }
            [$scopeOptions, $routeParams] = $scopeData;
            if ($containerClass === ReviewDetail::class) {
                $id = $request->getParam('id');
                if (!(is_int($id) || is_string($id)) || !preg_match('/\A[1-9]\d{0,9}\z/', (string) $id)) {
                    return false;
                }
                $routeParams['id'] = (string) $id;
            }
            $request->setParams($routeParams);

            $content = $layout->getChildNames('content');
            $gridClass = match (true) {
                $route['block'] !== null => $content === [$route['block']] ? $containerClass . '\\Grid' : null,
                $content === [] => $dynamic ? $containerClass . '\\Grid' : null,
                $content === ['adminhtml.report.grid.container'] => $dynamic ? null : Lowstock\Grid::class,
                $content === ['adminhtml.report.grid.container.inventory'] => $dynamic ? null : InventoryGrid::class,
                default => null,
            };
            if ($gridClass === null) {
                return false;
            }
            $container = $dynamic ? $layout->createBlock($containerClass) : $layout->getBlock($content[0]);
            if (!$this->matches($container, $containerClass) || !($grid = $this->stockGrid($container, $gridClass))) {
                return false;
            }
            if ($container instanceof Shopcart\Abandoned) {
                $grid->setData('row_link_label', __('View Cart'))
                    ->setData('row_url_mapper', $this->abandonedCartUrl(...));
            }
            $prepared = $this->translator->prepare($grid, $request, array_intersect_key($routeParams, ['id' => true]));
            if ($prepared !== null) {
                $this->scope = $scopeOptions + ['action' => $container->getUrl($path)];
                $this->grid = $prepared + ['routeParams' => $scopeBlock ? [] : $routeParams];
                if ($scopeBlock && $scopeOptions['value'] !== '') {
                    $this->grid['state']['report_scope'] = $scopeOptions['value'];
                }
                if ($container instanceof ReviewDetail) {
                    $this->actions = [[
                        'url' => $container->getBackUrl(),
                        'label' => $container->getBackButtonLabel(),
                        'variant' => 'secondary',
                    ]];
                }
            }
        } catch (LocalizedException | \InvalidArgumentException $exception) {
            $this->logger->debug('Cannot translate report ' . $path, ['exception' => $exception]);
        }

        return $this->grid !== [];
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    public function getScope(): array
    {
        return $this->scope;
    }

    public function getActions(): array
    {
        return $this->actions;
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): Page
    {
        $route = $this->route(strtolower($this->request->getFullActionName()));
        $containerClass = $route['container'] ?? null;
        if (!$containerClass || !$this->isDynamic($route) || !$this->grid
            || !$response instanceof Response
        ) {
            return $proceed($response);
        }
        $layout = $page->getLayout();
        $native = $layout->getBlock('hyva.admin.grid');
        if (!$native || $native->getData('view_model') !== $this) {
            return $proceed($response);
        }
        $stock = array_filter($layout->getChildBlocks('content'), static fn ($child): bool => $child !== $native);
        $container = reset($stock);
        if (count($stock) !== 1 || !$this->matches($container, $containerClass)
            || !$this->stockGrid($container, $containerClass . '\\Grid')
        ) {
            $response->setRedirect($this->originalPage->getUrl());

            return $page;
        }
        if ($container instanceof ReviewDetail) {
            $page->getConfig()->getTitle()->set((string) $container->getHeaderText());
            foreach ($this->buttons($container) as $button) {
                $layout->unsetElement($button->getNameInLayout());
            }
        }
        $layout->unsetElement($container->getNameInLayout());

        return $proceed($response);
    }

    private function abandonedCartUrl(string $url, DataObject $row): ?string
    {
        if (!$row instanceof Quote || (int) $row->getStoreId() <= 0
            || !$this->authorization->isAllowed(CustomerEdit::ADMIN_RESOURCE)
            || !$this->authorization->isAllowed(Cart::ADMIN_RESOURCE)
            || !$this->authorization->isAllowed('Magento_Cart::manage')
        ) {
            return null;
        }
        if (str_contains($url, '?') || str_contains($url, '#')) {
            return $url;
        }
        try {
            $websiteId = (int) $row->getStore()->getWebsiteId();
        } catch (NoSuchEntityException) {
            return null;
        }

        return $websiteId > 0 ? $url . '?website_id=' . $websiteId : null;
    }

    private function scopeFrom(Http $request, mixed $switcher, string $storeVar): ?array
    {
        if (!$switcher instanceof Switcher || !$this->matches($switcher, Switcher::class)
            || $switcher->getTemplate() !== 'Magento_Backend::store/switcher.phtml'
            || $switcher->getChildNames() || $switcher->getStoreVarName() !== $storeVar
            || $switcher->getWebsiteVarName() !== 'website' || $switcher->getStoreGroupVarName() !== 'group'
        ) {
            return null;
        }
        $pending = $request->getParam('report_scope');
        $selected = [];
        foreach (['website', 'group', $storeVar] as $name) {
            $value = $request->getParam($name);
            if ($value === null || $value === '' || $value === 0 || $value === '0') {
                continue;
            }
            if ((!is_string($value) && !is_int($value)) || !preg_match('/\A[1-9]\d{0,9}\z/', (string) $value)) {
                return null;
            }
            $selected[$name] = (string) $value;
        }
        if (count($selected) > 1 || ($pending !== null && $selected)) {
            return null;
        }
        $value = $pending ?? ($selected ? array_key_first($selected) . ':' . reset($selected) : '');
        $scope = $this->report->scope($switcher);
        if (!is_string($value) || !array_key_exists($value, $scope['options'])) {
            return null;
        }
        if ($value !== '') {
            [$key, $id] = explode(':', $value, 2);
            $selected = [$key => $id];
        }
        $scope['value'] = $value;

        return [$scope, $selected];
    }

    private function stockGrid(Container $container, string $gridClass): ?Grid
    {
        $grid = $container->getChildBlock('grid');
        $layout = $container->getLayout();
        if (!$grid instanceof Grid || !$this->matches($grid, $gridClass)
            || !in_array($container->getTemplate(), self::CONTAINER_TEMPLATES, true)
            || $layout->getChildNames($container->getNameInLayout()) !== [$grid->getNameInLayout()]
        ) {
            return null;
        }
        $buttons = $this->buttons($container);
        if ($container instanceof ReviewDetail) {
            $button = $buttons ? reset($buttons)->getButtonItem() : null;
            $url = $container->getUrl('reports/report_review/product/');
            if (count($buttons) !== 1 || $container->getBackUrl() !== $url || $button?->getButtonKey() !== 'back_button'
                || $button->getOnclick() !== "setLocation('" . $url . "')"
            ) {
                return null;
            }
        } elseif ($buttons) {
            return null;
        }

        return $grid;
    }

    private function buttons(Container $container): array
    {
        return array_filter($container->getLayout()->getAllBlocks(), static fn ($block): bool =>
            $block instanceof ToolbarButton && $block->getContext() === $container);
    }

    private function matches(mixed $block, string $class): bool
    {
        return is_object($block) && in_array($block::class, [$class, $class . '\\Interceptor'], true);
    }
}
