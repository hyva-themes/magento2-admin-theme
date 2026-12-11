<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Hyva\AdminCompatibility\Plugin\OrderHistoryFragment;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Block\Widget\Grid;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Block\Adminhtml\Order\View\Tab\History as HistoryTab;
use Magento\Sales\Block\Adminhtml\Order\View\Tab\Transactions as TransactionsTab;
use Magento\Sales\Controller\Adminhtml\Order\CommentsHistory;
use Magento\Sales\Controller\Adminhtml\Order\View;
use Magento\Sales\Controller\Adminhtml\Transactions\Fetch;
use Magento\Sales\Controller\Adminhtml\Transactions\View as TransactionView;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Payment\Transaction\CollectionFactory as TransactionCollectionFactory;
use Magento\Sales\Model\ResourceModel\Transaction\Grid\Collection as Transactions;
use Psr\Log\LoggerInterface;

class OrderPage implements ThemeRouteCapabilityInterface, ArgumentInterface, SourceInterface
{
    public const ACTION = 'sales_order_view';

    private ?array $prepared = null;
    private array $messagesBeforeView = [];

    public function __construct(
        private readonly Registry $registry,
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly StockSalesLayout $salesLayout,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $grids,
        private readonly OrderDetails $details,
        private readonly OrderDocuments $documents,
        private readonly OrderTabs $tabs,
        private readonly TransactionCollectionFactory $transactionCollections,
        private readonly ManagerInterface $messages,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        if ($this->request->getFullActionName() === self::ACTION && $this->registry->registry('current_order') instanceof Order) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
            if ($this->prepared !== null) {
                return [$isView, ['isIsolated' => true] + $arguments];
            }
        }

        return null;
    }

    public function beforeExecute(View $controller): void
    {
        $this->messagesBeforeView = $this->messages->getMessages()->getItems();
    }

    public function afterCreate(PageFactory $factory, Page $page): Page
    {
        if (!empty($this->prepared['documentGrid'])) {
            $page->addHandle('hyva_admin_order_view_documents');
        } elseif ($this->getGrid()) {
            $page->addHandle('hyva_admin_order_view_transactions');
        }
        return $page;
    }

    public function afterExecute(View $controller, ResultInterface $result): ResultInterface
    {
        if ($this->prepared === null || !$result instanceof Page) {
            return $result;
        }

        $layout = $result->getLayout();
        if ($layout->getBlock('hyva.admin.order.view')) {
            $layout->initMessages();
            $block = $layout->getMessagesBlock();
            foreach ($this->messagesBeforeView as $message) {
                if (!in_array($message, $block->getMessageCollection()->getItems(), true)) {
                    $block->addMessage($message);
                }
            }
        }

        return $result;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || $request->isAjax() || !$this->authorization->isAllowed(View::ADMIN_RESOURCE)) {
            return false;
        }
        $order = $this->registry->registry('current_order');
        $id = $request->getParam('order_id');
        if (!$order instanceof Order || (!is_string($id) && !is_int($id))
            || !ctype_digit((string) $id) || (int) $id <= 0 || (int) $order->getId() !== (int) $id
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        try {
            if (!$this->details->supportsOrder($order)) {
                return false;
            }
            $layout = $this->salesLayout->prepare(
                $this->updates,
                $this->layouts,
                $theme,
                [self::ACTION, 'hyva_admin_order_transactions_source'],
                'admin-2columns-left',
                ['sales_order_view_invoice_grid', 'sales_order_view_creditmemo_grid', 'sales_order_view_shipment_grid'],
                tabSlots: ['sales_order_tabs' => ['order_tab_info']]
            );
            $documents = $layout ? $this->documents->prepare($layout, $order, $request) : null;
            if ($documents !== null) {
                $overview = !$documents['documentGrid'];
                $details = $this->details->prepare($order, $layout, $overview);
                $transactions = $overview ? $this->prepareTransactions($layout, $order, $request) : [];
                $timeline = $overview ? $this->prepareTimeline($layout, $order) : '';
                if ($details !== null && $transactions !== null && $timeline !== null) {
                    $tabs = $this->tabs->prepare($layout, $order, $this->counts($order), $overview);
                    $this->prepared = $details + $documents + [
                        'transactions' => $transactions,
                        'timeline' => $timeline,
                        'tabs' => $tabs,
                        'activeTab' => $this->activeTab($tabs, $documents['documentTab'] ?: $request->getParam('active_tab')),
                    ];
                }
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento order details.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    public function getGrid(): array
    {
        return ($this->prepared['documentGrid'] ?? []) ?: ($this->prepared['transactions'] ?? []);
    }

    /**
     * What Magento's own order tabs would list: the documents and transactions of this order the admin may see.
     *
     * @return array<string, int>
     */
    private function counts(Order $order): array
    {
        $counts = [];
        foreach ([
            'order_invoices' => ['Magento_Sales::sales_invoice', 'getInvoiceCollection'],
            'order_shipments' => ['Magento_Sales::shipment', 'getShipmentsCollection'],
            'order_creditmemos' => ['Magento_Sales::sales_creditmemo', 'getCreditmemosCollection'],
        ] as $tab => [$resource, $collection]) {
            $counts[$tab] = $this->authorization->isAllowed($resource) ? count($order->{$collection}()) : 0;
        }
        $counts['order_transactions'] = $this->authorization->isAllowed(Fetch::ADMIN_RESOURCE)
            ? $this->transactionCollections->create()->addOrderIdFilter((int) $order->getId())->getSize() : 0;

        return $counts;
    }

    /**
     * The tab a link to the order asks for (?active_tab=order_history), by its hash; Information otherwise.
     */
    private function activeTab(array $tabs, mixed $requested): string
    {
        foreach ($tabs as $tab) {
            if ($tab['id'] === $requested) {
                return $tab['slug'];
            }
        }

        return 'information';
    }

    private function prepareTimeline(LegacyLayout $layout, Order $order): ?string
    {
        if (!$this->authorization->isAllowed(CommentsHistory::ADMIN_RESOURCE)) {
            return '';
        }
        $tab = $layout->getBlock('sales_order_tabs_tab_order_history');
        if (!$tab instanceof HistoryTab || !$this->isStock($tab, HistoryTab::class)
            || $tab->getTemplate() !== OrderHistoryFragment::STOCK_TEMPLATE
        ) {
            return null;
        }
        if (!$tab->canShowTab() || $tab->isHidden()) {
            return '';
        }

        return $tab->getUrl('sales/order/commentsHistory', [
            'order_id' => $order->getId(),
            '_query' => [OrderHistoryFragment::FLAG => '1'],
        ]);
    }

    private function prepareTransactions(LegacyLayout $layout, Order $order, Http $request): ?array
    {
        if (!$this->authorization->isAllowed(Fetch::ADMIN_RESOURCE)) {
            return [];
        }
        $tab = $layout->getBlock('sales_transactions.grid.container');
        if (!$tab instanceof TransactionsTab || !$this->isStock($tab, TransactionsTab::class)) {
            return null;
        }
        if (!$tab->canShowTab() || $tab->isHidden()) {
            return [];
        }

        $grid = $tab->getChildBlock('grid');
        $collection = $grid instanceof Grid ? $grid->getCollection() : null;
        if (!$collection instanceof Transactions || !$this->isStock($collection, Transactions::class)
            || !$this->isStock($grid, Grid::class)
            || $layout->getChildNames($tab->getNameInLayout()) !== [$grid->getNameInLayout()]
        ) {
            return null;
        }

        $route = ['order_id' => (int) $order->getId()];
        $collection->addOrderIdFilter($route['order_id']);
        $grid->setData('row_link_label', __('View'));
        if (!$this->authorization->isAllowed(TransactionView::ADMIN_RESOURCE)) {
            $grid->getColumnSet()->unsetData('rowUrl');
        }
        $previousOrder = $request->getUserParam('order_id');
        $request->setParam('order_id', $route['order_id']);
        try {
            $prepared = $this->grids->prepare($grid, $request, $route);
        } finally {
            $request->setParam('order_id', $previousOrder);
        }

        return $prepared === null ? null : $prepared + ['routeParams' => $route];
    }

    private function isStock(object $component, string $class): bool
    {
        return in_array($component::class, [$class, $class . '\\Interceptor'], true);
    }
}
