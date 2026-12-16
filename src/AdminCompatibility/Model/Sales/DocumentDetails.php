<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Backend\Block\Widget\Button\Item as ButtonItem;
use Magento\Bundle\Block\Adminhtml\Sales\Order\Items\Renderer as BundleRenderer;
use Magento\Downloadable\Block\Adminhtml\Sales\Items\Column\Downloadable\Name as DownloadableName;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magento\InventoryShippingAdminUi\Block\Adminhtml\Shipment\Inventory;
use Magento\Sales\Block\Adminhtml\Items\AbstractItems;
use Magento\Sales\Block\Adminhtml\Items\Renderer\DefaultRenderer;
use Magento\Sales\Block\Adminhtml\Order\Comments\View as CommentsView;
use Magento\Sales\Block\Adminhtml\Order\Creditmemo\View as CreditmemoView;
use Magento\Sales\Block\Adminhtml\Order\Invoice\View as InvoiceView;
use Magento\Sales\Block\Adminhtml\Order\View\Info;
use Magento\Sales\Block\Adminhtml\Totals;
use Magento\Sales\Controller\Adminhtml\Order\Creditmemo\AddComment as AddCreditmemoComment;
use Magento\Sales\Controller\Adminhtml\Order\Creditmemo\Cancel as CancelCreditmemo;
use Magento\Sales\Controller\Adminhtml\Order\Creditmemo\EditComment as EditCreditmemoComment;
use Magento\Sales\Controller\Adminhtml\Order\Invoice\AddComment as AddInvoiceComment;
use Magento\Sales\Controller\Adminhtml\Order\Invoice\EditComment as EditInvoiceComment;
use Magento\Sales\Controller\Adminhtml\Order\View;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Shipment;
use Magento\Sales\ViewModel\Order\Entity\EditCommentCheck;
use Magento\Shipping\Block\Adminhtml\Create\Form as ShipmentCreateForm;
use Magento\Shipping\Block\Adminhtml\Order\Tracking\View as TrackingView;
use Magento\Shipping\Block\Adminhtml\View as ShipmentView;
use Magento\Shipping\Block\Adminhtml\View\Form as ShipmentViewForm;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\AddComment as AddShipmentComment;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\AddTrack;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\EditComment as EditShipmentComment;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\RemoveTrack;
use Magento\Shipping\Helper\Data as ShippingHelper;
use Magento\Tax\Helper\Data as TaxHelper;

class DocumentDetails
{
    private const LEGACY_ACTIONS = ['back', 'save', 'send_notification'];
    private const PRICE_COLUMNS = ['price', 'subtotal', 'total', 'tax', 'discount'];

    /**
     * Wire the order page readers that invoice, shipment and credit memo pages share.
     *
     * @param OrderDetails $orders
     * @param AuthorizationInterface $authorization
     * @param ShipmentPackaging $packaging
     * @param OrderPaymentDetails $payments
     * @param BundleDocumentItems $bundleItems
     * @param InvoiceActions $invoiceActions
     * @param StockSalesLayout $salesLayout
     * @param StockSalesItem $salesItem
     * @param OrderTabs $orderTabs
     * @param OrderDocumentLinks $documentLinks
     * @param OrderDate $dates
     * @param OrderInfoRows $infoRows
     */
    public function __construct(
        private readonly OrderDetails $orders,
        private readonly AuthorizationInterface $authorization,
        private readonly ShipmentPackaging $packaging,
        private readonly OrderPaymentDetails $payments,
        private readonly BundleDocumentItems $bundleItems,
        private readonly InvoiceActions $invoiceActions,
        private readonly StockSalesLayout $salesLayout,
        private readonly StockSalesItem $salesItem,
        private readonly OrderTabs $orderTabs,
        private readonly OrderDocumentLinks $documentLinks,
        private readonly OrderDate $dates,
        private readonly OrderInfoRows $infoRows
    ) {
    }

    /**
     * Whether the document's order has only item types the native document page can show.
     *
     * @param Invoice|Shipment|Creditmemo $entity
     * @param bool $includeBundle Also accept bundle items.
     * @return bool
     */
    public function supports(Invoice|Shipment|Creditmemo $entity, bool $includeBundle = false): bool
    {
        $order = $entity->getOrder();
        $includePickup = !$entity instanceof Shipment || (bool) $entity->getId();
        $additionalTypes = StockSalesItem::GROUPED_AND_DOWNLOADABLE;
        if ($includeBundle) {
            $additionalTypes[] = 'bundle';
        }
        // Magento declares the gift card name column, with the gift card details, for invoices and credit memos only.
        if (!$entity instanceof Shipment) {
            $additionalTypes[] = StockSalesItem::GIFT_CARD;
        }

        return $order instanceof Order && $this->orders->supports($order, $additionalTypes, $includePickup);
    }

    /**
     * The invoice, shipment or credit memo page read from Magento's blocks.
     *
     * Returns null when the layout is not the stock one.
     *
     * @param Invoice|Shipment|Creditmemo $entity
     * @param LayoutInterface $layout
     * @param string $type invoice, shipment or creditmemo.
     * @param mixed $comeFrom The request's come_from parameter; set when opened from another page than the order.
     * @return array|null
     */
    public function prepare(
        Invoice|Shipment|Creditmemo $entity,
        LayoutInterface $layout,
        string $type,
        mixed $comeFrom
    ): ?array {
        $order = $entity->getOrder();
        $info = $layout->getBlock('order_info');
        $items = $layout->getBlock($type . '_items');
        $view = $layout->getBlock('sales_' . $type . '_view');
        $totals = $layout->getBlock($type . '_totals');
        $shipment = $entity instanceof Shipment;
        if (!$info instanceof Info || !$items instanceof AbstractItems
            || !($view instanceof InvoiceView || $view instanceof ShipmentView || $view instanceof CreditmemoView)
            || (!$shipment && !$totals instanceof Totals) || $this->usesOptionalBlocks($layout, $order)
        ) {
            return null;
        }
        $rows = $this->items($entity, $items);
        $summary = $shipment ? [] : $this->orders->totals($totals, $order);
        $actions = $this->actions($view, $layout, $order);
        $comments = $this->prepareComments($entity, $layout, $type);
        $paymentDetails = $this->paymentDetails($entity, $layout);
        $packaging = $shipment ? $this->packaging->prepare($entity, $layout) : [];
        $shippingCharges = $shipment ? $this->shipmentCharges($order, $layout) : '';
        if ($rows === null || $summary === null || $actions === null || $comments === null
            || $paymentDetails === null || $packaging === null || $shippingCharges === null
        ) {
            return null;
        }

        [$label, $listLabel, $itemsLabel] = match ($type) {
            'invoice' => [__('Invoice'), __('Invoices'), __('Items invoiced')],
            'shipment' => [__('Shipment'), __('Shipments'), __('Items shipped')],
            'creditmemo' => [__('Credit memo'), __('Credit memos'), __('Items refunded')],
        };
        $orderUrl = $this->authorization->isAllowed(View::ADMIN_RESOURCE) ? $info->getViewUrl($order->getId()) : '';
        $orderLabel = (string) __('Order %1', $order->getIncrementId());
        $back = !$comeFrom && $orderUrl
            ? ['label' => $orderLabel, 'url' => $view->getBackUrl()]
            : ['label' => (string) $listLabel, 'url' => $info->getUrl('sales/' . $type . '/index')];
        if ($comeFrom && $entity->getBackUrl()) {
            return null;
        }

        $inventory = $layout->getBlock('inventory_shipment');
        $sourceCode = $inventory instanceof Inventory ? $inventory->getSourceCode() : null;
        $tracking = $layout->getBlock('shipment_tracking');
        if ($shipment && (!$tracking instanceof TrackingView
            || $tracking->getTemplate() !== 'Magento_Shipping::order/tracking/view.phtml'
            || $tracking->getShipment() !== $entity
            || array_diff(
                $layout->getChildNames('shipment_tracking'),
                [$layout->getChildName('shipment_tracking', 'save_button')]
            )
        )) {
            return null;
        }
        $canAddTrack = $shipment && $this->authorization->isAllowed(AddTrack::ADMIN_RESOURCE);
        $tracks = $shipment ? $this->tracks($entity, $tracking) : [];
        $infoRows = $this->infoRows->prepare($info, $order);
        if ($infoRows === null) {
            return null;
        }

        return $this->orders->context($order, $info) + [
            'type' => $type,
            'documentId' => (int) $entity->getId(),
            'kindLabel' => (string) $label,
            'title' => (string) __('%1 %2', $label, $entity->getIncrementId()),
            'status' => $shipment ? '' : (string) $entity->getStateName(),
            'state' => $shipment ? null : (int) $entity->getState(),
            ...$this->dates->fields($entity->getCreatedAt()),
            'emailSent' => (bool) $entity->getEmailSent(),
            'paymentDetails' => $paymentDetails,
            'infoRows' => $infoRows,
            'shippingCharges' => $shippingCharges,
            'transaction' => $entity instanceof Invoice ? (string) $entity->getTransactionId() : '',
            'source' => $sourceCode ? $inventory->getSourceName($sourceCode) : '',
            'tracking' => $tracks,
            'shipmentTrackingUrl' => $tracks ? $this->shipmentTrackingUrl($entity, $layout) : '',
            'trackingShipmentId' => $shipment ? (int) $entity->getId() : null,
            'trackingCarriers' => $canAddTrack ? $tracking->getCarriers() : [],
            'trackingAddUrl' => $canAddTrack ? $tracking->getSubmitUrl() : '',
            'packaging' => $packaging,
            'itemsLabel' => (string) $itemsLabel,
            'items' => $rows,
            'columns' => $this->columns($shipment),
            'totals' => $summary,
            'comment' => $comments['form'],
            'history' => $comments['history'],
            'actions' => $actions,
            'orderUrl' => $orderUrl,
            'orderLabel' => $orderLabel,
            'orderNumber' => (string) $order->getIncrementId(),
            'back' => $back,
            // The order's tabs, this document's current: moving between the order and its documents is switching tabs.
            'tabs' => $this->orderTabs->forDocument(
                $layout,
                $order,
                $this->documentLinks->counts($order),
                $this->documentLinks->links($order),
                match ($type) {
                    'invoice' => 'order_invoices',
                    'shipment' => 'order_shipments',
                    default => 'order_creditmemos',
                },
                $orderUrl
            ),
        ];
    }

    /**
     * Whether the block is one whose extra item options the page reads itself.
     *
     * @param mixed $block
     * @return bool
     */
    public function readsItemExtra(mixed $block): bool
    {
        return $this->salesLayout->readsItemExtra($block);
    }

    /**
     * Whether the block declares a template the native pages print as it is.
     *
     * @param AbstractBlock $block
     * @return bool
     */
    public function isNativeBlock(AbstractBlock $block): bool
    {
        return $this->salesLayout->isNativeBlock($block);
    }

    /**
     * Whether the layout has blocks from optional modules the native page does not show.
     *
     * @param LayoutInterface $layout
     * @param Order $order
     * @return bool
     */
    public function usesOptionalBlocks(LayoutInterface $layout, Order $order): bool
    {
        return $this->salesLayout->usesOptionalBlocks($layout, $order);
    }

    /**
     * Item table column labels, by column key.
     *
     * @param bool $shipment
     * @return array<string,\Magento\Framework\Phrase>
     */
    private function columns(bool $shipment): array
    {
        return $shipment ? ['product' => __('Product'), 'qty' => __('Qty shipped')] : [
            'product' => __('Product'), 'price' => __('Price'), 'qty' => __('Qty'), 'subtotal' => __('Subtotal'),
            'tax' => __('Tax Amount'), 'discount' => __('Discount Amount'), 'total' => __('Row Total'),
        ];
    }

    /**
     * The document's item rows, with order quantities and return-to-stock state when creating a document.
     *
     * @param Invoice|Shipment|Creditmemo $entity
     * @param AbstractItems $block The items block whose renderers print each item.
     * @param array|null $draftItems Items of a document being created; null to read the saved document.
     * @param callable|null $bundleDraft Builds a bundle's rows for a document being created.
     * @return array|null Null when an item uses a renderer the page cannot read.
     */
    public function items(
        Invoice|Shipment|Creditmemo $entity,
        AbstractItems $block,
        ?array $draftItems = null,
        ?callable $bundleDraft = null
    ): ?array {
        $type = match (true) {
            $entity instanceof Invoice => 'invoice',
            $entity instanceof Creditmemo => 'creditmemo',
            default => 'shipment',
        };
        $mode = $draftItems === null ? 'view' : 'create';
        $template = ($entity instanceof Shipment ? 'Magento_Shipping::' : 'Magento_Sales::order/' . $type . '/')
            . $mode . '/items/renderer/default.phtml';
        $rows = [];
        foreach ($draftItems ?? $entity->getAllItems() as $item) {
            $orderItem = $item->getOrderItem();
            if (!$orderItem instanceof Order\Item) {
                return null;
            }
            if ($orderItem->getParentItemId()) {
                continue;
            }
            $renderer = $block->getItemRenderer($orderItem->getProductType());
            if ($orderItem->getProductType() === 'bundle') {
                if (!$renderer instanceof BundleRenderer
                    || !$this->salesItem->matches(
                        $renderer,
                        BundleRenderer::class,
                        "Magento_Bundle::sales/$type/$mode/items/renderer.phtml"
                    )
                ) {
                    return null;
                }
                $bundleRows = $draftItems === null ? $this->savedBundleRows($entity, $renderer, $item)
                    : ($bundleDraft ? $bundleDraft($entity, $renderer, $item) : null);
                if ($bundleRows === null) {
                    return null;
                }
                array_push($rows, ...$bundleRows);
                continue;
            }
            if (!$renderer instanceof DefaultRenderer
                || !$this->salesItem->matches($renderer, DefaultRenderer::class, $template)
            ) {
                return null;
            }
            $column = $this->salesItem->name($renderer, $orderItem, $type);
            $options = $column ? $this->orders->options($column, $orderItem) : null;
            $extra = $this->salesLayout->itemExtraOptions($block->getLayout(), $orderItem);
            if ($options === null || $extra === null) {
                return null;
            }
            $options = [...$options, ...$extra];
            $row = [
                'name' => (string) $orderItem->getName(),
                'sku' => (string) $column->getSku(),
                'options' => $options,
                'downloads' => $column instanceof DownloadableName ? $this->salesItem->downloads($column, $type) : [],
                'description' => (string) $orderItem->getDescription(),
                'qty' => (string) (float) $item->getQty(),
            ];
            if ($draftItems !== null) {
                $row['orderItemId'] = (int) $orderItem->getId();
                $row['ordered'] = (string) (float) $orderItem->getQtyOrdered();
                $row['decimal'] = (bool) $orderItem->getIsQtyDecimal();
                $row['canReturn'] = $entity instanceof Creditmemo && $block->canReturnItemToStock($item);
                $row['returnToStock'] = $entity instanceof Creditmemo && (bool) $item->getBackToStock();
            }
            if (!$entity instanceof Shipment) {
                $renderer->setItem($item);
                $row += $this->prices($renderer, $item, (int) $entity->getStoreId());
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * A saved document's rows for a bundle and its selections.
     *
     * @param Invoice|Shipment|Creditmemo $entity
     * @param BundleRenderer $renderer
     * @param Invoice\Item|Shipment\Item|Creditmemo\Item $parent The bundle's document item.
     * @return array|null
     */
    private function savedBundleRows(
        Invoice|Shipment|Creditmemo $entity,
        BundleRenderer $renderer,
        Invoice\Item|Shipment\Item|Creditmemo\Item $parent
    ): ?array {
        $documentItems = $renderer->getChildren($parent);
        if (!$documentItems) {
            return null;
        }
        $orderItem = $parent->getOrderItem();
        $lines = $entity instanceof Shipment ? [$orderItem, ...$orderItem->getChildrenItems()] : $documentItems;
        $described = $this->bundleItems->describe($renderer, $parent, $lines);
        if ($described === null) {
            return null;
        }

        $rows = [];
        foreach ($described as ['item' => $item, 'orderItem' => $line, 'label' => $label]) {
            if ($entity instanceof Shipment) {
                $shipped = $documentItems[$line->getId()] ?? null;
                $showQty = $renderer->isShipmentSeparately() === (bool) $line->getParentItemId();
                $qty = $shipped ? (float) $shipped->getQty() : ($line->getIsVirtual() ? __('N/A') : 0);
                $rows[] = $label + ['qty' => $showQty ? (string) $qty : ''];
                continue;
            }

            $showPrice = $renderer->canShowPriceInfo($item);
            $prices = $showPrice
                ? $this->prices($renderer, $item, (int) $entity->getStoreId())
                : array_fill_keys(self::PRICE_COLUMNS, '');
            $rows[] = $label + ['qty' => $showPrice ? (string) (float) $item->getQty() : ''] + $prices;
        }

        return $rows;
    }

    /**
     * An item's price, subtotal, total, tax and discount as the renderer prints them.
     *
     * @param DefaultRenderer $renderer
     * @param Invoice\Item|Creditmemo\Item $item
     * @param int $storeId
     * @return array<string,string>
     */
    private function prices(DefaultRenderer $renderer, Invoice\Item|Creditmemo\Item $item, int $storeId): array
    {
        $item->setStoreId($storeId);
        $renderer->setPriceDataObject($item);
        $values = [];
        foreach (['price', 'subtotal', 'total'] as $column) {
            $values[$column] = $this->orders->itemPrice($renderer, $item, $column);
        }
        $values['tax'] = $this->orders->text($renderer->displayPriceAttribute('tax_amount'));
        $values['discount'] = $this->orders->text($renderer->displayPriceAttribute('discount_amount'));

        return $values;
    }

    /**
     * The page's header actions from the view block's buttons, with confirmations for cancel and email.
     *
     * @param InvoiceView|ShipmentView|CreditmemoView $view
     * @param LayoutInterface $layout
     * @param Order $order
     * @return array|null
     */
    private function actions(
        InvoiceView|ShipmentView|CreditmemoView $view,
        LayoutInterface $layout,
        Order $order
    ): ?array {
        [$confirmed, $targets, $hidden] = $view instanceof InvoiceView
            ? $this->invoiceActions->prepare($view) : [[], [], []];
        $controls = $this->orders->assistanceControls($order);
        if ($view instanceof CreditmemoView) {
            // Magento can prepare a Refund button without a target on a pending memo.
            $controls['refund'] = static fn (ButtonItem $button): ?array =>
                $button->getOnclick() === "setLocation('')" && !$button->getData('url')
                && !$button->getDataAttribute() && !$button->getClassName()
                && !$button->getBeforeHtml() && !$button->getAfterHtml() ? [] : null;
            if ($view->getCreditmemo()->canCancel()) {
                if ($this->authorization->isAllowed(CancelCreditmemo::ADMIN_RESOURCE)) {
                    $url = $view->getCancelUrl();
                    $confirmed['cancel'] = [
                        'url' => $url,
                        'handler' => "setLocation('$url')",
                        'label' => (string) __('Cancel credit memo'),
                        'message' => (string) __('Cancel this credit memo?'),
                    ];
                } else {
                    $hidden[] = 'cancel';
                }
            }
        }
        if ($this->authorization->isAllowed('Magento_Sales::emails')) {
            $url = $view->getEmailUrl();
            $message = match (true) {
                $view instanceof InvoiceView => __('Are you sure you want to send an invoice email to customer?'),
                $view instanceof CreditmemoView => __('Are you sure you want to send a credit memo email to customer?'),
                default => __('Are you sure you want to send a Shipment email to customer?'),
            };
            $escaped = $view->escapeJs($view->escapeHtml($message));
            $shipment = $view instanceof ShipmentView;
            $confirmed[$shipment ? 'save' : 'send_notification'] = [
                'url' => $url,
                'handler' => $shipment ? "deleteConfirm('$escaped', '$url')" : "confirmSetLocation('$escaped', '$url')",
                'handlerData' => $shipment
                    ? ['mage-init' => ['button' => ['event' => 'save', 'target' => '#edit_form']]] : [],
                'message' => (string) $message,
            ];
        }

        $ignored = array_diff([...self::LEGACY_ACTIONS, ...$hidden], array_keys($confirmed));
        $actions = $this->salesLayout->navigationActions($view, $layout, $ignored, [
            'print' => [$view->getPrintUrl()],
            'credit-memo' => $view instanceof InvoiceView ? [$view->getCreditMemoUrl()] : [],
        ], $confirmed, $controls);
        if ($actions !== null && $targets) {
            foreach ($actions as &$action) {
                if (isset($action['url'], $targets[$action['url']])) {
                    $action['url'] = $targets[$action['url']];
                }
            }
            unset($action);
        }

        return $actions;
    }

    /**
     * The order's payment details for the document page.
     *
     * @param Invoice|Shipment|Creditmemo $entity
     * @param LayoutInterface $layout
     * @return array|null
     */
    public function paymentDetails(Invoice|Shipment|Creditmemo $entity, LayoutInterface $layout): ?array
    {
        return $this->payments->prepare($entity->getOrder(), $layout);
    }

    /**
     * The order's shipping charges as the shipment form prints them, with tax as configured.
     *
     * @param Order $order
     * @param LayoutInterface $layout
     * @return string|null Null when the form block is not the stock shipment form.
     */
    public function shipmentCharges(Order $order, LayoutInterface $layout): ?string
    {
        $form = $layout->getBlock('form');
        if ((!$form instanceof ShipmentCreateForm && !$form instanceof ShipmentViewForm)
            || !($tax = $form->getData('taxHelper')) instanceof TaxHelper
        ) {
            return null;
        }

        $includingTax = $form->displayShippingPriceInclTax($order);
        $primary = $tax->displayShippingPriceIncludingTax()
            ? $includingTax : $form->displayPriceAttribute('shipping_amount', false, ' ');
        $charges = $this->orders->text($primary);
        if ($tax->displayShippingBothPrices() && $includingTax !== $primary) {
            $charges .= ' (' . __('Incl. Tax') . ' ' . $this->orders->text($includingTax) . ')';
        }
        return $charges;
    }

    /**
     * The shipment's tracking numbers, with popup and remove URLs.
     *
     * @param Shipment $shipment
     * @param TrackingView $block
     * @return array
     */
    private function tracks(Shipment $shipment, TrackingView $block): array
    {
        $tracks = [];
        $canRemoveTrack = $this->authorization->isAllowed(RemoveTrack::ADMIN_RESOURCE);
        $helper = $block->getData('shippingHelper');
        foreach ($shipment->getTracksCollection() as $track) {
            $tracks[] = [
                'id' => (int) $track->getId(),
                'carrier' => (string) $block->getCarrierTitle($track->getCarrierCode()),
                'title' => (string) $track->getTitle(),
                'number' => (string) $track->getTrackNumber(),
                'url' => !$track->isCustom() && $helper instanceof ShippingHelper
                    ? (string) $helper->getTrackingPopupUrlBySalesModel($track) : '',
                'removeUrl' => $canRemoveTrack ? $block->getRemoveUrl($track) : '',
            ];
        }

        return $tracks;
    }

    /**
     * The popup URL for all of the shipment's tracking numbers, or empty when the form is not the stock one.
     *
     * @param Shipment $shipment
     * @param LayoutInterface $layout
     * @return string
     */
    private function shipmentTrackingUrl(Shipment $shipment, LayoutInterface $layout): string
    {
        $form = $layout->getBlock('form');
        return $form instanceof ShipmentViewForm && $form->getTemplate() === 'Magento_Shipping::view/form.phtml'
            && $form->getShipment() === $shipment
            && ($helper = $form->getData('shippingHelper')) instanceof ShippingHelper
            ? (string) $helper->getTrackingPopupUrlBySalesModel($shipment) : '';
    }

    /**
     * The comment form and comments history, or null when the comments block is not the stock one.
     *
     * @param Invoice|Shipment|Creditmemo $entity
     * @param LayoutInterface $layout
     * @param string $type
     * @return array{form:array,history:array}|null
     */
    private function prepareComments(
        Invoice|Shipment|Creditmemo $entity,
        LayoutInterface $layout,
        string $type
    ): ?array {
        $block = $layout->getBlock('order_comments');
        if (!$block instanceof CommentsView || $block->getTemplate() !== 'Magento_Sales::order/comments/view.phtml'
            || $block->getParentType() !== $type || $block->getParentBlock()?->getSource() !== $entity
            || array_diff(
                $layout->getChildNames('order_comments'),
                [$layout->getChildName('order_comments', 'submit_button')]
            )
        ) {
            return null;
        }
        $checker = $block->getData('editCommentCheck');
        if (!$checker instanceof EditCommentCheck) {
            return null;
        }
        $block->setEntity($entity);
        [$addResource, $editResource] = match ($type) {
            'invoice' => [AddInvoiceComment::ADMIN_RESOURCE, EditInvoiceComment::ADMIN_RESOURCE],
            'creditmemo' => [AddCreditmemoComment::ADMIN_RESOURCE, EditCreditmemoComment::ADMIN_RESOURCE],
            'shipment' => [AddShipmentComment::ADMIN_RESOURCE, EditShipmentComment::ADMIN_RESOURCE],
        };
        $edit = $this->authorization->isAllowed($editResource) ? $checker->getEditUrl((int) $entity->getId()) : '';
        $history = [];
        foreach ($entity->getCommentsCollection(true) as $comment) {
            $canEdit = $edit && $checker->isCommentAllowedToEdit($comment);
            $history[] = [
                'note' => $this->orders->text((string) $comment->getComment()),
                ...$this->dates->fields($comment->getCreatedAt()),
                'notified' => (bool) $comment->getIsCustomerNotified(),
                'visible' => (bool) $comment->getIsVisibleOnFront(),
                'editId' => $canEdit ? (int) $comment->getId() : null,
                'editValue' => $canEdit ? (string) $comment->getComment() : '',
            ];
        }

        return [
            'form' => [
                'url' => $this->authorization->isAllowed($addResource) ? $block->getSubmitUrl() : '',
                'edit' => $edit,
                'canNotify' => (bool) $block->canSendCommentEmail(),
            ],
            'history' => $history,
        ];
    }
}
