<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Backend\Model\Session\Quote;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;

class OrderDraftSource
{
    public function __construct(
        private readonly Quote $session,
        private readonly OrderFactory $orders,
        private readonly OrderResource $resource,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls
    ) {
    }

    public function get(): ?Order
    {
        $edit = (int) $this->session->getOrderId();
        $reorder = (int) $this->session->getReordered();
        if ($edit < 0 || $reorder < 0 || ($edit === 0) === ($reorder === 0)
            || !$this->session->getQuoteId() || $this->session->getCustomerId() === null
            || !$this->authorization->isAllowed($edit ? 'Magento_Sales::actions_edit' : 'Magento_Sales::reorder')
        ) {
            return null;
        }

        $order = $this->orders->create();
        $this->resource->load($order, $edit ?: $reorder);
        if (!$order->getId()
            || (int) $order->getStoreId() !== (int) $this->session->getStoreId()
            || (int) $order->getCustomerId() !== (int) $this->session->getCustomerId()
        ) {
            return null;
        }

        try {
            return $edit && ($order->getRelationChildId() || $order->getRelationChildRealId()
                || !$order->canEdit() || !$order->canCancel()) ? null : $order;
        } catch (LocalizedException) {
            return null;
        }
    }

    public function metadata(Order $order): array
    {
        $id = (int) $order->getId();
        return [
            'id' => $id,
            'number' => (string) $order->getIncrementId(),
            'view' => $this->authorization->isAllowed('Magento_Sales::actions_view')
                ? $this->urls->getUrl('sales/order/view', ['order_id' => $id]) : '',
        ];
    }
}
