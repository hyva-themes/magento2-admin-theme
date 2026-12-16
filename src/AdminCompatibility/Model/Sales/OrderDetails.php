<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Customer\AssistanceFactory;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Widget\Button\Item as ButtonItem;
use Magento\Bundle\Block\Adminhtml\Sales\Order\View\Items\Renderer as BundleRenderer;
use Magento\Downloadable\Block\Adminhtml\Sales\Items\Column\Downloadable\Name as DownloadableName;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Phrase;
use Magento\Framework\View\LayoutInterface;
use Magento\InventoryShippingAdminUi\Block\Adminhtml\Order\View\ShipButton;
use Magento\LoginAsCustomerAdminUi\Controller\Adminhtml\Login\Login;
use Magento\Sales\Block\Adminhtml\Items\AbstractItems;
use Magento\Sales\Block\Adminhtml\Items\Column\Name;
use Magento\Sales\Block\Adminhtml\Order\AbstractOrder;
use Magento\Sales\Block\Adminhtml\Order\Totals;
use Magento\Sales\Block\Adminhtml\Order\Totals\Item as TotalsItem;
use Magento\Sales\Block\Adminhtml\Order\Totals\Tax;
use Magento\Sales\Block\Adminhtml\Order\View;
use Magento\Sales\Block\Adminhtml\Order\View\History;
use Magento\Sales\Block\Adminhtml\Order\View\Info;
use Magento\Sales\Block\Adminhtml\Order\View\Items;
use Magento\Sales\Block\Adminhtml\Order\View\Items\Renderer\DefaultRenderer;
use Magento\Sales\Block\Adminhtml\Totals as SalesTotals;
use Magento\Sales\Controller\Adminhtml\Order\AddComment;
use Magento\Sales\Controller\Adminhtml\Order\Address as AddressAction;
use Magento\Sales\Model\Order;
use Magento\Shipping\Helper\Data as ShippingHelper;
use Magento\Weee\Block\Adminhtml\Items\Price\Renderer as FixedTaxRenderer;

class OrderDetails
{
    private const METHODS = ['checkmo', 'banktransfer', 'cashondelivery', 'free', 'purchaseorder'];
    private const ITEM_TYPES = ['simple', 'configurable', 'virtual'];
    private const VIEW_ITEM_TYPES = [
        ...self::ITEM_TYPES, 'grouped', 'downloadable', 'bundle', StockSalesItem::GIFT_CARD
    ];
    private const ITEM_COLUMNS = [
        'product', 'status', 'price-original', 'price', 'ordered-qty', 'subtotal',
        'tax-amount', 'tax-percent', 'discont', 'total',
    ];
    private const LEGACY_ACTIONS = [
        'back', 'void_payment', 'accept_payment', 'deny_payment', 'get_review_payment_update',
    ];

    /**
     * Order view details: collaborators for payment, gift, action, pickup and stock layout data.
     *
     * @param AuthorizationInterface $authorization
     * @param OrderPaymentDetails $payments
     * @param OrderGiftMessages $gifts
     * @param OrderPaymentActions $paymentActions
     * @param OrderStateActions $stateActions
     * @param OrderPickupFactory $pickup
     * @param AssistanceFactory $assistance
     * @param OrderFileOptions $fileOptions
     * @param OrderOverview $overview
     * @param StockSalesLayout $salesLayout
     * @param StockSalesItem $salesItem
     * @param FallbackDiagnostics $diagnostics
     * @param OrderDate $dates
     * @param ActionIcons $actionIcons
     * @param OrderInfoRows $infoRows
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly OrderPaymentDetails $payments,
        private readonly OrderGiftMessages $gifts,
        private readonly OrderPaymentActions $paymentActions,
        private readonly OrderStateActions $stateActions,
        private readonly OrderPickupFactory $pickup,
        private readonly AssistanceFactory $assistance,
        private readonly OrderFileOptions $fileOptions,
        private readonly OrderOverview $overview,
        private readonly StockSalesLayout $salesLayout,
        private readonly StockSalesItem $salesItem,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly OrderDate $dates,
        private readonly ActionIcons $actionIcons,
        private readonly OrderInfoRows $infoRows
    ) {
    }

    /**
     * Whether the order's payment method and contents can be shown on the native order page.
     *
     * @param Order $order
     * @param string[] $additionalItemTypes Product types allowed on top of simple, configurable and virtual.
     * @param bool $includePickup Whether in-store pickup orders are allowed.
     * @return bool
     */
    public function supports(Order $order, array $additionalItemTypes = [], bool $includePickup = false): bool
    {
        return $this->supportsPayment($order)
            && $this->supportsContents(
                $order,
                additionalItemTypes: $additionalItemTypes,
                includePickup: $includePickup
            );
    }

    /**
     * Whether the order view page can show this order, with every product type it renders.
     *
     * @param Order $order
     * @return bool
     */
    public function supportsOrder(Order $order): bool
    {
        return $this->supportsPayment($order) && $this->supportsItemTypes($order, self::VIEW_ITEM_TYPES, true);
    }

    /**
     * Whether the payment method is an offline one, PayPal, or a plain method opted in by config.
     *
     * @param Order $order
     * @return bool
     */
    private function supportsPayment(Order $order): bool
    {
        if (in_array($order->getPayment()?->getMethod(), self::METHODS, true)
            || $this->payments->supportsPaypal($order)
        ) {
            return true;
        }
        $method = $order->getPayment()?->getMethodInstance();

        return $method && $method->getInfoBlockType() === \Magento\Payment\Block\Info::class
            && (bool) $method->getConfigData('hyva_admin_simple_payment', $order->getStoreId());
    }

    /**
     * Whether every item of the order has a supported product type.
     *
     * @param Order $order
     * @param string[] $additionalItemTypes Product types allowed on top of simple, configurable and virtual.
     * @param bool $includePickup Whether in-store pickup orders are allowed.
     * @return bool
     */
    public function supportsContents(Order $order, array $additionalItemTypes = [], bool $includePickup = false): bool
    {
        return $this->supportsItemTypes($order, [...self::ITEM_TYPES, ...$additionalItemTypes], $includePickup);
    }

    /**
     * Whether every item's product type is in the list, recording the first unsupported one.
     *
     * @param Order $order
     * @param string[] $types
     * @param bool $includePickup Whether in-store pickup orders are allowed.
     * @return bool
     */
    private function supportsItemTypes(Order $order, array $types, bool $includePickup): bool
    {
        if (!$includePickup && OrderPickup::matches($order)) {
            return false;
        }
        foreach ($order->getAllItems() as $item) {
            if (!in_array($item->getProductType(), $types, true)) {
                $this->diagnostics->record('order-item-unsupported', ['type' => (string) $item->getProductType()]);
                return false;
            }
        }

        return true;
    }

    /**
     * Order page data from the stock layout blocks, or null when a block was customised.
     *
     * @param Order $order
     * @param LayoutInterface $layout
     * @param bool $includeOverview False to return only the heading: number, status, dates and actions.
     * @return array|null
     */
    public function prepare(Order $order, LayoutInterface $layout, bool $includeOverview = true): ?array
    {
        $info = $layout->getBlock('order_info');
        $view = $layout->getBlock('sales_order_edit');
        if (!$info instanceof Info || !$view instanceof View || ($actions = $this->actions($view, $layout)) === null) {
            return null;
        }
        $heading = [
            'id' => (int) $order->getId(),
            'number' => (string) $order->getIncrementId(),
            'status' => (string) $order->getStatusLabel(),
            'state' => (string) $order->getState(),
            // The page header reads "22 Nov 2026, 14:08": the date and the time, without seconds.
            'placed' => $this->dates->fields($order->getCreatedAt())['date'],
            'actions' => $actions,
        ] + $this->dates->fields($order->getCreatedAt());
        if (!$includeOverview) {
            return $heading;
        }

        $items = $layout->getBlock('order_items');
        $totals = $layout->getBlock('order_totals');
        $history = $layout->getBlock('order_history');
        if (!$items instanceof Items || !$totals instanceof Totals || !$history instanceof History
            || $this->salesLayout->usesOptionalBlocks($layout, $order)
        ) {
            return null;
        }
        $header = $items->getColumns();
        if (!is_array($header) || array_keys($header) !== self::ITEM_COLUMNS) {
            return null;
        }
        $giftCards = [];
        $itemRows = $this->items($items, $order, $giftCards);
        $summary = $this->totals($totals, $order);
        $paymentDetails = $this->payments->prepare($order, $layout);
        $gifts = $this->gifts->prepare($order, $layout);
        $wrapping = $this->gifts->wrapping($order, $layout);
        if ($itemRows === null || $summary === null || $paymentDetails === null
            || $gifts === null || $wrapping === null
        ) {
            return null;
        }
        $infoRows = $this->infoRows->prepare($info, $order);
        if ($infoRows === null) {
            return null;
        }

        $editAddresses = [];
        if ($this->authorization->isAllowed(AddressAction::ADMIN_RESOURCE)) {
            foreach ([
                'billing' => $order->getBillingAddress(),
                'shipping' => $order->getShippingAddress()
            ] as $kind => $address) {
                if ($address?->getId() && $info->getAddressEditLink($address) !== '') {
                    $editAddresses[$kind] = $info->getUrl('sales/order/address', ['address_id' => $address->getId()]);
                }
            }
        }

        return $this->context($order, $info) + $heading + [
            'items' => $itemRows,
            'columns' => $header,
            'totals' => $summary,
            'paymentDetails' => $paymentDetails,
            'infoRows' => $infoRows,
            'gifts' => $gifts,
            'giftWrapping' => $wrapping,
            'editAddresses' => $editAddresses,
            'orderTrackingUrl' => $this->trackingUrl($order, $layout),
            'comment' => $this->comment($order, $history, $view),
            'history' => $this->history($order, $history),
            'documents' => $this->documents($order, $info),
        ] + $this->overview->prepare($order, $info, $history, $giftCards);
    }

    /**
     * Tracking popup URL of a shipped order, or '' when it has no tracks or the shipping block was replaced.
     *
     * @param Order $order
     * @param LayoutInterface $layout
     * @return string
     */
    private function trackingUrl(Order $order, LayoutInterface $layout): string
    {
        $shipping = $layout->getBlock('order_shipping_view');
        if ($order->getIsVirtual() || !$shipping instanceof AbstractOrder
            || $shipping->getTemplate() !== 'Magento_Shipping::order/view/info.phtml'
            || $shipping->getOrder() !== $order
            || !($helper = $shipping->getData('shippingHelper')) instanceof ShippingHelper
            || !$order->getTracksCollection()->count()
        ) {
            return '';
        }

        return (string) $helper->getTrackingPopupUrlBySalesModel($order);
    }

    /**
     * Customer, address, payment and shipping facts shown beside the order.
     *
     * @param Order $order
     * @param Info $info
     * @return array<string, mixed>
     */
    public function context(Order $order, Info $info): array
    {
        $info->setOrder($order);
        $payment = $order->getPayment();
        $billing = $order->getBillingAddress();
        $shipping = $order->getShippingAddress();
        $customer = trim((string) $order->getCustomerName());
        $guest = (bool) $order->getCustomerIsGuest();
        $customerUrl = !$guest && $this->authorization->isAllowed('Magento_Customer::manage')
            ? $info->getCustomerViewUrl() : '';

        return [
            'store' => $this->text((string) $info->getOrderStoreName()),
            'storeId' => (int) $order->getStoreId(),
            'currency' => (string) $order->getOrderCurrencyCode(),
            'customer' => $customer ?: (string) ($billing?->getName() ?? ''),
            'email' => (string) $order->getCustomerEmail(),
            'customerUrl' => $customerUrl,
            'customerGroup' => $guest ? (string) __('Guest') : $info->getCustomerGroupName(),
            'customerAttributes' => array_map(fn (array $attribute): array => [
                'label' => (string) $attribute['label'],
                'value' => $this->text((string) $attribute['value']),
            ], $info->getCustomerAccountData()),
            'billing' => $billing ? $this->text((string) $info->getFormattedAddress($billing)) : '',
            'shipping' => $shipping ? $this->text((string) $info->getFormattedAddress($shipping)) : '',
            'virtual' => (bool) $order->getIsVirtual(),
            'payment' => (string) $payment->getMethodInstance()->getConfigData('title', $order->getStoreId()),
            'purchaseOrder' => (string) $payment->getPoNumber(),
            'checkPayable' => $payment->getMethod() === 'checkmo'
                ? (string) $payment->getAdditionalInformation('payable_to') : '',
            'checkAddress' => $payment->getMethod() === 'checkmo'
                ? (string) $payment->getAdditionalInformation('mailing_address') : '',
            'shippingMethod' => (string) $order->getShippingDescription(),
            'pickupLocation' => OrderPickup::matches($order) ? $this->pickup->create()->location($order) : '',
            'remoteIp' => $info->shouldDisplayCustomerIp() ? (string) $order->getRemoteIp() : '',
        ];
    }

    /**
     * Item rows of the order, or null when an item renderer was customised.
     *
     * @param Items $block
     * @param Order $order
     * @param array<int,array> $giftCards Receives the options of gift card items, keyed by item ID: the stock gift
     *     card column adds the sender, recipient and accounts to them.
     * @return array<int, array<string, mixed>>|null
     */
    private function items(Items $block, Order $order, array &$giftCards = []): ?array
    {
        $rows = [];
        foreach ($block->getItemsCollection() as $item) {
            if ($item->getParentItemId()) {
                continue;
            }
            $renderer = $block->getItemRenderer($item->getProductType());
            if ($item->getProductType() === 'bundle') {
                if (!$renderer instanceof BundleRenderer
                    || !$this->salesItem->matches(
                        $renderer,
                        BundleRenderer::class,
                        'Magento_Bundle::sales/order/view/items/renderer.phtml'
                    )
                    || ($bundle = $this->bundleItems($renderer, $item, $order)) === null
                ) {
                    return null;
                }
                array_push($rows, ...$bundle);
                continue;
            }
            if (!$renderer instanceof DefaultRenderer
                || !$this->salesItem->matches(
                    $renderer,
                    DefaultRenderer::class,
                    'Magento_Sales::order/view/items/renderer/default.phtml'
                )
            ) {
                return null;
            }
            $renderer->setItem($item);
            $name = $this->salesItem->name($renderer, $item);
            $options = $name ? $this->options($name, $item) : null;
            $extra = $this->salesLayout->itemExtraOptions($block->getLayout(), $item);
            if ($options === null || $extra === null) {
                return null;
            }
            if ($item->getProductType() === StockSalesItem::GIFT_CARD) {
                $giftCards[(int) $item->getId()] = $options;
            }
            $options = [...$options, ...$extra];
            $rows[] = [
                'name' => (string) $item->getName(),
                'sku' => (string) $name->getSku(),
                'options' => $options,
                'downloads' => $name instanceof DownloadableName ? $this->salesItem->downloads($name) : [],
                'description' => (string) $item->getDescription(),
                'ordered-qty' => $this->quantity($item),
            ] + $this->itemPrices($renderer, $item, $order);
        }

        return $rows;
    }

    /**
     * Rows for a bundle item and its selections, or null when a selection is not supported.
     *
     * @param BundleRenderer $renderer
     * @param Order\Item $parent
     * @param Order $order
     * @return array<int, array<string, mixed>>|null
     */
    private function bundleItems(BundleRenderer $renderer, Order\Item $parent, Order $order): ?array
    {
        $renderer->setItem($parent);
        $parentOptions = $this->readOptions($renderer->getOrderOptions());
        if ($parentOptions === null) {
            return null;
        }

        $rows = [];
        $previousOption = null;
        foreach ([$parent, ...$parent->getChildrenItems()] as $item) {
            $details = [
                'name' => (string) $parent->getName(), 'sku' => (string) $parent->getSku(),
                'options' => $parentOptions, 'description' => (string) $parent->getDescription(),
            ];
            if ($item !== $parent) {
                $attributes = $renderer->getSelectionAttributes($item);
                if ($item->getParentItem() !== $parent || !in_array($item->getProductType(), self::ITEM_TYPES, true)
                    || !is_array($attributes) || !is_numeric($attributes['option_id'] ?? null)
                    || !is_string($attributes['option_label'] ?? null) || !is_numeric($attributes['qty'] ?? null)
                    || !is_numeric($attributes['price'] ?? null)
                ) {
                    $this->diagnostics->record('order-item-unsupported', [
                        'type' => (string) $item->getProductType(),
                        'parent' => (string) $parent->getProductType(),
                    ]);
                    return null;
                }
                $option = (int) $attributes['option_id'];
                $details = [
                    'name' => $this->text($renderer->getValueHtml($item)), 'sku' => '', 'options' => [],
                    'bundleOption' => $attributes['option_label'], 'showBundleOption' => $option !== $previousOption,
                ];
                $previousOption = $option;
            }

            $showPrice = $renderer->canShowPriceInfo($item);
            $showShipment = $renderer->isShipmentSeparately($item);
            $quantities = $showPrice ? ['qty_invoiced', 'qty_refunded', 'qty_canceled'] : [];
            if ($showShipment) {
                $quantities[] = 'qty_shipped';
            }
            $values = $showPrice ? $this->itemPrices($renderer, $item, $order) : [];
            $rows[] = $details + [
                'ordered-qty' => $showPrice || $showShipment ? $this->quantity($item, $quantities) : '',
            ] + $values + array_fill_keys(self::ITEM_COLUMNS, '');
        }
        return $rows;
    }

    /**
     * Status, price, tax and discount columns of an item row, keyed by column.
     *
     * @param DefaultRenderer $renderer
     * @param Order\Item $item
     * @param Order $order
     * @return array<string, string>
     */
    private function itemPrices(DefaultRenderer $renderer, Order\Item $item, Order $order): array
    {
        $renderer->setPriceDataObject($item);
        $values = ['status' => (string) $item->getStatus()];
        foreach (['price', 'subtotal', 'total'] as $field) {
            $values[$field] = $this->itemPrice($renderer, $item, $field);
        }
        foreach ([
            'price-original' => 'original_price',
            'tax-amount' => 'tax_amount',
            'discont' => 'discount_amount'
        ] as $field => $code) {
            $values[$field] = $renderer instanceof BundleRenderer
                ? $this->text($renderer->displayPriceAttribute($code))
                : $this->price($order, $item->getData($code), $item->getData('base_' . $code));
        }
        $values['tax-percent'] = $renderer instanceof BundleRenderer
            ? $renderer->displayTaxPercent($item) : $this->text($renderer->getColumnHtml($item, 'tax-percent'));

        return $values;
    }

    /**
     * Text of a price column, keeping the fixed product tax breakdown when one applies.
     *
     * @param AbstractItems $renderer
     * @param DataObject $item
     * @param string $column
     * @return string
     */
    public function itemPrice(AbstractItems $renderer, DataObject $item, string $column): string
    {
        $html = $renderer->getColumnHtml($item, $column);
        if (!(float) $item->getWeeeTaxAppliedAmount()) {
            return $this->text($html);
        }
        $type = $item->getOrderItem()?->getProductType() ?? $item->getProductType();
        if (!$renderer->getColumnRenderer($column, $type) instanceof FixedTaxRenderer) {
            return $this->text($html);
        }

        return $this->salesItem->priceText($html);
    }

    /**
     * Product options of an order item, or null when one cannot be read as text.
     *
     * @param Name $name
     * @param Order\Item $item
     * @return array<int, array<string, string>>|null
     */
    public function options(Name $name, Order\Item $item): ?array
    {
        $name->setItem($item);
        return $this->readOptions($name->getOrderOptions());
    }

    /**
     * Label and value pairs of product options, or null when one is not plain text or a file.
     *
     * @param array $source
     * @return array<int, array<string, string>>|null
     */
    public function readOptions(array $source): ?array
    {
        $options = [];
        foreach ($source as $option) {
            if (!is_array($option)) {
                return null;
            }
            // Gift card options carry translated phrases for their labels and Yes/No values.
            $option = array_map(
                static fn (mixed $part): mixed => $part instanceof Phrase ? (string) $part : $part,
                $option
            );
            $value = $option['print_value'] ?? $option['value'] ?? '';
            if (!is_scalar($value) || !is_scalar($option['label'] ?? null)) {
                return null;
            }
            $options[] = ['label' => (string) $option['label']]
                + ($this->fileOptions->download($option) ?? ['value' => $this->text((string) $value)]);
        }

        return $options;
    }

    /**
     * Ordered, invoiced, shipped, refunded and canceled quantities, one per line.
     *
     * @param Order\Item $item
     * @param string[]|null $fields Quantity fields to show besides Ordered; null shows all that are set.
     * @return string
     */
    private function quantity(Order\Item $item, ?array $fields = null): string
    {
        $quantities = [(string) __('Ordered %1', (float) $item->getQtyOrdered())];
        foreach ([
            'qty_backordered' => __('Backordered'), 'qty_invoiced' => __('Invoiced'), 'qty_shipped' => __('Shipped'),
            'qty_refunded' => __('Refunded'), 'qty_canceled' => __('Canceled'),
        ] as $key => $label) {
            if (($fields === null || in_array($key, $fields, true)) && ($value = (float) $item->getData($key))) {
                $quantities[] = (string) __('%1 %2', $label, $value);
            }
        }

        return implode("\n", $quantities);
    }

    /**
     * Totals rows of an order or document, or null when a totals row cannot be read.
     *
     * @param SalesTotals $block
     * @param Order $order
     * @param string[] $skipBlocks Totals block names to leave out.
     * @return array<int, array<string, mixed>>|null
     */
    public function totals(SalesTotals $block, Order $order, array $skipBlocks = []): ?array
    {
        $block->setTemplate('')->toHtml();
        $rows = [];
        foreach (array_merge($block->getTotals(''), $block->getTotals('footer')) as $total) {
            if ($total instanceof DataObject && in_array($total->getBlockName(), $skipBlocks, true)) {
                continue;
            }
            $name = $total instanceof DataObject ? (string) $total->getBlockName() : '';
            if ($name !== '' && $name !== 'tax') {
                $item = $block->getChildBlock($name);
                $blockRows = $item instanceof TotalsItem ? $this->blockTotals($item, (string) $total->getCode()) : null;
                if ($blockRows === null) {
                    return null;
                }
                array_push($rows, ...$blockRows);
                continue;
            }
            if (!$total instanceof DataObject || $total->getIsFormated()
                || ($total->getBlockName() && $total->getBlockName() !== 'tax')
                || ($total->getValue() !== null && !is_numeric($total->getValue()))
            ) {
                return null;
            }
            if ($total->getBlockName() === 'tax') {
                $tax = $block->getChildBlock('tax');
                $source = $block->getSource();
                if (!$tax instanceof Tax) {
                    return null;
                }
                $rows[] = [
                    'code' => 'tax',
                    'amount' => (float) $source->getTaxAmount(),
                    'label' => $tax->displayFullSummary() ? __('Total Tax') : __('Tax'),
                    'value' => $this->price($order, $source->getTaxAmount(), $source->getBaseTaxAmount()),
                    'strong' => false,
                    'details' => $tax->displayFullSummary() ? $this->taxDetails($tax, $order) : [],
                ];
                continue;
            }
            $rows[] = [
                'code' => $this->totalCode($total, $block->getSource()),
                'label' => (string) $total->getLabel(),
                'value' => $this->price($order, $total->getValue(), $total->getBaseValue()),
                'amount' => (float) $total->getValue(),
                'strong' => (bool) $total->getStrong(),
            ];
        }

        return $rows;
    }

    /**
     * Magento's order totals replace Total Due with Total Canceled on a canceled order but keep the code "due".
     *
     * @param DataObject $total
     * @param mixed $source
     * @return string
     */
    private function totalCode(DataObject $total, mixed $source): string
    {
        $code = (string) $total->getCode();
        if ($code === 'due' && $source instanceof Order
            && (float) $source->getTotalCanceled() > 0 && (float) $source->getBaseTotalCanceled() > 0
        ) {
            return 'canceled';
        }

        return $code;
    }

    /**
     * Totals rows of other modules (store credit, gift cards, reward points) as their templates render them.
     *
     * Label and amount cells only. A row with a form control, a link or a script keeps the original page.
     *
     * @param TotalsItem $item
     * @param string $code
     * @return array<int, array<string, mixed>>|null
     */
    private function blockTotals(TotalsItem $item, string $code): ?array
    {
        $html = trim((string) $item->toHtml());
        if ($html === '') {
            return [];
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"?><table><tbody>' . $html . '</tbody></table>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $body = $loaded ? $document->getElementsByTagName('tbody')->item(0) : null;
        if (!$body) {
            return null;
        }
        $xpath = new \DOMXPath($document);
        // Paragraphs are allowed in the label cell only: Magento prints a label with a note that way.
        if ($xpath->query('.//*[not(self::tr or self::td or self::strong or self::span or self::br or self::b'
                . ' or self::p or self::small)] | ./tr/td[2]//*[self::p or self::small] | .//p//p', $body)->length
            || $xpath->query('./*[not(self::tr)]', $body)->length
            || $xpath->query('./text()[normalize-space()] | ./tr/text()[normalize-space()]', $body)->length
        ) {
            return null;
        }

        $rows = [];
        foreach ($xpath->query('./tr', $body) as $index => $row) {
            $cells = $xpath->query('./*', $row);
            if ($cells->length !== 2 || $xpath->query('./td', $row)->length !== 2) {
                return null;
            }
            $inner = static fn (\DOMNode $cell): string => implode('', array_map(
                static fn (\DOMNode $child): string => (string) $document->saveHTML($child),
                iterator_to_array($cell->childNodes)
            ));
            // A label may carry a note on its own line (gift cards that can return to store credit).
            $label = implode("\n", array_filter(array_map('trim', explode("\n", $this->text(
                preg_replace('~<p\b~i', "\n<p", $inner($cells->item(0)))
            )))));
            if ($label === '') {
                return null;
            }
            $rows[] = [
                'code' => $code . ($index ? '-' . $index : ''),
                'label' => $label,
                'value' => $this->salesItem->priceText($inner($cells->item(1))),
                'amount' => 0.0,
                'strong' => $xpath->query('.//strong|.//b', $row)->length > 0,
            ];
        }

        return $rows;
    }

    /**
     * Tax rows by rate for the full tax summary.
     *
     * @param Tax $tax
     * @param Order $order
     * @return array<int, array{label: string, value: string}>
     */
    private function taxDetails(Tax $tax, Order $order): array
    {
        $rows = [];
        foreach ($tax->getFullTaxInfo() as $info) {
            if (!empty($info['hidden'])) {
                continue;
            }
            $rate = $info['rates'] ?? [$info];
            $label = implode(', ', array_map(static fn (array $entry): string =>
                $entry['title'] . (isset($entry['percent']) ? ' (' . (float) $entry['percent'] . '%)' : ''), $rate));
            $rows[] = [
                'label' => $label,
                'value' => $this->price(
                    $order,
                    $info['amount'] ?? $info['tax_amount'],
                    $info['base_amount'] ?? $info['base_tax_amount']
                ),
            ];
        }

        return $rows;
    }

    /**
     * Header actions of the order page, or null when a toolbar button cannot be translated.
     *
     * @param View $view
     * @param LayoutInterface $layout
     * @return array|null
     */
    private function actions(View $view, LayoutInterface $layout): ?array
    {
        $order = $view->getOrder();
        $pickupOrder = OrderPickup::matches($order);
        $pickup = $pickupOrder || $layout->getBlock(OrderPickup::STOCK_BUTTON)
            ? $this->pickup->create()->action($view, $layout) : [];
        if ($pickup === null) {
            return null;
        }
        $ship = $layout->getBlock('sales_order_view_ship_button');
        $emailUrl = $view->getEmailUrl();
        $emailMessage = __('Are you sure you want to send an order email to customer?');
        $escapedEmailMessage = $view->escapeJs($view->escapeHtml($emailMessage));
        $editUrl = $view->getEditUrl();
        $editPrefix = "jQuery('#order_edit').orderEditDialog({message: '";
        $editSuffix = "', url: '$editUrl'}).orderEditDialog('showDialog');";
        $creditmemoUrl = $view->getCreditmemoUrl();
        $paypal = $this->payments->supportsPaypal($order);
        [$paymentLinks, $confirmation, $targets] = $this->payments->supportsPaymentActions($order)
            ? $this->paymentActions->actions($view) : [[], [], []];
        $targets += $this->stateActions->targets($view);
        if ($paypal && $order->getPayment()->getMethodInstance()->isGateway()) {
            $message = __(
                'This will create an offline refund. ' .
                'To create an online refund, open an invoice and create credit memo for it. ' .
                'Do you want to continue?'
            );
            $escaped = $view->escapeJs($view->escapeHtml($message));
            $confirmation['order_creditmemo'] = [
                'url' => $creditmemoUrl,
                'handler' => "confirmSetLocation('$escaped', '$creditmemoUrl')",
                'message' => (string) $message,
                'post' => false,
            ];
        }

        $legacy = $paypal ? ['back'] : self::LEGACY_ACTIONS;
        if ($pickupOrder) {
            $legacy[] = 'ready_for_pickup';
        }
        $actions = $this->salesLayout->navigationActions($view, $layout, $legacy, $paymentLinks + [
            'order_invoice' => [$view->getInvoiceUrl()],
            'order_creditmemo' => [$creditmemoUrl],
            'order_reorder' => [$view->getReorderUrl()],
            'order_ship' => $ship instanceof ShipButton
                ? [$view->getShipUrl(), $ship->getSourceSelectionUrl()]
                : [$view->getShipUrl()],
        ], $confirmation + [
            'send_notification' => [
                'url' => $emailUrl,
                'label' => (string) __('Send order email'),
                'handler' => "confirmSetLocation('$escapedEmailMessage', '$emailUrl')",
                'message' => (string) $emailMessage,
                'neutral' => true,
            ],
            'order_edit' => [
                'url' => $editUrl,
                'messagePattern' => '~\A' . preg_quote($editPrefix, '~') . '(?<message>.+?)'
                    . preg_quote($editSuffix, '~') . '\z~s',
                'handlerData' => ['mage-init' => '{"orderEditDialog":{}}'],
                'post' => false,
            ],
            'order-view-hold-button' => ['url' => $view->getHoldUrl()],
            'order-view-unhold-button' => ['url' => $view->getUnholdUrl()],
            'order-view-cancel-button' => [
                'url' => $view->getCancelUrl(),
                'label' => (string) __('Cancel order'),
                'message' => (string) __('Are you sure you want to cancel this order?'),
            ],
        ], $this->assistanceControls($order));
        if ($actions !== null && $targets) {
            foreach ($actions as &$action) {
                if (isset($action['url'], $targets[$action['url']])) {
                    $action['url'] = $targets[$action['url']];
                }
            }
            unset($action);
        }
        if ($actions !== null && $pickup) {
            $actions[] = $pickup;
        }

        return $actions === null ? null : $this->actionIcons->apply($actions);
    }

    /**
     * Handler for the Login as Customer button, keyed by button ID.
     *
     * @param Order $order
     * @return array<string, callable>
     */
    public function assistanceControls(Order $order): array
    {
        return ['guest_to_customer' => function (ButtonItem $button) use ($order): ?array {
            if (!class_exists(Login::class) || !$this->authorization->isAllowed(Login::ADMIN_RESOURCE)) {
                return [];
            }
            $customer = (int) $order->getCustomerId();
            if (!$customer || $button->getOnclick() || $button->getDataAttribute() || $button->getData('url')
                || $button->getClassName() || $button->getDisabled()
                || $button->getBeforeHtml() || $button->getAfterHtml()
            ) {
                return null;
            }
            $assistance = $this->assistance->create()->prepare($customer, $button->getData());
            return $assistance === null ? null : ['assistance' => $assistance];
        }];
    }

    /**
     * Comment form settings, or null when comments cannot be added.
     *
     * @param Order $order
     * @param History $block
     * @param View $view
     * @return array<string, mixed>|null
     */
    private function comment(Order $order, History $block, View $view): ?array
    {
        if (!$block->canAddComment()) {
            return null;
        }
        $status = (string) $order->getStatus();
        $statuses = $block->getStatuses();
        if (!array_key_exists($status, $statuses)) {
            return null;
        }

        return [
            'url' => $block->getSubmitUrl(),
            'returnUrl' => $view->getUrl('sales/order/view'),
            'status' => $status,
            'statuses' => $statuses,
            'canNotify' => $block->canSendCommentEmail()
                && $this->authorization->isAllowed(AddComment::ADMIN_SALES_EMAIL_RESOURCE),
        ];
    }

    /**
     * Status history entries of the order, newest first.
     *
     * @param Order $order
     * @param History $block
     * @return array<int, array<string, mixed>>
     */
    private function history(Order $order, History $block): array
    {
        $history = [];
        foreach ($order->getStatusHistoryCollection(true) as $entry) {
            $history[] = [
                'status' => (string) $entry->getStatusLabel(),
                'note' => $this->text((string) $entry->getComment()),
                ...$this->dates->fields($entry->getCreatedAt()),
                'notified' => $block->isCustomerNotificationNotApplicable($entry)
                    ? null : (bool) $entry->getIsCustomerNotified(),
                'visible' => (bool) $entry->getIsVisibleOnFront(),
            ];
        }

        return $history;
    }

    /**
     * Invoices, shipments and credit memos the admin user may open, with links.
     *
     * @param Order $order
     * @param Info $info
     * @return array<int, array<string, mixed>>
     */
    private function documents(Order $order, Info $info): array
    {
        $documents = [];
        $sources = [
            [
                'Magento_Sales::sales_invoice', 'getInvoiceCollection', 'sales/order_invoice/view', 'invoice_id',
                __('Invoice')
            ],
            [
                'Magento_Sales::shipment', 'getShipmentsCollection', 'adminhtml/order_shipment/view', 'shipment_id',
                __('Shipment')
            ],
            [
                'Magento_Sales::sales_creditmemo', 'getCreditmemosCollection', 'sales/order_creditmemo/view',
                'creditmemo_id', __('Credit Memo')
            ],
        ];
        foreach ($sources as [$resource, $collection, $route, $idParam, $label]) {
            if (!$this->authorization->isAllowed($resource)) {
                continue;
            }
            foreach ($order->{$collection}() as $entity) {
                $documents[] = [
                    'label' => (string) __('%1 #%2', $label, $entity->getIncrementId()),
                    ...$this->dates->fields($entity->getCreatedAt()),
                    'url' => $info->getUrl($route, [$idParam => $entity->getId()]),
                ];
            }
        }

        return $documents;
    }

    /**
     * Amount in the order currency, with the base currency amount on a second line when they differ.
     *
     * @param Order $order
     * @param mixed $value
     * @param mixed $base
     * @return string
     */
    private function price(Order $order, mixed $value, mixed $base): string
    {
        $price = $order->formatPriceTxt((float) $value);

        return $order->isCurrencyDifferent() && is_numeric($base)
            ? $price . "\n" . $order->getBaseCurrency()->formatTxt((float) $base) : $price;
    }

    /**
     * Plain text of rendered HTML, with line breaks kept.
     *
     * @param string $html
     * @return string
     */
    public function text(string $html): string
    {
        $lineBreaks = preg_replace('~<br\s*/?>|</(?:p|li|tr)>~i', "\n", $html);

        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode entities in Magento-rendered text after stripping tags.
        return trim(html_entity_decode(strip_tags($lineBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
