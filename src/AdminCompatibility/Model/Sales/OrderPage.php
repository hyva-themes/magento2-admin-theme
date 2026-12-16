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
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\Model\StockClass;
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
use Magento\Sales\Model\ResourceModel\Transaction\Grid\Collection as Transactions;
use Psr\Log\LoggerInterface;

class OrderPage implements ThemeRouteCapabilityInterface, ArgumentInterface, SourceInterface, PageHooksInterface
{
    public const ACTION = 'sales_order_view';

    /**
     * The translated order page, once prepared; null when it falls back to Magento's.
     *
     * @var array|null
     */
    private ?array $prepared = null;

    /**
     * Session messages that existed before Magento's order view ran, so they can be shown on the translated page.
     *
     * @var array
     */
    private array $messagesBeforeView = [];

    /**
     * @param Registry $registry
     * @param Http $request
     * @param DesignInterface $design
     * @param AuthorizationInterface $authorization
     * @param ProcessorFactory $updates
     * @param StockSalesLayout $salesLayout
     * @param LegacyLayoutFactory $layouts
     * @param LegacyGrid $grids
     * @param OrderDetails $details
     * @param OrderDocuments $documents
     * @param OrderTabs $tabs
     * @param OrderDocumentLinks $documentLinks
     * @param ManagerInterface $messages
     * @param LoggerInterface $logger
     */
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
        private readonly OrderDocumentLinks $documentLinks,
        private readonly ManagerInterface $messages,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Keep the admin theme for the order view page, and build it as an isolated page once it is translated.
     *
     * @param PageFactory $factory
     * @param bool $isView
     * @param array $arguments
     * @return array|null
     */
    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        if ($this->request->getFullActionName() === self::ACTION
            && $this->registry->registry('current_order') instanceof Order
        ) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
            if ($this->prepared !== null) {
                return [$isView, ['isIsolated' => true] + $arguments];
            }
        }

        return null;
    }

    /**
     * Remember the session messages before Magento's order view consumes them.
     *
     * @param View $controller
     * @return void
     */
    public function beforeExecute(View $controller): void
    {
        $this->messagesBeforeView = $this->messages->getMessages()->getItems();
    }

    /**
     * Add the layout handle for the document or transactions grid the translated page shows.
     *
     * @param PageFactory $factory
     * @param Page $page
     * @return Page
     */
    public function afterCreate(PageFactory $factory, Page $page): Page
    {
        if (!empty($this->prepared['documentGrid'])) {
            $page->addHandle('hyva_admin_order_view_documents');
        } elseif ($this->getGrid()) {
            $page->addHandle('hyva_admin_order_view_transactions');
        }
        return $page;
    }

    /**
     * Show the remembered session messages on the translated order page.
     *
     * @param View $controller
     * @param ResultInterface $result
     * @return ResultInterface
     */
    public function afterExecute(View $controller, ResultInterface $result): ResultInterface
    {
        if ($this->prepared === null || !$result instanceof Page) {
            return $result;
        }

        $layout = $result->getLayout();
        if ($layout->getBlock('hyva.admin.order.view')) {
            // The order actions show the buttons of other modules' toolbar blocks.
            $this->salesLayout->removeButtonContributors($layout);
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

    /**
     * Translate the order view (details, documents, transactions, timeline, tabs), reporting whether it can be shown.
     *
     * @param RequestInterface $request
     * @param ThemeInterface $theme
     * @return bool
     */
    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || $request->isAjax()
            || !$this->authorization->isAllowed(View::ADMIN_RESOURCE)
        ) {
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
                deferredBlockSlots: ['order_info'],
                tabSlots: ['sales_order_tabs' => ['order_tab_info']],
                toolbarButtons: true
            );
            $documents = $layout ? $this->documents->prepare($layout, $order, $request) : null;
            if ($documents !== null && $documents['documentTab'] === '') {
                $documents = $this->prepareModuleGrid($layout, $order, $request, $documents);
            }
            if ($documents !== null) {
                $overview = !$documents['documentGrid'];
                $details = $this->details->prepare($order, $layout, $overview);
                $transactions = $overview ? $this->prepareTransactions($layout, $order, $request) : [];
                $timeline = $overview ? $this->prepareTimeline($layout, $order) : '';
                if ($details !== null && $transactions !== null && $timeline !== null) {
                    $tabs = $this->tabs->prepare(
                        $layout,
                        $order,
                        $this->documentLinks->counts($order),
                        $overview
                    );
                    $this->prepared = $details + $documents + [
                        'transactions' => $transactions,
                        'timeline' => $timeline,
                        'tabs' => $tabs,
                        'activeTab' => $this->activeTab(
                            $tabs,
                            $documents['documentTab'] ?: $request->getParam('active_tab')
                        ),
                    ];
                }
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento order details.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    /**
     * Get the translated order page, or null when it was not prepared.
     *
     * @return array|null
     */
    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    /**
     * Get the grid the page shows: the open document list, otherwise the order's transactions.
     *
     * @return array
     */
    public function getGrid(): array
    {
        return ($this->prepared['documentGrid'] ?? []) ?: ($this->prepared['transactions'] ?? []);
    }

    /**
     * The tab a link to the order asks for (?active_tab=order_history), by its hash; Information otherwise.
     *
     * @param array $tabs
     * @param mixed $requested
     * @return string
     */
    private function activeTab(array $tabs, mixed $requested): string
    {
        foreach ($tabs as $tab) {
            if ($tab['id'] === $requested && !isset($tab['href'])) {
                return $tab['slug'];
            }
        }

        return 'information';
    }

    /**
     * The order's list of another module's grid tab (?active_tab=order_rma: Adobe Commerce's Returns), read by the
     * grid translation like the document lists; its filters, sorting and pages reload it from this page.
     *
     * @param LegacyLayout $layout
     * @param Order $order
     * @param Http $request
     * @param array $documents The document tabs, none of them open.
     * @return array|null The documents with the module's grid open; unchanged when no grid tab is asked for; null
     *     when its grid cannot be translated, so Magento's page (in the compatibility shell) shows it with that tab.
     */
    private function prepareModuleGrid(LegacyLayout $layout, Order $order, Http $request, array $documents): ?array
    {
        $active = $request->getParam('active_tab');
        $tab = is_string($active) && $active !== '' ? $this->tabs->moduleGrid($layout, $active) : null;
        if ($tab === null) {
            return $documents;
        }

        $route = ['order_id' => (int) $order->getId(), 'active_tab' => $active];
        $grid = $tab['grid'];
        // The listing reloads the grid from this page, not from the tab's own AJAX route.
        $grid->setUseAjax(false)->setData('row_link_label', __('View'));
        $prepared = $this->grids->prepare($grid, $request, $route);
        if ($prepared === null) {
            return null;
        }

        return [
            'documentTab' => $active,
            'documentGrid' => $prepared + ['routeParams' => $route, 'listingLabel' => $tab['label']],
        ] + $documents;
    }

    /**
     * Get the URL the order history timeline loads from, empty when hidden, or null when its tab is customised.
     *
     * @param LegacyLayout $layout
     * @param Order $order
     * @return string|null
     */
    private function prepareTimeline(LegacyLayout $layout, Order $order): ?string
    {
        if (!$this->authorization->isAllowed(CommentsHistory::ADMIN_RESOURCE)) {
            return '';
        }
        $tab = $layout->getBlock('sales_order_tabs_tab_order_history');
        if (!StockClass::is($tab, HistoryTab::class)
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

    /**
     * Translate the order's transactions grid, empty when hidden, or null when its tab or grid is customised.
     *
     * @param LegacyLayout $layout
     * @param Order $order
     * @param Http $request
     * @return array|null
     */
    private function prepareTransactions(LegacyLayout $layout, Order $order, Http $request): ?array
    {
        if (!$this->authorization->isAllowed(Fetch::ADMIN_RESOURCE)) {
            return [];
        }
        $tab = $layout->getBlock('sales_transactions.grid.container');
        if (!StockClass::is($tab, TransactionsTab::class)) {
            return null;
        }
        if (!$tab->canShowTab() || $tab->isHidden()) {
            return [];
        }

        $grid = $tab->getChildBlock('grid');
        $collection = $grid instanceof Grid ? $grid->getCollection() : null;
        if (!StockClass::is($collection, Transactions::class)
            || !StockClass::is($grid, Grid::class)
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
}
