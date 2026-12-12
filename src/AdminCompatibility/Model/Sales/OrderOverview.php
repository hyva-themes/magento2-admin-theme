<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Catalog\Helper\Image;
use Magento\Framework\AuthorizationInterface;
use Magento\Sales\Block\Adminhtml\Order\View\History;
use Magento\Sales\Block\Adminhtml\Order\View\Info;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Tax\Model\Config as TaxConfig;

/**
 * What the order page summarises at a glance: payment and fulfilment state, the next thing to do, each line's
 * progress, the documents with their amounts, and one activity timeline that mixes notes with document events.
 */
class OrderOverview
{
    private const DOCUMENTS = [
        'invoice' => ['Magento_Sales::sales_invoice', 'getInvoiceCollection', 'sales/order_invoice/view', 'invoice_id',
            'sales/order_invoice/print'],
        'shipment' => ['Magento_Sales::shipment', 'getShipmentsCollection', 'adminhtml/order_shipment/view',
            'shipment_id', 'adminhtml/order_shipment/print'],
        'creditmemo' => ['Magento_Sales::sales_creditmemo', 'getCreditmemosCollection', 'sales/order_creditmemo/view',
            'creditmemo_id', 'sales/order_creditmemo/print'],
    ];

    /**
     * Takes the ACL check, product images, the customer's orders, sales tax display, item notes and date formats.
     *
     * @param AuthorizationInterface $authorization
     * @param Image $images
     * @param OrderCollectionFactory $orders
     * @param TaxConfig $tax
     * @param StockSalesLayout $salesLayout
     * @param OrderDate $dates
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Image $images,
        private readonly OrderCollectionFactory $orders,
        private readonly TaxConfig $tax,
        private readonly StockSalesLayout $salesLayout,
        private readonly OrderDate $dates
    ) {
    }

    /**
     * The order page's overview: payment and fulfilment state, next step, lines, documents and activity.
     *
     * @param Order $order
     * @param Info $info
     * @param History $history
     * @param array<int,array> $giftCards Translated options of gift card items, keyed by item ID.
     * @return array<string,mixed>
     */
    public function prepare(Order $order, Info $info, History $history, array $giftCards = []): array
    {
        $lines = $this->lines($order, $info, $giftCards);
        $shippable = array_filter($lines, static fn (array $line): bool => $line['needsShipping']);
        $shipped = array_filter($shippable, static fn (array $line): bool => $line['shippedAll']);
        $started = array_filter($shippable, static fn (array $line): bool => $line['shippedAny']);
        $documents = $this->documents($order, $info);

        return [
            'paymentStatus' => $this->payment($order),
            'fulfilment' => match (true) {
                (bool) $order->getIsVirtual() || !$shippable => null,
                count($shipped) === count($shippable) => ['label' => (string) __('Fulfilled'), 'tone' => 'success'],
                $started !== [] => ['label' => (string) __('Partially fulfilled'), 'tone' => 'warning'],
                default => ['label' => (string) __('Unfulfilled'), 'tone' => 'neutral'],
            },
            'shippedSummary' => $shippable ? (string) __('%1 of %2 shipped', count($shipped), count($shippable)) : '',
            'next' => $this->next($order, count($shippable) - count($shipped), $documents),
            'lines' => $lines,
            'overviewDocuments' => $documents,
            'activity' => $this->activity($order, $info, $history, $documents),
            'customerOrders' => $this->customerOrders($order),
            'captured' => $order->formatPriceTxt((float) $order->getTotalPaid()),
            'refunded' => $order->formatPriceTxt((float) $order->getTotalRefunded()),
            'transaction' => (string) $order->getPayment()?->getLastTransId(),
        ];
    }

    /**
     * The payment status pill: label and tone, from what was paid, refunded and is still due.
     *
     * A canceled order with nothing paid is "Not paid" on the Payment card; the page header leaves that pill out
     * (`header` false), because its "Canceled" pill already says so.
     *
     * @param Order $order
     * @return array{label:string,tone:string,header:bool}
     */
    private function payment(Order $order): array
    {
        $paid = (float) $order->getTotalPaid();
        $refunded = (float) $order->getTotalRefunded();
        $due = (float) $order->getTotalDue();
        [$label, $tone] = match (true) {
            $refunded > 0 && $refunded >= $paid - 0.005 => [__('Refunded'), 'neutral'],
            $refunded > 0 => [__('Partially refunded'), 'warning'],
            $paid > 0 && $due <= 0.005 => [__('Paid'), 'success'],
            $paid > 0 => [__('Partially paid'), 'warning'],
            $order->getState() === Order::STATE_CANCELED => [__('Not paid'), 'neutral'],
            $order->getState() === Order::STATE_PAYMENT_REVIEW => [__('Payment review'), 'warning'],
            default => [__('Awaiting payment'), 'warning'],
        };

        return [
            'label' => (string) $label,
            'tone' => $tone,
            'header' => $paid > 0 || $order->getState() !== Order::STATE_CANCELED,
        ];
    }

    /**
     * The next thing to do with the order, or null when nothing is left.
     *
     * @param Order $order
     * @param int $toShip The number of lines still to ship.
     * @param array<int,array<string,mixed>> $documents
     * @return string|null
     */
    private function next(Order $order, int $toShip, array $documents): ?string
    {
        $due = (float) $order->getTotalDue();
        $invoiced = array_filter($documents, static fn (array $document): bool => $document['kind'] === 'invoice');

        return match (true) {
            in_array($order->getState(), [Order::STATE_CANCELED, Order::STATE_CLOSED, Order::STATE_COMPLETE], true)
                => null,
            $order->getState() === Order::STATE_HOLDED
                => (string) __('This order is on hold. Release the hold to invoice or ship it.'),
            $order->getState() === Order::STATE_PAYMENT_REVIEW
                => (string) __('The payment is under review. Accept or deny it before you continue.'),
            $due > 0.005 && !$invoiced => (string) __(
                'Waiting for payment of %1. Invoice the order once it is paid.',
                $order->formatPriceTxt($due)
            ),
            $toShip > 0
                => (string) ($toShip === 1 ? __('1 item left to ship.') : __('%1 items left to ship.', $toShip)),
            $due > 0.005 => (string) __('%1 still to invoice.', $order->formatPriceTxt($due)),
            default => null,
        };
    }

    /**
     * The order's visible items with their options, image, quantity, total and shipping progress.
     *
     * @param Order $order
     * @param Info $info
     * @param array<int,array> $giftCards Translated options of gift card items, keyed by item ID.
     * @return array<int,array<string,mixed>>
     */
    private function lines(Order $order, Info $info, array $giftCards): array
    {
        $editProducts = $this->authorization->isAllowed('Magento_Catalog::products');
        // Lines follow the store's setting for sales subtotals, so they add up to the Subtotal shown below them.
        $inclTax = $this->tax->displaySalesSubtotalInclTax($order->getStoreId())
            || $this->tax->displaySalesSubtotalBoth($order->getStoreId());
        $lines = [];
        foreach ($order->getAllVisibleItems() as $item) {
            $ordered = (float) $item->getQtyOrdered();
            $canceled = (float) $item->getQtyCanceled();
            $refunded = (float) $item->getQtyRefunded();
            $shippedQty = (float) $item->getQtyShipped();
            $need = max(0.0, $ordered - $canceled - $refunded);
            $needsShipping = !$item->getIsVirtual() && $need > 0;
            [$label, $tone] = match (true) {
                // Canceled is an outcome, not an error.
                $canceled >= $ordered => [__('Canceled'), 'neutral'],
                $refunded >= $ordered => [__('Refunded'), 'neutral'],
                (bool) $item->getIsVirtual() => (float) $item->getQtyInvoiced() >= $need
                    ? [__('Invoiced'), 'success']
                    : [__('Not invoiced'), 'neutral'],
                $shippedQty >= $need => [__('Shipped'), 'success'],
                $shippedQty > 0 => [__('%1 of %2 shipped', $this->qty($shippedQty), $this->qty($need)), 'warning'],
                default => [__('Unfulfilled'), 'neutral'],
            };
            $price = (float) ($inclTax ? ($item->getPriceInclTax() ?: $item->getPrice()) : $item->getPrice());
            // Quantity × price, so the line adds up on its own; discounts show in the totals underneath.
            $total = (float) ($inclTax ? ($item->getRowTotalInclTax() ?: $item->getRowTotal()) : $item->getRowTotal());
            $lines[] = [
                'name' => (string) $item->getName(),
                'detail' => implode(' · ', array_filter([
                    // Gift cards show what the stock gift card column lists: sender, recipient and accounts.
                    ...(isset($giftCards[(int) $item->getId()])
                        ? array_map($this->note(...), $giftCards[(int) $item->getId()])
                        : $this->options($item)),
                    // Notes other modules print under the item (gift wrapping); the items translation rejects others.
                    ...array_map(
                        $this->note(...),
                        $this->salesLayout->itemExtraOptions($info->getLayout(), $item) ?? []
                    ),
                    (string) $item->getSku(),
                ])),
                'url' => $editProducts && $item->getProductId()
                    ? $info->getUrl('catalog/product/edit', ['id' => (int) $item->getProductId()]) : '',
                'image' => $this->image($item),
                'quantity' => (string) __('%1 × %2', $this->qty($ordered), $order->formatPriceTxt($price)),
                'total' => $order->formatPriceTxt($total),
                'status' => ['label' => (string) $label, 'tone' => $tone],
                'needsShipping' => $needsShipping,
                'shippedAll' => $needsShipping && $shippedQty >= $need,
                'shippedAny' => $needsShipping && $shippedQty > 0,
            ];
        }

        return $lines;
    }

    /**
     * An item note as "Label: value", or the label alone without a value.
     *
     * @param array{label:string,value?:string} $note
     * @return string
     */
    private function note(array $note): string
    {
        $value = str_replace("\n", ', ', (string) ($note['value'] ?? ''));

        return $value === '' ? (string) $note['label'] : $note['label'] . ': ' . $value;
    }

    /**
     * The item's configurable choices, custom options and bundle selections, as short values.
     *
     * @param Order\Item $item
     * @return string[]
     */
    private function options(Order\Item $item): array
    {
        $options = $item->getProductOptions() ?: [];
        $values = [];
        foreach ([...($options['attributes_info'] ?? []), ...($options['options'] ?? [])] as $option) {
            $value = trim(strip_tags((string) ($option['print_value'] ?? $option['value'] ?? '')));
            if ($value !== '') {
                $values[] = $value;
            }
        }
        foreach ($options['bundle_options'] ?? [] as $bundle) {
            foreach ($bundle['value'] ?? [] as $selection) {
                $values[] = trim(strip_tags((string) ($selection['title'] ?? '')));
            }
        }

        return array_values(array_filter($values, static fn (string $value): bool => $value !== ''));
    }

    /**
     * The URL of the item's product thumbnail, or '' when it has none.
     *
     * @param Order\Item $item
     * @return string
     */
    private function image(Order\Item $item): string
    {
        try {
            $product = $item->getProduct();
            $file = $product?->getData('thumbnail') ?: $product?->getData('small_image');
            if (!$product || !$file || $file === 'no_selection') {
                return '';
            }

            return $this->images->init($product, 'product_listing_thumbnail')
                ->setImageFile($file)->resize(88, 88)->getUrl();
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * The order's invoices, shipments and credit memos the admin may see, with their links, state and amounts.
     *
     * @param Order $order
     * @param Info $info
     * @return array<int,array<string,mixed>>
     */
    private function documents(Order $order, Info $info): array
    {
        $documents = [];
        foreach (self::DOCUMENTS as $kind => [$resource, $collection, $route, $idParam, $printRoute]) {
            if (!$this->authorization->isAllowed($resource)) {
                continue;
            }
            foreach ($order->{$collection}() as $entity) {
                $tracking = [];
                if ($kind === 'shipment') {
                    foreach ($entity->getAllTracks() as $track) {
                        $tracking[] = trim($track->getTitle() . ' ' . $track->getTrackNumber());
                    }
                }
                $quantity = $kind === 'shipment' ? (float) $entity->getTotalQty() : 0.0;
                $documents[] = [
                    'kind' => $kind,
                    'label' => (string) match ($kind) {
                        'invoice' => __('Invoice %1', $entity->getIncrementId()),
                        'shipment' => __('Shipment %1', $entity->getIncrementId()),
                        default => __('Credit memo %1', $entity->getIncrementId()),
                    },
                    'number' => (string) $entity->getIncrementId(),
                    'url' => $info->getUrl($route, [$idParam => $entity->getId()]),
                    'printUrl' => $info->getUrl($printRoute, [$idParam => $entity->getId()]),
                    // Invoices and credit memos: Pending (open), Paid / Refunded, Canceled (an outcome, not an error).
                    'state' => $kind === 'shipment' ? null : [
                        'label' => (string) $entity->getStateName(),
                        'tone' => match ((int) $entity->getState()) {
                            1 => 'warning',
                            2 => 'success',
                            default => 'neutral',
                        },
                    ],
                    'quantity' => $quantity,
                    'detail' => $kind === 'shipment'
                        ? (string) ($quantity === 1.0 ? __('1 item') : __('%1 items', $this->qty($quantity)))
                        : $order->formatPriceTxt((float) $entity->getGrandTotal()),
                    'tracking' => $tracking,
                    'time' => (string) $entity->getCreatedAt(),
                ] + $this->dates->fields($entity->getCreatedAt());
            }
        }

        return $documents;
    }

    /**
     * Notes and status changes, document events and the order being placed, newest first.
     *
     * @param Order $order
     * @param Info $info
     * @param History $history
     * @param array<int,array<string,mixed>> $documents
     * @return array<int,array<string,mixed>>
     */
    private function activity(Order $order, Info $info, History $history, array $documents): array
    {
        $entries = [];
        foreach ($order->getStatusHistoryCollection(true) as $entry) {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode entities after strip_tags.
            $comment = trim(html_entity_decode(
                strip_tags((string) $entry->getComment()),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            ));
            $status = (string) $entry->getStatusLabel();
            $entries[] = [
                'note' => $comment !== '',
                'title' => (string) ($comment !== '' ? __('Note') : __('Status changed to %1', $status)),
                'detail' => $comment,
                'meta' => array_values(array_filter([
                    $comment !== '' && $status !== '' ? $status : '',
                    $history->isCustomerNotificationNotApplicable($entry) ? ''
                        : (string) ($entry->getIsCustomerNotified() ? __('Customer notified') : ''),
                    $entry->getIsVisibleOnFront() ? (string) __('Visible on storefront') : '',
                ])),
                'time' => (string) $entry->getCreatedAt(),
            ] + $this->dates->fields($entry->getCreatedAt());
        }
        foreach ($documents as $document) {
            $entries[] = [
                'note' => false,
                'title' => (string) match ($document['kind']) {
                    'invoice' => __('%1 created', $document['label']),
                    'shipment' => __('%1 sent', $document['label']),
                    default => __('%1 issued', $document['label']),
                },
                'detail' => implode(' · ', [$document['detail'], ...$document['tracking']]),
                'meta' => [],
                'time' => $document['time'],
                'date' => $document['date'],
                'dateTitle' => $document['dateTitle'],
                'dateIso' => $document['dateIso'],
            ];
        }
        $entries[] = [
            'note' => false,
            'title' => (string) __('Order placed'),
            'detail' => implode(' / ', array_filter(array_map(
                'trim',
                preg_split('~<br\s*/?>|\R~i', strip_tags((string) $info->getOrderStoreName(), '<br>')) ?: []
            ))),
            'meta' => [],
            'time' => (string) $order->getCreatedAt(),
        ] + $this->dates->fields($order->getCreatedAt());
        // Newest first; for equal times, keep the order they were added in (notes, then documents, then placed).
        $positions = array_keys($entries);
        array_multisort(array_column($entries, 'time'), SORT_DESC, $positions, SORT_ASC, $entries);

        return $entries;
    }

    /**
     * How many orders the order's customer has placed, or null for a guest order.
     *
     * @param Order $order
     * @return int|null
     */
    private function customerOrders(Order $order): ?int
    {
        if ($order->getCustomerIsGuest() || !$order->getCustomerId()) {
            return null;
        }

        return (int) $this->orders->create()
            ->addFieldToFilter('customer_id', (int) $order->getCustomerId())
            ->getSize();
    }

    /**
     * A quantity without trailing zeros (2, 1.5).
     *
     * @param float $quantity
     * @return string
     */
    private function qty(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 4, '.', ''), '0'), '.');
    }
}
