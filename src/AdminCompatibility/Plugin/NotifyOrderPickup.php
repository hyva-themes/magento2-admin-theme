<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Sales\OrderPickup;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\InventoryInStorePickupSalesAdminUi\Controller\Adminhtml\Order\NotifyPickup;
use Magento\Sales\Api\OrderRepositoryInterfaceFactory;
use Magento\Sales\Controller\Adminhtml\Order\View;
use Magento\Sales\Model\Order;

class NotifyOrderPickup
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly OrderRepositoryInterfaceFactory $orders,
        private readonly OrderPickup $pickup,
        private readonly LockManagerInterface $locks,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirect,
        private readonly RawFactory $raw
    ) {
    }

    public function aroundExecute(NotifyPickup $action, callable $proceed): ResultInterface
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || $request->getParam(OrderPickup::PROOF) === null) {
            return $proceed();
        }
        if (!$request->isGet() || !$this->authorization->isAllowed(View::ADMIN_RESOURCE)
            || !$this->authorization->isAllowed(NotifyPickup::ADMIN_RESOURCE)
        ) {
            return $this->raw->create()->setHttpResponseCode(403)->setHeader('Cache-Control', 'private, no-store', true);
        }

        $proof = $request->getQuery(OrderPickup::PROOF);
        $id = $request->getUserParam('order_id');
        if ((!is_int($id) && !is_string($id)) || !preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $id)) {
            return $this->reload(0);
        }
        $id = (int) $id;
        $lock = 'hyva_admin_order_pickup_' . $id;
        if (!is_string($proof) || !preg_match('/\A[a-f0-9]{32}\z/', $proof) || !$this->locks->lock($lock, 0)) {
            return $this->reload($id);
        }
        try {
            try {
                $order = $this->orders->create()->get($id);
            } catch (NoSuchEntityException) {
                return $this->reload(0);
            }

            return $order instanceof Order && $this->pickup->consume($order, $proof) ? $proceed() : $this->reload($id);
        } finally {
            $this->locks->unlock($lock);
        }
    }

    private function reload(int $id): ResultInterface
    {
        $this->messages->addErrorMessage(__('Review the current order details before notifying the customer.'));

        return $id ? $this->redirect->create()->setPath('sales/order/view', ['order_id' => $id])
            : $this->redirect->create()->setPath('sales/order/index');
    }
}
