<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Sales\BillingAgreementActions;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Phrase;
use Magento\Paypal\Controller\Adminhtml\Billing\Agreement\Cancel;
use Magento\Paypal\Controller\Adminhtml\Billing\Agreement\Delete;
use Magento\Paypal\Controller\Adminhtml\Billing\Agreement\View;
use Magento\Paypal\Model\Billing\Agreement;
use Magento\Paypal\Model\ResourceModel\Billing\Agreement as AgreementResource;

class BillingAgreementAction
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ObjectManagerInterface $objects,
        private readonly BillingAgreementActions $actions,
        private readonly LockManagerInterface $locks,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirect,
        private readonly RawFactory $raw
    ) {
    }

    public function aroundExecute(Cancel|Delete $controller, callable $proceed): mixed
    {
        $request = $controller->getRequest();
        $marker = BillingAgreementActions::PROOF;
        if (!$request instanceof Http || $request->getParam($marker) === null) {
            return $proceed();
        }
        if (!$request->isPost() || !$this->authorization->isAllowed($controller::ADMIN_RESOURCE)
            || !$this->authorization->isAllowed(View::ADMIN_RESOURCE)
        ) {
            return $this->raw->create()->setHttpResponseCode(403)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setContents((string) __('You are not allowed to perform this billing agreement action.'));
        }

        $rawId = $request->getParam('agreement');
        $proof = $request->getQuery($marker);
        $changed = __('The billing agreement changed. Review the current details before trying again.');
        if ((!is_int($rawId) && !is_string($rawId)) || !preg_match('/\A[1-9]\d{0,9}\z/', (string) $rawId)) {
            return $this->reload(null, $changed);
        }
        $id = (int) $rawId;
        if (!is_string($proof) || array_diff(array_keys($request->getUserParams()), ['key', 'agreement'])
            || array_keys($request->getQuery()->toArray()) !== [$marker]
            || array_keys($request->getPostValue()) !== ['form_key']
        ) {
            return $this->reload($id, $changed);
        }

        $lock = 'hyva_admin_billing_agreement_' . $id;
        if (!$this->locks->lock($lock, 0)) {
            return $this->reload($id, __('Another action is already in progress for this billing agreement.'));
        }
        try {
            $agreement = $this->objects->create(Agreement::class);
            $this->objects->get(AgreementResource::class)->load($agreement, $id);
            if (!$agreement->getId()) {
                return $this->reload(null, $changed);
            }
            $cancel = $controller instanceof Cancel;
            if (($cancel && !$agreement->canCancel()) || !$this->actions->matches($agreement, $cancel ? 'cancel' : 'delete', $proof)) {
                return $this->reload($id, $changed);
            }

            return $proceed();
        } finally {
            $this->locks->unlock($lock);
        }
    }

    private function reload(?int $id, Phrase $message): Redirect
    {
        $this->messages->addErrorMessage($message);
        return $id ? $this->redirect->create()->setPath('paypal/billing_agreement/view', ['agreement' => $id])
            : $this->redirect->create()->setPath('paypal/billing_agreement/index');
    }
}
