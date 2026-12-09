<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Sales\OrderPaymentActions;
use Hyva\AdminCompatibility\Model\Sales\OrderPaymentDetails;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Controller\Adminhtml\Order\ReviewPayment;
use Magento\Sales\Controller\Adminhtml\Order\View;
use Magento\Sales\Controller\Adminhtml\Order\VoidPayment;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment\Transaction;

class OrderPaymentAction
{
    private ?int $voidOrderTransaction = null;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly OrderRepositoryInterface $orders,
        private readonly OrderPaymentActions $actions,
        private readonly PaypalReviewTransport $transport,
        private readonly LockManagerInterface $locks,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirect,
        private readonly RawFactory $raw,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function aroundExecute(ReviewPayment|VoidPayment $controller, callable $proceed): mixed
    {
        $void = $controller instanceof VoidPayment;
        $resource = $void ? OrderPaymentActions::VOID_RESOURCE : ReviewPayment::ADMIN_RESOURCE;
        if ($void && $this->currentTheme->isSwitchedOn() && !$this->authorization->isAllowed($resource)) {
            return $this->deny(__('You are not allowed to void this payment.'));
        }

        $request = $controller->getRequest();
        $marker = $void ? OrderPaymentActions::VOID_PROOF : OrderPaymentActions::REVIEW_PROOF;
        if (!$request instanceof Http || $request->getParam($marker) === null) {
            return $proceed();
        }
        if (!($void ? $request->isPost() : $request->isGet()) || !$this->authorization->isAllowed($resource)
            || !$this->authorization->isAllowed(View::ADMIN_RESOURCE)
        ) {
            return $this->deny(__('You are not allowed to perform this payment action.'));
        }

        $proof = $request->getQuery($marker);
        $action = $void ? 'void' : $request->getParam('action');
        $rawId = $request->getParam('order_id');
        $changed = __('The order or payment changed. Review the current details before trying again.');
        if ((!is_int($rawId) && !is_string($rawId)) || !preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $rawId)) {
            return $this->reload(null, $changed);
        }
        $id = (int) $rawId;
        if (!is_string($proof) || (!$void && !in_array($action, ['accept', 'deny', 'update'], true))
            || array_diff(array_keys($request->getUserParams()), $void ? ['key', 'order_id'] : ['key', 'order_id', 'action'])
            || array_keys($request->getQuery()->toArray()) !== [$marker]
            || ($void && array_keys($request->getPostValue()) !== ['form_key'])
        ) {
            return $this->reload($id, $changed);
        }

        $lock = OrderPaymentActions::lockName($id);
        if (!$this->locks->lock($lock, 0)) {
            return $this->reload($id, __('Another action is already in progress for this payment.'));
        }
        try {
            try {
                $order = $this->orders->get($id);
            } catch (NoSuchEntityException) {
                return $this->reload(null, $changed);
            }
            if (!$order instanceof Order || !$this->actions->verify($order, $action, $proof)) {
                return $this->reload($id, $changed);
            }

            if ($void) {
                $transaction = $order->getPayment()->getAuthorizationTransaction();
                if ($transaction->getTxnType() === Transaction::TYPE_ORDER) {
                    $this->voidOrderTransaction = (int) $transaction->getTransactionId();
                }
            }
            return !OrderPaymentDetails::usesPayflowGateway($order) && in_array($action, ['accept', 'deny'], true)
                ? $this->transport->during((string) $order->getPayment()->getLastTransId(), $action, $proceed)
                : $proceed();
        } finally {
            $this->voidOrderTransaction = null;
            $this->locks->unlock($lock);
        }
    }

    public function aroundCanVoidAuthorizationCompletely(Transaction $transaction, callable $proceed): bool
    {
        // A PayPal order transaction has no authorization to inspect for a full void amount.
        return (int) $transaction->getTransactionId() === $this->voidOrderTransaction ? false : $proceed();
    }

    private function reload(?int $id, Phrase $message): Redirect
    {
        $this->messages->addErrorMessage($message);
        return $id
            ? $this->redirect->create()->setPath('sales/order/view', ['order_id' => $id])
            : $this->redirect->create()->setPath('sales/order/index');
    }

    private function deny(Phrase $message): Raw
    {
        return $this->raw->create()->setHttpResponseCode(403)
            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->setContents((string) $message);
    }
}
