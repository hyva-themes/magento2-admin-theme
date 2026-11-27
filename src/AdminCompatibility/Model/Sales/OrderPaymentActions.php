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
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Payment\Model\MethodInterface;
use Magento\Paypal\Model\Config as PaypalConfig;
use Magento\Paypal\Model\Info as PaypalInfo;
use Magento\Paypal\Model\Payflow\Transparent;
use Magento\Paypal\Model\Payflowpro;
use Magento\Sales\Block\Adminhtml\Order\View;
use Magento\Sales\Controller\Adminhtml\Order\ReviewPayment;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment\Transaction;

class OrderPaymentActions
{
    public const REVIEW_PROOF = 'hyva_admin_payment_review';
    public const VOID_PROOF = 'hyva_admin_payment_void';
    public const VOID_RESOURCE = 'Magento_Sales::invoice';

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Order and invoice mutations need the same lock without loading payment actions.
    public static function lockName(int $orderId): string
    {
        return 'hyva_admin_payment_review_' . $orderId;
    }

    public function __construct(
        private readonly OrderPaymentDetails $paymentDetails,
        private readonly AuthorizationInterface $authorization,
        private readonly EncryptorInterface $encryptor,
        private readonly FormKey $formKey,
        private readonly Serialize $serializer
    ) {
    }

    public function actions(View $view): array
    {
        $order = $view->getOrder();
        $links = $confirmed = $targets = [];
        foreach ([
            'accept' => ['accept_payment', __('Are you sure you want to accept this payment?')],
            'deny' => ['deny_payment', __('Are you sure you want to deny this payment?')],
            'update' => ['get_review_payment_update', null],
            'void' => ['void_payment', __('Are you sure you want to void the payment?')],
        ] as $action => [$key, $message]) {
            $signature = $this->signature($order, $action);
            if ($signature === null) {
                continue;
            }
            $void = $action === 'void';
            $stock = $void ? $view->getVoidPaymentUrl() : $view->getReviewPaymentUrl($action);
            $route = $void ? 'sales/order/voidPayment' : 'sales/order/reviewPayment';
            $params = $void ? [] : ['action' => $action];
            $params['_query'] = [($void ? self::VOID_PROOF : self::REVIEW_PROOF) => $this->encryptor->encrypt($signature)];
            $targets[$stock] = $view->getUrl($route, $params);
            if ($message === null) {
                $links[$key] = [$stock];
                continue;
            }
            $escaped = $view->escapeJs($view->escapeHtml($message));
            $confirmed[$key] = [
                'url' => $stock,
                'handler' => "confirmSetLocation('$escaped', '$stock')",
                'message' => (string) $message,
                'neutral' => $action === 'accept',
                'post' => $void,
            ];
        }
        return [$links, $confirmed, $targets];
    }

    public function verify(Order $order, string $action, string $proof): bool
    {
        if (!preg_match('/\A[0-9]+:' . Encryptor::CIPHER_AEAD_CHACHA20POLY1305 . ':[A-Za-z0-9+\/=]{1,2048}\z/', $proof)) {
            return false;
        }
        $signature = $this->signature($order, $action);
        try {
            return $signature !== null && hash_equals($signature, $this->encryptor->decrypt($proof));
        } catch (\Exception) {
            return false;
        }
    }

    private function signature(Order $order, string $action): ?string
    {
        $void = $action === 'void';
        if (!$this->authorization->isAllowed($void ? self::VOID_RESOURCE : ReviewPayment::ADMIN_RESOURCE)
            || !$this->paymentDetails->supportsPaymentActions($order)
        ) {
            return null;
        }

        $payment = $order->getPayment();
        $payflowExpress = $payment->getMethod() === PaypalConfig::METHOD_WPP_PE_EXPRESS;
        if ($payflowExpress && !$void) {
            return null;
        }
        $available = match ($action) {
            'accept', 'deny' => $order->canReviewPayment(),
            'update' => $order->canFetchPaymentReviewUpdate(),
            'void' => $order->canVoidPayment(),
            default => false,
        };
        $payflow = !$void && OrderPaymentDetails::usesPayflowGateway($order);
        $reference = ($payflow ? $payment->getCcTransId() : null) ?: $payment->getLastTransId();
        if (!$available || (!$void && !(string) $reference)) {
            return null;
        }
        $data = [
            $void ? self::VOID_PROOF : self::REVIEW_PROOF, $this->formKey->getFormKey(), $action,
            (int) $order->getId(), (int) $order->getStoreId(),
            $order->getState(), $order->getStatus(), (int) $payment->getId(), $payment->getMethod(),
            $payment->getLastTransId(), $payment->getAdditionalInformation(PaypalInfo::PAYMENT_STATUS_GLOBAL),
            $payment->getAdditionalInformation(PaypalInfo::PENDING_REASON_GLOBAL),
        ];
        if ($payflow) {
            $data[] = (string) $reference;
            $method = $payment->getMethodInstance();
            if ($action === 'accept' && $method instanceof Transparent) {
                $token = $payment->getExtensionAttributes()?->getVaultPaymentToken()?->getGatewayToken();
                $authorization = $payment->getAdditionalInformation(Payflowpro::PNREF);
                if (!$token && !$authorization) {
                    return null;
                }
                // Payflow Pro can authorize or capture the order amount during approval.
                $method->setStore($order->getStoreId());
                $paymentAction = $method->getConfigPaymentAction();
                $data[] = [$token, $authorization, (float) $order->getBaseGrandTotal(),
                    (float) $order->getBaseTotalDue(), $order->getBaseCurrencyCode(), $paymentAction];
                if ($paymentAction === MethodInterface::ACTION_AUTHORIZE_CAPTURE) {
                    $invoice = $order->getInvoiceCollection()->getFirstItem();
                    $data[] = [(int) $invoice->getId(), $invoice->getState(),
                        (float) $invoice->getBaseGrandTotal(), $invoice->getTransactionId()];
                }
            }
        }
        if ($void) {
            $transaction = $payment->getAuthorizationTransaction();
            if (!$transaction || !$transaction->getTransactionId() || !(string) $transaction->getTxnId()
                || !in_array($transaction->getTxnType(), [Transaction::TYPE_AUTH, Transaction::TYPE_ORDER], true)
            ) {
                return null;
            }
            $data[] = [
                (int) $transaction->getTransactionId(), $transaction->getTxnId(), $transaction->getTxnType(),
                (float) $payment->getBaseAmountAuthorized(), (float) $payment->getBaseAmountPaid(),
                (float) $payment->getBaseAmountCanceled(),
            ];
            if ($payflowExpress) {
                $payflowReference = OrderPaymentDetails::payflowExpressReference($transaction);
                if ($payflowReference === null) {
                    return null;
                }
                $data[] = $payflowReference;
            }
        }
        return hash('sha256', $this->serializer->serialize($data));
    }
}
