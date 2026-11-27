<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Sales\Block\Adminhtml\Order\View;
use Magento\Sales\Model\Order;

class OrderStateActions
{
    public const PROOF = 'hyva_admin_order_state_action';

    public function __construct(
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly Serialize $serializer
    ) {
    }

    public function targets(View $view): array
    {
        $order = $view->getOrder();
        $targets = [];
        $actions = ['hold' => $view->getHoldUrl(), 'unhold' => $view->getUnholdUrl(), 'cancel' => $view->getCancelUrl()];
        foreach ($actions as $action => $url) {
            $revision = $this->revision($order, $action);
            if ($revision !== null) {
                $targets[$url] = $view->getUrl('sales/order/' . $action, [
                    '_query' => [self::PROOF => $this->encryptor->encrypt($revision)],
                ]);
            }
        }
        return $targets;
    }

    public function matches(Order $order, string $action, string $proof): bool
    {
        if (!preg_match('/\A[0-9]+:' . Encryptor::CIPHER_AEAD_CHACHA20POLY1305 . ':[A-Za-z0-9+\/=]{1,512}\z/', $proof)) {
            return false;
        }
        $revision = $this->revision($order, $action);
        try {
            return $revision !== null && hash_equals($revision, $this->encryptor->decrypt($proof));
        } catch (\Exception) {
            return false;
        }
    }

    private function revision(Order $order, string $action): ?string
    {
        $available = match ($action) {
            'hold' => $order->canHold(),
            'unhold' => $order->canUnhold(),
            'cancel' => $order->canCancel(),
            default => false,
        };
        if (!$available) {
            return null;
        }

        $data = [
            self::PROOF, $this->formKey->getFormKey(), $action, (int) $order->getId(), (int) $order->getStoreId(),
            $order->getState(), $order->getStatus(), $order->getHoldBeforeState(), $order->getHoldBeforeStatus(),
            $order->getUpdatedAt(),
        ];
        if ($action === 'cancel') {
            $payment = $order->getPayment();
            $transaction = $payment->getAuthorizationTransaction();
            $items = [];
            foreach ($order->getAllItems() as $item) {
                $items[(int) $item->getId()] = [
                    (float) $item->getQtyOrdered(), (float) $item->getQtyInvoiced(), (float) $item->getQtyShipped(),
                    (float) $item->getQtyCanceled(), (float) $item->getQtyRefunded(),
                ];
            }
            ksort($items);
            $data[] = [
                $order->getBaseCurrencyCode(), (float) $order->getBaseGrandTotal(), (float) $order->getBaseTotalPaid(),
                (float) $order->getBaseTotalInvoiced(), (float) $order->getBaseTotalRefunded(), $items,
                (int) $payment->getId(), $payment->getMethod(), $payment->getLastTransId(),
                (float) $payment->getBaseAmountAuthorized(), (float) $payment->getBaseAmountPaid(),
                $transaction ? [(int) $transaction->getId(), $transaction->getTxnId(),
                    $transaction->getTxnType(), (bool) $transaction->getIsClosed()] : null,
            ];
        }

        return hash('sha256', $this->serializer->serialize($data));
    }
}
