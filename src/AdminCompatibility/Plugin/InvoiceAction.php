<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Sales\InvoiceActions;
use Hyva\AdminCompatibility\Model\Sales\OrderPaymentActions;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Sales\Api\InvoiceRepositoryInterface;
use Magento\Sales\Controller\Adminhtml\Order\Invoice\Cancel;
use Magento\Sales\Controller\Adminhtml\Order\Invoice\Capture;
use Magento\Sales\Controller\Adminhtml\Order\Invoice\VoidAction;
use Magento\Sales\Model\Order\Invoice;

class InvoiceAction
{
    public function __construct(
        private readonly InvoiceActions $actions,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly ResourceConnection $resource,
        private readonly LockManagerInterface $locks,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirect,
        private readonly RawFactory $raw
    ) {
    }

    public function aroundExecute(Capture|Cancel|VoidAction $controller, callable $proceed): mixed
    {
        $request = $controller->getRequest();
        if (!$request instanceof Http || $request->getParam(InvoiceActions::PROOF) === null) {
            return $proceed();
        }

        $action = match (true) {
            $controller instanceof Capture => 'capture',
            $controller instanceof Cancel => 'cancel',
            default => 'void',
        };
        if (!$this->actions->isAllowed($action)) {
            return $this->raw->create()->setHttpResponseCode(403)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setContents((string) __('You are not allowed to perform this invoice action.'));
        }

        $proof = $request->getQuery(InvoiceActions::PROOF);
        $rawId = $request->getParam('invoice_id');
        $changed = __('The invoice or payment changed. Review the current details before trying again.');
        if ((!is_string($rawId) && !is_int($rawId)) || !preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $rawId)) {
            return $this->reload(null, $changed);
        }
        $id = (int) $rawId;
        $capture = $action === 'capture';
        if (!is_string($proof) || !preg_match('/\A[a-f0-9]{64}\z/', $proof)
            || array_diff(array_keys($request->getUserParams()), ['key', 'invoice_id'])
            || array_keys($request->getQuery()->toArray()) !== [InvoiceActions::PROOF]
            || !($capture ? $request->isGet() : $request->isPost() && array_keys($request->getPostValue()) === ['form_key'])
        ) {
            return $this->reload($id, $changed);
        }

        $connection = $this->resource->getConnection('sales');
        $orderId = (int) $connection->fetchOne($connection->select()->from(
            $this->resource->getTableName('sales_invoice'),
            'order_id'
        )->where('entity_id = ?', $id));
        if (!$orderId) {
            return $this->reload(null, $changed);
        }
        $lock = OrderPaymentActions::lockName($orderId);
        if (!$this->locks->lock($lock, 0)) {
            return $this->reload($id, __('Another action is already in progress for this payment.'));
        }
        try {
            try {
                $invoice = $this->invoices->get($id);
            } catch (NoSuchEntityException) {
                return $this->reload(null, $changed);
            }
            return $invoice instanceof Invoice && (int) $invoice->getOrderId() === $orderId
                && $this->actions->matches($invoice, $action, $proof) ? $proceed() : $this->reload($id, $changed);
        } finally {
            $this->locks->unlock($lock);
        }
    }

    private function reload(?int $id, Phrase $message): Redirect
    {
        $this->messages->addErrorMessage($message);
        return $id ? $this->redirect->create()->setPath('sales/order_invoice/view', ['invoice_id' => $id])
            : $this->redirect->create()->setPath('sales/invoice/index');
    }
}
