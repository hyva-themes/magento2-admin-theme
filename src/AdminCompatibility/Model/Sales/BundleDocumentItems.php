<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Bundle\Block\Adminhtml\Sales\Order\Items\Renderer;
use Magento\Sales\Model\Order\Creditmemo\Item as CreditmemoItem;
use Magento\Sales\Model\Order\Invoice\Item as InvoiceItem;
use Magento\Sales\Model\Order\Item;
use Magento\Sales\Model\Order\Shipment\Item as ShipmentItem;

class BundleDocumentItems
{
    public function __construct(private readonly OrderDetails $orders)
    {
    }

    public function describe(Renderer $renderer, InvoiceItem|ShipmentItem|CreditmemoItem $parent, array $items): ?array
    {
        $orderParent = $parent->getOrderItem();
        if (!$items || !$orderParent instanceof Item || $orderParent->getProductType() !== 'bundle') {
            return null;
        }
        $renderer->setItem($parent);
        $options = $this->orders->readOptions($renderer->getOrderOptions());
        if ($options === null) {
            return null;
        }

        $rows = [];
        $previousOption = null;
        foreach ($items as $item) {
            $orderItem = $item instanceof Item ? $item : $item->getOrderItem();
            if (!$orderItem instanceof Item) {
                return null;
            }
            if ((int) $orderItem->getId() === (int) $orderParent->getId()) {
                $label = [
                    'name' => (string) $item->getName(), 'sku' => (string) $item->getSku(),
                    'options' => $options, 'description' => (string) $parent->getDescription(),
                ];
            } else {
                $attributes = $renderer->getSelectionAttributes($item);
                if ((int) $orderItem->getParentItemId() !== (int) $orderParent->getId()
                    || !is_array($attributes) || !is_numeric($attributes['option_id'] ?? null)
                    || !is_string($attributes['option_label'] ?? null) || !is_numeric($attributes['qty'] ?? null)
                    || !is_numeric($attributes['price'] ?? null)
                ) {
                    return null;
                }
                $option = (int) $attributes['option_id'];
                $label = [
                    'name' => $this->orders->text($renderer->getValueHtml($item)), 'sku' => '', 'options' => [],
                    'bundleOption' => $attributes['option_label'], 'showBundleOption' => $option !== $previousOption,
                ];
                $previousOption = $option;
            }
            $rows[] = ['item' => $item, 'orderItem' => $orderItem, 'label' => $label];
        }

        return $rows;
    }
}
