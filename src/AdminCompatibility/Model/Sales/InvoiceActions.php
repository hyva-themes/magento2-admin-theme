<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Paypal\Model\Config as PaypalConfig;
use Magento\Paypal\Model\Payflow\Transparent;
use Magento\Paypal\Model\Payflowpro;
use Magento\Sales\Block\Adminhtml\Order\Invoice\View;
use Magento\Sales\Controller\Adminhtml\Order\Invoice\Capture;
use Magento\Sales\Controller\Adminhtml\Order\Invoice\View as ViewAction;
use Magento\Sales\Model\Order\Invoice;

class InvoiceActions
{
    public const PROOF = 'hyva_admin_invoice_action';

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly EncryptorInterface $encryptor,
        private readonly FormKey $formKey,
        private readonly Serialize $serializer
    ) {
    }

    public function isAllowed(string $action): bool
    {
        $resource = match ($action) {
            'capture' => 'Magento_Sales::capture',
            'cancel' => 'Magento_Sales::cancel',
            'void' => Capture::ADMIN_RESOURCE,
        };

        return $this->authorization->isAllowed(ViewAction::ADMIN_RESOURCE)
            && $this->authorization->isAllowed(Capture::ADMIN_RESOURCE)
            && $this->authorization->isAllowed($resource);
    }

    public function prepare(View $view): array
    {
        $invoice = $view->getInvoice();
        $actions = $targets = $hidden = [];
        foreach ([
            'capture' => [$view->getCaptureUrl(), null, __('Capture the payment for this invoice?')],
            'cancel' => [$view->getCancelUrl(), __('Cancel invoice'), __('Cancel this invoice?')],
            'void' => [$view->getVoidUrl(), __('Void invoice'), __('Void this invoice?')],
        ] as $action => [$url, $label, $message]) {
            if (!$this->isAllowed($action)) {
                $hidden[] = $action;
                continue;
            }
            $proof = $this->signature($invoice, $action);
            if ($proof === null) {
                continue;
            }

            $targets[$url] = $view->getUrl('sales/order_invoice/' . $action, [
                'invoice_id' => $invoice->getId(), '_query' => [self::PROOF => $proof],
            ]);
            $actions[$action] = [
                'url' => $url, 'handler' => "setLocation('$url')",
                'message' => (string) $message, 'post' => $action !== 'capture',
            ] + ($label === null ? [] : ['label' => (string) $label]);
        }

        return [$actions, $targets, $hidden];
    }

    public function matches(Invoice $invoice, string $action, string $proof): bool
    {
        $signature = $this->signature($invoice, $action);
        return $signature !== null && hash_equals($signature, $proof);
    }

    private function signature(Invoice $invoice, string $action): ?string
    {
        $order = $invoice->getOrder();
        $payment = $order->getPayment();
        $inReview = $order->canReviewPayment() || $order->canFetchPaymentReviewUpdate();
        $available = match ($action) {
            'capture' => !$inReview && $invoice->canCapture(),
            'cancel' => !$inReview && $invoice->canCancel(),
            'void' => $invoice->canVoid(),
        };
        if (!$available || !$invoice->getId() || !$payment) {
            return null;
        }

        $authorization = $action !== 'cancel' ? $payment->getAuthorizationTransaction() : null;
        $data = [
            self::PROOF, $this->formKey->getFormKey(), $action,
            (int) $invoice->getId(), (int) $order->getId(), (int) $invoice->getStoreId(),
            (int) $invoice->getState(), (float) $invoice->getBaseGrandTotal(), (float) $invoice->getBaseTotalRefunded(),
            $invoice->getBaseCurrencyCode(), $invoice->getTransactionId(),
            $order->getState(), $order->getStatus(), (int) $payment->getId(), $payment->getMethod(),
            $payment->getLastTransId(), $payment->getAdditionalInformation(Payflowpro::PNREF),
            (float) $payment->getBaseAmountAuthorized(), (float) $payment->getBaseAmountPaid(),
            (float) $payment->getBaseAmountCanceled(), (float) $payment->getBaseAmountRefunded(),
            $authorization ? [(int) $authorization->getId(), $authorization->getTxnId(),
                $authorization->getTxnType(), (bool) $authorization->getIsClosed()] : null,
        ];
        if ($action === 'capture' && $payment->getMethodInstance() instanceof Transparent) {
            $data[] = $payment->getExtensionAttributes()?->getVaultPaymentToken()?->getGatewayToken();
        }
        if ($authorization && $payment->getMethod() === PaypalConfig::METHOD_WPP_PE_EXPRESS) {
            $data[] = OrderPaymentDetails::payflowExpressReference($authorization);
        }

        return $this->encryptor->hash($this->serializer->serialize($data));
    }
}
