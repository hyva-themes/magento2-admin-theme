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
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Design\ThemeInterface;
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

class GridPage implements SourceInterface, ThemeRouteCapabilityInterface
{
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

    private const SCOPE_KEYS = ['website', 'group', 'store'];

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
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $action = strtolower($request->getFullActionName());
        $route = self::ROUTES[$action] ?? null;
        if (!$request instanceof Http || !$route || $request->getParam('ajax')
            || !$this->authorization->isAllowed($route[0])
        ) {
            return false;
        }
        if ($this->grid) {
            return true;
        }

        [, $path, $containerClass, $scopeBlock] = $route;
        $dynamic = $containerClass !== Lowstock::class;
        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_report_grid']);
            $update->load(['admin-1column', 'default', $action]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $scopeData = $scopeBlock ? $this->scopeFrom($request, $layout->getBlock($scopeBlock)) : [[], []];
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
            $gridClass = match ($content) {
                [] => $dynamic ? $containerClass . '\\Grid' : null,
                ['adminhtml.report.grid.container'] => $dynamic ? null : Lowstock\Grid::class,
                ['adminhtml.report.grid.container.inventory'] => $dynamic ? null : InventoryGrid::class,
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
        $containerClass = self::ROUTES[strtolower($this->request->getFullActionName())][2] ?? null;
        if (!$containerClass || $containerClass === Lowstock::class || !$this->grid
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

    private function scopeFrom(Http $request, mixed $switcher): ?array
    {
        if (!$switcher instanceof Switcher || !$this->matches($switcher, Switcher::class)
            || $switcher->getTemplate() !== 'Magento_Backend::store/switcher.phtml'
            || $switcher->getChildNames() || $switcher->getStoreVarName() !== 'store'
        ) {
            return null;
        }
        $pending = $request->getParam('report_scope');
        $selected = [];
        foreach (self::SCOPE_KEYS as $name) {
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
            || $container->getTemplate() !== 'Magento_Backend::widget/grid/container.phtml'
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
