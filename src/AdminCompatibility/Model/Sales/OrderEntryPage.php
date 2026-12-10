<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Model\Session\Quote;
use Magento\Backend\Model\UrlInterface;
use Magento\Backend\Model\Widget\Grid\Row\UrlGeneratorId;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Block\Adminhtml\Order\Create;
use Magento\Sales\Block\Adminhtml\Order\Create\Customer;
use Magento\Sales\Block\Adminhtml\Order\Create\Form;
use Magento\Sales\Block\Adminhtml\Order\Create\Store;
use Magento\Sales\Block\Adminhtml\Order\Create\Store\Select;
use Magento\Sales\Controller\Adminhtml\Order\Create\Index as CreateIndex;
use Magento\Sales\Controller\Adminhtml\Order\Edit\Index as EditIndex;
use Psr\Log\LoggerInterface;

class OrderEntryPage implements ThemeRouteCapabilityInterface, SourceInterface
{
    public const ACTION = 'sales_order_create_index';
    public const EDIT_ACTION = 'sales_order_edit_index';
    public const ROUTE = 'sales/order_create/index';

    private bool $pageReady = false;
    private ?array $prepared = null;
    private array $grid = [];
    private array $pendingMessages = [];

    public function __construct(
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly Quote $session,
        private readonly OrderQuoteProducts $context,
        private readonly UrlInterface $urls,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $translator,
        private readonly OrderProductsPage $products,
        private readonly OrderConfigurationPage $configuration,
        private readonly OrderAddressesPage $addresses,
        private readonly OrderShippingPage $shipping,
        private readonly OrderPaymentPage $payment,
        private readonly OrderReviewPage $review,
        private readonly LoggerInterface $logger,
        private readonly ManagerInterface $messages,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        if (!$this->pageReady && !$this->request->isAjax() && $this->currentTheme->isEnabled()
            && $this->context->matchesAction($this->request, 'index') && $this->canEnter()
        ) {
            if (!$this->registry->registry('rule_data') && $this->request->getFullActionName() === self::EDIT_ACTION) {
                try {
                    if (!$this->context->getQuote()) {
                        return null;
                    }
                    $this->context->initializeRules();
                } catch (\Throwable $error) {
                    $this->logger->debug('Cannot initialize Magento order edit rules.', ['exception' => $error]);
                    return null;
                }
            }
            if ($this->registry->registry('rule_data')) {
                $this->pageReady = true;
                $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
            }
        }

        return $this->prepared !== null ? [$isView, ['isIsolated' => true] + $arguments] : null;
    }

    public function afterCreate(PageFactory $factory, Page $page): Page
    {
        $handle = match ($this->prepared['stage'] ?? null) {
            'products' => OrderProductsPage::HANDLE,
            'configure' => OrderConfigurationPage::HANDLE,
            'addresses' => OrderAddressesPage::HANDLE,
            'shipping' => OrderShippingPage::HANDLE,
            'payment' => OrderPaymentPage::HANDLE,
            'review' => OrderReviewPage::HANDLE,
            default => null,
        };
        if ($handle) {
            $page->addHandle($handle);
        }

        return $page;
    }

    public function beforeExecute(CreateIndex|EditIndex $controller): void
    {
        $this->pendingMessages = $this->messages->getMessages()->getItems();
    }

    public function afterExecute(CreateIndex|EditIndex $controller, ResultInterface $result): ResultInterface
    {
        if ($this->prepared !== null && $result instanceof Page) {
            $layout = $result->getLayout();
            if ($layout->getBlock('hyva.admin.sales.order.entry')) {
                $layout->initMessages();
                $block = $layout->getMessagesBlock();
                foreach ($this->pendingMessages as $message) {
                    if (!in_array($message, $block->getMessageCollection()->getItems(), true)) {
                        $block->addMessage($message);
                    }
                }
            }
        }

        return $result;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$this->pageReady || !$request instanceof Http || $request->isAjax()
            || !$this->context->matchesAction($request, 'index') || !$this->canEnter()
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        $customerId = $this->session->getCustomerId();
        if ($customerId !== null && $this->session->getStoreId()) {
            $step = $request->getParam(OrderAddressesPage::PARAM);
            if ($step === 'configure') {
                $this->prepared = $this->configuration->prepare($request, $theme);
                return $this->prepared !== null;
            }
            $page = match ($step) {
                'addresses' => $this->addresses,
                'shipping' => $this->shipping,
                'payment' => $this->payment,
                'review' => $this->review,
                default => null,
            };
            if ($page) {
                $this->prepared = $page->prepare($theme);
                return $this->prepared !== null;
            }
            $products = $this->products->prepare($request, $theme);
            if ($products === null) {
                return false;
            }

            $this->grid = $products['grid'];
            unset($products['grid']);
            $this->prepared = ['stage' => 'products'] + $products;
            return true;
        }
        if ($this->context->mode() !== 'new') {
            return false;
        }

        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_order_entry']);
            $update->load(['admin-1column', 'default', self::ACTION]);
            $update->addUpdate('<referenceBlock name="data" remove="true"/>');
            $update->addUpdate('<referenceBlock name="message" remove="true"/>');
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $form = $layout->getBlock('order_create_form');
            $page = $layout->getBlock('order_content');
            if (!$form instanceof Form || !$this->usesStockClass($form, Form::class)
                || $form->getTemplate() !== 'Magento_Sales::order/create/form.phtml'
                || !$page instanceof Create || !$this->usesStockClass($page, Create::class)
                || array_diff($layout->getChildNames('order_create_form'), ['message', 'customer.grid.container', 'store', 'data'])
            ) {
                return false;
            }

            if ($customerId === null) {
                $customer = $layout->getBlock('customer.grid.container');
                $block = $layout->getBlock('adminhtml.customer.grid.container');
                if (!$customer instanceof Customer || !$this->usesStockClass($customer, Customer::class)
                    || $customer->getTemplate() !== 'Magento_Sales::order/create/abstract.phtml'
                    || $layout->getChildNames('customer.grid.container') !== ['adminhtml.customer.grid.container']
                    || !$block instanceof Grid || !$this->usesStockClass($block, Grid::class)
                ) {
                    return false;
                }
                $grid = $this->customers($block, $request);
                if ($grid === null) {
                    return false;
                }
                $this->grid = $grid;
                $this->prepared = [
                    'stage' => 'customer', 'heading' => $customer->getHeaderText(), 'back' => $page->getBackUrl(),
                    'newCustomer' => $this->authorization->isAllowed('Magento_Customer::manage')
                        ? $this->urls->getUrl(self::ROUTE, ['customer_id' => 'false']) : '',
                ];
            } else {
                $store = $layout->getBlock('store');
                $select = $layout->getBlock('select');
                if (!$store instanceof Store || !$this->usesStockClass($store, Store::class)
                    || $store->getTemplate() !== 'Magento_Sales::order/create/abstract.phtml'
                    || $layout->getChildNames('store') !== ['select']
                    || !$select instanceof Select || !$this->usesStockClass($select, Select::class)
                    || $select->getTemplate() !== 'Magento_Sales::order/create/store/select.phtml'
                ) {
                    return false;
                }
                $groups = $this->stores($select);
                if (!$groups) {
                    return false;
                }
                $this->prepared = [
                    'stage' => 'store', 'heading' => $store->getHeaderText(), 'groups' => $groups,
                    'back' => $this->urls->getUrl('sales/order_create/start'), 'continue' => $this->urls->getUrl(self::ROUTE),
                ];
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento order entry.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    private function canEnter(): bool
    {
        return $this->context->mode() === 'new'
            ? $this->authorization->isAllowed('Magento_Sales::create')
            : $this->context->canAccess();
    }

    private function customers(Grid $block, Http $request): ?array
    {
        $columns = $block->getColumnSet();
        if (!$columns instanceof Grid\ColumnSet || !$this->usesStockClass($columns, Grid\ColumnSet::class)
            || $columns->getData('rowUrl') !== ['generatorClass' => UrlGeneratorId::class]
            || $block->getRowClickCallback() !== 'order.selectCustomer.bind(order)'
        ) {
            return null;
        }

        $block->setRowClickCallback('openGridRow');
        $columns->unsetData('rowUrl');
        $grid = $this->translator->prepare($block, $request);
        if (!$grid || isset($grid['columns']['native_actions']) || $grid['bulk']) {
            return null;
        }
        $customers = array_values($block->getCollection()->getItems());
        if (count($customers) !== count($grid['items'])) {
            return null;
        }
        foreach ($grid['items'] as $index => &$row) {
            $id = $customers[$index]->getId();
            if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id < 1) {
                return null;
            }
            $row['native_actions']['select'] = [
                'label' => __('Select'), 'href' => $this->urls->getUrl(self::ROUTE, ['customer_id' => (int) $id]),
            ];
        }
        unset($row);
        $grid['columns']['native_actions'] = [
            'key' => 'native_actions', 'label' => (string) __('Actions'), 'cell' => 'actions', 'sortable' => false,
        ];

        return $grid;
    }

    private function stores(Select $select): array
    {
        $groups = [];
        foreach ($select->getWebsiteCollection() as $website) {
            foreach ($select->getGroupCollection($website) as $group) {
                $options = [];
                foreach ($select->getStoreCollection($group) as $store) {
                    if ((int) $store->getId() > 0) {
                        $options[(int) $store->getId()] = (string) $store->getName();
                    }
                }
                if ($options) {
                    $groups[] = ['label' => __('%1 / %2', $website->getName(), $group->getName()), 'options' => $options];
                }
            }
        }

        return $groups;
    }

    private function usesStockClass(object $block, string $class): bool
    {
        return in_array($block::class, [$class, $class . '\\Interceptor'], true);
    }
}
