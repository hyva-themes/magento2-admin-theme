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
        $documents = $this->documents($order, $info);

        return [
            'paymentStatus' => $this->payment($order),
            'statusLine' => $this->statusLine($order, count($shippable), count($shippable) - count($shipped), $documents),
            'grandTotal' => $order->formatPriceTxt((float) $order->getGrandTotal()),
            // A canceled order owes nothing, though Magento still counts its unpaid total as due.
            'due' => (float) $order->getTotalDue() > 0.005 && $order->getState() !== Order::STATE_CANCELED
                ? $order->formatPriceTxt((float) $order->getTotalDue()) : '',
            'paid' => (float) $order->getTotalPaid() > 0.005 ? $order->formatPriceTxt((float) $order->getTotalPaid()) : '',
            // The store view the order was placed in, for the header's "Go to store view".
            'storeUrl' => $order->getStoreId() && $this->authorization->isAllowed('Magento_Backend::store')
                ? $info->getUrl('adminhtml/system_store/editStore', ['store_id' => (int) $order->getStoreId()]) : '',
            // Magento's order view says "The order confirmation email was not sent" on the same condition.
            'emailSent' => (bool) $order->getEmailSent(),
            'lines' => $lines,
            'overviewDocuments' => $documents,
            'activity' => $this->activity($order, $info, $history, $documents),
            'customerOrders' => $this->customerOrders($order),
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
        // A free order is never paid: once invoiced it is settled, before that it waits for its invoice.
        $free = (float) $order->getGrandTotal() <= 0.005 && $due <= 0.005;
        [$label, $tone] = match (true) {
            $refunded > 0 && $refunded >= $paid - 0.005 => [__('Refunded'), 'neutral'],
            $refunded > 0 => [__('Partially refunded'), 'warning'],
            ($paid > 0 || ($free && $order->hasInvoices())) && $due <= 0.005 => [__('Paid'), 'success'],
            $paid > 0 => [__('Partially paid'), 'warning'],
            $order->getState() === Order::STATE_CANCELED => [__('Not paid'), 'neutral'],
            $order->getState() === Order::STATE_PAYMENT_REVIEW => [__('Payment review'), 'warning'],
            $free => [__('Not invoiced yet'), 'warning'],
            default => [__('Awaiting payment'), 'warning'],
        };

        return [
            'label' => (string) $label,
            'tone' => $tone,
            'header' => $paid > 0 || $order->getState() !== Order::STATE_CANCELED,
        ];
    }

    /**
     * The page header's status line: an icon, the state in bold and its details ("Not paid yet · $480.00 due",
     * "Paid · not shipped yet", "Paid and shipped · on Dec 9, 2026", "Refunded in full · $74.95 on Dec 6, 2026").
     *
     * `release` marks the on-hold line, which offers the order's Release hold action.
     *
     * @param Order $order
     * @param int $shippable The number of lines that need shipping.
     * @param int $toShip The number of those not shipped in full yet.
     * @param array<int,array<string,mixed>> $documents
     * @return array{icon:string,label:string,parts:list<string>,release:bool}
     */
    private function statusLine(Order $order, int $shippable, int $toShip, array $documents): array
    {
        $paid = (float) $order->getTotalPaid();
        $refunded = (float) $order->getTotalRefunded();
        $due = (float) $order->getTotalDue();
        $latest = function (string $kind) use ($documents): string {
            $times = array_column(array_filter(
                $documents,
                static fn (array $document): bool => $document['kind'] === $kind
            ), 'time');

            return $times ? $this->dates->day(max($times)) : '';
        };
        $line = static fn (string $icon, $label, array $parts = [], bool $release = false): array => [
            'icon' => $icon,
            'label' => (string) $label,
            'parts' => array_values(array_filter(array_map('strval', $parts), static fn (string $part): bool => $part !== '')),
            'release' => $release,
        ];
        $dueText = $due > 0.005 ? (string) __('%1 due', $order->formatPriceTxt($due)) : '';

        switch ($order->getState()) {
            case Order::STATE_HOLDED:
                return $line('compatibility/pause', __('On hold'), [
                    __('nothing can be invoiced or shipped until you release it'),
                ], true);
            case Order::STATE_CANCELED:
                return $line('menu/ban', __('Canceled'), [$paid > 0.005
                    ? __('%1 was paid', $order->formatPriceTxt($paid))
                    : __('nothing more can be invoiced or shipped')]);
            case Order::STATE_PAYMENT_REVIEW:
                // Accept and Deny are there only where the payment method reviews payments itself.
                return $line('compatibility/clock', __('Payment under review'), [$order->canReviewPayment()
                    ? __('accept or deny it before you continue')
                    : __('waiting for the payment provider')]);
            case Order::STATE_CLOSED:
                $date = $latest('creditmemo');
                return $refunded > 0.005
                    ? $line('scope/rotate-ccw', __('Refunded in full'), [$date !== ''
                        ? __('%1 on %2', $order->formatPriceTxt($refunded), $date)
                        : $order->formatPriceTxt($refunded)])
                    : $line('scope/rotate-ccw', __('Closed'));
        }

        $shippedAll = $shippable > 0 && $toShip === 0;
        $shipping = match (true) {
            $shippable === 0 || $shippedAll => '',
            $toShip === $shippable => (string) __('not shipped yet'),
            default => (string) ($toShip === 1 ? __('1 item left to ship') : __('%1 items left to ship', $toShip)),
        };
        if ($refunded > 0.005) {
            return $line('scope/rotate-ccw', __('Partly refunded'), [
                __('%1 refunded', $order->formatPriceTxt($refunded)),
                $dueText,
                $shipping,
            ]);
        }
        $invoiced = (bool) array_filter($documents, static fn (array $document): bool => $document['kind'] === 'invoice');
        // A free order (nothing to pay, Total Paid stays 0) counts as paid once it is invoiced.
        $free = (float) $order->getGrandTotal() <= 0.005 && $due <= 0.005;
        if ($due <= 0.005 && ($paid > 0.005 || ($free && $invoiced))) {
            if ($shippedAll) {
                $date = $latest('shipment');
                return $line('files/circle-check', __('Paid and shipped'), [$date !== '' ? __('on %1', $date) : '']);
            }

            return $line($shipping === '' ? 'files/circle-check' : 'records/truck', __('Paid'), [$shipping]);
        }
        if ($free) {
            // Nothing to pay, but nothing invoiced yet either: the invoice is the next step, as for a paid order.
            return $line('compatibility/clock', __('Not invoiced yet'), [
                $toShip < $shippable ? ($shippedAll ? __('shipped') : $shipping) : '',
            ]);
        }

        // Nothing paid or invoiced yet: invoicing comes first, so the line leaves shipping out until it has begun.
        return $line('compatibility/clock', $paid > 0.005 ? __('Partly paid') : __('Not paid yet'), [
            $dueText,
            $paid > 0.005 || $invoiced || $toShip < $shippable ? ($shippedAll ? __('shipped') : $shipping) : '',
        ]);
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
            $price = (float) ($inclTax ? ($item->getPriceInclTax() ?: $item->getPrice()) : $item->getPrice());
            // The row total at the same setting; an item's discount and tax have their own columns when there is some.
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
                'price' => $order->formatPriceTxt($price),
                'ordered' => $this->qty($ordered),
                // Where the quantity is: "3 invoiced · 2 shipped · 1 refunded", each only when there is some.
                'progress' => implode(' · ', array_filter([
                    (float) $item->getQtyInvoiced() > 0
                        ? (string) __('%1 invoiced', $this->qty((float) $item->getQtyInvoiced())) : '',
                    $shippedQty > 0 ? (string) __('%1 shipped', $this->qty($shippedQty)) : '',
                    $refunded > 0 ? (string) __('%1 refunded', $this->qty($refunded)) : '',
                    $canceled > 0 ? (string) __('%1 canceled', $this->qty($canceled)) : '',
                ])),
                'tax' => (float) $item->getTaxAmount() > 0.005 ? $order->formatPriceTxt((float) $item->getTaxAmount()) : '',
                'discount' => (float) $item->getDiscountAmount() > 0.005
                    ? $order->formatPriceTxt(-(float) $item->getDiscountAmount()) : '',
                'total' => $order->formatPriceTxt($total),
                'needsShipping' => $needsShipping,
                'shippedAll' => $needsShipping && $shippedQty >= $need,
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
                    'comments' => $this->documentComments($entity),
                    'time' => (string) $entity->getCreatedAt(),
                ] + $this->dates->fields($entity->getCreatedAt());
            }
        }

        return $documents;
    }

    /**
     * The written comments of an invoice, shipment or credit memo, as Magento's Comments History lists them.
     *
     * @param mixed $entity
     * @return list<array{text:string,notified:bool,visible:bool,time:string}>
     */
    private function documentComments(mixed $entity): array
    {
        if (!is_object($entity) || !method_exists($entity, 'getCommentsCollection')) {
            return [];
        }
        $comments = [];
        foreach ($entity->getCommentsCollection() as $comment) {
            $text = $this->plain((string) $comment->getComment());
            if ($text === '') {
                continue;
            }
            $comments[] = [
                'text' => $text,
                'notified' => (bool) $comment->getIsCustomerNotified(),
                'visible' => (bool) $comment->getIsVisibleOnFront(),
                'time' => (string) $comment->getCreatedAt(),
            ];
        }

        return $comments;
    }

    /**
     * A comment as plain text: tags stripped, entities decoded.
     *
     * @param string $html
     * @return string
     */
    private function plain(string $html): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode entities after strip_tags.
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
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
        $badges = static fn (bool $notified, bool $visible): array => array_values(array_filter([
            $notified ? (string) __('Customer notified') : '',
            $visible ? (string) __('On the storefront') : '',
        ]));
        foreach ($order->getStatusHistoryCollection(true) as $entry) {
            $comment = $this->plain((string) $entry->getComment());
            $status = (string) $entry->getStatusLabel();
            $entries[] = [
                'kind' => $comment !== '' ? 'note' : 'status',
                'title' => (string) ($comment !== '' ? __('Note') : __('Status changed to %1', $status)),
                'detail' => '',
                'note' => $comment,
                // A note also says which status the order had then.
                'meta' => $comment !== '' && $status !== '' ? [$status] : [],
                'badges' => $badges(
                    !$history->isCustomerNotificationNotApplicable($entry) && (bool) $entry->getIsCustomerNotified(),
                    (bool) $entry->getIsVisibleOnFront()
                ),
                'time' => (string) $entry->getCreatedAt(),
            ] + $this->dates->fields($entry->getCreatedAt());
        }
        foreach ($documents as $document) {
            $entries[] = [
                'kind' => $document['kind'],
                'title' => (string) __('%1 created', $document['label']),
                'detail' => implode(' · ', array_filter([
                    $document['detail'],
                    $document['state']['label'] ?? '',
                    ...$document['tracking'],
                ])),
                'note' => '',
                'meta' => [],
                'badges' => [],
                'time' => $document['time'],
                'date' => $document['date'],
                'dateTitle' => $document['dateTitle'],
                'dateIso' => $document['dateIso'],
            ];
            // Comments written on the document, which Magento's Comments History lists with the order's own.
            foreach ($document['comments'] ?? [] as $comment) {
                $entries[] = [
                    'kind' => 'note',
                    'title' => (string) __('Note on %1', $document['label']),
                    'detail' => '',
                    'note' => $comment['text'],
                    'meta' => [],
                    'badges' => $badges($comment['notified'], $comment['visible']),
                    'time' => $comment['time'],
                ] + $this->dates->fields($comment['time']);
            }
        }
        $entries[] = [
            'kind' => 'placed',
            'title' => (string) __('Order placed'),
            'detail' => implode(' / ', array_filter(array_map(
                'trim',
                preg_split('~<br\s*/?>|\R~i', strip_tags((string) $info->getOrderStoreName(), '<br>')) ?: []
            ))),
            'note' => '',
            'meta' => [],
            'badges' => [],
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
