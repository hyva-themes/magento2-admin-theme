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
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\Model\Value;
use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\PageFactory;
use Magento\Paypal\Helper\Data as PaypalData;
use Magento\Sales\Block\Adminhtml\Transactions\Detail;
use Magento\Sales\Block\Adminhtml\Transactions\Detail\Grid as DetailsGrid;
use Magento\Sales\Controller\Adminhtml\Order\View as OrderView;
use Magento\Sales\Controller\Adminhtml\Transactions\View;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment\Transaction;
use Psr\Log\LoggerInterface;

class TransactionPage implements ThemeRouteCapabilityInterface, ArgumentInterface, SourceInterface, PageHooksInterface
{
    private const ACTION = 'sales_transactions_view';

    /**
     * @var array|null The transaction page data, once the theme route has prepared it.
     */
    private ?array $prepared = null;

    /**
     * @var OrderDate
     */
    private OrderDate $orderDate;

    /**
     * Transaction view page on the Hyvä Admin theme.
     *
     * @param Registry $registry
     * @param Http $request
     * @param DesignInterface $design
     * @param AuthorizationInterface $authorization
     * @param UrlInterface $url
     * @param ProcessorFactory $updates
     * @param StockSalesLayout $salesLayout
     * @param LegacyLayoutFactory $layouts
     * @param LegacyGrid $grids
     * @param LoggerInterface $logger
     * @param OrderDate|null $orderDate the order pages' date format; optional for subclasses written before it
     */
    public function __construct(
        private readonly Registry $registry,
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $url,
        private readonly ProcessorFactory $updates,
        private readonly StockSalesLayout $salesLayout,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $grids,
        private readonly LoggerInterface $logger,
        ?OrderDate $orderDate = null
    ) {
        $this->orderDate = $orderDate ?? ObjectManager::getInstance()->get(OrderDate::class);
    }

    /**
     * Render the transaction page in the admin theme, isolated once it has been prepared.
     *
     * @param PageFactory $factory
     * @param bool $isView
     * @param array $arguments
     * @return array|null
     */
    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        if ($this->request->getFullActionName() === self::ACTION
            && $this->registry->registry('current_transaction') instanceof Transaction
        ) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
            if ($this->prepared !== null) {
                return [$isView, ['isIsolated' => true] + $arguments];
            }
        }

        return null;
    }

    /**
     * Whether the requested transaction page can be shown natively, preparing its data the first time.
     *
     * @param RequestInterface $request
     * @param ThemeInterface $theme
     * @return bool
     */
    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $transaction = $this->registry->registry('current_transaction');
        if (!$request instanceof Http || $request->getFullActionName() !== self::ACTION || $request->isAjax()
            || !$this->authorization->isAllowed(View::ADMIN_RESOURCE)
            || !$transaction instanceof Transaction
            || !$this->matchId($request->getParam('txn_id'), (int) $transaction->getId())
        ) {
            return false;
        }
        $order = $request->getParam('order_id');
        if ($order !== null && !$this->matchId($order, (int) $transaction->getOrderId())) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        try {
            $layout = $this->salesLayout->prepare(
                $this->updates,
                $this->layouts,
                $theme,
                self::ACTION,
                'admin-1column'
            );
            $this->prepared = $layout ? $this->prepare($transaction, $layout, $request) : null;
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento transaction.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    /**
     * The prepared transaction page data, or null when the page is not shown natively.
     *
     * @return array|null
     */
    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    /**
     * The child transactions grid of the prepared page.
     *
     * @return array
     */
    public function getGrid(): array
    {
        return $this->prepared['children'] ?? [];
    }

    /**
     * Transaction details, actions and child transactions, or null when the stock layout was customised.
     *
     * @param Transaction $transaction
     * @param LegacyLayout $layout
     * @param Http $request
     * @return array|null
     */
    private function prepare(Transaction $transaction, LegacyLayout $layout, Http $request): ?array
    {
        $detail = $layout->getBlock('sales_transactions.detail');
        $child = $layout->getBlock('sales.transactions.grid');
        $detailsGrid = $detail instanceof Detail ? $detail->getChildBlock('detail_grid') : null;
        $childContainer = $detail instanceof Detail ? $detail->getChildBlock('child_grid') : null;
        if (!$detail instanceof Detail || $this->className($detail) !== Detail::class
            || $detail->getTemplate() !== 'Magento_Sales::transactions/detail.phtml'
            || !$child instanceof Grid || $this->className($child) !== Grid::class
            || !$detailsGrid instanceof DetailsGrid || $this->className($detailsGrid) !== DetailsGrid::class
            || !$childContainer
            || $layout->getChildNames($childContainer->getNameInLayout()) !== [$child->getNameInLayout()]
            || array_diff($layout->getChildNames($detail->getNameInLayout()), [
                $detailsGrid->getNameInLayout(), $childContainer->getNameInLayout(),
            ])
            || $layout->getChildNames('content') !== [$detail->getNameInLayout()]
        ) {
            return null;
        }

        $transactionId = (string) $transaction->getTxnId();
        $order = $transaction->getOrder();
        if ($transactionId === '' || !$order instanceof Order || !$order->getId()) {
            return null;
        }
        $transactionUrl = $this->transactionUrl($transaction, $transactionId);
        if ($transactionUrl === null) {
            return null;
        }

        $raw = $detailsGrid->getTransactionAdditionalInfo();
        if (array_filter($raw, static fn (mixed $value): bool => $value !== null && !is_scalar($value))) {
            return null;
        }

        $canOpenOrder = $this->authorization->isAllowed(OrderView::ADMIN_RESOURCE);
        $listUrl = $this->url->getUrl('sales/transactions/index');
        $backUrl = $transaction->getOrderUrl();
        $fetchUrl = $detail->getUrl('sales/*/fetch', ['_current' => true]);
        $actions = $this->salesLayout->navigationActions($detail, $layout, [], [
            'back' => [$backUrl ?: $this->url->getUrl('sales/*/')],
        ], [
            'fetch' => [
                'url' => $fetchUrl,
                'handler' => "setLocation('$fetchUrl')",
                'message' => (string) __('Fetch the latest details for this transaction from the payment provider?'),
                'post' => false,
                'neutral' => true,
            ],
        ]);
        if ($actions === null) {
            return null;
        }
        if ($backUrl && !$canOpenOrder) {
            foreach ($actions as &$action) {
                if ($action['url'] === $backUrl) {
                    $action['url'] = $listUrl;
                }
            }
            unset($action);
        }

        $child->setData('row_link_label', __('View'));
        $children = $this->grids->prepare($child, $request);
        if ($children === null || $children['filters'] || $children['pageSizes']) {
            return null;
        }
        $route = ['txn_id' => (int) $transaction->getId()];
        if ($backUrl) {
            $route['order_id'] = (int) $order->getId();
        }

        $created = $this->orderDate->stamp($transaction->getCreatedAt());
        return [
            'number' => $transactionId,
            'numberUrl' => $transactionUrl,
            'parent' => (string) $transaction->getParentTxnId(),
            'parentUrl' => $transaction->getParentId()
                ? $this->url->getUrl('sales/transactions/view', ['txn_id' => $transaction->getParentId()])
                : '',
            'order' => (string) $order->getIncrementId(),
            'orderUrl' => $canOpenOrder
                ? $this->url->getUrl('sales/order/view', ['order_id' => $order->getId()])
                : '',
            'type' => __((string) $transaction->getTxnType()),
            'closed' => (bool) $transaction->getIsClosed(),
            // As the order pages show a date: no seconds, the full time in the title.
            'created' => $created['iso'] !== '' ? $created['label'] : __('N/A'),
            'createdTitle' => $created['title'],
            'createdIso' => $created['iso'],
            'actions' => $actions,
            'details' => $raw,
            'children' => ['routeParams' => $route] + $children,
        ];
    }

    /**
     * PayPal link of the transaction ID, '' when it has none, or null when its link is not PayPal's.
     *
     * @param Transaction $transaction
     * @param string $id
     * @return string|null
     */
    private function transactionUrl(Transaction $transaction, string $id): ?string
    {
        $html = $transaction->getHtmlTxnId();
        if ($html === $transaction->getTxnId()) {
            return '';
        }
        if (!defined(PaypalData::class . '::HTML_TRANSACTION_ID')
            || !preg_match('/\A[A-Za-z0-9_-]+\z/', $id)
        ) {
            return null;
        }

        foreach (['', '.sandbox'] as $environment) {
            $url = 'https://www' . $environment . '.paypal.com/cgi-bin/webscr?cmd=_view-a-trans&id=' . $id;
            $anchor = '<a target="_blank" href="' . $url . '">' . $id . '</a>';
            if ($html === $anchor && $anchor === sprintf(PaypalData::HTML_TRANSACTION_ID, $environment, $id)) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Whether a request parameter is the expected positive ID.
     *
     * @param mixed $id
     * @param int $expected
     * @return bool
     */
    private function matchId(mixed $id, int $expected): bool
    {
        return Value::id($id) !== null && (int) $id === $expected;
    }

    /**
     * Class of the block, seen through a generated interceptor.
     *
     * @param object $block
     * @return string
     */
    private function className(object $block): string
    {
        return $block instanceof InterceptorInterface ? get_parent_class($block) : $block::class;
    }
}
