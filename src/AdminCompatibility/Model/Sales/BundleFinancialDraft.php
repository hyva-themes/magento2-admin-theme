<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Bundle\Block\Adminhtml\Sales\Order\Items\Renderer;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Creditmemo\Item as CreditmemoItem;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Invoice\Item as InvoiceItem;
use Magento\Sales\Model\Order\Item;

final class BundleFinancialDraft
{
    public function __construct(
        private readonly BundleDocumentItems $bundles,
        private readonly OrderDetails $orders
    ) {
    }

    public function rows(Invoice|Creditmemo $entity, Renderer $renderer, InvoiceItem|CreditmemoItem $parent): ?array
    {
        $items = $this->bundles->describe($renderer, $parent, $renderer->getChildren($parent) ?? []);
        if ($items === null) {
            return null;
        }

        $invoice = $entity instanceof Invoice;
        $shipTogether = !$parent->getOrderItem()->isShipSeparately();
        $canEdit = (bool) $renderer->getParentBlock()->canEditQty();
        $rows = [];
        foreach ($items as ['item' => $item, 'orderItem' => $orderItem, 'label' => $label]) {
            $showMoney = $renderer->canShowPriceInfo($item);
            $showSummary = $showMoney || ($invoice && $shipTogether);
            $showShipped = $renderer->isShipmentSeparately($item);
            $isChild = (bool) $orderItem->getParentItemId();
            $canReturn = !$invoice && $showMoney
                && $renderer->canParentReturnToStock($item) && $renderer->canReturnItemToStock($item);
            $row = $label + [
                'orderItemId' => (int) $item->getOrderItemId(),
                'qty' => (string) (float) $item->getQty(),
                'ordered' => $showSummary || $showShipped ? (string) (float) $orderItem->getQtyOrdered() : null,
                'quantityHistory' => $this->quantityHistory($orderItem, $showSummary, $showShipped),
                'decimal' => (bool) $orderItem->getIsQtyDecimal(),
                'showQty' => $showSummary,
                'editQty' => $canEdit && $showSummary && (!$invoice || !$isChild || !$shipTogether),
                'canReturn' => $canReturn,
                'returnToStock' => $canReturn && (bool) $item->getBackToStock(),
            ];
            $renderer->setPriceDataObject($item->setStoreId($entity->getStoreId()));
            if ($showSummary) {
                $row['price'] = $this->orders->itemPrice($renderer, $item, 'price');
            }
            if ($showMoney) {
                foreach (['subtotal', 'total'] as $field) {
                    $row[$field] = $this->orders->itemPrice($renderer, $item, $field);
                }
                $row['tax'] = $this->orders->text($renderer->displayPriceAttribute('tax_amount'));
                $row['discount'] = $this->orders->text($renderer->displayPriceAttribute('discount_amount'));
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function quantityHistory(Item $item, bool $showSummary, bool $showShipped): array
    {
        $history = [];
        if ($showSummary && (float) $item->getQtyInvoiced()) {
            $history[] = __('Invoiced %1', (float) $item->getQtyInvoiced());
        }
        if ($showShipped && (float) $item->getQtyShipped()) {
            $history[] = __('Shipped %1', (float) $item->getQtyShipped());
        }
        if ($showSummary && (float) $item->getQtyRefunded()) {
            $history[] = __('Refunded %1', (float) $item->getQtyRefunded());
        }
        if ($showSummary && (float) $item->getQtyCanceled()) {
            $history[] = __('Canceled %1', (float) $item->getQtyCanceled());
        }
        return $history;
    }
}
