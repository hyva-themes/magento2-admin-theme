<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Sales\OrderPaymentActions;
use Hyva\AdminCompatibility\Model\Sales\OrderStateActions;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Controller\Adminhtml\Order\Cancel;
use Magento\Sales\Controller\Adminhtml\Order\Hold;
use Magento\Sales\Controller\Adminhtml\Order\Unhold;
use Magento\Sales\Controller\Adminhtml\Order\View;
use Magento\Sales\Model\Order;

class OrderStateAction
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly OrderRepositoryInterface $orders,
        private readonly OrderStateActions $actions,
        private readonly LockManagerInterface $locks,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirect,
        private readonly RawFactory $raw
    ) {
    }

    public function aroundExecute(Cancel|Hold|Unhold $controller, callable $proceed): mixed
    {
        $request = $controller->getRequest();
        $marker = OrderStateActions::PROOF;
        if (!$request instanceof Http || $request->getParam($marker) === null) {
            return $proceed();
        }
        if (!$request->isPost() || !$this->formKey->validate($request)
            || !$this->authorization->isAllowed($controller::ADMIN_RESOURCE)
            || !$this->authorization->isAllowed(View::ADMIN_RESOURCE)
        ) {
            return $this->raw->create()->setHttpResponseCode(403)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setContents((string) __('You are not allowed to perform this order action.'));
        }

        $rawId = $request->getUserParam('order_id');
        $proof = $request->getQuery($marker);
        $changed = __('The order changed. Review the current details before trying again.');
        if ((!is_int($rawId) && !is_string($rawId)) || !preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $rawId)) {
            return $this->reload(null, $changed);
        }
        $id = (int) $rawId;
        if (!is_string($proof) || array_diff(array_keys($request->getUserParams()), ['key', 'order_id'])
            || array_keys($request->getQuery()->toArray()) !== [$marker]
            || array_keys($request->getPostValue()) !== ['form_key']
        ) {
            return $this->reload($id, $changed);
        }

        $lock = OrderPaymentActions::lockName($id);
        if (!$this->locks->lock($lock, 0)) {
            return $this->reload($id, __('Another action is already in progress for this order.'));
        }
        try {
            try {
                $order = $this->orders->get($id);
            } catch (NoSuchEntityException) {
                return $this->reload(null, $changed);
            }
            $action = match (true) {
                $controller instanceof Cancel => 'cancel',
                $controller instanceof Hold => 'hold',
                default => 'unhold',
            };

            return $order instanceof Order && $this->actions->matches($order, $action, $proof)
                ? $proceed()
                : $this->reload($id, $changed);
        } finally {
            $this->locks->unlock($lock);
        }
    }

    private function reload(?int $id, Phrase $message): Redirect
    {
        $this->messages->addErrorMessage($message);
        return $id ? $this->redirect->create()->setPath('sales/order/view', ['order_id' => $id])
            : $this->redirect->create()->setPath('sales/order/index');
    }
}
